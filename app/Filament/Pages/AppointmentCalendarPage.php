<?php

namespace App\Filament\Pages;

use App\Exports\AppointmentsExport;
use App\Filament\Widgets\AppointmentCalendarWidget;
use App\Models\Appointment;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Pages\Page;
use Filament\Support\Enums\MaxWidth;
use Illuminate\Support\Carbon;

class AppointmentCalendarPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationLabel = '预约看板';

    protected static ?string $title = '预约看板';

    protected static string $view = 'filament.pages.appointment-calendar-page';

    protected static ?int $navigationSort = 10;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_appointments')
                ->label('导出预约')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->modalHeading('导出预约')
                ->modalWidth('lg')
                ->form([
                    Forms\Components\DatePicker::make('start_date')
                        ->label('开始日期')
                        ->default(Carbon::now()->startOfWeek())
                        ->nullable(),
                    Forms\Components\DatePicker::make('end_date')
                        ->label('结束日期')
                        ->default(Carbon::now()->endOfWeek())
                        ->nullable(),
                    Forms\Components\Select::make('therapist_ids')
                        ->label('康复师')
                        ->multiple()
                        ->options(User::pluck('name', 'id'))
                        ->searchable()
                        ->preload()
                        ->placeholder('留空则导出全部康复师'),
                    Forms\Components\Select::make('statuses')
                        ->label('预约状态')
                        ->multiple()
                        ->options(Appointment::STATUS_LABELS)
                        ->placeholder('留空则导出全部状态'),
                ])
                ->action(function (array $data) {
                    $query = Appointment::query()->with(['patientProfile', 'therapist']);

                    if (! empty($data['start_date'])) {
                        $query->where('start_time', '>=', Carbon::parse($data['start_date'])->startOfDay());
                    }

                    if (! empty($data['end_date'])) {
                        $query->where('start_time', '<=', Carbon::parse($data['end_date'])->endOfDay());
                    }

                    if (! empty($data['therapist_ids'])) {
                        $query->whereIn('therapist_id', $data['therapist_ids']);
                    }

                    if (! empty($data['statuses'])) {
                        $query->whereIn('status', $data['statuses']);
                    }

                    $appointments = $query->orderBy('start_time', 'asc')->get();

                    $hasDate = ! empty($data['start_date']) || ! empty($data['end_date']);
                    if ($hasDate) {
                        $start = ! empty($data['start_date']) ? Carbon::parse($data['start_date'])->format('Ymd') : '不限';
                        $end = ! empty($data['end_date']) ? Carbon::parse($data['end_date'])->format('Ymd') : '不限';
                        $fileName = "预约记录_{$start}_{$end}.xlsx";
                    } else {
                        $fileName = '预约记录_'.now()->format('Ymd_His').'.xlsx';
                    }

                    return \Maatwebsite\Excel\Facades\Excel::download(
                        new AppointmentsExport($appointments),
                        $fileName
                    );
                }),
            Action::make('toggle_fullscreen')
                ->label('大屏模式')
                ->icon('heroicon-o-arrows-pointing-out')
                ->color('gray')
                ->extraAttributes([
                    'x-on:click' => 'document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen()',
                ]),
        ];
    }

    public function getMaxContentWidth(): MaxWidth|string|null
    {
        return 'full';
    }

    public function getHeaderWidgets(): array
    {
        return [
            AppointmentCalendarWidget::class,
        ];
    }
}
