<?php

namespace App\Http\Requests\Api\V1;

use App\Services\ImagingService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreImagingRecordRequest extends FormRequest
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
        $rules = [
            'record_type' => ['nullable', 'integer', Rule::in(array_keys(ImagingService::RECORD_TYPES))],
            'treatment_date' => ['nullable', 'date_format:Y-m-d'],
            'remark' => ['nullable', 'string', 'max:2000'],
            'video' => ['nullable', 'file', 'mimetypes:video/mp4,video/quicktime', 'max:'.ImagingService::VIDEO_MAX_KB],
            'clear_video' => ['nullable', Rule::in([true, false, 1, 0, '1', '0', 'true', 'false', 'on', 'off', 'yes', 'no'])],
            'clear_photos' => ['nullable', 'array'],
            'clear_photos.*' => ['string', Rule::in(array_keys(ImagingService::PHOTO_ANGLES))],
        ];

        foreach (array_keys(ImagingService::PHOTO_ANGLES) as $angle) {
            $rules["photos.{$angle}"] = ['nullable', 'file', 'image', 'max:10240'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'record_type.in' => '记录类型只能是康复前、康复后或康复中',
            'treatment_date.date_format' => '康复日期格式应为 YYYY-MM-DD',
            'video.mimetypes' => '步姿视频仅支持 mp4 或 mov 格式',
            'video.max' => '步姿视频不能超过 50MB',
            'photos.*.image' => '每个视角必须上传真实图片文件',
            'photos.*.max' => '单张照片不能超过 10MB',
            'clear_photos.*.in' => '待清空的视角键不合法',
        ];
    }
}
