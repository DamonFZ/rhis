<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class DeductConsumptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'patient_profile_id' => ['required', 'integer', 'exists:patient_profiles,id'],
            'patient_package_id' => ['required', 'integer', 'exists:patient_packages,id'],
            'deducted_sessions' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'therapist_ids' => ['required', 'array', 'min:1'],
            'therapist_ids.*' => ['integer', 'distinct', 'exists:users,id'],
            'treatment_date' => ['nullable', 'date_format:Y-m-d'],
            'treatment_content' => ['nullable', 'string', 'max:10000'],
            'signature' => ['nullable'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'patient_profile_id.required' => '请选择客户档案',
            'patient_package_id.required' => '请选择要扣次的套餐',
            'patient_package_id.exists' => '所选套餐不存在',
            'deducted_sessions.min' => '扣减次数至少为 1',
            'therapist_ids.required' => '请选择服务康复师',
            'therapist_ids.min' => '至少选择一名服务康复师',
            'therapist_ids.*.exists' => '所选康复师不存在',
            'treatment_date.date_format' => '康复日期格式应为 YYYY-MM-DD',
        ];
    }
}
