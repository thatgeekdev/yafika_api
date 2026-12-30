<?php

namespace App\Filament\Parceiro\Pages;

use App\Filament\Support\DashboardScope;
use App\Filament\Support\ProvidesDashboardFilters;
use App\Filament\Widgets\MetricChart;
use App\Filament\Widgets\MetricStats;
use App\Filament\Widgets\RankingTable;
use App\Models\Store;
use App\Models\StoreMember;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;

/**
 * Página inicial de cada loja no /parceiro: o que fazer já e como vão as vendas.
 * O dinheiro da Yafika (comissões) só aparece ao dono da loja.
 */
class StoreDashboard extends Dashboard
{
    use ProvidesDashboardFilters;

    protected static ?string $title = 'Início';

    protected static ?string $navigationLabel = 'Início';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    public static function canAccess(): bool
    {
        $store = Filament::getTenant();
        $user = auth()->user();

        return $store instanceof Store && $user !== null
            && StoreMember::query()->where('store_id', $store->id)->where('user_id', $user->id)->exists();
    }

    protected function dashboardScope(): string
    {
        return DashboardScope::STORE;
    }

    public function getWidgets(): array
    {
        $scope = DashboardScope::STORE;

        return [
            MetricStats::make(['scope' => $scope, 'group' => 'queue']),
            MetricStats::make(['scope' => $scope, 'group' => 'kpis']),
            ...(DashboardScope::canSeeMoney($scope) ? [MetricStats::make(['scope' => $scope, 'group' => 'money'])] : []),
            RankingTable::make(['scope' => $scope, 'ranking' => 'indicators']),
            RankingTable::make(['scope' => $scope, 'ranking' => 'money']),
            MetricChart::make(['scope' => $scope, 'metric' => 'orders']),
            MetricChart::make(['scope' => $scope, 'metric' => 'sales']),
            MetricChart::make(['scope' => $scope, 'metric' => 'hours']),
            MetricChart::make(['scope' => $scope, 'metric' => 'status']),
            MetricChart::make(['scope' => $scope, 'metric' => 'payment']),
            MetricChart::make(['scope' => $scope, 'metric' => 'customers']),
            RankingTable::make(['scope' => $scope, 'ranking' => 'products']),
            RankingTable::make(['scope' => $scope, 'ranking' => 'unsold']),
            RankingTable::make(['scope' => $scope, 'ranking' => 'daily']),
        ];
    }
}
