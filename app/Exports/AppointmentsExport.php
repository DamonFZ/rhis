<?php

namespace App\Exports;

use App\Models\Appointment;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class AppointmentsExport implements FromCollection, WithHeadings, WithMapping
{
    protected Collection $appointments;

    public function __construct(Collection $appointments)
    {
        // 预加载客户与康复师关联，避免 N+1
        $this->appointments = $appointments->loadMissing(['patientProfile', 'therapist']);
    }

    public function collection(): Collection
    {
        return $this->appointments;
    }

    public function headings(): array
    {
        return [
            '预约日期',
            '时间段',
            '客户姓名',
            '客户类型',
            '客户编号',
            '联系电话',
            '康复师',
            '预约状态',
            '备注',
        ];
    }

    /**
     * @param  Appointment  $appointment
     */
    public function map($appointment): array
    {
        $start = $appointment->start_time;
        $end = $appointment->end_time;

        $dateStr = $start ? $start->format('Y-m-d') : '';
        $timeRange = ($start && $end)
            ? $start->format('H:i').' - '.$end->format('H:i')
            : '';

        $isGuest = (bool) $appointment->is_guest;
        $patient = $appointment->patientProfile;

        $clientName = $isGuest
            ? ($appointment->guest_name ?? '')
            : (optional($patient)->name ?? '');

        $clientType = $isGuest ? '无档案' : '建档客户';
        $patientId = $isGuest ? '' : (optional($patient)->patient_id ?? '');
        $phone = $isGuest ? '' : (optional($patient)->phone ?? '');
        // 手机号前加制表符，防止 Excel 转为科学计数法
        $phoneCell = $phone !== '' ? "\t".$phone : '';

        $therapistName = optional($appointment->therapist)->name ?? '';
        $statusLabel = Appointment::statusLabel($appointment->status);

        // 清理备注换行符，避免破坏表格行结构
        $remark = preg_replace('/\r\n|\r|\n/u', ' ', (string) $appointment->remark);

        return [
            $dateStr,
            $timeRange,
            $clientName,
            $clientType,
            $patientId,
            $phoneCell,
            $therapistName,
            $statusLabel,
            $remark,
        ];
    }
}
