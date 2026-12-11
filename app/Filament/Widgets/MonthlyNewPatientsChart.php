<?php

namespace App\Filament\Widgets;

use App\Models\PatientProfile;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;

class MonthlyNewPatientsChart extends ChartWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 1;

    protected static ?string $maxHeight = '300px';

    public function getHeading(): string
    {
        return now()->year.'年 月度新增客户人数';
    }

    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * 今年 1–12 月新增建档人数，日期取 COALESCE(join_date, DATE(created_at))，缺失月份补 0。
     */
    protected function getData(): array
    {
        $year = now()->year;
        $labels = collect(range(1, 12))->map(fn (int $month) => $month.'月')->all();

        $counts = PatientProfile::query()
            ->whereRaw('YEAR(COALESCE(join_date, DATE(created_at))) = ?', [$year])
            ->select(
                DB::raw('MONTH(COALESCE(join_date, DATE(created_at))) as month'),
                DB::raw('COUNT(*) as total')
            )
            ->groupBy('month')
            ->pluck('total', 'month');

        $data = [];

        for ($month = 1; $month <= 12; $month++) {
            $data[] = (int) $counts->get($month, 0);
        }

        return [
            'datasets' => [
                [
                    'label' => '新增客户人数',
                    'data' => $data,
                    'borderColor' => '#10b981',
                    'backgroundColor' => 'rgba(16, 185, 129, 0.5)',
                    'borderRadius' => 4,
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
                    'display' => false,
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
