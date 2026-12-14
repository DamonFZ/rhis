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
     * 任意两条影像记录分屏对比。支持康复前/中/后及同类型不同日期记录。
     * 少于 2 条时返回 200 + can_compare=false，便于前端引导补拍。
     */
    public function compare(CompareImagingRequest $request, int $patientId): JsonResponse
    {
        $patient = PatientProfile::findOrFail($patientId);
        $records = $this->imagingService->recordsForPatient($patientId);
        $availableRecords = $this->imagingService->availableRecords($records);

        if ($records->count() < 2) {
            $count = $records->count();

            return ApiResponse::success([
                'can_compare' => false,
                'reason' => "该客户当前仅有 {$count} 条影像记录，至少需要 2 条记录才能进行对比",
                'patient' => [
                    'id' => $patient->id,
                    'name' => $patient->name,
                    'patient_id' => $patient->patient_id,
                ],
                'left_record' => null,
                'right_record' => null,
                'before_record' => null,
                'after_record' => null,
                'before' => null,
                'after' => null,
                'angles' => [],
                'videos' => [
                    'left' => null,
                    'right' => null,
                    'before' => null,
                    'after' => null,
                ],
                'available_records' => $availableRecords,
            ]);
        }

        $ids = $request->pairIds();
        $defaultPair = $this->imagingService->defaultPair($records);
        $byId = $records->keyBy('id');

        $left = $ids['left'] !== null ? $byId->get($ids['left']) : $defaultPair['left'];
        $right = $ids['right'] !== null ? $byId->get($ids['right']) : $defaultPair['right'];

        if (($ids['left'] !== null && ! $left) || ($ids['right'] !== null && ! $right)) {
            return ApiResponse::error(422, '所选影像记录不全部属于该客户');
        }

        // 只指定一侧时，若默认另一侧与其相同，则改取最早/最新的另一条，保证可对比。
        if ($ids['left'] !== null && $ids['right'] === null && $right && $left?->id === $right->id) {
            $right = $records->last(fn (ImagingRecord $record): bool => $record->id !== $left->id);
        }
        if ($ids['right'] !== null && $ids['left'] === null && $left && $left->id === $right?->id) {
            $left = $records->first(fn (ImagingRecord $record): bool => $record->id !== $right->id);
        }

        if (! $left || ! $right || $left->id === $right->id) {
            return ApiResponse::error(422, '请选择两条不同的影像记录进行对比');
        }

        $left->setRelation('patientProfile', $patient);
        $right->setRelation('patientProfile', $patient);

        return ApiResponse::success(
            $this->imagingService->compare($left, $right, $availableRecords)
        );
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
