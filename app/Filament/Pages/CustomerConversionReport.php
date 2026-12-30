<?php

namespace App\Filament\Pages;

use App\Services\CustomerConversionService;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Pages\Actions\Action;
use Filament\Pages\Page;
use Livewire\Attributes\Url;

class CustomerConversionReport extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-trending-up';

    protected static string $view = 'filament.pages.customer-conversion-report';

    protected static ?string $navigationLabel = '客户转化分析';

    protected static ?string $title = '客户转化分析';

    protected static ?string $navigationGroup = '数据报表';

    protected static ?int $navigationSort = 30;

    #[Url(as: 'year')]
    public ?int $year = null;

    #[Url(as: 'exclude')]
    public bool $excludeSinglePackage = false;

    /**
     * 当前弹窗下钻的月份与状态筛选。
     */
    public ?int $detailMonth = null;

    public string $detailStatus = 'all';

    public function mount(): void
    {
        $this->year = $this->year ?: (int) now()->year;
    }

    protected function getForms(): array
    {
        return [
            'filtersForm' => $this->makeForm()
                ->schema([
                    Select::make('year')
                        ->label('年份')
                        ->options(fn (): array => collect($this->service()->getAvailableYears())
                            ->mapWithKeys(fn (int $y): array => [$y => $y.' 年'])
                            ->all())
                        ->default(fn (): int => (int) now()->year)
                        ->reactive()
                        ->afterStateUpdated(fn ($state) => $this->year = (int) $state)
                        ->required(),
                    Toggle::make('excludeSinglePackage')
                        ->label('排除“单次”套餐')
                        ->helperText('开启后，仅购买疗程卡/次卡/月季卡等非单次套餐才计为转化；关闭时任意套餐均计为转化。')
                        ->reactive()
                        ->afterStateUpdated(fn ($state) => $this->excludeSinglePackage = (bool) $state),
                ])
                ->statePath('filters'),
        ];
    }

    public function filtersFormState(): array
    {
        return [
            'year' => $this->year,
            'excludeSinglePackage' => $this->excludeSinglePackage,
        ];
    }

    public function getReportProperty(): array
    {
        return $this->service()->getAnnualReport($this->year, $this->excludeSinglePackage);
    }

    public function getDetailCustomersProperty(): \Illuminate\Support\Collection
    {
        if ($this->detailMonth === null) {
            return collect();
        }

        $status = $this->detailStatus === 'all' ? null : $this->detailStatus;

        return $this->service()->getMonthCustomerDetails($this->year, $this->detailMonth, $this->excludeSinglePackage, $status);
    }

    public function openMonthDetails(int $month, string $status = 'all'): void
    {
        $this->detailMonth = $month;
        $this->detailStatus = $status;
        $this->dispatch('open-modal', id: 'month-details');
    }

    public function updateDetailStatus(string $status): void
    {
        $this->detailStatus = $status;
    }

    public function getMonthAction(int $month, int $newCount): Action
    {
        return Action::make('view_'.$month)
            ->label('查看明细')
            ->icon('heroicon-o-eye')
            ->color('gray')
            ->disabled($newCount === 0)
            ->action(fn () => $this->openMonthDetails($month));
    }

    public function patientEditUrl(int $patientId): string
    {
        return route('filament.admin.resources.patient-profiles.edit', ['record' => $patientId]);
    }

    private function service(): CustomerConversionService
    {
        return app(CustomerConversionService::class);
    }
}
