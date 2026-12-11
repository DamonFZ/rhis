<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpgradePackageRequest extends FormRequest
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
            'rehab_package_id' => ['required', 'integer', Rule::exists('rehab_packages', 'id')->where('status', 1)],
            'sales_employee_ids' => ['required', 'array', 'min:1'],
            'sales_employee_ids.*' => ['integer', 'distinct', 'exists:users,id'],
            'sales_type' => ['required', 'integer', 'in:1,2,3'],
            'used_sessions' => ['nullable', 'integer', 'min:0'],
            'diff' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rehab_package_id.required' => '请选择新康复套餐',
            'rehab_package_id.exists' => '所选套餐不存在或已停用',
            'sales_employee_ids.required' => '请选择升单销售员工',
            'sales_employee_ids.min' => '至少选择一名升单销售员工',
            'sales_type.required' => '请选择开单类型',
            'sales_type.in' => '开单类型只能为 1、2、3',
            'used_sessions.min' => '已用次数不能为负数',
            'diff.min' => '补差价不能为负数',
        ];
    }
}
