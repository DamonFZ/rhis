<?php

namespace App\Filament\Widgets;

use App\Models\ConsumptionRecord;
use App\Models\PatientPackage;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;

class MonthlyRevenueAndOutputChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 1;

    protected static ?string $maxHeight = '300px';

    public function getHeading(): string
    {
        return now()->year.'年 月度销售额与服务产值趋势';
    }

    protected function getType(): string
    {
        return 'line';
    }

    /**
     * 今年 1–12 月销售额与服务产值，缺失月份补 0。
     * 口径严格对齐 DashboardStatsOverview：销售额按 patient_packages.purchase_date 汇总 SUM(price)，
     * 服务产值按 consumption_records.treatment_date 关联套餐后汇总 SUM(average_price * deducted_sessions)。
     */
    protected function getData(): array
    {
        $year = now()->year;
        $labels = collect(range(1, 12))->map(fn (int $month) => $month.'月')->all();

        $revenue = PatientPackage::query()
            ->whereYear('purchase_date', $year)
            ->select(
                DB::raw('MONTH(purchase_date) as month'),
                DB::raw('COALESCE(SUM(price), 0) as total')
            )
            ->groupBy('month')
            ->pluck('total', 'month');

        $serviceOutput = ConsumptionRecord::query()
            ->join('patient_packages', 'consumption_records.patient_package_id', '=', 'patient_packages.id')
            ->whereYear('consumption_records.treatment_date', $year)
            ->select(
                DB::raw('MONTH(consumption_records.treatment_date) as month'),
                DB::raw('COALESCE(SUM(patient_packages.average_price * consumption_records.deducted_sessions), 0) as total')
            )
            ->groupBy('month')
            ->pluck('total', 'month');

        $revenueData = [];
        $outputData = [];

        for ($month = 1; $month <= 12; $month++) {
            $revenueData[] = round((float) $revenue->get($month, 0), 2);
            $outputData[] = round((float) $serviceOutput->get($month, 0), 2);
        }

        return [
            'datasets' => [
                [
                    'label' => '销售额',
                    'data' => $revenueData,
                    'borderColor' => '#f59e0b',
                    'backgroundColor' => 'rgba(245, 158, 11, 0.1)',
                    'tension' => 0.3,
                    'fill' => false,
                ],
                [
                    'label' => '服务产值',
                    'data' => $outputData,
                    'borderColor' => '#3b82f6',
                    'backgroundColor' => 'rgba(59, 130, 246, 0.1)',
                    'tension' => 0.3,
                    'fill' => false,
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => [
                'legend' => [
                    'display' => true,
                ],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                ],
            ],
        ];
    }
}
