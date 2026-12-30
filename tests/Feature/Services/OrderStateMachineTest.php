<?php

use App\Enums\OrderActor;
use App\Enums\OrderStatus;
use App\Enums\RoleName;
use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\StoreMember;
use App\Models\User;
use App\Services\Orders\OrderStateMachine;
use App\Services\Orders\OrderTransitionService;
use Database\Seeders\RolesAndPermissionsSeeder;

/** Matriz completa: de → para → actores permitidos. */
function expectedTransitions(): array
{
    return [
        'awaiting_payment' => ['pending_partner' => ['system'], 'cancelled' => ['customer', 'operator', 'system']],
        'pending_partner' => ['accepted' => ['partner', 'operator'], 'rejected' => ['partner', 'operator'], 'cancelled' => ['customer', 'operator', 'system']],
        'accepted' => ['preparing' => ['partner', 'operator'], 'cancelled' => ['operator']],
        'preparing' => ['ready_for_pickup' => ['partner', 'operator'], 'cancelled' => ['operator']],
        'ready_for_pickup' => ['completed' => ['system', 'operator'], 'cancelled' => ['operator']],
    ];
}

it('allows exactly the documented transitions and nothing else', function () {
    $machine = new OrderStateMachine;
    $expected = expectedTransitions();

    foreach (OrderStatus::cases() as $from) {
        foreach (OrderStatus::cases() as $to) {
            foreach (OrderActor::cases() as $actor) {
                $should = in_array($actor->value, $expected[$from->value][$to->value] ?? [], true);

                expect($machine->isAllowed($from, $to, $actor))
                    ->toBe($should, "{$from->value} → {$to->value} por {$actor->value}");
            }
        }
    }
});

it('has no way out of terminal states', function () {
    $machine = new OrderStateMachine;

    foreach ([OrderStatus::Rejected, OrderStatus::Completed, OrderStatus::Cancelled] as $terminal) {
        expect($terminal->isTerminal())->toBeTrue();
        foreach (OrderStatus::cases() as $to) {
            expect($machine->exists($terminal, $to))->toBeFalse();
        }
    }
});

it('lets the customer cancel only before the store accepts (D-005)', function () {
    $machine = new OrderStateMachine;

    expect($machine->nextFor(OrderStatus::PendingPartner, OrderActor::Customer))->toBe([OrderStatus::Cancelled])
        ->and($machine->nextFor(OrderStatus::Accepted, OrderActor::Customer))->toBe([])
        ->and($machine->nextFor(OrderStatus::Preparing, OrderActor::Customer))->toBe([])
        ->and($machine->nextFor(OrderStatus::Accepted, OrderActor::Operator))->toContain(OrderStatus::Cancelled);
});

it('requires a reason for rejecting and cancelling only', function () {
    $machine = new OrderStateMachine;

    expect($machine->requiresReason(OrderStatus::Rejected))->toBeTrue()
        ->and($machine->requiresReason(OrderStatus::Cancelled))->toBeTrue()
        ->and($machine->requiresReason(OrderStatus::Accepted))->toBeFalse();
});

describe('applying transitions', function () {
    beforeEach(function () {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->service = app(OrderTransitionService::class);
        $this->order = Order::factory()->create();
        $this->customer = $this->order->customer;
        $this->staff = User::factory()->create();
        StoreMember::factory()->create(['store_id' => $this->order->store_id, 'user_id' => $this->staff->id]);
        $this->operator = User::factory()->create()->assignRole(RoleName::Operador->value);
    });

    it('walks the happy path and records each step with who and when', function () {
        $order = $this->service->transition($this->order, OrderStatus::Accepted, OrderActor::Partner, $this->staff, attributes: ['estimated_prep_minutes' => 20]);
        expect($order->status)->toBe(OrderStatus::Accepted)
            ->and($order->accepted_at)->not->toBeNull()
            ->and($order->estimated_prep_minutes)->toBe(20);

        $this->service->transition($order, OrderStatus::Preparing, OrderActor::Partner, $this->staff);
        $order = $this->service->transition($order->refresh(), OrderStatus::ReadyForPickup, OrderActor::Partner, $this->staff);
        expect($order->ready_at)->not->toBeNull();

        $order = $this->service->transition($order, OrderStatus::Completed, OrderActor::System);
        expect($order->completed_at)->not->toBeNull();

        $history = OrderStatusHistory::query()->where('order_id', $order->id)->orderBy('id')->get();

        expect($history->pluck('to_status')->map->value->all())->toBe(['accepted', 'preparing', 'ready_for_pickup', 'completed'])
            ->and($history->first()->from_status)->toBe(OrderStatus::PendingPartner)
            ->and($history->first()->actor_id)->toBe($this->staff->id)
            ->and($history->first()->actor_type)->toBe('partner')
            ->and($history->last()->actor_id)->toBeNull()
            ->and($history->last()->actor_type)->toBe('system');
    });

    it('answers 409 for a transition that is not allowed', function () {
        expect(fn () => $this->service->transition($this->order, OrderStatus::Completed, OrderActor::System))
            ->toThrow(ApiException::class);

        try {
            $this->service->transition($this->order, OrderStatus::Preparing, OrderActor::Partner, $this->staff);
        } catch (ApiException $e) {
            expect($e->status)->toBe(409)->and($e->errorCode)->toBe('invalid_order_transition')
                ->and($e->details)->toBe(['from' => 'pending_partner', 'to' => 'preparing']);
        }

        expect($this->order->fresh()->status)->toBe(OrderStatus::PendingPartner)
            ->and(OrderStatusHistory::query()->count())->toBe(0);
    });

    it('never changes a finished order', function () {
        $this->service->transition($this->order, OrderStatus::Cancelled, OrderActor::Customer, $this->customer, 'Enganei-me no pedido');

        foreach (OrderStatus::cases() as $to) {
            expect(fn () => $this->service->transition($this->order, $to, OrderActor::Operator, $this->operator, 'x'))
                ->toThrow(ApiException::class);
        }
    });

    it('lets the customer cancel before acceptance but not after', function () {
        $cancelled = Order::factory()->create();
        $this->service->transition($cancelled, OrderStatus::Cancelled, OrderActor::Customer, $cancelled->customer, 'Mudei de ideias');
        expect($cancelled->fresh()->status)->toBe(OrderStatus::Cancelled)
            ->and($cancelled->fresh()->cancelled_at)->not->toBeNull();

        $this->service->transition($this->order, OrderStatus::Accepted, OrderActor::Partner, $this->staff);

        expect(fn () => $this->service->transition($this->order, OrderStatus::Cancelled, OrderActor::Customer, $this->customer, 'Demora'))
            ->toThrow(ApiException::class);

        $this->service->transition($this->order, OrderStatus::Cancelled, OrderActor::Operator, $this->operator, 'Loja sem stock');
        expect($this->order->fresh()->status)->toBe(OrderStatus::Cancelled);
    });

    it('requires a reason to reject or cancel and stores it', function () {
        foreach ([null, '', '   '] as $blank) {
            expect(fn () => $this->service->transition($this->order, OrderStatus::Rejected, OrderActor::Partner, $this->staff, $blank))
                ->toThrow(ApiException::class);
        }

        $this->service->transition($this->order, OrderStatus::Rejected, OrderActor::Partner, $this->staff, '  Sem frango hoje  ');

        expect(OrderStatusHistory::query()->latest('id')->first()->reason)->toBe('Sem frango hoje');
    });

    it('checks that the person really is who the actor type says', function () {
        $stranger = User::factory()->create();

        // Um cliente que não é o dono, uma pessoa sem ligação à loja e um cliente a fingir de parceiro.
        expect(fn () => $this->service->transition($this->order, OrderStatus::Cancelled, OrderActor::Customer, $stranger, 'x'))->toThrow(ApiException::class)
            ->and(fn () => $this->service->transition($this->order, OrderStatus::Accepted, OrderActor::Partner, $stranger))->toThrow(ApiException::class)
            ->and(fn () => $this->service->transition($this->order, OrderStatus::Accepted, OrderActor::Partner, $this->customer))->toThrow(ApiException::class)
            ->and(fn () => $this->service->transition($this->order, OrderStatus::Accepted, OrderActor::Operator, $this->staff))->toThrow(ApiException::class)
            ->and(fn () => $this->service->transition($this->order, OrderStatus::Cancelled, OrderActor::System, $this->customer))->toThrow(ApiException::class);

        expect($this->order->fresh()->status)->toBe(OrderStatus::PendingPartner);
    });

    it('does not let a member of another store act on this order', function () {
        $other = User::factory()->create();
        StoreMember::factory()->create(['user_id' => $other->id]);

        expect(fn () => $this->service->transition($this->order, OrderStatus::Accepted, OrderActor::Partner, $other))
            ->toThrow(ApiException::class);
    });

    it('rejects a stale copy: the state is re-read under lock', function () {
        $stale = Order::query()->findOrFail($this->order->id);

        $this->service->transition($this->order, OrderStatus::Accepted, OrderActor::Partner, $this->staff);

        // A cópia antiga ainda diz "pending_partner"; a segunda recusa tem de falhar com 409.
        expect(fn () => $this->service->transition($stale, OrderStatus::Rejected, OrderActor::Partner, $this->staff, 'Tarde demais'))
            ->toThrow(ApiException::class);
        expect($this->order->fresh()->status)->toBe(OrderStatus::Accepted);
    });

    it('system moves a paid order from awaiting payment to the store', function () {
        $awaiting = Order::factory()->withStatus(OrderStatus::AwaitingPayment)->create();

        expect(fn () => $this->service->transition($awaiting, OrderStatus::PendingPartner, OrderActor::Partner, $this->staff))
            ->toThrow(ApiException::class);

        $this->service->transition($awaiting, OrderStatus::PendingPartner, OrderActor::System);

        expect($awaiting->fresh()->status)->toBe(OrderStatus::PendingPartner);
    });
});
