<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class AnonymousConsumptionRequest extends FormRequest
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
            'amount' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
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
            'amount.min' => '服务金额不能为负数',
            'therapist_ids.required' => '请选择服务康复师',
            'therapist_ids.min' => '至少选择一名服务康复师',
            'therapist_ids.*.exists' => '所选康复师不存在',
            'treatment_date.date_format' => '康复日期格式应为 YYYY-MM-DD',
        ];
    }
}
