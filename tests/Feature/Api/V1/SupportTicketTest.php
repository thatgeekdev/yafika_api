<?php

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\SupportTicket;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->order = Order::factory()->create();
    $this->customer = $this->order->customer;
    $this->operator = User::factory()->create()->assignRole(RoleName::Operador->value);
});

function ticketPayload(array $extra = []): array
{
    return array_merge(['category' => 'missing_item', 'description' => 'Faltou a bebida no pedido.'], $extra);
}

describe('customer', function () {
    it('asks for help on his own order', function () {
        Sanctum::actingAs($this->customer);

        $this->postJson("/api/v1/orders/{$this->order->id}/issues", ticketPayload())
            ->assertCreated()->assertJsonPath('data.status', 'open')->assertJsonPath('data.category', 'missing_item');

        $this->getJson("/api/v1/orders/{$this->order->id}/issues")->assertOk()->assertJsonCount(1, 'data');
    });

    it('validates the category and the description', function () {
        Sanctum::actingAs($this->customer);

        $this->postJson("/api/v1/orders/{$this->order->id}/issues", ticketPayload(['category' => 'x']))->assertStatus(422);
        $this->postJson("/api/v1/orders/{$this->order->id}/issues", ticketPayload(['description' => 'ab']))->assertStatus(422);
        $this->postJson("/api/v1/orders/{$this->order->id}/issues", [])->assertStatus(422);
    });

    it('cannot open or read tickets on someone else\'s order', function () {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson("/api/v1/orders/{$this->order->id}/issues", ticketPayload())->assertNotFound();
        $this->getJson("/api/v1/orders/{$this->order->id}/issues")->assertNotFound();
        expect(SupportTicket::query()->count())->toBe(0);
    });

    it('limits the tickets left open on the same order', function () {
        Sanctum::actingAs($this->customer);

        foreach (range(1, 3) as $i) {
            $this->postJson("/api/v1/orders/{$this->order->id}/issues", ticketPayload())->assertCreated();
        }

        $this->postJson("/api/v1/orders/{$this->order->id}/issues", ticketPayload())
            ->assertStatus(429)->assertJsonPath('error.code', 'too_many_open_tickets');
    });

    it('never sees the internal notes, only the resolution', function () {
        Sanctum::actingAs($this->customer);
        $id = $this->postJson("/api/v1/orders/{$this->order->id}/issues", ticketPayload())->json('data.id');

        Sanctum::actingAs($this->operator);
        $this->postJson("/api/v1/admin/tickets/{$id}/notes", ['body' => 'Cliente já pediu duas vezes'])->assertCreated();
        $this->putJson("/api/v1/admin/tickets/{$id}/status", ['status' => 'resolved', 'resolution' => 'Reembolsámos a bebida.'])->assertOk();

        Sanctum::actingAs($this->customer);
        $response = $this->getJson("/api/v1/orders/{$this->order->id}/issues")->assertOk();

        expect($response->json('data.0.resolution'))->toBe('Reembolsámos a bebida.')
            ->and($response->getContent())->not->toContain('duas vezes');
    });
});

describe('team', function () {
    beforeEach(function () {
        Sanctum::actingAs($this->customer);
        $this->ticketId = $this->postJson("/api/v1/orders/{$this->order->id}/issues", ticketPayload())->json('data.id');
        Sanctum::actingAs($this->operator);
    });

    it('lists the open queue oldest first and shows the detail with notes', function () {
        $this->getJson('/api/v1/admin/tickets')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.order_number', $this->order->number);

        $this->postJson("/api/v1/admin/tickets/{$this->ticketId}/notes", ['body' => 'A contactar a loja'])->assertCreated();

        $this->getJson("/api/v1/admin/tickets/{$this->ticketId}")->assertOk()
            ->assertJsonPath('data.customer.id', $this->customer->id)
            ->assertJsonPath('data.notes.0.body', 'A contactar a loja')
            ->assertJsonPath('data.notes.0.author', $this->operator->name);
    });

    it('moves a ticket along and closes it with a resolution, once', function () {
        $this->putJson("/api/v1/admin/tickets/{$this->ticketId}/status", ['status' => 'in_progress'])->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->putJson("/api/v1/admin/tickets/{$this->ticketId}/status", ['status' => 'resolved'])->assertStatus(422);
        $this->putJson("/api/v1/admin/tickets/{$this->ticketId}/status", ['status' => 'open'])->assertStatus(422);
        $this->putJson("/api/v1/admin/tickets/{$this->ticketId}/status", ['status' => 'resolved', 'resolution' => 'Resolvido com a loja.'])
            ->assertOk()->assertJsonPath('data.status', 'resolved');
        $this->putJson("/api/v1/admin/tickets/{$this->ticketId}/status", ['status' => 'closed', 'resolution' => 'Outra vez'])
            ->assertStatus(409)->assertJsonPath('error.code', 'ticket_closed');

        expect(AuditLog::query()->where('action', 'ticket.status_changed')->where('actor_id', $this->operator->id)->count())->toBe(2);
        $this->getJson('/api/v1/admin/tickets')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/admin/tickets?status[]=resolved')->assertJsonCount(1, 'data');
    });

    it('keeps the internal notes append-only in the database', function () {
        $this->postJson("/api/v1/admin/tickets/{$this->ticketId}/notes", ['body' => 'Nota'])->assertCreated();

        expect(fn () => DB::table('support_ticket_notes')->update(['body' => 'x']))->toThrow(QueryException::class);
    });

    it('is only for the team', function () {
        Sanctum::actingAs($this->customer);

        $this->getJson('/api/v1/admin/tickets')->assertForbidden();
        $this->postJson("/api/v1/admin/tickets/{$this->ticketId}/notes", ['body' => 'Nota'])->assertForbidden();
        $this->putJson("/api/v1/admin/tickets/{$this->ticketId}/status", ['status' => 'in_progress'])->assertForbidden();
    });
});
