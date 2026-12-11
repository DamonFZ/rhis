<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PhysicalAssessment extends Model
{
    protected $fillable = [
        'patient_profile_id',
        'assessment_no',
        'assessment_date',
        'assessment_type',
        'height',
        'weight',
        'bmi',
        'body_fat_rate',
        'circumference',
        'flexibility',
        'posture_tags',
        'body_canvas_path',
        'remark',
        'status',
    ];

    protected $casts = [
        'assessment_date' => 'date',
        'assessment_type' => 'integer',
        'height' => 'decimal:2',
        'weight' => 'decimal:2',
        'bmi' => 'decimal:2',
        'body_fat_rate' => 'decimal:2',
        'circumference' => 'array',
        'flexibility' => 'array',
        'posture_tags' => 'array',
        'status' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $assessment) {
            if (empty($assessment->assessment_no)) {
                $assessment->assessment_no = app(\App\Services\AssessmentService::class)->generateAssessmentNo();
            }
            if (empty($assessment->assessment_date)) {
                $assessment->assessment_date = now()->toDateString();
            }
            if (empty($assessment->status) && $assessment->status !== 0) {
                $assessment->status = 0;
            }
        });

        static::saving(function (self $assessment) {
            // 保存前统一清洗结构化 JSON，保证 Web 与 API 落库结构 100% 一致。
            // 对 Web 端合法表单数据为无操作；BMI 仅在属性未显式传入时自动计算，不改变 Web 原有行为。
            $service = app(\App\Services\AssessmentService::class);

            $assessment->circumference = $service->sanitizeAssessmentData([
                'circumference' => $assessment->circumference,
            ])['circumference'];

            $assessment->flexibility = $service->sanitizeAssessmentData([
                'flexibility' => $assessment->flexibility,
            ])['flexibility'];

            $assessment->posture_tags = $service->sanitizeAssessmentData([
                'posture_tags' => $assessment->posture_tags,
            ])['posture_tags'];

            if (! array_key_exists('bmi', $assessment->getAttributes())) {
                $bmi = $service->calculateBmi($assessment->height, $assessment->weight);
                if ($bmi !== null) {
                    $assessment->bmi = $bmi;
                }
            }
        });
    }

    public function patientProfile(): BelongsTo
    {
        return $this->belongsTo(PatientProfile::class, 'patient_profile_id');
    }
}
