<?php

namespace App\Http\Requests\Api\V1;

use App\Services\AssessmentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAssessmentRequest extends FormRequest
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
        return $this->fieldRules();
    }

    /**
     * 校验规则从 AssessmentService 常量派生，保证与 Web 表单字段定义不漂移。
     *
     * @return array<string, mixed>
     */
    protected function fieldRules(): array
    {
        $rules = [
            'assessment_type' => ['nullable', 'integer', Rule::in(array_keys(AssessmentService::ASSESSMENT_TYPES))],
            'assessment_date' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', 'integer', Rule::in(array_keys(AssessmentService::ASSESSMENT_STATUSES))],
            'height' => ['nullable', 'numeric', 'min:0', 'max:300'],
            'weight' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'bmi' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'body_fat_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'circumference' => ['nullable', 'array'],
            'flexibility' => ['nullable', 'array'],
            'posture_tags' => ['nullable', 'array'],
            'remark' => ['nullable', 'string', 'max:1000'],
            'body_canvas_image' => ['nullable', 'file', 'image', 'max:10240'],
            'body_canvas_base64' => ['nullable', 'string', 'starts_with:data:image'],
            'clear_body_canvas' => ['nullable', 'boolean'],
        ];

        foreach (array_keys(AssessmentService::CIRCUMFERENCE_FIELDS) as $key) {
            $rules["circumference.{$key}"] = ['nullable', 'numeric', 'min:0'];
        }

        foreach (array_keys(AssessmentService::FLEXIBILITY_FIELDS) as $key) {
            $rules["flexibility.{$key}"] = ['nullable', 'string', Rule::in(AssessmentService::FLEXIBILITY_OPTIONS)];
        }

        foreach (AssessmentService::postureFields() as $key => $meta) {
            $rules["posture_tags.{$key}"] = ['nullable', 'array'];
            $rules["posture_tags.{$key}.*"] = ['nullable', 'string', Rule::in($meta['options'])];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'assessment_type.in' => '评估类型只能是初评、复评或末评',
            'status.in' => '评估状态只能是草稿或已完成',
            'assessment_date.date_format' => '评估日期格式应为 YYYY-MM-DD',
            'body_canvas_image.image' => '实景图谱必须是图片文件',
            'body_canvas_image.max' => '实景图谱图片不能超过 10MB',
            'body_canvas_base64.starts_with' => 'body_canvas_base64 必须是 data:image 开头的 Base64 字符串',
        ];
    }
}
