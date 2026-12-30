<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentPartKind;
use App\Enums\PaymentPartStatus;
use App\Enums\RoleName;
use App\Enums\StoreMemberRole;
use App\Filament\Parceiro\Resources\StoreHours\Pages\ManageStoreHours;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Resources\Payments\Pages\ViewPayment;
use App\Filament\Resources\Receipts\Pages\ListReceipts;
use App\Filament\Resources\SettlementBatches\Pages\ListSettlementBatches;
use App\Filament\Resources\SettlementBatches\Pages\ViewSettlementBatch;
use App\Filament\Resources\SupportTickets\Pages\ListSupportTickets;
use App\Filament\Resources\SupportTickets\Pages\ViewSupportTicket;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentPart;
use App\Models\SettlementBatch;
use App\Models\SettlementLine;
use App\Models\Store;
use App\Models\StoreHour;
use App\Models\StoreMember;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\DirectPayments\DirectPaymentService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->store = Store::factory()->create(['name' => 'Maputo Food', 'mpesa_number' => '+258841234567']);
    $this->owner = User::factory()->create();
    StoreMember::query()->create(['store_id' => $this->store->id, 'user_id' => $this->owner->id, 'role' => StoreMemberRole::Owner->value]);

    $this->order = Order::factory()->create([
        'store_id' => $this->store->id,
        'status' => OrderStatus::Completed->value,
        'payment_method' => PaymentMethod::Direct->value,
        'items_subtotal_minor' => 70000, 'delivery_fee_minor' => 15782, 'total_minor' => 85782, 'courier_amount_minor' => 12626,
        'commission_bps' => 1000, 'commission_minor' => 7000, 'store_amount_minor' => 63000,
    ]);
    app(DirectPaymentService::class)->createParts($this->order);

    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create()->assignRole(RoleName::Admin->value));
});

it('a lista e a vista de pagamentos mostram o valor e a forma de pagamento em português', function () {
    $payment = Payment::factory()->paid()->create(['order_id' => $this->order->id, 'amount_minor' => 85782, 'method' => PaymentMethod::Mpesa]);

    Livewire::test(ListPayments::class)->assertCanSeeTableRecords([$payment])->assertSee('857,82 MT')->assertSee('M-Pesa');
    Livewire::test(ViewPayment::class, ['record' => $payment->getKey()])->assertSee('857,82 MT')->assertSee('M-Pesa');
});

it('os comprovativos mostram as duas partes e os valores de cada uma', function () {
    $this->order->forceFill(['status' => OrderStatus::PendingPartner->value])->save();
    PaymentPart::query()->where('kind', PaymentPartKind::Products->value)->update(['status' => PaymentPartStatus::Submitted->value, 'reference' => 'MP123456']);
    app(DirectPaymentService::class)->confirmProducts($this->owner, $this->order->fresh());

    Livewire::test(ListReceipts::class)
        ->assertSee('Produtos (loja)')
        ->assertSee('700,00 MT')
        ->assertSee('MP123456');
});

it('a liquidação mostra, por conta, vendas, comissão e o que falta pagar', function () {
    $batch = SettlementBatch::query()->create([
        'kind' => 'store', 'period_start' => now()->subDays(14)->toDateString(), 'period_end' => now()->subDays(8)->toDateString(),
        'status' => 'generated', 'currency' => 'MZN', 'generated_by' => auth()->id(), 'generated_at' => now(),
    ]);
    SettlementLine::query()->create([
        'batch_id' => $batch->id, 'account_type' => 'store', 'account_id' => $this->store->id,
        'orders_count' => 3, 'sales_minor' => 210000, 'commission_minor' => 21000, 'gross_minor' => 189000, 'cash_deducted_minor' => 0, 'net_minor' => 189000,
    ]);

    Livewire::test(ListSettlementBatches::class)
        ->assertSee('Lojas')
        ->assertSee('Por pagar')
        ->assertSee('1 890,00 MT');

    Livewire::test(ViewSettlementBatch::class, ['record' => $batch->getKey()])
        ->assertSee('Maputo Food')
        ->assertSee('2 100,00 MT')
        ->assertSee('210,00 MT')
        ->assertSee('1 890,00 MT');
});

it('as reclamações mostram o assunto em português', function () {
    $ticket = SupportTicket::query()->create([
        'user_id' => $this->order->user_id, 'order_id' => $this->order->id, 'category' => 'missing_item', 'description' => 'Faltou um item.', 'status' => 'open',
    ]);

    Livewire::test(ListSupportTickets::class)->assertCanSeeTableRecords([$ticket])->assertSee('Item em falta')->assertDontSee('missing_item');
    Livewire::test(ViewSupportTicket::class, ['record' => $ticket->getKey()])->assertSee('Item em falta')->assertSee('Faltou um item.');
});

it('os horários da loja mostram a hora de abertura e de fecho', function () {
    $hour = StoreHour::factory()->create(['store_id' => $this->store->id, 'day_of_week' => 1, 'opens_at' => '08:30:00', 'closes_at' => '21:45:00']);

    Filament::setCurrentPanel('parceiro');
    $this->actingAs($this->owner);
    Filament::setTenant($this->store);

    Livewire::test(ManageStoreHours::class)->assertCanSeeTableRecords([$hour])->assertSee('08:30')->assertSee('21:45');
});

it('nenhuma coluna ou campo dos painéis usa um parâmetro que o Filament não injecta', function () {
    // O Filament só injecta $state, $record, $get, $set, etc. por NOME. Um "fn ($s)" recebe null,
    // e foi isso que fez os totais aparecerem como "0,00 MT". Este teste impede que volte.
    $allowed = ['state', 'record', 'get', 'set', 'livewire', 'component', 'column', 'entry', 'table', 'schema', 'query', 'data', 'action', 'arguments', 'rowLoop', 'old', 'operation', 'model', 'search', 'value', 'user', 'tenant', 'panel'];
    $closure = '/(?:formatStateUsing|color|icon|state|tooltip|description|url|badge|visible|hidden|disabled|extraAttributes|getStateUsing|default)\s*\(\s*(?:static\s+)?fn\s*\(\s*(?:[\\\\\w|?]+\s+)?\$(\w+)/';

    $bad = [];

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path('Filament')));

    foreach ($files as $file) {
        if (! str_ends_with((string) $file, '.php')) {
            continue;
        }

        if (preg_match_all($closure, (string) file_get_contents((string) $file), $m)) {
            foreach ($m[1] as $name) {
                if (! in_array($name, $allowed, true)) {
                    $bad[] = str_replace(app_path().'/', '', (string) $file).' → $'.$name;
                }
            }
        }
    }

    expect($bad)->toBe([]);
});

it('as páginas dos dois painéis carregam os estilos próprios', function () {
    auth()->guard('web')->logout();
    $this->get('/admin/login')->assertOk()->assertSee('--yf-border', false)->assertSee('.yf-table', false);
    $this->get('/parceiro/login')->assertOk()->assertSee('.yf-table', false);
});
