<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\CommissionSetting;
use App\Models\PatientPackage;
use App\Models\PatientProfile;
use App\Models\RehabPackage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PackageService
{
    /**
     * 客户列表快捷购买：固定结束日期优先，0 天有效期按当天到期处理。
     *
     * @param  array<string, mixed>  $data
     */
    public function purchase(PatientProfile $patient, RehabPackage $rehabPackage, array $data = []): PatientPackage
    {
        return DB::transaction(function () use ($patient, $rehabPackage, $data): PatientPackage {
            if ($rehabPackage->valid_end_date && now()->gt($rehabPackage->valid_end_date)) {
                throw new \RuntimeException('该套餐已过固定有效期限，无法购买');
            }

            $campaignInfo = Campaign::getActiveExtraCountForPackage($rehabPackage->id);
            $extraCount = $campaignInfo ? $campaignInfo['extra_count'] : 0;
            $campaignName = $campaignInfo ? $campaignInfo['campaign']->name : null;
            $totalSessions = $rehabPackage->total_sessions + $extraCount;
            $employeeIds = $this->normalizeEmployeeIds($data['salesperson_ids'] ?? []);
            $salesType = (int) ($data['sales_type'] ?? 0);
            $totalCommission = $this->calculateSalesCommission((float) $rehabPackage->price, $salesType);

            $expiryDate = $this->resolveExpiryDate($rehabPackage, null, $data);

            $package = PatientPackage::create([
                'patient_profile_id' => $patient->id,
                'package_code' => $rehabPackage->package_code,
                'package_name' => $this->resolvePackageName($rehabPackage, $campaignName, $extraCount),
                'package_type' => $rehabPackage->package_type,
                'total_sessions' => $totalSessions,
                'remaining_sessions' => $totalSessions,
                'price' => $rehabPackage->price,
                'original_price' => $rehabPackage->original_price,
                'average_price' => $rehabPackage->average_price,
                'status' => 'active',
                'is_extendable' => (bool) $rehabPackage->is_extendable,
                'extension_days' => (int) ($rehabPackage->extension_days ?? 0),
                'is_shareable' => (bool) $rehabPackage->is_shareable,
                'purchase_date' => $data['purchase_date'] ?? now(),
                'expiry_date' => $data['expiry_date'] ?? $expiryDate,
                'salesperson_id' => $employeeIds[0] ?? null,
                'sales_type' => $salesType ?: null,
                'sales_commission' => $totalCommission,
            ]);

            $this->syncSalespersons($package, $employeeIds, $totalCommission);

            return $package;
        });
    }

    /**
     * 套餐 RelationManager 的普通新建/编辑：保留表单中可编辑的次数与金额。
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, mixed>  $employeeIds
     */
    public function storeManual(PatientProfile $patient, array $data, array $employeeIds): PatientPackage
    {
        return DB::transaction(function () use ($patient, $data, $employeeIds): PatientPackage {
            $data['patient_profile_id'] = $patient->id;
            $data['salesperson_id'] = $employeeIds[0] ?? null;
            unset($data['salesperson_ids']);

            $package = PatientPackage::create($data);
            $this->syncSalespersons($package, $employeeIds, (float) $package->sales_commission);

            return $package;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, mixed>  $employeeIds
     */
    public function updateManual(PatientPackage $package, array $data, array $employeeIds): PatientPackage
    {
        return DB::transaction(function () use ($package, $data, $employeeIds): PatientPackage {
            $data['salesperson_id'] = $employeeIds[0] ?? null;
            unset($data['salesperson_ids']);

            $package->update($data);
            $this->syncSalespersons($package, $employeeIds, (float) $package->refresh()->sales_commission);

            return $package;
        });
    }

    /**
     * 升级套餐：保留原资产累计总次数、结转已用次数及原到期日顺延规则。
     *
     * @param  array<string, mixed>  $data
     */
    public function upgrade(PatientPackage $package, RehabPackage $newRehabPackage, array $data): PatientPackage
    {
        return DB::transaction(function () use ($package, $newRehabPackage, $data): PatientPackage {
            $usedSessions = (int) $data['used_sessions'];
            $oldRemaining = (int) $package->remaining_sessions;
            $oldTotal = (int) $package->total_sessions;
            $oldExpiry = $package->expiry_date ? Carbon::parse($package->expiry_date) : null;

            $package->update(['status' => 'upgraded', 'remaining_sessions' => 0]);

            $campaignInfo = Campaign::getActiveExtraCountForPackage($newRehabPackage->id);
            $extraCount = $campaignInfo ? $campaignInfo['extra_count'] : 0;
            $campaignName = $campaignInfo ? $campaignInfo['campaign']->name : null;
            $newPackageSessions = $newRehabPackage->total_sessions + $extraCount;

            $newTotal = $oldTotal + $newPackageSessions;
            $newRemaining = max(0, $oldRemaining + $newPackageSessions - $usedSessions);
            $totalDays = ($newRehabPackage->validity_days ?? 0) + ($newRehabPackage->extension_days ?? 0);

            $expiryDate = $this->resolveUpgradeExpiryDate($newRehabPackage, $oldExpiry, $totalDays, $data);

            $employeeIds = $this->normalizeEmployeeIds($data['sales_ids'] ?? []);
            $salesType = (int) ($data['sales_type'] ?? 0);
            $totalCommission = $this->calculateSalesCommission((float) ($data['diff'] ?? 0), $salesType);

            $newPackage = PatientPackage::create([
                'patient_profile_id' => $package->patient_profile_id,
                'package_code' => $newRehabPackage->package_code,
                'package_name' => $this->resolvePackageName($newRehabPackage, $campaignName, $extraCount),
                'package_type' => $newRehabPackage->package_type,
                'total_sessions' => $newTotal,
                'remaining_sessions' => $newRemaining,
                'price' => $newRehabPackage->price,
                'original_price' => $newRehabPackage->original_price,
                'average_price' => $newRehabPackage->average_price,
                'status' => 'active',
                'is_extendable' => (bool) $newRehabPackage->is_extendable,
                'extension_days' => (int) ($newRehabPackage->extension_days ?? 0),
                'is_shareable' => (bool) $newRehabPackage->is_shareable,
                'purchase_date' => now(),
                'expiry_date' => $expiryDate,
                'salesperson_id' => $employeeIds[0] ?? null,
                'sales_type' => $salesType,
                'sales_commission' => $totalCommission,
            ]);

            $this->syncSalespersons($newPackage, $employeeIds, $totalCommission);

            if ($usedSessions > 0) {
                app(ConsumptionService::class)->createSystemRecord([
                    'patient_profile_id' => $package->patient_profile_id,
                    'patient_package_id' => $newPackage->id,
                    'package_name' => $newPackage->package_name,
                    'deducted_sessions' => 0,
                    'remaining_sessions' => $newPackage->remaining_sessions,
                    'treatment_date' => now(),
                    'treatment_content' => "系统结转：套餐升级，扣除原套餐已用 {$usedSessions} 次",
                ]);
            }

            return $newPackage;
        });
    }

    /**
     * 多选销售平分总提成；salesperson_id 仅保留首位，完整归属以中间表为准。
     *
     * @param  array<int, mixed>  $employeeIds
     */
    public function syncSalespersons(PatientPackage $package, array $employeeIds, ?float $totalCommission = null): void
    {
        $employeeIds = $this->normalizeEmployeeIds($employeeIds);

        if ($employeeIds === []) {
            $package->salespersons()->detach();

            return;
        }

        $totalCommission = $totalCommission ?? (float) $package->sales_commission;
        $splitCommission = round($totalCommission / count($employeeIds), 2);
        $syncData = [];

        foreach ($employeeIds as $employeeId) {
            $syncData[$employeeId] = ['commission_amount' => $splitCommission];
        }

        $package->salespersons()->sync($syncData);
    }

    public function calculateSalesCommission(float $baseAmount, int $salesType): float
    {
        $setting = CommissionSetting::first();
        $rates = [
            1 => ($setting->sales_type_1_rate ?? 3) / 100,
            2 => ($setting->sales_type_2_rate ?? 1) / 100,
            3 => ($setting->sales_type_3_rate ?? 2) / 100,
        ];

        return $baseAmount * ($rates[$salesType] ?? 0.03);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveExpiryDate(RehabPackage $rehabPackage, ?Carbon $oldExpiry, array $data): ?Carbon
    {
        if ($rehabPackage->valid_end_date) {
            return $rehabPackage->valid_end_date;
        }

        $totalDays = $rehabPackage->validity_days + $rehabPackage->extension_days;

        if (($data['zero_validity_as_permanent'] ?? false) && $totalDays === 0) {
            return null;
        }

        return now()->addDays($totalDays);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveUpgradeExpiryDate(
        RehabPackage $rehabPackage,
        ?Carbon $oldExpiry,
        int $totalDays,
        array $data
    ): ?Carbon {
        if ($rehabPackage->valid_end_date) {
            return $rehabPackage->valid_end_date;
        }

        if (($data['zero_validity_as_permanent'] ?? false) && $totalDays === 0 && (! $oldExpiry || ! $oldExpiry->isFuture())) {
            return null;
        }

        if ($oldExpiry && $oldExpiry->isFuture()) {
            return $oldExpiry->copy()->addDays($totalDays);
        }

        if (($data['zero_validity_as_permanent'] ?? false) && $totalDays === 0) {
            return null;
        }

        return now()->addDays($totalDays);
    }

    /**
     * @param  array<int, mixed>  $employeeIds
     * @return array<int, mixed>
     */
    private function normalizeEmployeeIds(array $employeeIds): array
    {
        return array_values(array_filter($employeeIds, 'is_numeric'));
    }

    private function resolvePackageName(RehabPackage $rehabPackage, ?string $campaignName, int $extraCount): string
    {
        return $campaignName
            ? $rehabPackage->name." [{$campaignName}赠{$extraCount}次]"
            : $rehabPackage->name;
    }
}
