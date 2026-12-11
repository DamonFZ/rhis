<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\RehabPackage;
use App\Models\User;
use App\Services\AssessmentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class DictionaryController extends Controller
{
    public function init(): JsonResponse
    {
        $employees = User::query()
            ->whereNull('resigned_at')
            ->orderBy('id')
            ->get(['id', 'name', 'username', 'position', 'resigned_at']);

        $packages = RehabPackage::query()
            ->where('status', 1)
            ->orderBy('id')
            ->get([
                'id',
                'package_code',
                'name',
                'description',
                'price',
                'total_sessions',
                'validity_days',
                'valid_start_date',
                'valid_end_date',
                'package_type',
                'original_price',
                'average_price',
                'is_extendable',
                'extension_days',
                'is_shareable',
                'service_commission',
            ]);

        $campaigns = Campaign::active()
            ->with(['rehabPackages' => function ($query): void {
                $query->select('rehab_packages.id', 'rehab_packages.name');
            }])
            ->orderBy('id')
            ->get();

        return ApiResponse::success([
            'employees' => $employees,
            'rehab_packages' => $packages,
            'campaigns' => $campaigns->map(function (Campaign $campaign): array {
                return [
                    'id' => $campaign->id,
                    'name' => $campaign->name,
                    'start_date' => $campaign->start_date->toIso8601String(),
                    'end_date' => $campaign->end_date->toIso8601String(),
                    'rules' => $campaign->rehabPackages->map(function (RehabPackage $package): array {
                        return [
                            'rehab_package_id' => $package->id,
                            'rehab_package_name' => $package->name,
                            'extra_count' => (int) $package->pivot->extra_count,
                        ];
                    })->values(),
                ];
            })->values(),
            'assessment_dictionary' => $this->assessmentDictionary(),
            'appointment_statuses' => [
                ['value' => 0, 'label' => '已取消'],
                ['value' => 1, 'label' => '已预约'],
                ['value' => 2, 'label' => '已履约'],
            ],
            'consumption_source_types' => [
                ['value' => 0, 'label' => '会员'],
                ['value' => 1, 'label' => '体验'],
            ],
        ]);
    }

    /**
     * 评估字典统一来自 AssessmentService 的规范字段定义，避免与 Web 表单定义漂移。
     *
     * @return array<string, mixed>
     */
    private function assessmentDictionary(): array
    {
        return app(AssessmentService::class)->dictionary();
    }
}
