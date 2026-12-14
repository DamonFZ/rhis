<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CompareImagingRequest;
use App\Http\Requests\Api\V1\StoreImagingRecordRequest;
use App\Http\Resources\Api\V1\ImagingRecordResource;
use App\Models\ImagingRecord;
use App\Models\PatientProfile;
use App\Services\ImagingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

class ImagingController extends Controller
{
    public function __construct(private readonly ImagingService $imagingService) {}

    /**
     * 全局近期影像记录分页列表。
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'patient_profile_id' => ['nullable', 'integer', 'min:1'],
            'record_type' => ['nullable', 'integer', Rule::in(array_keys(ImagingService::RECORD_TYPES))],
            'keyword' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 15);
        $keyword = trim((string) ($validated['keyword'] ?? ''));
        $escaped = addcslashes($keyword, '%_\\');

        $paginator = ImagingRecord::query()
            ->with('patientProfile')
            ->when(! empty($validated['patient_profile_id']), fn ($q) => $q->where('patient_profile_id', $validated['patient_profile_id']))
            ->when(isset($validated['record_type']), fn ($q) => $q->where('record_type', $validated['record_type']))
            ->when($keyword !== '', function ($q) use ($escaped): void {
                $q->where(function ($q) use ($escaped): void {
                    $q->whereHas('patientProfile', function ($sub) use ($escaped): void {
                        $sub->where('name', 'like', "%{$escaped}%")
                            ->orWhere('patient_id', 'like', "%{$escaped}%");
                    })->orWhere('record_no', 'like', "%{$escaped}%");
                });
            })
            ->orderByDesc('treatment_date')
            ->orderByDesc('id')
            ->paginate($perPage);

        return $this->paginatedResponse($paginator);
    }

    /**
     * 指定客户的全部影像记录（分页），并附康复前/后/中分组计数。
     */
    public function patientIndex(Request $request, int $patientId): JsonResponse
    {
        PatientProfile::findOrFail($patientId);

        $validated = $request->validate([
            'record_type' => ['nullable', 'integer', Rule::in(array_keys(ImagingService::RECORD_TYPES))],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 15);

        $baseQuery = ImagingRecord::query()->where('patient_profile_id', $patientId);
        $counts = [
            'before' => (clone $baseQuery)->where('record_type', 1)->count(),
            'after' => (clone $baseQuery)->where('record_type', 2)->count(),
            'during' => (clone $baseQuery)->where('record_type', 3)->count(),
            'total' => (clone $baseQuery)->count(),
        ];

        $paginator = $baseQuery
            ->with('patientProfile')
            ->when(isset($validated['record_type']), fn ($q) => $q->where('record_type', $validated['record_type']))
            ->orderByDesc('treatment_date')
            ->orderByDesc('id')
            ->paginate($perPage);

        return ApiResponse::success([
            'list' => ImagingRecordResource::collection($paginator->getCollection())->resolve(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
            'counts' => $counts,
        ]);
    }

    /**
     * 单条影像记录完整详情（含标准视角照片与视频完整 URL）。
     */
    public function show(ImagingRecord $imaging): JsonResponse
    {
        $imaging->load('patientProfile');

        return ApiResponse::success((new ImagingRecordResource($imaging))->resolve());
    }

    /**
     * 创建影像记录。允许照片分视角、分次补充，不因缺少某张图阻塞保存。
     */
    public function store(StoreImagingRecordRequest $request, int $patientId): JsonResponse
    {
        $patient = PatientProfile::findOrFail($patientId);

        $record = new ImagingRecord([
            'patient_profile_id' => $patient->id,
            'record_no' => $this->imagingService->generateRecordNo(),
        ]);

        $record = $this->persist($record, $request);

        return ApiResponse::success(
            (new ImagingRecordResource($record->load('patientProfile')))->resolve(),
            '影像记录创建成功',
            201
        );
    }

    /**
     * 更新影像记录。未传的视角照片与原视频保留；支持单视角替换与显式清空。
     */
    public function update(StoreImagingRecordRequest $request, ImagingRecord $imaging): JsonResponse
    {
        $imaging = $this->persist($imaging, $request);

        return ApiResponse::success(
            (new ImagingRecordResource($imaging->load('patientProfile')))->resolve(),
            '影像记录更新成功'
        );
    }

    /**
     * 康复前后 6 视角分屏对比。未传 before_id/after_id 时自动取最新一对。
     */
    public function compare(CompareImagingRequest $request, int $patientId): JsonResponse
    {
        $patient = PatientProfile::findOrFail($patientId);
        $validated = $request->validated();

        if (! empty($validated['before_id']) || ! empty($validated['after_id'])) {
            $before = isset($validated['before_id'])
                ? ImagingRecord::query()->where('patient_profile_id', $patientId)->find($validated['before_id'])
                : null;
            $after = isset($validated['after_id'])
                ? ImagingRecord::query()->where('patient_profile_id', $patientId)->find($validated['after_id'])
                : null;

            if (($before === null && isset($validated['before_id'])) || ($after === null && isset($validated['after_id']))) {
                return ApiResponse::error(422, '所选影像记录不全部属于该客户');
            }

            $latest = $this->imagingService->latestPair($patientId);
            $before ??= $latest['before'];
            $after ??= $latest['after'];
        } else {
            $latest = $this->imagingService->latestPair($patientId);
            $before = $latest['before'];
            $after = $latest['after'];
        }

        if (! $before || ! $after) {
            return ApiResponse::error(422, '该客户缺少可对比的康复前或康复后影像记录');
        }

        if ($before->id === $after->id) {
            return ApiResponse::error(422, '康复前与康复后不能是同一条记录');
        }

        $before->setRelation('patientProfile', $patient);
        $after->setRelation('patientProfile', $patient);

        return ApiResponse::success($this->imagingService->compare($before, $after));
    }

    private function persist(ImagingRecord $record, StoreImagingRecordRequest $request): ImagingRecord
    {
        $data = $request->validated();
        $service = $this->imagingService;

        if (array_key_exists('record_type', $data) && $data['record_type'] !== null) {
            $record->record_type = (int) $data['record_type'];
        } elseif (! $record->exists) {
            $record->record_type = 1;
        }

        if (! empty($data['treatment_date'])) {
            $record->treatment_date = $data['treatment_date'];
        } elseif (! $record->exists) {
            $record->treatment_date = now()->toDateString();
        }

        if (array_key_exists('remark', $data)) {
            $record->remark = $data['remark'];
        }

        $photos = $service->normalizePhotoUrls($record->photo_urls);

        foreach (array_keys(ImagingService::PHOTO_ANGLES) as $angle) {
            $file = $request->file("photos.{$angle}");
            if ($file instanceof UploadedFile) {
                $photos[$angle] = $service->storePhoto($file, $angle);
            }
        }

        foreach ((array) ($data['clear_photos'] ?? []) as $angle) {
            unset($photos[$angle]);
        }

        $record->photo_urls = $photos === [] ? null : $photos;

        if ($request->hasFile('video')) {
            $record->video_url = $service->storeVideo($request->file('video'));
        }

        if ($this->isTruthy($data['clear_video'] ?? null)) {
            $record->video_url = null;
        }

        $record->save();

        return $record;
    }

    private function isTruthy(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 'true', 'on', 'yes'], true);
    }

    private function paginatedResponse(mixed $paginator): JsonResponse
    {
        return ApiResponse::success([
            'list' => ImagingRecordResource::collection($paginator->getCollection())->resolve(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }
}
