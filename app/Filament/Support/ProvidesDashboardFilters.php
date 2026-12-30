<?php

namespace App\Filament\Support;

use App\Services\Reports\DashboardExport;
use App\Services\Reports\Period;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * O que os três dashboards têm em comum: o filtro de período (e de loja, no parceiro)
 * e o botão de exportar para CSV.
 */
trait ProvidesDashboardFilters
{
    use HasFiltersForm;

    /** Um de DashboardScope::ADMIN, STORE ou PARTNER. */
    abstract protected function dashboardScope(): string;

    public function filtersForm(Schema $schema): Schema
    {
        $fields = [
            Select::make('preset')->label('Período')->options(Period::PRESETS)->default('7d')->selectablePlaceholder(false)->live(),
            DatePicker::make('from')->label('De')->native(false)->displayFormat('d/m/Y')->maxDate(now())
                ->visible(fn (Get $get): bool => $get('preset') === 'custom')->live(),
            DatePicker::make('until')->label('Até')->native(false)->displayFormat('d/m/Y')->maxDate(now())
                ->visible(fn (Get $get): bool => $get('preset') === 'custom')->live(),
        ];

        if ($this->dashboardScope() === DashboardScope::PARTNER) {
            array_unshift($fields, Select::make('store')->label('Loja')
                ->options(['all' => 'Todas as minhas lojas'] + DashboardScope::ownedStoreOptions(auth()->user()))
                ->default('all')->selectablePlaceholder(false)->live());
        }

        return $schema->components([
            Section::make()->schema($fields)->columns(['default' => 1, 'md' => 4]),
        ]);
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'lg' => 2];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Exportar (CSV)')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(fn (): StreamedResponse => $this->exportCsv()),
        ];
    }

    protected function exportCsv(): StreamedResponse
    {
        $scope = $this->dashboardScope();
        $period = Period::fromFilters($this->filters);
        $csv = app(DashboardExport::class)->csv(
            $period,
            DashboardScope::storeIds($scope, $this->filters),
            DashboardScope::canSeeMoney($scope),
            $this->getTitle(),
        );

        return response()->streamDownload(function () use ($csv): void {
            echo $csv;
        }, 'painel-'.$scope.'-'.$period->from->format('Ymd').'-'.$period->to->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
