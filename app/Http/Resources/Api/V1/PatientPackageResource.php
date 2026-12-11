<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PatientPackageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'package_code' => $this->package_code,
            'package_name' => $this->package_name,
            'package_type' => $this->package_type,
            'total_sessions' => (int) $this->total_sessions,
            'remaining_sessions' => (int) $this->remaining_sessions,
            'used_sessions' => max(0, (int) $this->total_sessions - (int) $this->remaining_sessions),
            'price' => $this->price,
            'original_price' => $this->original_price,
            'average_price' => $this->average_price,
            'status' => $this->status,
            'is_active' => $this->isActive()
                && (int) $this->remaining_sessions > 0
                && (! $this->expiry_date || $this->expiry_date->toDateString() >= now()->toDateString()),
            'purchase_date' => $this->purchase_date?->toDateString(),
            'expiry_date' => $this->expiry_date?->toDateString(),
            'is_permanent' => $this->expiry_date === null,
            'salesperson_id' => $this->salesperson_id,
            'sales_type' => $this->sales_type,
            'sales_commission' => $this->sales_commission,
            'sales_employees' => $this->whenLoaded('salespersons', function (): array {
                return $this->salespersons->map(function ($employee): array {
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
