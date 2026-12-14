<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\DashboardStatsOverview;
use App\Filament\Widgets\MonthlyNewPatientsChart;
use App\Filament\Widgets\MonthlyRevenueAndOutputChart;
use App\Filament\Widgets\MonthlyServiceMetricsChart;
use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    public function getColumns(): int|string|array
    {
        return ['md' => 2, 'xl' => 2];
    }

    public function getWidgets(): array
    {
        return [
            DashboardStatsOverview::class,
            MonthlyRevenueAndOutputChart::class,
            MonthlyNewPatientsChart::class,
            MonthlyServiceMetricsChart::class,
        ];
    }
}
