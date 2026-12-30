<?php

namespace App\Filament\Parceiro\Pages;

use App\Filament\Support\DashboardScope;
use App\Filament\Support\ProvidesDashboardFilters;
use App\Filament\Widgets\MetricChart;
use App\Filament\Widgets\MetricStats;
use App\Filament\Widgets\RankingTable;
use BackedEnum;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;

/**
 * Visão geral do parceiro: todas as lojas de que é dono, juntas ou uma a uma.
 * Só para donos de loja (o funcionário não vê dinheiro nem lojas dos outros).
 */
class PartnerOverview extends Dashboard
{
    use ProvidesDashboardFilters;

    protected static string $routePath = 'visao-geral';

    protected static ?string $title = 'Visão geral do parceiro';

    protected static ?string $navigationLabel = 'Visão geral';

    protected static ?int $navigationSort = -1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    public static function canAccess(): bool
    {
        return DashboardScope::ownedStoreIds(auth()->user()) !== [];
    }

    protected function dashboardScope(): string
    {
        return DashboardScope::PARTNER;
    }

    public function getWidgets(): array
    {
        $scope = DashboardScope::PARTNER;

        return [
            MetricStats::make(['scope' => $scope, 'group' => 'kpis']),
            MetricStats::make(['scope' => $scope, 'group' => 'money']),
            RankingTable::make(['scope' => $scope, 'ranking' => 'indicators']),
            RankingTable::make(['scope' => $scope, 'ranking' => 'money']),
            MetricChart::make(['scope' => $scope, 'metric' => 'orders']),
            MetricChart::make(['scope' => $scope, 'metric' => 'sales']),
            MetricChart::make(['scope' => $scope, 'metric' => 'stores']),
            MetricChart::make(['scope' => $scope, 'metric' => 'hours']),
            RankingTable::make(['scope' => $scope, 'ranking' => 'comparison']),
            RankingTable::make(['scope' => $scope, 'ranking' => 'products']),
            RankingTable::make(['scope' => $scope, 'ranking' => 'daily']),
        ];
    }
}
