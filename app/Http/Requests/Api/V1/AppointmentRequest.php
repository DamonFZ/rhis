<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Appointment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('is_guest')) {
            $value = $this->input('is_guest');

            if (is_string($value) && in_array(strtolower($value), ['true', 'false'], true)) {
                $this->merge([
                    'is_guest' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                ]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isUpdate = $this->route('appointment') !== null;
        $required = $isUpdate ? 'sometimes' : 'required';

        return [
            'is_guest' => [$required, 'boolean'],
            'guest_name' => ['nullable', 'string', 'max:255'],
            'patient_profile_id' => ['nullable', 'integer', 'exists:patient_profiles,id'],
            'therapist_id' => ['nullable', 'integer', 'exists:users,id'],
            'start_time' => [$required, 'date'],
            'end_time' => [$required, 'date'],
            'remark' => ['nullable', 'string', 'max:5000'],
            'status' => ['sometimes', 'integer', Rule::in(array_keys(Appointment::STATUS_LABELS))],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $appointment = $this->route('appointment');
            $isGuest = $this->has('is_guest')
                ? $this->boolean('is_guest')
                : (bool) $appointment?->is_guest;
            $guestName = $this->has('guest_name') ? $this->input('guest_name') : $appointment?->guest_name;
            $patientProfileId = $this->has('patient_profile_id')
                ? $this->input('patient_profile_id')
                : $appointment?->patient_profile_id;

            if ($isGuest && blank($guestName)) {
                $validator->errors()->add('guest_name', '无档案预约必须填写散客姓名');
            }

            if (! $isGuest && blank($patientProfileId)) {
                $validator->errors()->add('patient_profile_id', '会员预约必须选择客户档案');
            }

            $appointment = $this->route('appointment');
            $startTime = $this->input('start_time', $appointment?->start_time?->toDateTimeString());
            $endTime = $this->input('end_time', $appointment?->end_time?->toDateTimeString());

            if ($startTime && $endTime && strtotime((string) $endTime) <= strtotime((string) $startTime)) {
                $validator->errors()->add('end_time', '结束时间必须晚于开始时间');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'is_guest.required' => '请选择是否为无档案预约',
            'start_time.required' => '请选择开始时间',
            'end_time.required' => '请选择结束时间',
            'end_time.after' => '结束时间必须晚于开始时间',
            'patient_profile_id.exists' => '所选客户档案不存在',
            'therapist_id.exists' => '所选康复师不存在',
            'status.in' => '预约状态只能为 0、1、2',
        ];
    }
}
