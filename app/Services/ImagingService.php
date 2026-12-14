<?php

namespace App\Services;

use App\Models\ImagingRecord;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

class ImagingService
{
    public const RECORD_NO_PREFIX = 'IR';

    public const PHOTO_MAX_WIDTH = 1080;

    public const PHOTO_QUALITY = 50;

    public const PHOTO_STORAGE_DIR = 'imaging';

    public const VIDEO_STORAGE_DIR = 'imaging/videos';

    /** 步姿视频大小上限（KB）：50MB。 */
    public const VIDEO_MAX_KB = 51200;

    public const RECORD_TYPES = [
        1 => '康复前',
        2 => '康复后',
        3 => '康复中',
    ];

    /**
     * Web 端既有 6 视角键名与文案，顺序保持原样，禁止改动。
     *
     * @var array<string, string>
     */
    public const PHOTO_ANGLES = [
        'front' => '站姿正面',
        'forward_bending' => '站姿弯腰正面',
        'back' => '站姿背面',
        'left_side' => '站姿侧面',
        'right_side' => '侧面弯腰',
        'back_sitting' => '坐姿背面',
    ];

    /**
     * Web 对比页既有行顺序（不得调整，避免页面布局回归）。
     *
     * @var array<string, string>
     */
    public const WEB_PHOTO_LABELS = [
        'front' => '站姿正面',
        'back' => '站姿背面',
        'left_side' => '站姿侧面',
        'right_side' => '侧面弯腰',
        'forward_bending' => '站姿弯腰正面',
        'back_sitting' => '坐姿背面',
    ];

    /**
     * 移动端 SOP 与前后对比顺序：侧立、侧弯、正立、正弯、背立、坐姿。
     * 第 6 视角康复前为侧坐、康复后为背坐，存储键沿用 back_sitting。
     *
     * @var array<int, array{key: string, label: string, before_label: string, after_label: string}>
     */
    public const COMPARE_ANGLES = [
        ['key' => 'left_side', 'label' => '侧立', 'before_label' => '侧立', 'after_label' => '侧立'],
        ['key' => 'right_side', 'label' => '侧弯', 'before_label' => '侧弯', 'after_label' => '侧弯'],
        ['key' => 'front', 'label' => '正立', 'before_label' => '正立', 'after_label' => '正立'],
        ['key' => 'forward_bending', 'label' => '正弯', 'before_label' => '正弯', 'after_label' => '正弯'],
        ['key' => 'back', 'label' => '背立', 'before_label' => '背立', 'after_label' => '背立'],
        ['key' => 'back_sitting', 'label' => '坐姿', 'before_label' => '侧坐', 'after_label' => '背坐'],
    ];

    /** 第 6 视角可能出现的历史别名，仅用于读取兼容，不改变落库键。 */
    private const ANGLE_ALIASES = [
        'back_sitting' => ['side_sitting'],
    ];

    /**
     * 生成记录编号，格式与 Web 端原有逻辑完全一致：IR + YmdHis + 3 位随机数。
     */
    public function generateRecordNo(): string
    {
        return self::RECORD_NO_PREFIX.date('YmdHis').rand(100, 999);
    }

    /**
     * 压缩并保存单张标准视角照片：最大宽度 1080px、WebP、质量 50。
     * 路径规范与 Web 端一致：imaging/Y/m/d/<angle>_<random32>.webp。
     */
    public function storePhoto(UploadedFile $file, string $angle): string
    {
        $manager = new ImageManager(new Driver);
        $image = $manager->read($file->getRealPath());
        $image->scaleDown(width: self::PHOTO_MAX_WIDTH);
        $encoded = $image->toWebp(self::PHOTO_QUALITY);

        $safeAngle = array_key_exists($angle, self::PHOTO_ANGLES) ? $angle : 'photo';
        $path = self::PHOTO_STORAGE_DIR.'/'.date('Y/m/d').'/'.$safeAngle.'_'.Str::random(32).'.webp';

        Storage::disk('public')->put($path, $encoded->toString());

        return $path;
    }

    /**
     * 保存步姿视频到 imaging/videos/Y-m-d/，返回相对路径。
     * 大小与 MIME 由 FormRequest 校验。
     */
    public function storeVideo(UploadedFile $file): string
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, ['mp4', 'mov'], true)) {
            $extension = $file->getMimeType() === 'video/quicktime' ? 'mov' : 'mp4';
        }

        $directory = self::VIDEO_STORAGE_DIR.'/'.date('Y-m-d');
        $filename = Str::random(32).'.'.$extension;

        $file->storeAs($directory, $filename, 'public');

        return $directory.'/'.$filename;
    }

    /**
     * 将数据库中的相对路径解析为可直接访问的完整 URL。
     * 兼容完整 URL、/storage 前缀、storage/ 前缀及历史 imaging_videos 目录。
     */
    public function resolveUrl(?string $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $path) || str_starts_with($path, 'data:')) {
            return $path;
        }

        if (str_starts_with($path, '/')) {
            return url($path);
        }

        if (str_starts_with($path, 'storage/')) {
            return url('/'.$path);
        }

        if (str_starts_with($path, 'public/')) {
            $path = substr($path, strlen('public/'));
        }

        $url = Storage::disk('public')->url($path);

        return str_starts_with($url, '/') ? url($url) : $url;
    }

    /**
     * photo_urls 可能是数组、JSON 字符串或 null，统一为数组。
     *
     * @return array<string, mixed>
     */
    public function normalizePhotoUrls(mixed $photoUrls): array
    {
        if (is_array($photoUrls)) {
            return $photoUrls;
        }

        if (is_string($photoUrls) && $photoUrls !== '') {
            $decoded = json_decode($photoUrls, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    /**
     * 解析单条记录指定视角的完整图片 URL（兼容 JSON 字符串与历史别名）。
     */
    public function photoUrl(mixed $photoUrls, string $angle): ?string
    {
        $photos = $this->normalizePhotoUrls($photoUrls);
        $path = $this->photoPath($photos, $angle);

        return $this->resolveUrl(is_string($path) ? $path : null);
    }

    /**
     * 按标准视角返回照片列表（含完整 URL），第 6 视角按记录类型显示侧坐/背坐。
     *
     * @return array<int, array{key: string, label: string, path: ?string, url: ?string}>
     */
    public function photosForDisplay(mixed $photoUrls, ?int $recordType = null): array
    {
        $photos = $this->normalizePhotoUrls($photoUrls);
        $result = [];

        foreach (self::COMPARE_ANGLES as $angle) {
            $key = $angle['key'];
            $path = $this->photoPath($photos, $key);

            $label = $angle['label'];
            if ($key === 'back_sitting') {
                $label = match ($recordType) {
                    1 => $angle['before_label'],
                    2 => $angle['after_label'],
                    default => self::PHOTO_ANGLES[$key],
                };
            }

            $result[] = [
                'key' => $key,
                'label' => $label,
                'path' => $path,
                'url' => $this->resolveUrl(is_string($path) ? $path : null),
            ];
        }

        return $result;
    }

    /**
     * 前后/左右记录按 6 个标准视角一一对齐；第 6 视角兼容历史 side_sitting 键。
     * 业务已支持任意两条记录对比，before/after 命名仅为兼容旧版 Android。
     *
     * @param  array<int, array<string, mixed>>  $availableRecords
     * @return array<string, mixed>
     */
    public function compare(ImagingRecord $before, ImagingRecord $after, array $availableRecords = []): array
    {
        $beforePhotos = $this->normalizePhotoUrls($before->photo_urls);
        $afterPhotos = $this->normalizePhotoUrls($after->photo_urls);

        $angles = [];
        foreach (self::COMPARE_ANGLES as $angle) {
            $key = $angle['key'];
            $beforePath = $this->photoPath($beforePhotos, $key);
            $afterPath = $this->photoPath($afterPhotos, $key);

            $angles[] = [
                'key' => $key,
                'label' => $angle['label'],
                'before_label' => $angle['before_label'],
                'after_label' => $angle['after_label'],
                'left_label' => $angle['before_label'],
                'right_label' => $angle['after_label'],
                'before_path' => is_string($beforePath) ? $beforePath : null,
                'before_url' => $this->resolveUrl(is_string($beforePath) ? $beforePath : null),
                'after_path' => is_string($afterPath) ? $afterPath : null,
                'after_url' => $this->resolveUrl(is_string($afterPath) ? $afterPath : null),
                'left_path' => is_string($beforePath) ? $beforePath : null,
                'left_url' => $this->resolveUrl(is_string($beforePath) ? $beforePath : null),
                'right_path' => is_string($afterPath) ? $afterPath : null,
                'right_url' => $this->resolveUrl(is_string($afterPath) ? $afterPath : null),
            ];
        }

        $leftRecord = $this->comparisonRecord($before);
        $rightRecord = $this->comparisonRecord($after);

        return [
            'can_compare' => true,
            'reason' => null,
            'patient' => $before->patientProfile ? [
                'id' => $before->patientProfile->id,
                'name' => $before->patientProfile->name,
                'patient_id' => $before->patientProfile->patient_id,
            ] : null,
            'left_record' => $leftRecord,
            'right_record' => $rightRecord,
            'before_record' => $leftRecord,
            'after_record' => $rightRecord,
            // 旧版字段继续保留。
            'before' => $leftRecord,
            'after' => $rightRecord,
            'angles' => $angles,
            'videos' => [
                'left' => $this->resolveUrl($before->video_url),
                'right' => $this->resolveUrl($after->video_url),
                'before' => $this->resolveUrl($before->video_url),
                'after' => $this->resolveUrl($after->video_url),
            ],
            'available_records' => $availableRecords,
        ];
    }

    /**
     * 客户全部影像记录，按康复日期、id 升序，供前端任选两条。
     *
     * @return \Illuminate\Support\Collection<int, ImagingRecord>
     */
    public function recordsForPatient(int $patientId): \Illuminate\Support\Collection
    {
        return ImagingRecord::query()
            ->where('patient_profile_id', $patientId)
            ->orderBy('treatment_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * 可用于选择器的记录摘要。
     *
     * @return array<int, array<string, mixed>>
     */
    public function availableRecords(iterable $records): array
    {
        $result = [];

        foreach ($records as $record) {
            $photos = $this->normalizePhotoUrls($record->photo_urls);
            $photoCount = 0;
            foreach (array_keys(self::PHOTO_ANGLES) as $angle) {
                if (is_string($this->photoPath($photos, $angle))) {
                    $photoCount++;
                }
            }

            $result[] = [
                'id' => $record->id,
                'record_no' => $record->record_no,
                'record_type' => $record->record_type,
                'record_type_label' => self::RECORD_TYPES[$record->record_type] ?? (string) $record->record_type,
                'treatment_date' => $record->treatment_date?->toDateString(),
                'photo_count' => $photoCount,
                'has_video' => ! empty($record->video_url),
            ];
        }

        return $result;
    }

    /**
     * 任意两条记录的默认配对：
     * 1. 最早康复前 vs 最新康复后；
     * 2. 无康复后时：最早康复前 vs 最新康复中；
     * 3. 仍未命中：最早记录 vs 最新记录。
     *
     * @param  \Illuminate\Support\Collection<int, ImagingRecord>  $records  日期/id 升序
     * @return array{left: ImagingRecord, right: ImagingRecord}|null
     */
    public function defaultPair(\Illuminate\Support\Collection $records): ?array
    {
        if ($records->count() < 2) {
            return null;
        }

        $firstBefore = $records->firstWhere('record_type', 1);
        $latestAfter = $records->last(fn (ImagingRecord $record): bool => $record->record_type === 2);

        if ($firstBefore && $latestAfter && $firstBefore->id !== $latestAfter->id) {
            return ['left' => $firstBefore, 'right' => $latestAfter];
        }

        $latestDuring = $records->last(fn (ImagingRecord $record): bool => $record->record_type === 3);
        if ($firstBefore && $latestDuring && $firstBefore->id !== $latestDuring->id) {
            return ['left' => $firstBefore, 'right' => $latestDuring];
        }

        return ['left' => $records->first(), 'right' => $records->last()];
    }

    /**
     * 旧调用兼容：默认最新康复前 vs 最新康复后。
     *
     * @return array{before: ?ImagingRecord, after: ?ImagingRecord}
     */
    public function latestPair(int $patientId): array
    {
        $query = ImagingRecord::query()->where('patient_profile_id', $patientId);

        $before = (clone $query)
            ->where('record_type', 1)
            ->orderByDesc('treatment_date')
            ->orderByDesc('id')
            ->first();

        $after = (clone $query)
            ->where('record_type', 2)
            ->orderByDesc('treatment_date')
            ->orderByDesc('id')
            ->first();

        return ['before' => $before, 'after' => $after];
    }

    /**
     * @return array<string, mixed>
     */
    private function comparisonRecord(ImagingRecord $record): array
    {
        return [
            'id' => $record->id,
            'record_no' => $record->record_no,
            'record_type' => $record->record_type,
            'record_type_label' => self::RECORD_TYPES[$record->record_type] ?? (string) $record->record_type,
            'treatment_date' => $record->treatment_date?->toDateString(),
            'remark' => $record->remark,
            'video_path' => $record->video_url,
            'video_url' => $this->resolveUrl($record->video_url),
        ];
    }

    /**
     * @param  array<string, mixed>  $photos
     */
    private function photoPath(array $photos, string $key): mixed
    {
        if (isset($photos[$key]) && $photos[$key] !== '') {
            return $photos[$key];
        }

        foreach (self::ANGLE_ALIASES[$key] ?? [] as $alias) {
            if (isset($photos[$alias]) && $photos[$alias] !== '') {
                return $photos[$alias];
            }
        }

        return null;
    }
}
