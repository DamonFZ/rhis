<x-filament-panels::page>
    @php
        $report = $this->report;
        $summary = $report['summary'];
        $monthly = $report['monthly'];
    @endphp

    {{-- 筛选栏 --}}
    <form wire:submit.prevent class="mb-4 flex flex-wrap items-end gap-4 rounded-xl bg-white p-4 shadow dark:bg-gray-900">
        {{ $this->filtersForm }}
    </form>

    {{-- 顶部年度汇总卡片 --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
        <div class="rounded-xl bg-white p-4 shadow dark:bg-gray-900">
            <div class="text-sm text-gray-500">年度新增客户</div>
            <div class="mt-1 text-2xl font-bold text-cyan-600">{{ $summary['new_customers'] }}</div>
            <div class="text-xs text-gray-400">人</div>
        </div>
        <div class="rounded-xl bg-white p-4 shadow dark:bg-gray-900">
            <div class="text-sm text-gray-500">已转化客户</div>
            <div class="mt-1 text-2xl font-bold text-emerald-600">{{ $summary['converted_customers'] }}</div>
            <div class="text-xs text-gray-400">未转化 {{ $summary['unconverted_customers'] }} 人</div>
        </div>
        <div class="rounded-xl bg-white p-4 shadow dark:bg-gray-900">
            <div class="text-sm text-gray-500">年度整体转化率</div>
            <div class="mt-1 text-2xl font-bold text-amber-600">{{ $summary['conversion_rate'] }}%</div>
            <div class="text-xs text-gray-400">已转化 / 新增</div>
        </div>
        <div class="rounded-xl bg-white p-4 shadow dark:bg-gray-900">
            <div class="text-sm text-gray-500">平均转化周期</div>
            <div class="mt-1 text-2xl font-bold text-violet-600">{{ $summary['average_cycle_days'] }} 天</div>
            <div class="text-xs text-gray-400">中位数 {{ $summary['median_cycle_days'] }} 天</div>
        </div>
        <div class="rounded-xl bg-white p-4 shadow dark:bg-gray-900">
            <div class="text-sm text-gray-500">当日转化（0天）</div>
            <div class="mt-1 text-2xl font-bold text-rose-600">{{ $summary['same_day_customers'] }} 人</div>
            <div class="text-xs text-gray-400">占已转化 {{ $summary['same_day_share'] }}%</div>
        </div>
    </div>

    {{-- 双图表 --}}
    <div class="mt-6 grid grid-cols-1 gap-4 lg:grid-cols-2">
        <div class="rounded-xl bg-white p-4 shadow dark:bg-gray-900">
            @livewire(\App\Filament\Widgets\CustomerConversionTrendChart::class, ['year' => $this->year, 'excludeSinglePackage' => $this->excludeSinglePackage])
        </div>
        <div class="rounded-xl bg-white p-4 shadow dark:bg-gray-900">
            @livewire(\App\Filament\Widgets\CustomerConversionCycleChart::class, ['year' => $this->year, 'excludeSinglePackage' => $this->excludeSinglePackage])
        </div>
    </div>

    {{-- 12 月同期群明细表 --}}
    <div class="mt-6 overflow-hidden rounded-xl bg-white shadow dark:bg-gray-900">
        <div class="border-b border-gray-100 px-4 py-3 text-sm font-semibold text-gray-700 dark:border-gray-800 dark:text-gray-200">
            {{ $this->year }} 年 月度同期群明细
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[900px] text-sm">
                <thead>
                    <tr class="bg-gray-50 text-left text-gray-500 dark:bg-gray-800 dark:text-gray-300">
                        <th class="px-4 py-2">月份</th>
                        <th class="px-4 py-2">新增建档</th>
                        <th class="px-4 py-2">已转化</th>
                        <th class="px-4 py-2">转化率</th>
                        <th class="px-4 py-2">当日转化(0天)</th>
                        <th class="px-4 py-2">平均周期(天)</th>
                        <th class="px-4 py-2">中位周期(天)</th>
                        <th class="px-4 py-2">1-7天</th>
                        <th class="px-4 py-2">8-30天</th>
                        <th class="px-4 py-2">30天+</th>
                        <th class="px-4 py-2 text-right">操作</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($monthly as $row)
                        <tr class="border-t border-gray-100 dark:border-gray-800">
                            <td class="px-4 py-2 font-medium">{{ $row['month_label'] }}</td>
                            <td class="px-4 py-2">{{ $row['new_customers'] }}</td>
                            <td class="px-4 py-2 text-emerald-600">{{ $row['converted_customers'] }}</td>
                            <td class="px-4 py-2">{{ $row['conversion_rate'] }}%</td>
                            <td class="px-4 py-2">{{ $row['same_day_customers'] }}</td>
                            <td class="px-4 py-2">{{ $row['average_cycle_days'] }}</td>
                            <td class="px-4 py-2">{{ $row['median_cycle_days'] }}</td>
                            <td class="px-4 py-2">{{ $row['bucket_days_1_7'] }}</td>
                            <td class="px-4 py-2">{{ $row['bucket_days_8_30'] }}</td>
                            <td class="px-4 py-2">{{ $row['bucket_days_over_30'] }}</td>
                            <td class="px-4 py-2 text-right">
                                <button
                                    wire:click="openMonthDetails({{ $row['month'] }})"
                                    @disabled($row['new_customers'] === 0)
                                    class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs text-gray-500 hover:bg-gray-100 disabled:cursor-not-allowed disabled:opacity-40 dark:hover:bg-gray-800"
                                >
                                    查看明细
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- 客户下钻弹窗 --}}
    <x-filament::modal id="month-details" width="5xl">
        <x-slot name="heading">
            {{ $this->year }} 年 {{ $detailMonth }} 月 新增客户明细
        </x-slot>

        <div class="mb-3 flex gap-2">
            @foreach (['all' => '全部', 'converted' => '已转化', 'unconverted' => '未转化'] as $key => $label)
                <button
                    wire:click="updateDetailStatus('{{ $key }}')"
                    @class([
                        'rounded-md px-3 py-1 text-xs',
                        $detailStatus === $key
                            ? 'bg-cyan-600 text-white'
                            : 'bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300',
                    ])
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-sm">
                <thead>
                    <tr class="bg-gray-50 text-left text-gray-500 dark:bg-gray-800 dark:text-gray-300">
                        <th class="px-3 py-2">客户编号</th>
                        <th class="px-3 py-2">姓名</th>
                        <th class="px-3 py-2">建档日期</th>
                        <th class="px-3 py-2">首单日期</th>
                        <th class="px-3 py-2">首购套餐</th>
                        <th class="px-3 py-2">转化天数</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->detailCustomers as $customer)
                        <tr class="border-t border-gray-100 dark:border-gray-800">
                            <td class="px-3 py-2 font-mono text-xs">{{ $customer['patient_no'] }}</td>
                            <td class="px-3 py-2">
                                <a
                                    href="{{ $this->patientEditUrl($customer['patient_id']) }}"
                                    target="_blank"
                                    class="text-cyan-600 hover:underline"
                                >
                                    {{ $customer['name'] }}
                                </a>
                            </td>
                            <td class="px-3 py-2">{{ $customer['reg_date'] }}</td>
                            <td class="px-3 py-2">{{ $customer['first_purchase_date'] ?? '—' }}</td>
                            <td class="px-3 py-2">{{ $customer['first_package_name'] ?? '—' }}</td>
                            <td class="px-3 py-2">
                                @if ($customer['converted'])
                                    @if ($customer['cycle_days'] === 0)
                                        <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs text-emerald-700">当日转化</span>
                                    @else
                                        <span class="text-gray-700">{{ $customer['cycle_days'] }} 天</span>
                                    @endif
                                @else
                                    <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-500">未转化</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-3 py-6 text-center text-gray-400">该筛选条件下暂无客户</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::modal>
</x-filament-panels::page>
