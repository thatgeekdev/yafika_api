<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentPartKind;
use App\Enums\PaymentPartStatus;
use App\Filament\Parceiro\Pages\EditStoreProfile;
use App\Filament\Parceiro\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Receipts\Pages\ListReceipts;
use App\Models\Order;
use App\Models\PaymentPart;
use App\Models\Receipt;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use App\Services\DirectPayments\DirectPaymentService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->store = Store::factory()->create(['mpesa_number' => '+258841234567']);
    $this->member = User::factory()->create();
    StoreMember::factory()->create(['store_id' => $this->store->id, 'user_id' => $this->member->id]);

    $this->order = Order::factory()->create([
        'store_id' => $this->store->id,
        'status' => OrderStatus::PendingPartner->value,
        'payment_method' => PaymentMethod::Direct,
        'items_subtotal_minor' => 100000, 'delivery_fee_minor' => 10000, 'total_minor' => 110000, 'courier_amount_minor' => 8000,
    ]);
    app(DirectPaymentService::class)->createParts($this->order);
});

function openAsPartner(object $test)
{
    Filament::setCurrentPanel('parceiro');
    $test->actingAs($test->member);
    Filament::setTenant($test->store);

    return Livewire::test(ViewOrder::class, ['record' => $test->order->getKey()]);
}

it('só mostra "Recebi o pagamento" depois de o cliente enviar a referência', function () {
    openAsPartner($this)->assertActionHidden('confirmPayment')->assertActionHidden('paymentNotFound');

    PaymentPart::query()->where('kind', PaymentPartKind::Products->value)->update(['status' => PaymentPartStatus::Submitted->value, 'reference' => 'MP123456']);

    openAsPartner($this)->assertActionVisible('confirmPayment')->assertActionVisible('paymentNotFound');
});

it('a loja confirma o pagamento, o comprovativo nasce e só então aceita', function () {
    PaymentPart::query()->where('kind', PaymentPartKind::Products->value)->update(['status' => PaymentPartStatus::Submitted->value, 'reference' => 'MP123456']);

    openAsPartner($this)->callAction('accept', ['minutes' => 15])->assertNotified();
    expect($this->order->fresh()->status)->toBe(OrderStatus::PendingPartner);

    openAsPartner($this)->callAction('confirmPayment')->assertNotified();

    expect(Receipt::query()->where('kind', 'products')->sole()->reference)->toBe('MP123456');

    openAsPartner($this)->callAction('accept', ['minutes' => 15])->assertNotified();
    expect($this->order->fresh()->status)->toBe(OrderStatus::Accepted);
});

it('a loja diz que não recebeu e o cliente pode corrigir', function () {
    PaymentPart::query()->where('kind', PaymentPartKind::Products->value)->update(['status' => PaymentPartStatus::Submitted->value, 'reference' => 'ERRADA11']);

    openAsPartner($this)->callAction('paymentNotFound', ['note' => 'Não vejo esta referência.'])->assertNotified();

    $part = PaymentPart::query()->where('kind', PaymentPartKind::Products->value)->sole();
    expect($part->status)->toBe(PaymentPartStatus::Rejected)->and($part->rejection_note)->toBe('Não vejo esta referência.');
});

it('o parceiro de outra loja não confirma pagamentos que não são seus', function () {
    PaymentPart::query()->where('kind', PaymentPartKind::Products->value)->update(['status' => PaymentPartStatus::Submitted->value, 'reference' => 'MP123456']);
    $stranger = User::factory()->create();

    expect(fn () => app(DirectPaymentService::class)->confirmProducts($stranger, $this->order))
        ->toThrow(Illuminate\Auth\Access\AuthorizationException::class);

    expect(Receipt::query()->count())->toBe(0);
});

it('o parceiro guarda o seu número M-Pesa no perfil da loja', function () {
    Filament::setCurrentPanel('parceiro');
    $this->actingAs($this->member);
    Filament::setTenant($this->store);

    Livewire::test(EditStoreProfile::class)
        ->fillForm(['mpesa_number' => '84 765 4321', 'mpesa_holder' => 'Loja do Povo', 'address_line' => $this->store->address_line])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->store->fresh()->mpesa_number)->toBe('+258847654321')
        ->and($this->store->fresh()->mpesa_holder)->toBe('Loja do Povo');

    Livewire::test(EditStoreProfile::class)
        ->fillForm(['mpesa_number' => '123', 'address_line' => $this->store->address_line])
        ->call('save')
        ->assertHasFormErrors(['mpesa_number']);
});

it('a equipa da Yafika vê e abre os comprovativos emitidos', function () {
    PaymentPart::query()->where('kind', PaymentPartKind::Products->value)->update(['status' => PaymentPartStatus::Submitted->value, 'reference' => 'MP123456']);
    app(DirectPaymentService::class)->confirmProducts($this->member, $this->order);
    $receipt = Receipt::query()->sole();

    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create()->assignRole('admin');

    Livewire::actingAs($admin)->test(ListReceipts::class)
        ->assertCanSeeTableRecords([$receipt])
        ->searchTable($receipt->number)
        ->assertCanSeeTableRecords([$receipt]);

    // Quem não é da equipa não vê a lista.
    expect(Livewire::actingAs(User::factory()->create())->test(ListReceipts::class)->assertForbidden())->not->toBeNull();
});
