<?php

namespace App\Http\Resources\Api\V1;

use App\Models\PhysicalAssessment;
use App\Services\AssessmentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PhysicalAssessment
 */
class AssessmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $service = app(AssessmentService::class);

        return [
            'id' => $this->id,
            'patient_profile_id' => $this->patient_profile_id,
            'assessment_no' => $this->assessment_no,
            'assessment_date' => $this->assessment_date?->toDateString(),
            'assessment_type' => $this->assessment_type,
            'assessment_type_label' => AssessmentService::ASSESSMENT_TYPES[$this->assessment_type] ?? (string) $this->assessment_type,
            'status' => $this->status,
            'status_label' => AssessmentService::ASSESSMENT_STATUSES[$this->status] ?? (string) $this->status,
            'height' => $this->height,
            'weight' => $this->weight,
            'bmi' => $this->bmi,
            'body_fat_rate' => $this->body_fat_rate,
            'circumference' => $this->circumference ?? [],
            'flexibility' => $this->flexibility ?? [],
            'posture_tags' => $this->posture_tags ?? [],
            'body_canvas_path' => $this->body_canvas_path,
            'body_canvas_url' => $service->resolveBodyCanvasUrl($this->body_canvas_path),
            'remark' => $this->remark,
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
