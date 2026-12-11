<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CompareAssessmentRequest;
use App\Http\Requests\Api\V1\StoreAssessmentRequest;
use App\Http\Requests\Api\V1\UpdateAssessmentRequest;
use App\Http\Resources\Api\V1\AssessmentResource;
use App\Models\PatientProfile;
use App\Models\PhysicalAssessment;
use App\Services\AssessmentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AssessmentController extends Controller
{
    public function __construct(private readonly AssessmentService $assessmentService) {}

    /**
     * 全局近期评估分页列表（体态评估一级菜单快速浏览）。
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'patient_profile_id' => ['nullable', 'integer', 'min:1'],
            'assessment_type' => ['nullable', 'integer', Rule::in([1, 2, 3])],
            'status' => ['nullable', 'integer', Rule::in([0, 1])],
            'keyword' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 15);
        $keyword = trim((string) ($validated['keyword'] ?? ''));
        $escaped = addcslashes($keyword, '%_\\');

        $paginator = PhysicalAssessment::query()
            ->with('patientProfile')
            ->when(! empty($validated['patient_profile_id']), fn ($q) => $q->where('patient_profile_id', $validated['patient_profile_id']))
            ->when(isset($validated['assessment_type']), fn ($q) => $q->where('assessment_type', $validated['assessment_type']))
            ->when(isset($validated['status']), fn ($q) => $q->where('status', $validated['status']))
            ->when($keyword !== '', function ($q) use ($escaped): void {
                $q->where(function ($q) use ($escaped): void {
                    $q->whereHas('patientProfile', function ($sub) use ($escaped): void {
                        $sub->where('name', 'like', "%{$escaped}%")
                            ->orWhere('patient_id', 'like', "%{$escaped}%");
                    })->orWhere('assessment_no', 'like', "%{$escaped}%");
                });
            })
            ->orderByDesc('assessment_date')
            ->orderByDesc('id')
            ->paginate($perPage);

        return $this->paginatedResponse($paginator);
    }

    /**
     * 指定客户的评估记录列表。
     */
    public function patientIndex(Request $request, int $patientId): JsonResponse
    {
        PatientProfile::findOrFail($patientId);

        $validated = $request->validate([
            'assessment_type' => ['nullable', 'integer', Rule::in([1, 2, 3])],
            'status' => ['nullable', 'integer', Rule::in([0, 1])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 15);

        $paginator = PhysicalAssessment::query()
            ->with('patientProfile')
            ->where('patient_profile_id', $patientId)
            ->when(isset($validated['assessment_type']), fn ($q) => $q->where('assessment_type', $validated['assessment_type']))
            ->when(isset($validated['status']), fn ($q) => $q->where('status', $validated['status']))
            ->orderByDesc('assessment_date')
            ->orderByDesc('id')
            ->paginate($perPage);

        return $this->paginatedResponse($paginator);
    }

    /**
     * 单条评估完整详情（含解析后的 body_canvas_url，便于回显与二次标注）。
     */
    public function show(PhysicalAssessment $assessment): JsonResponse
    {
        $assessment->load('patientProfile');

        return ApiResponse::success((new AssessmentResource($assessment))->resolve());
    }

    /**
     * 为客户新建评估记录（支持草稿或已完成；支持文件或 Base64 传图）。
     */
    public function store(StoreAssessmentRequest $request, int $patientId): JsonResponse
    {
        $patient = PatientProfile::findOrFail($patientId);

        $assessment = $this->persist(new PhysicalAssessment(['patient_profile_id' => $patient->id]), $request);

        return ApiResponse::success(
            (new AssessmentResource($assessment->load('patientProfile')))->resolve(),
            '评估记录创建成功',
            201
        );
    }

    /**
     * 更新评估记录。兼容 PUT JSON 与 POST multipart（_method=PUT）。
     * 未传新画板时保留原 body_canvas_path；clear_body_canvas=true 时清空。
     */
    public function update(UpdateAssessmentRequest $request, PhysicalAssessment $assessment): JsonResponse
    {
        $assessment = $this->persist($assessment, $request);

        return ApiResponse::success(
            (new AssessmentResource($assessment->load('patientProfile')))->resolve(),
            '评估记录更新成功'
        );
    }

    /**
     * 康复成效对比聚合：同一客户 2–5 条评估记录，返回前端可直接渲染的分组对比数据。
     */
    public function compare(CompareAssessmentRequest $request, int $patientId): JsonResponse
    {
        PatientProfile::findOrFail($patientId);

        $ids = array_values(array_unique(array_map('intval', $request->input('assessment_ids'))));

        $records = PhysicalAssessment::query()
            ->with('patientProfile')
            ->where('patient_profile_id', $patientId)
            ->whereIn('id', $ids)
            ->get();

        if ($records->count() !== count($ids)) {
            return ApiResponse::error(422, '所选评估记录不全部属于该客户');
        }

        $result = $this->assessmentService->compare($records);

        return ApiResponse::success([
            'patient' => $result['patient'],
            'columns' => $result['columns'],
            'groups' => $result['groups'],
        ]);
    }

    /**
     * 统一保存逻辑（新建 / 更新共用），保证 Web 与 API 落库口径一致。
     * 模型 saving 钩子会进一步做 JSON 清洗与 BMI 自动计算。
     */
    private function persist(PhysicalAssessment $assessment, Request $request): PhysicalAssessment
    {
        $data = $request->validated();
        $service = $this->assessmentService;

        $assessment->assessment_type = $data['assessment_type'] ?? 1;
        $assessment->assessment_date = $data['assessment_date'] ?? now()->toDateString();
        $assessment->status = $data['status'] ?? 0;

        foreach (['height', 'weight', 'bmi', 'body_fat_rate', 'remark'] as $field) {
            if (array_key_exists($field, $data)) {
                $assessment->{$field} = $data[$field];
            }
        }

        if (array_key_exists('circumference', $data)) {
            $assessment->circumference = $data['circumference'];
        }
        if (array_key_exists('flexibility', $data)) {
            $assessment->flexibility = $data['flexibility'];
        }
        if (array_key_exists('posture_tags', $data)) {
            $assessment->posture_tags = $data['posture_tags'];
        }

        // 画板：文件优先于 Base64；均未传则不改动原值（编辑未换图时保留）。
        if ($request->hasFile('body_canvas_image')) {
            $assessment->body_canvas_path = $service->storeBodyCanvas($request->file('body_canvas_image'));
        } elseif (! empty($data['body_canvas_base64'])) {
            $assessment->body_canvas_path = $service->storeBodyCanvas($data['body_canvas_base64']);
        }

        if ($this->isTruthy($data['clear_body_canvas'] ?? null)) {
            $assessment->body_canvas_path = null;
        }

        $assessment->save();

        return $assessment;
    }

    /**
     * 兼容布尔与字符串形式的真值（JSON true / 表单 "true"/"1"/"on"）。
     */
    private function isTruthy(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 'true', 'on', 'yes'], true);
    }

    private function paginatedResponse(mixed $paginator): JsonResponse
    {
        $list = AssessmentResource::collection($paginator->getCollection())->resolve();

        return ApiResponse::success([
            'list' => $list,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }
}
