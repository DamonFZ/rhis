<?php

namespace App\Http\Resources\Api\V1;

use App\Models\ImagingRecord;
use App\Services\ImagingService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ImagingRecord
 */
class ImagingRecordResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $service = app(ImagingService::class);
        $storedPhotos = $service->normalizePhotoUrls($this->photo_urls);
        $photos = $service->photosForDisplay($storedPhotos, $this->record_type);

        $resolvedPhotoUrls = [];
        foreach ($photos as $photo) {
            $resolvedPhotoUrls[$photo['key']] = $photo['url'];
        }

        return [
            'id' => $this->id,
            'patient_profile_id' => $this->patient_profile_id,
            'record_no' => $this->record_no,
            'record_type' => $this->record_type,
            'record_type_label' => ImagingService::RECORD_TYPES[$this->record_type] ?? (string) $this->record_type,
            'treatment_date' => $this->treatment_date?->toDateString(),
            'remark' => $this->remark,
            // 原始相对路径（与 Web/DB photo_urls 结构一致）。
            'photo_paths' => $storedPhotos,
            // 同 6 键映射到完整 URL，未上传的视角为 null。
            'photo_urls' => $resolvedPhotoUrls,
            // 按 SOP 顺序排列的视角数组（含 key、label、path、url）。
            'photos' => $photos,
            'photo_count' => count(array_filter($resolvedPhotoUrls)),
            'video_path' => $this->video_url,
            'video_url' => $service->resolveUrl($this->video_url),
            'has_video' => ! empty($this->video_url),
            'patient' => $this->whenLoaded('patientProfile', function (): ?array {
                if (! $this->patientProfile) {
                    return null;
                }

                return [
                    'id' => $this->patientProfile->id,
                    'name' => $this->patientProfile->name,
                    'patient_id' => $this->patientProfile->patient_id,
                ];
            }),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
