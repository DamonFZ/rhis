<?php

namespace App\Filament\Resources\PatientProfileResource\Pages;

use App\Exports\PatientProfilesExport;
use App\Filament\Resources\PatientProfileResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListPatientProfiles extends ListRecords
{
    protected static string $resource = PatientProfileResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('export')
                ->label('导出客户')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->action(function () {
                    // 取当前列表（含搜索/筛选条件）的查询构造器
                    $patients = $this->getFilteredTableQuery()
                        ->with(['activePackages', 'latestConsumptionRecord'])
                        ->get();

                    $fileName = '客户档案_'.now()->format('Ymd_His').'.xlsx';

                    return \Maatwebsite\Excel\Facades\Excel::download(
                        new PatientProfilesExport($patients),
                        $fileName
                    );
                }),
            Actions\CreateAction::make(),
        ];
    }
}
