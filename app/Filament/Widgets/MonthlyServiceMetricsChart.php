<?php

namespace App\Filament\Widgets;

use App\Models\ConsumptionRecord;
use Filament\Widgets\ChartWidget;

class MonthlyServiceMetricsChart extends ChartWidget
{
    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $maxHeight = '300px';

    public function getHeading(): string
    {
        return now()->year.'年 月度服务人次与服务次数趋势';
    }

    protected function getType(): string
    {
        return 'line';
    }

    /**
     * 今年 1–12 月服务人次与服务次数，缺失月份补 0。
     * 统计口径统一复用 ConsumptionRecord::monthlyServiceMetrics()。
     */
    protected function getData(): array
    {
        $metrics = ConsumptionRecord::monthlyServiceMetrics(now()->year);
        $labels = collect(range(1, 12))->map(fn (int $month) => $month.'月')->all();

        $clientData = [];
        $sessionData = [];

        foreach ($metrics as $metric) {
            $clientData[] = $metric['clients'];
            $sessionData[] = $metric['sessions'];
        }

        return [
            'datasets' => [
                [
                    'label' => '服务人次（去重客户）',
                    'data' => $clientData,
                    'borderColor' => '#06b6d4',
                    'backgroundColor' => 'rgba(6, 182, 212, 0.1)',
                    'tension' => 0.3,
                    'fill' => false,
                ],
                [
                    'label' => '服务次数（划扣次数）',
                    'data' => $sessionData,
                    'borderColor' => '#8b5cf6',
                    'backgroundColor' => 'rgba(139, 92, 246, 0.1)',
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
                    'ticks' => [
                        'precision' => 0,
                    ],
                ],
            ],
        ];
    }
}
