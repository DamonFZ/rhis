<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\RehabPackage;
use App\Models\User;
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
     * 键名、标签和选项严格提取自 AssessmentsRelationManager 的现有表单。
     *
     * @return array<string, mixed>
     */
    private function assessmentDictionary(): array
    {
        $flexibilityOptions = ['好', '一般', '差'];

        return [
            'assessment_types' => [
                ['value' => 1, 'label' => '初评'],
                ['value' => 2, 'label' => '复评'],
                ['value' => 3, 'label' => '末评'],
            ],
            'statuses' => [
                ['value' => 0, 'label' => '草稿'],
                ['value' => 1, 'label' => '已完成'],
            ],
            'circumference' => [
                'unit' => 'cm',
                'fields' => [
                    ['key' => 'chest', 'label' => '胸围'],
                    ['key' => 'waist', 'label' => '腰围'],
                    ['key' => 'hip', 'label' => '臀围'],
                    ['key' => 'left_arm', 'label' => '左臂围'],
                    ['key' => 'right_arm', 'label' => '右臂围'],
                    ['key' => 'left_thigh', 'label' => '左大腿围'],
                    ['key' => 'right_thigh', 'label' => '右大腿围'],
                ],
            ],
            'flexibility' => [
                'options' => $flexibilityOptions,
                'fields' => [
                    ['key' => 'trunk', 'label' => '躯干', 'options' => $flexibilityOptions],
                    ['key' => 'hamstrings', 'label' => '腘绳肌', 'options' => $flexibilityOptions],
                    ['key' => 'iliopsoas', 'label' => '髂腰肌群', 'options' => $flexibilityOptions],
                    ['key' => 'quadriceps', 'label' => '股四头肌', 'options' => $flexibilityOptions],
                    ['key' => 'calf', 'label' => '小腿肌群', 'options' => $flexibilityOptions],
                    ['key' => 'shoulder_1', 'label' => '肩部1', 'options' => $flexibilityOptions],
                    ['key' => 'shoulder_2', 'label' => '肩部2', 'options' => $flexibilityOptions],
                ],
            ],
            'posture_tags' => [
                'multiple' => true,
                'views' => [
                    [
                        'view' => 'side',
                        'label' => '体态评估-侧面',
                        'fields' => [
                            ['key' => 'side_head', 'label' => '头部', 'options' => ['中立位', '前引', '后仰']],
                            ['key' => 'side_cervical', 'label' => '颈椎', 'options' => ['中心轴', '过于前曲', '强直']],
                            ['key' => 'side_scapula', 'label' => '肩胛骨', 'options' => ['中立位', '内旋']],
                            ['key' => 'side_thoracic', 'label' => '胸椎', 'options' => ['中心轴', '过于后凸', '强直']],
                            ['key' => 'side_lumbar', 'label' => '腰椎', 'options' => ['中心轴', '过于前曲', '强直']],
                            ['key' => 'side_pelvis', 'label' => '骨盆', 'options' => ['中立位', '前倾', '后倾']],
                            ['key' => 'side_knee', 'label' => '膝关节', 'options' => ['中立位', '超伸']],
                        ],
                    ],
                    [
                        'view' => 'back',
                        'label' => '体态评估-背面',
                        'fields' => [
                            ['key' => 'back_cervical', 'label' => '颈椎', 'options' => ['中立位', '前倾', '旋转']],
                            ['key' => 'back_shoulder', 'label' => '肩部', 'options' => ['中立位', '右高', '左高']],
                            ['key' => 'back_scapula', 'label' => '肩胛骨', 'options' => ['中立位', '前引', '后缩']],
                            ['key' => 'back_thoracolumbar', 'label' => '胸腰椎', 'options' => ['中立位', 'S形', 'C形']],
                            ['key' => 'back_pelvis', 'label' => '骨盆', 'options' => ['中立位', '右侧倾', '左侧倾']],
                            ['key' => 'back_knee', 'label' => '膝关节', 'options' => ['中立位', '膝外翻', '膝内翻']],
                            ['key' => 'back_foot', 'label' => '足弓', 'options' => ['有足弓', '扁平足', '高足弓']],
                        ],
                    ],
                ],
            ],
        ];
    }
}
