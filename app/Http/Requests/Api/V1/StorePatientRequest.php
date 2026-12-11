<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePatientRequest extends FormRequest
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
            'patient_id' => ['nullable', 'string', 'max:255', Rule::unique('patient_profiles', 'patient_id')],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'join_date' => ['nullable', 'date_format:Y-m-d'],
            'membership_no' => ['nullable', 'string', 'max:255'],
            'initial_symptoms' => ['nullable', 'string', 'max:10000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => '请输入客户姓名',
            'patient_id.unique' => '客户编号已存在',
            'join_date.date_format' => '建档日期格式应为 YYYY-MM-DD',
        ];
    }
}
