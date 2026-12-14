<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class CompareImagingRequest extends FormRequest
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
            'before_id' => ['nullable', 'integer', 'min:1', 'distinct', 'exists:imaging_records,id'],
            'after_id' => ['nullable', 'integer', 'min:1', 'distinct', 'exists:imaging_records,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'before_id.exists' => '指定的康复前记录不存在',
            'after_id.exists' => '指定的康复后记录不存在',
            'before_id.distinct' => '康复前与康复后不能是同一条记录',
        ];
    }
}
