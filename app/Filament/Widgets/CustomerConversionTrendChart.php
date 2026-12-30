<?php

namespace App\Filament\Widgets;

use App\Services\CustomerConversionService;
use Filament\Widgets\ChartWidget;

/**
 * 月度新增与转化趋势：新增客户（柱）、已转化人数（柱）、转化率%（折线，右轴）。
 */
class CustomerConversionTrendChart extends ChartWidget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $maxHeight = '320px';

    /**
     * 由报表页面通过 @livewire 传参注入。
     */
    public int $year = 0;

    public bool $excludeSinglePackage = false;

    public function mount(array $params = []): void
    {
        $this->year = (int) ($params['year'] ?? now()->year);
        $this->excludeSinglePackage = (bool) ($params['excludeSinglePackage'] ?? false);
    }

    public function getHeading(): string
    {
        return $this->year.' 年月度新增与转化趋势';
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $report = app(CustomerConversionService::class)->getAnnualReport($this->year, $this->excludeSinglePackage);
        $monthly = $report['monthly'];

        return [
            'datasets' => [
                [
                    'type' => 'bar',
                    'label' => '新增客户数',
                    'data' => array_map(fn (array $m): int => $m['new_customers'], $monthly),
                    'backgroundColor' => 'rgba(6, 182, 212, 0.75)',
                    'order' => 2,
                ],
                [
                    'type' => 'bar',
                    'label' => '已转化人数',
                    'data' => array_map(fn (array $m): int => $m['converted_customers'], $monthly),
                    'backgroundColor' => 'rgba(16, 185, 129, 0.75)',
                    'order' => 3,
                ],
                [
                    'type' => 'line',
                    'label' => '转化率 %',
                    'data' => array_map(fn (array $m): float => $m['conversion_rate'], $monthly),
                    'borderColor' => '#f59e0b',
                    'backgroundColor' => 'rgba(245, 158, 11, 0.15)',
                    'yAxisID' => 'y1',
                    'tension' => 0.3,
                    'fill' => false,
                    'order' => 1,
                ],
            ],
            'labels' => array_map(fn (array $m): string => $m['month_label'], $monthly),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => [
                'legend' => ['display' => true],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'position' => 'left',
                    'ticks' => ['precision' => 0],
                    'title' => ['display' => true, 'text' => '人数'],
                ],
                'y1' => [
                    'beginAtZero' => true,
                    'max' => 100,
                    'position' => 'right',
                    'grid' => ['drawOnChartArea' => false],
                    'ticks' => ['callback' => '(value) => value + "%"', 'precision' => 0],
                    'title' => ['display' => true, 'text' => '转化率'],
                ],
            ],
        ];
    }
}
