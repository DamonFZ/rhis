<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ConsumptionRecordResource\Pages;
use App\Models\ConsumptionRecord;
use Carbon\Carbon;
use Filament\Forms\Components\Select;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ConsumptionRecordResource extends Resource
{
    protected static ?string $model = ConsumptionRecord::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationLabel = '康复记录';

    protected static ?string $navigationGroup = '数据报表';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return false;
    }

    public static function canDelete(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                //
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('treatment_date', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['patient', 'employees']))
            ->columns([
                Tables\Columns\TextColumn::make('treatment_date')
                    ->label('康复日期')
                    ->date('Y-m-d')
                    ->sortable(),

                Tables\Columns\TextColumn::make('patient.name')
                    ->label('客户名称')
                    ->weight('bold')
                    ->formatStateUsing(function ($state, ?ConsumptionRecord $record): string {
                        if ($record && ($record->is_anonymous || $record->patient_profile_id === null)) {
                            return '散客 (无档案)';
                        }

                        return $state ?? '';
                    })
                    ->badge(function (?ConsumptionRecord $record): bool {
                        return $record && ($record->is_anonymous || $record->patient_profile_id === null);
                    })
                    ->color(function (?ConsumptionRecord $record): string {
                        return $record && $record->is_anonymous ? 'gray' : 'primary';
                    })
                    ->searchable(),

                Tables\Columns\TextColumn::make('source_type')
                    ->label('类型')
                    ->badge()
                    ->formatStateUsing(function ($state, ?ConsumptionRecord $record): string {
                        if (! $record) {
                            return '';
                        }

                        return ConsumptionRecord::$sourceTypeLabels[$state] ?? $state;
                    })
                    ->color(function (?ConsumptionRecord $record): string {
                        if (! $record) {
                            return 'gray';
                        }

                        return $record->source_type === ConsumptionRecord::SOURCE_MEMBER ? 'primary' : 'warning';
                    }),

                Tables\Columns\TextColumn::make('package_name')
                    ->label('关联套餐')
                    ->searchable(),

                Tables\Columns\TextColumn::make('amount')
                    ->label('金额')
                    ->money('CNY')
                    ->visible(function (?ConsumptionRecord $record): bool {
                        return $record && $record->is_anonymous;
                    })
                    ->sortable(),

                Tables\Columns\TextColumn::make('employees.name')
                    ->label('康复师')
                    ->badge()
                    ->separator(', ')
                    ->searchable()
                    ->placeholder('-'),

                Tables\Columns\TextColumn::make('deducted_sessions')
                    ->label('消耗次数')
                    ->badge(),

                Tables\Columns\TextColumn::make('customer_signature_path')
                    ->label('客户签名')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => filled($state) ? '已签名' : '-')
                    ->color(fn ($state): string => filled($state) ? 'success' : 'gray')
                    ->url(fn (?ConsumptionRecord $record): ?string => $record?->customer_signature_url)
                    ->openUrlInNewTab()
                    ->placeholder('-'),

                Tables\Columns\TextColumn::make('treatment_content')
                    ->label('康复内容/备注')
                    ->limit(30)
                    ->tooltip(function (Tables\Columns\TextColumn $column): ?string {
                        $state = $column->getState();
                        if (mb_strlen($state ?? '') <= 30) {
                            return null;
                        }

                        return $state;
                    })
                    ->searchable(),
            ])
            ->filters([
                Tables\Filters\Filter::make('treatment_month')
                    ->form([
                        Select::make('month')
                            ->label('康复月份')
                            ->placeholder('全部月份')
                            ->searchable()
                            ->options(function (): array {
                                $currentMonth = now()->format('Y-m');
                                $monthExpression = \Illuminate\Support\Facades\DB::getDriverName() === 'sqlite'
                                    ? "strftime('%Y-%m', treatment_date)"
                                    : "DATE_FORMAT(treatment_date, '%Y-%m')";

                                $months = ConsumptionRecord::query()
                                    ->selectRaw("DISTINCT {$monthExpression} as month")
                                    ->orderByDesc('month')
                                    ->pluck('month')
                                    ->filter()
                                    ->values()
                                    ->all();

                                array_unshift($months, $currentMonth);
                                $months = array_values(array_unique($months));

                                return collect($months)
                                    ->filter(fn (string $month): bool => preg_match('/^\d{4}-\d{2}$/', $month) === 1)
                                    ->mapWithKeys(function (string $month): array {
                                        $date = Carbon::createFromFormat('Y-m', $month);

                                        return [$month => $date->format('Y年m月')];
                                    })->all();
                            }),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $month = $data['month'] ?? null;
                        if (! is_string($month) || preg_match('/^\d{4}-\d{2}$/', $month) !== 1) {
                            return $query;
                        }

                        $start = Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfDay();
                        $end = $start->copy()->endOfMonth()->endOfDay();

                        return $query->whereBetween('treatment_date', [$start, $end]);
                    })
                    ->indicateUsing(function (array $data): ?string {
                        $month = $data['month'] ?? null;
                        if (! is_string($month) || preg_match('/^\d{4}-\d{2}$/', $month) !== 1) {
                            return null;
                        }

                        $date = Carbon::createFromFormat('Y-m-d', $month.'-01');

                        return '康复月份: '.$date->format('Y年m月');
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('view_patient')
                    ->label('查看档案')
                    ->icon('heroicon-m-arrow-top-right-on-square')
                    ->color('primary')
                    ->visible(function (?ConsumptionRecord $record): bool {
                        return $record && ! $record->is_anonymous && $record->patient_profile_id !== null;
                    })
                    ->url(function (?ConsumptionRecord $record): ?string {
                        if (! $record || $record->is_anonymous || $record->patient_profile_id === null) {
                            return null;
                        }

                        return PatientProfileResource::getUrl('edit', ['record' => $record->patient_profile_id]);
                    }),
            ])
            ->bulkActions([
                //
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageConsumptionRecords::route('/'),
        ];
    }
}
