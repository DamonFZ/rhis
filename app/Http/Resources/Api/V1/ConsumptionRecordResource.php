<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ConsumptionRecordResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'patient_profile_id' => $this->patient_profile_id,
            'patient_name' => $this->whenLoaded('patient', function (): ?string {
                return $this->patient?->name;
            }),
            'is_anonymous' => (bool) $this->is_anonymous,
            'source_type' => (int) $this->source_type,
            'amount' => $this->amount,
            'patient_package_id' => $this->patient_package_id,
            'package_name' => $this->package_name,
            'deducted_sessions' => (int) $this->deducted_sessions,
            'remaining_sessions' => (int) $this->remaining_sessions,
            'treatment_date' => $this->treatment_date?->toDateString(),
            'treatment_content' => $this->treatment_content,
            'customer_signature_path' => $this->customer_signature_path,
            'customer_signature_url' => $this->customer_signature_url,
            'therapists' => $this->whenLoaded('employees', function (): array {
                return $this->employees->map(function ($employee): array {
                    return [
                        'id' => $employee->id,
                        'name' => $employee->name,
                        'commission_amount' => $employee->pivot->commission_amount,
                    ];
                })->values()->all();
            }, []),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
