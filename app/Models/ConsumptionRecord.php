<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ConsumptionRecord extends Model
{
    protected $guarded = [];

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
