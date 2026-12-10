<?php

namespace App\Services;

use App\Models\CommissionSetting;
use App\Models\ConsumptionRecord;
use App\Models\PatientPackage;
use App\Models\PatientProfile;
use App\Models\RehabPackage;
use Illuminate\Support\Facades\DB;

class ConsumptionService
{
    public const INSUFFICIENT_STRICT = 'strict';

    public const INSUFFICIENT_CLAMP = 'clamp';

    /**
     * 会员套餐划扣并同步服务员工提成。
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, mixed>  $employeeIds
     */
    public function deductPackage(
        PatientProfile $patient,
        PatientPackage $package,
        array $data,
        array $employeeIds = [],
        string $insufficientBehavior = self::INSUFFICIENT_CLAMP,
        string $commissionMode = 'split_total'
    ): ConsumptionRecord {
        return DB::transaction(function () use ($patient, $package, $data, $employeeIds, $insufficientBehavior, $commissionMode): ConsumptionRecord {
            $lockedPackage = PatientPackage::query()->lockForUpdate()->findOrFail($package->id);

            if ((int) $lockedPackage->patient_profile_id !== (int) $patient->id) {
                throw new \RuntimeException('所选套餐不属于当前客户');
            }

            $requestedSessions = filter_var(
                $data['deducted_sessions'] ?? 1,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if ($requestedSessions === false) {
                throw new \InvalidArgumentException('扣减次数必须为大于 0 的整数');
            }

            $remainingBefore = (int) $lockedPackage->remaining_sessions;

            if ($requestedSessions > $remainingBefore) {
                if ($insufficientBehavior === self::INSUFFICIENT_STRICT) {
                    throw new \RuntimeException('次数不足');
                }

                $actualSessions = max(0, $remainingBefore);
            } else {
                $actualSessions = $requestedSessions;
            }

            $newRemaining = max(0, $remainingBefore - $actualSessions);

            if ($requestedSessions > 0) {
                $lockedPackage->remaining_sessions = $newRemaining;

                if ($newRemaining <= 0) {
                    $lockedPackage->markAsCompleted();
                } else {
                    $lockedPackage->save();
                }
            } else {
                $newRemaining = $remainingBefore;
            }

            $record = $this->storeRecord([
                'patient_profile_id' => $patient->id,
                'patient_package_id' => $lockedPackage->id,
                'package_name' => filled($data['package_name'] ?? null)
                    ? $data['package_name']
                    : $lockedPackage->package_name,
                'source_type' => $data['source_type'] ?? ConsumptionRecord::SOURCE_MEMBER,
                'is_anonymous' => false,
                'amount' => $data['amount'] ?? null,
                'deducted_sessions' => $actualSessions,
                'remaining_sessions' => $newRemaining,
                'treatment_date' => $data['treatment_date'] ?? now()->toDateString(),
                'treatment_content' => $data['treatment_content'] ?? null,
            ]);

            $this->syncEmployees($record, $employeeIds, $commissionMode, $actualSessions);

            return $record;
        });
    }

    /**
     * 无档案散客/体验开单，不关联客户或套餐。
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, mixed>  $employeeIds
     */
    public function createAnonymousTrial(array $data, array $employeeIds = []): ConsumptionRecord
    {
        return DB::transaction(function () use ($data, $employeeIds): ConsumptionRecord {
            $record = $this->storeRecord([
                'is_anonymous' => true,
                'patient_profile_id' => null,
                'patient_package_id' => null,
                'package_name' => '单次体验',
                'source_type' => ConsumptionRecord::SOURCE_TRIAL,
                'amount' => $data['amount'] ?? 0,
                'deducted_sessions' => 1,
                'remaining_sessions' => 0,
                'treatment_date' => $data['treatment_date'] ?? now()->toDateString(),
                'treatment_content' => $data['treatment_content'] ?? null,
            ]);

            $this->syncEmployees($record, $employeeIds, 'split_total', 1);

            return $record;
        });
    }

    /**
     * 客户列表“散客单次”：建立已完成的单次资产，再写一条不重复扣次的流水。
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, mixed>  $therapistIds
     */
    public function createSingleSale(PatientProfile $patient, RehabPackage $rehabPackage, array $data, array $therapistIds): ConsumptionRecord
    {
        return DB::transaction(function () use ($patient, $rehabPackage, $data, $therapistIds): ConsumptionRecord {
            $salesType = (int) ($data['sales_type'] ?? 0);
            $actualPrice = (float) ($data['actual_price'] ?? 0);
            $salesCommission = app(PackageService::class)->calculateSalesCommission($actualPrice, $salesType);
            $treatmentDate = $data['treatment_date'] ?? now()->toDateString();

            $package = PatientPackage::create([
                'patient_profile_id' => $patient->id,
                'package_code' => $rehabPackage->package_code,
                'package_name' => $rehabPackage->name.' [单次散客]',
                'package_type' => '单次',
                'total_sessions' => 1,
                'remaining_sessions' => 0,
                'price' => $actualPrice,
                'original_price' => $rehabPackage->original_price,
                'average_price' => $actualPrice,
                'status' => 'completed',
                'is_extendable' => false,
                'extension_days' => 0,
                'is_shareable' => false,
                'purchase_date' => $treatmentDate,
                'expiry_date' => $treatmentDate,
                'salesperson_id' => $data['sales_id'] ?? null,
                'sales_type' => $salesType,
                'sales_commission' => $salesCommission,
            ]);

            $record = $this->storeRecord([
                'patient_profile_id' => $patient->id,
                'patient_package_id' => $package->id,
                'package_name' => $package->package_name,
                'deducted_sessions' => 1,
                'remaining_sessions' => 0,
                'treatment_date' => $treatmentDate,
                'treatment_content' => $data['treatment_content'] ?? null,
            ]);

            $this->syncEmployees($record, $therapistIds, 'per_employee_full', 1);

            return $record;
        });
    }

    /**
     * 升级结转等系统流水：只记录，不扣减次数。
     *
     * @param  array<string, mixed>  $data
     */
    public function createSystemRecord(array $data): ConsumptionRecord
    {
        return $this->storeRecord($data);
    }

    /**
     * 编辑历史流水后仅重算服务提成，不回滚或再次扣减套餐次数。
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, mixed>  $employeeIds
     */
    public function updateRecord(ConsumptionRecord $record, array $data, array $employeeIds): ConsumptionRecord
    {
        return DB::transaction(function () use ($record, $data, $employeeIds): ConsumptionRecord {
            unset($data['employee_ids']);
            $record->update($data);
            $this->syncEmployees($record, $employeeIds, 'split_total', (int) $record->deducted_sessions);

            return $record->refresh();
        });
    }

    /**
     * @param  array<int, mixed>  $employeeIds
     */
    public function updateEmployees(ConsumptionRecord $record, array $employeeIds): void
    {
        $this->syncEmployees($record, $employeeIds, 'split_total', (int) $record->deducted_sessions);
    }

    /**
     * @param  array<int, mixed>  $employeeIds
     */
    public function syncEmployees(
        ConsumptionRecord $record,
        array $employeeIds,
        string $mode = 'split_total',
        int $deductedSessions = 1
    ): void {
        $employeeIds = array_values(array_filter($employeeIds, 'is_numeric'));

        if ($employeeIds === []) {
            $record->employees()->detach();

            return;
        }

        $baseCommission = $this->serviceCommission();

        if ($mode === 'per_employee_full') {
            $splitCommission = $baseCommission;
        } else {
            $totalCommission = $baseCommission * max(0, $deductedSessions);
            $splitCommission = $totalCommission / count($employeeIds);
        }

        $syncData = [];
        foreach ($employeeIds as $employeeId) {
            $syncData[$employeeId] = ['commission_amount' => $splitCommission];
        }

        $record->employees()->sync($syncData);
    }

    private function serviceCommission(): float
    {
        $setting = CommissionSetting::first();

        return (float) ($setting?->service_commission ?? 15.00);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function storeRecord(array $data): ConsumptionRecord
    {
        return ConsumptionRecord::create($data);
    }
}
