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
            'before_id' => ['nullable', 'integer', 'min:1'],
            'after_id' => ['nullable', 'integer', 'min:1'],
            'left_id' => ['nullable', 'integer', 'min:1'],
            'right_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'before_id.integer' => 'before_id 必须是有效记录 ID',
            'after_id.integer' => 'after_id 必须是有效记录 ID',
            'left_id.integer' => 'left_id 必须是有效记录 ID',
            'right_id.integer' => 'right_id 必须是有效记录 ID',
        ];
    }

    /**
     * 统一左右记录 ID；新参数 left_id/right_id 优先，兼容旧 before_id/after_id。
     *
     * @return array{left: ?int, right: ?int}
     */
    public function pairIds(): array
    {
        $validated = $this->validated();

        return [
            'left' => isset($validated['left_id']) ? (int) $validated['left_id'] : (isset($validated['before_id']) ? (int) $validated['before_id'] : null),
            'right' => isset($validated['right_id']) ? (int) $validated['right_id'] : (isset($validated['after_id']) ? (int) $validated['after_id'] : null),
        ];
    }
}
