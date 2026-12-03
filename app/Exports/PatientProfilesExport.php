<?php

namespace App\Exports;

use App\Models\PatientProfile;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class PatientProfilesExport implements FromCollection, WithHeadings, WithMapping
{
    protected Collection $patients;

    public function __construct(Collection $patients)
    {
        // 确保关联数据已预加载，避免 N+1
        $this->patients = $patients->loadMissing(['activePackages', 'latestConsumptionRecord']);
    }

    public function collection(): Collection
    {
        return $this->patients;
    }

    public function headings(): array
    {
        return [
            '客户编号',
            '姓名',
            '联系电话',
            '当前有效套餐',
            '可用总次数',
            '最近康复日期',
            '建档日期',
            '初始症状',
        ];
    }

    /**
     * @param  PatientProfile  $patient
     */
    public function map($patient): array
    {
        $activePackages = $patient->activePackages;

        $packageNames = $activePackages->isNotEmpty()
            ? $activePackages->pluck('package_name')->implode(' / ')
            : '无';

        $totalRemaining = (int) $activePackages->sum('remaining_sessions');

        $latestDate = $patient->latestConsumptionRecord?->treatment_date;
        $latestDateStr = $latestDate ? $latestDate->format('Y-m-d') : '';

        $joinDate = $patient->join_date ? $patient->join_date->format('Y-m-d') : '';

        // 清理初始症状中的换行符，避免破坏表格行结构
        $symptoms = preg_replace('/\r\n|\r|\n/u', ' ', (string) $patient->initial_symptoms);

        return [
            $patient->patient_id,
            $patient->name,
            // 前加制表符，防止 Excel 将长手机号转为科学计数法
            "\t".$patient->phone,
            $packageNames,
            $totalRemaining,
            $latestDateStr,
            $joinDate,
            $symptoms,
        ];
    }
}
