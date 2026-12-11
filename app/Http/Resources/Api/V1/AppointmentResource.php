<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Appointment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AppointmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'patient_profile_id' => $this->patient_profile_id,
            'client_name' => $this->client_name,
            'is_guest' => (bool) $this->is_guest,
            'guest_name' => $this->guest_name,
            'therapist_id' => $this->therapist_id,
            'therapist' => $this->whenLoaded('therapist', function (): ?array {
                if (! $this->therapist) {
                    return null;
                }

                return [
                    'id' => $this->therapist->id,
                    'name' => $this->therapist->name,
                    'username' => $this->therapist->username,
                    'position' => $this->therapist->position,
                ];
            }),
            'start_time' => $this->start_time?->toIso8601String(),
            'end_time' => $this->end_time?->toIso8601String(),
            'status' => $this->status,
            'status_label' => Appointment::statusLabel($this->status),
            'remark' => $this->remark,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
