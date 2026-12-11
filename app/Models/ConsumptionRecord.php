<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

class ConsumptionRecord extends Model
{
    protected $fillable = [
        'patient_profile_id',
        'is_anonymous',
        'source_type',
        'amount',
        'patient_package_id',
        'package_name',
        'deducted_sessions',
        'remaining_sessions',
        'treatment_date',
        'treatment_content',
        'customer_signature_path',
    ];

    protected $casts = [
        'treatment_date' => 'date',
        'is_anonymous' => 'boolean',
        'amount' => 'decimal:2',
    ];

    public const SOURCE_MEMBER = 0;

    public const SOURCE_TRIAL = 1;

    public static array $sourceTypeLabels = [
        self::SOURCE_MEMBER => '会员',
        self::SOURCE_TRIAL => '体验',
    ];

    protected function customerSignatureUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            if (blank($this->customer_signature_path)) {
                return null;
            }

            if (str_starts_with($this->customer_signature_path, 'http://')
                || str_starts_with($this->customer_signature_path, 'https://')) {
                return $this->customer_signature_path;
            }

            return Storage::disk('public')->url($this->customer_signature_path);
        });
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(PatientProfile::class, 'patient_profile_id');
    }

    public function patientPackage(): BelongsTo
    {
        return $this->belongsTo(PatientPackage::class, 'patient_package_id');
    }

    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'consumption_record_user')
            ->withPivot('commission_amount')
            ->withTimestamps();
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'consumption_record_user')
            ->withPivot('commission_amount')
            ->withTimestamps();
    }
}
