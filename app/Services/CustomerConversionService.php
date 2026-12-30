<?php

namespace App\Services;

use App\Models\PatientPackage;
use App\Models\PatientProfile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class CustomerConversionService
{
    private const SINGLE_PACKAGE_TYPE = '单次';

    /**
     * @return array{summary: array<string, mixed>, monthly: list<array<string, mixed>>}
     */
    public function getAnnualReport(int $year, bool $excludeSinglePackage = false): array
    {
        $cohorts = $this->buildCohorts($year, $excludeSinglePackage);

        $monthly = [];
        for ($month = 1; $month <= 12; $month++) {
            $monthCohorts = $cohorts->where('reg_month', $month);
            $monthly[] = $this->buildMonthRow($month, $monthCohorts);
        }

        $converted = $cohorts->where('converted', true)->values();
        $cycleDays = $converted->pluck('cycle_days')->filter(fn ($days) => $days !== null)->values();
        $buckets = $this->bucketCounts($cycleDays);

        $newCount = $cohorts->count();
        $convertedCount = $converted->count();
        $sameDayCount = (int) ($buckets[0] ?? 0);

        $summary = [
            'new_customers' => $newCount,
            'converted_customers' => $convertedCount,
            'unconverted_customers' => $newCount - $convertedCount,
            'conversion_rate' => $this->percentage($convertedCount, $newCount),
            'same_day_customers' => $sameDayCount,
            'same_day_share' => $this->percentage($sameDayCount, $convertedCount),
            'average_cycle_days' => $this->round1($cycleDays->count() > 0 ? $cycleDays->avg() : 0),
            'median_cycle_days' => $this->round1($this->median($cycleDays->all())),
            'cycle_distribution' => [
                'same_day' => ['count' => (int) ($buckets[0] ?? 0), 'share' => $this->percentage($buckets[0] ?? 0, $convertedCount)],
                'days_1_7' => ['count' => (int) ($buckets[1] ?? 0), 'share' => $this->percentage($buckets[1] ?? 0, $convertedCount)],
                'days_8_30' => ['count' => (int) ($buckets[2] ?? 0), 'share' => $this->percentage($buckets[2] ?? 0, $convertedCount)],
                'days_over_30' => ['count' => (int) ($buckets[3] ?? 0), 'share' => $this->percentage($buckets[3] ?? 0, $convertedCount)],
            ],
        ];

        return [
            'summary' => $summary,
            'monthly' => $monthly,
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function getMonthCustomerDetails(int $year, int $month, bool $excludeSinglePackage = false, ?string $status = null): Collection
    {
        return $this->buildCohorts($year, $excludeSinglePackage)
            ->where('reg_month', $month)
            ->when($status === 'converted', fn (Collection $collection) => $collection->where('converted', true))
            ->when($status === 'unconverted', fn (Collection $collection) => $collection->where('converted', false))
            ->map(fn (array $cohort): array => [
                'patient_id' => $cohort['patient_id'],
                'patient_no' => $cohort['patient_no'],
                'name' => $cohort['name'],
                'phone' => $cohort['phone'],
                'reg_date' => $cohort['reg_date']->toDateString(),
                'converted' => $cohort['converted'],
                'first_purchase_date' => $cohort['first_purchase_date']?->toDateString(),
                'first_package_name' => $cohort['first_package_name'],
                'first_price' => $cohort['first_price'],
                'cycle_days' => $cohort['cycle_days'],
            ])
            ->values();
    }

    /**
     * @return array<int>
     */
    public function getAvailableYears(): array
    {
        $profiles = PatientProfile::query()
            ->select(['id', 'join_date', 'created_at'])
            ->get();

        $years = $profiles
            ->map(fn (PatientProfile $profile): ?int => $this->registrationDate($profile)?->year)
            ->filter()
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        $currentYear = (int) now()->year;
        if (! in_array($currentYear, $years, true)) {
            $years[] = $currentYear;
            rsort($years);
        }

        return $years;
    }

    /**
     * 两条 SQL：先取当年全部新增客户，再批量取这些客户的套餐记录，
     * 在内存中配对首购，严禁按月循环查询。
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function buildCohorts(int $year, bool $excludeSinglePackage): Collection
    {
        $profiles = PatientProfile::query()
            ->select(['id', 'patient_id', 'name', 'phone', 'join_date', 'created_at'])
            ->get()
            ->filter(fn (PatientProfile $profile): bool => $this->registrationDate($profile)?->year === $year)
            ->keyBy('id');

        if ($profiles->isEmpty()) {
            return collect();
        }

        $packages = PatientPackage::query()
            ->select(['id', 'patient_profile_id', 'package_name', 'package_type', 'price', 'purchase_date', 'created_at'])
            ->whereIn('patient_profile_id', $profiles->keys()->all())
            ->orderBy('patient_profile_id')
            ->orderBy('purchase_date')
            ->orderBy('created_at')
            ->get()
            ->groupBy('patient_profile_id');

        return $profiles->map(function (PatientProfile $profile) use ($packages, $excludeSinglePackage): array {
            $regDate = $this->registrationDate($profile);

            $candidatePackages = $packages->get($profile->id, collect())
                ->when($excludeSinglePackage, fn (Collection $collection) => $collection->where('package_type', '!=', self::SINGLE_PACKAGE_TYPE));

            $firstPackage = $candidatePackages->first();
            $converted = $firstPackage !== null;
            $firstPurchaseDate = $converted ? $this->firstPurchaseDate($firstPackage) : null;

            $cycleDays = null;
            if ($converted && $firstPurchaseDate !== null && $regDate !== null) {
                $cycleDays = max(0, $regDate->diffInDays($firstPurchaseDate, false));
                $cycleDays = (int) $cycleDays;
            }

            return [
                'patient_id' => $profile->id,
                'patient_no' => $profile->patient_id,
                'name' => $profile->name,
                'phone' => $profile->phone,
                'reg_date' => $regDate,
                'reg_month' => $regDate?->month,
                'converted' => $converted,
                'first_purchase_date' => $firstPurchaseDate,
                'first_package_name' => $converted ? $firstPackage->package_name : null,
                'first_price' => $converted ? (float) $firstPackage->price : null,
                'cycle_days' => $cycleDays,
            ];
        })->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $cohorts
     * @return array<string, mixed>
     */
    private function buildMonthRow(int $month, Collection $cohorts): array
    {
        $newCount = $cohorts->count();
        $converted = $cohorts->where('converted', true)->values();
        $convertedCount = $converted->count();
        $cycleDays = $converted->pluck('cycle_days')->filter(fn ($days) => $days !== null)->values();
        $buckets = $this->bucketCounts($cycleDays);

        return [
            'month' => $month,
            'month_label' => $month.'月',
            'new_customers' => $newCount,
            'converted_customers' => $convertedCount,
            'unconverted_customers' => $newCount - $convertedCount,
            'conversion_rate' => $this->percentage($convertedCount, $newCount),
            'same_day_customers' => (int) ($buckets[0] ?? 0),
            'average_cycle_days' => $this->round1($cycleDays->count() > 0 ? $cycleDays->avg() : 0),
            'median_cycle_days' => $this->round1($this->median($cycleDays->all())),
            'bucket_same_day' => (int) ($buckets[0] ?? 0),
            'bucket_days_1_7' => (int) ($buckets[1] ?? 0),
            'bucket_days_8_30' => (int) ($buckets[2] ?? 0),
            'bucket_days_over_30' => (int) ($buckets[3] ?? 0),
        ];
    }

    private function registrationDate(PatientProfile $profile): ?Carbon
    {
        if ($profile->join_date) {
            $date = $profile->join_date instanceof Carbon ? $profile->join_date : Carbon::parse($profile->join_date);

            return $date->startOfDay();
        }

        if ($profile->created_at) {
            return $profile->created_at->copy()->startOfDay();
        }

        return null;
    }

    private function firstPurchaseDate(PatientPackage $package): ?Carbon
    {
        if ($package->purchase_date) {
            $date = $package->purchase_date instanceof Carbon ? $package->purchase_date : Carbon::parse($package->purchase_date);

            return $date->startOfDay();
        }

        if ($package->created_at) {
            return $package->created_at->copy()->startOfDay();
        }

        return null;
    }

    /**
     * @param  Collection<int, int>  $cycleDays
     * @return array<int, int>
     */
    private function bucketCounts(Collection $cycleDays): array
    {
        $buckets = [0 => 0, 1 => 0, 2 => 0, 3 => 0];

        foreach ($cycleDays as $days) {
            $days = (int) $days;
            if ($days <= 0) {
                $buckets[0]++;
            } elseif ($days <= 7) {
                $buckets[1]++;
            } elseif ($days <= 30) {
                $buckets[2]++;
            } else {
                $buckets[3]++;
            }
        }

        return $buckets;
    }

    /**
     * @param  array<int, int|float>  $values
     */
    private function median(array $values): float
    {
        $count = count($values);
        if ($count === 0) {
            return 0.0;
        }

        sort($values);
        $middle = intdiv($count, 2);

        if ($count % 2 === 1) {
            return (float) $values[$middle];
        }

        return ((float) $values[$middle - 1] + (float) $values[$middle]) / 2;
    }

    private function percentage(int $numerator, int $denominator): float
    {
        if ($denominator <= 0) {
            return 0.0;
        }

        return $this->round1($numerator / $denominator * 100);
    }

    private function round1(float $value): float
    {
        return round($value, 1);
    }
}
