<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class CompareAssessmentRequest extends FormRequest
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
            'assessment_ids' => ['required', 'array', 'min:2', 'max:5'],
            'assessment_ids.*' => ['required', 'integer', 'distinct', 'exists:physical_assessments,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'assessment_ids.required' => '请选择要对比的评估记录',
            'assessment_ids.array' => 'assessment_ids 必须是数组',
            'assessment_ids.min' => '至少选择 2 条评估记录进行对比',
            'assessment_ids.max' => '最多只能选择 5 条评估记录进行对比',
            'assessment_ids.*.integer' => 'assessment_ids 元素必须为整数',
            'assessment_ids.*.distinct' => '评估记录不能重复选择',
            'assessment_ids.*.exists' => '所选评估记录不存在',
        ];
    }
}
