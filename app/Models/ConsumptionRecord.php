<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;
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

    /**
     * 年度 1–12 月服务指标，缺失月份补 0。
     *
     * clients 与顶部“本月服务人次”卡片完全同源：COUNT(DISTINCT patient_profile_id)，
     * patient_profile_id 为 NULL 的无档案散客不计入去重客户数。
     * sessions 按 treatment_date 汇总 deducted_sessions；0、NULL 等非正值兜底计 1 次，
     * 无档案散客与体验记录均包含在内。
     *
     * @return array<int, array{clients: int, sessions: int}>
     */
    public static function monthlyServiceMetrics(int $year): array
    {
        $metrics = array_fill_keys(range(1, 12), ['clients' => 0, 'sessions' => 0]);
        $monthExpression = DB::getDriverName() === 'sqlite'
            ? "CAST(strftime('%m', treatment_date) AS INTEGER)"
            : 'MONTH(treatment_date)';

        $clientCounts = static::query()
            ->whereYear('treatment_date', $year)
            ->selectRaw($monthExpression.' as month, COUNT(DISTINCT patient_profile_id) as total')
            ->groupBy('month')
            ->pluck('total', 'month');

        $sessionCounts = static::query()
            ->whereYear('treatment_date', $year)
            ->selectRaw(
                $monthExpression.' as month, SUM(CASE WHEN COALESCE(deducted_sessions, 0) > 0 THEN deducted_sessions ELSE 1 END) as total'
            )
            ->groupBy('month')
            ->pluck('total', 'month');

        foreach ($metrics as $month => $_) {
            $metrics[$month] = [
                'clients' => (int) ($clientCounts->get($month) ?? 0),
                'sessions' => (int) ($sessionCounts->get($month) ?? 0),
            ];
        }

        return $metrics;
    }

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
