<?php

namespace App\Filament\Pages;

use App\Enums\PermissionName;
use App\Filament\Support\DashboardScope;
use App\Filament\Support\ProvidesDashboardFilters;
use App\Filament\Widgets\MetricChart;
use App\Filament\Widgets\MetricStats;
use App\Filament\Widgets\RankingTable;
use BackedEnum;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;

/**
 * Página inicial do /admin: o que está a acontecer agora e como vai o negócio no período.
 */
class AdminDashboard extends Dashboard
{
    use ProvidesDashboardFilters;

    protected static ?string $title = 'Painel';

    protected static ?string $navigationLabel = 'Painel';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    public static function canAccess(): bool
    {
        return auth()->user()?->can(PermissionName::OrdersMonitor->value) === true;
    }

    protected function dashboardScope(): string
    {
        return DashboardScope::ADMIN;
    }

    public function getWidgets(): array
    {
        $scope = DashboardScope::ADMIN;
        $money = DashboardScope::canSeeMoney($scope);

        return [
            MetricStats::make(['scope' => $scope, 'group' => 'now']),
            MetricStats::make(['scope' => $scope, 'group' => 'kpis']),
            ...($money ? [MetricStats::make(['scope' => $scope, 'group' => 'money'])] : []),
            RankingTable::make(['scope' => $scope, 'ranking' => 'indicators']),
            RankingTable::make(['scope' => $scope, 'ranking' => 'money']),
            MetricChart::make(['scope' => $scope, 'metric' => 'orders']),
            MetricChart::make(['scope' => $scope, 'metric' => 'sales']),
            MetricChart::make(['scope' => $scope, 'metric' => 'hours']),
            MetricChart::make(['scope' => $scope, 'metric' => 'status']),
            MetricChart::make(['scope' => $scope, 'metric' => 'payment']),
            MetricChart::make(['scope' => $scope, 'metric' => 'customers']),
            MetricChart::make(['scope' => $scope, 'metric' => 'stores']),
            MetricChart::make(['scope' => $scope, 'metric' => 'neighborhoods']),
            MetricChart::make(['scope' => $scope, 'metric' => 'tickets']),
            RankingTable::make(['scope' => $scope, 'ranking' => 'stores']),
            RankingTable::make(['scope' => $scope, 'ranking' => 'couriers']),
            RankingTable::make(['scope' => $scope, 'ranking' => 'daily']),
        ];
    }
}
