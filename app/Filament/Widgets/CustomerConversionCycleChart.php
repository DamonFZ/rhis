<?php

namespace App\Filament\Widgets;

use App\Services\CustomerConversionService;
use Filament\Widgets\ChartWidget;

/**
 * 转化周期分布：当日(0天)、1-7天、8-30天、30天以上 四档人数。
 */
class CustomerConversionCycleChart extends ChartWidget
{
    protected static ?int $sort = 2;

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
        return $this->year.' 年转化周期分布（已转化客户）';
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $summary = app(CustomerConversionService::class)
            ->getAnnualReport($this->year, $this->excludeSinglePackage)['summary'];

        $distribution = $summary['cycle_distribution'];

        return [
            'datasets' => [
                [
                    'label' => '人数',
                    'data' => [
                        $distribution['same_day']['count'],
                        $distribution['days_1_7']['count'],
                        $distribution['days_8_30']['count'],
                        $distribution['days_over_30']['count'],
                    ],
                    'backgroundColor' => [
                        'rgba(16, 185, 129, 0.8)',
                        'rgba(6, 182, 212, 0.8)',
                        'rgba(245, 158, 11, 0.8)',
                        'rgba(239, 68, 68, 0.8)',
                    ],
                ],
            ],
            'labels' => ['当日(0天)', '1-7天', '8-30天', '30天以上'],
        ];
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => [
                'legend' => ['display' => false],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'ticks' => ['precision' => 0],
                    'title' => ['display' => true, 'text' => '人数'],
                ],
            ],
        ];
    }
}
