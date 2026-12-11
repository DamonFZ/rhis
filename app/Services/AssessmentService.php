<?php

namespace App\Services;

use App\Models\PhysicalAssessment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

/**
 * 体态评估共享服务层。
 *
 * 集中管理：评估编号生成、BMI 计算、实景图谱图片压缩存储、
 * 结构化 JSON（围度/柔软度/体态标签）清洗校验、康复成效对比计算引擎。
 *
 * Web 端与移动端 API 均复用本服务，确保数据结构与计算口径 100% 一致。
 */
class AssessmentService
{
    /** 评估编号前缀。 */
    public const ASSESSMENT_NO_PREFIX = 'PA';

    /** 实景图谱压缩：最大宽度（px）。 */
    public const CANVAS_MAX_WIDTH = 800;

    /** 实景图谱压缩：WebP 质量（0-100）。 */
    public const CANVAS_QUALITY = 80;

    /** 实景图谱存储目录（public disk 相对路径）。 */
    public const CANVAS_STORAGE_DIR = 'assessments';

    /**
     * 基础体测字段（评估对比的宽表行来源）。
     * lower_is_better=true 表示数值下降为好转。
     *
     * @var array<string, array{label: string, unit: string|null, lower_is_better: bool}>
     */
    public const BASIC_FIELDS = [
        'height' => ['label' => '身高', 'unit' => 'cm', 'lower_is_better' => false],
        'weight' => ['label' => '体重', 'unit' => 'kg', 'lower_is_better' => true],
        'bmi' => ['label' => 'BMI', 'unit' => null, 'lower_is_better' => true],
        'body_fat_rate' => ['label' => '体脂率', 'unit' => '%', 'lower_is_better' => true],
    ];

    /**
     * 详细围度字段（Dot Notation: circumference.{key}）。
     *
     * @var array<string, string>
     */
    public const CIRCUMFERENCE_FIELDS = [
        'chest' => '胸围',
        'waist' => '腰围',
        'hip' => '臀围',
        'left_arm' => '左臂围',
        'right_arm' => '右臂围',
        'left_thigh' => '左大腿围',
        'right_thigh' => '右大腿围',
    ];

    /**
     * 柔软度字段（Dot Notation: flexibility.{key}）。
     *
     * @var array<string, string>
     */
    public const FLEXIBILITY_FIELDS = [
        'trunk' => '躯干',
        'hamstrings' => '腘绳肌',
        'iliopsoas' => '髂腰肌群',
        'quadriceps' => '股四头肌',
        'calf' => '小腿肌群',
        'shoulder_1' => '肩部1',
        'shoulder_2' => '肩部2',
    ];

    /** 柔软度可选项（单值）。 */
    public const FLEXIBILITY_OPTIONS = ['好', '一般', '差'];

    /**
     * 侧面体态字段（Dot Notation: posture_tags.{key}），多选数组。
     *
     * @var array<string, array{label: string, options: array<int, string>}>
     */
    public const POSTURE_SIDE_FIELDS = [
        'side_head' => ['label' => '头部', 'options' => ['中立位', '前引', '后仰']],
        'side_cervical' => ['label' => '颈椎', 'options' => ['中心轴', '过于前曲', '强直']],
        'side_scapula' => ['label' => '肩胛骨', 'options' => ['中立位', '内旋']],
        'side_thoracic' => ['label' => '胸椎', 'options' => ['中心轴', '过于后凸', '强直']],
        'side_lumbar' => ['label' => '腰椎', 'options' => ['中心轴', '过于前曲', '强直']],
        'side_pelvis' => ['label' => '骨盆', 'options' => ['中立位', '前倾', '后倾']],
        'side_knee' => ['label' => '膝关节', 'options' => ['中立位', '超伸']],
    ];

    /**
     * 背面体态字段（Dot Notation: posture_tags.{key}），多选数组。
     *
     * @var array<string, array{label: string, options: array<int, string>}>
     */
    public const POSTURE_BACK_FIELDS = [
        'back_cervical' => ['label' => '颈椎', 'options' => ['中立位', '前倾', '旋转']],
        'back_shoulder' => ['label' => '肩部', 'options' => ['中立位', '右高', '左高']],
        'back_scapula' => ['label' => '肩胛骨', 'options' => ['中立位', '前引', '后缩']],
        'back_thoracolumbar' => ['label' => '胸腰椎', 'options' => ['中立位', 'S形', 'C形']],
        'back_pelvis' => ['label' => '骨盆', 'options' => ['中立位', '右侧倾', '左侧倾']],
        'back_knee' => ['label' => '膝关节', 'options' => ['中立位', '膝外翻', '膝内翻']],
        'back_foot' => ['label' => '足弓', 'options' => ['有足弓', '扁平足', '高足弓']],
    ];

    /** 评估类型。 */
    public const ASSESSMENT_TYPES = [1 => '初评', 2 => '复评', 3 => '末评'];

    /** 评估状态。 */
    public const ASSESSMENT_STATUSES = [0 => '草稿', 1 => '已完成'];

    /**
     * 生成评估编号，格式与 Web 端原有逻辑完全一致：PA + YmdHis + 3位随机数。
     */
    public function generateAssessmentNo(): string
    {
        return self::ASSESSMENT_NO_PREFIX.date('YmdHis').rand(100, 999);
    }

    /**
     * 根据身高(cm)与体重(kg)计算 BMI，保留两位小数；身高无效时返回 null。
     */
    public function calculateBmi(mixed $heightCm, mixed $weightKg): ?float
    {
        if (! is_numeric($heightCm) || ! is_numeric($weightKg)) {
            return null;
        }

        $height = (float) $heightCm;
        $weight = (float) $weightKg;

        if ($height <= 0 || $weight <= 0) {
            return null;
        }

        $meters = $height / 100;

        return round($weight / ($meters * $meters), 2);
    }

    /**
     * 处理实景图谱图片：兼容 Base64 Data URL（Web/移动端画板）与 UploadedFile 文件上传。
     * 压缩管线：最大宽度 800px、WebP 格式、质量 80。
     *
     * 与 Web 端原有 dehydrate 行为保持一致：
     *  - 空值返回 null；
     *  - data:image 开头的 Base64 → 压缩后保存，返回相对路径；
     *  - 其余（已是相对路径或公开 URL）原样返回，保证编辑未换图时不覆盖。
     *
     * @param  UploadedFile|string|null  $input
     */
    public function storeBodyCanvas(mixed $input): ?string
    {
        if (blank($input)) {
            return null;
        }

        if ($input instanceof UploadedFile) {
            return $this->compressAndStoreCanvas($input->get());
        }

        if (! is_string($input)) {
            return null;
        }

        if (str_starts_with($input, 'data:image')) {
            $base64Data = explode(',', $input, 2)[1] ?? null;

            if (! $base64Data) {
                return null;
            }

            $decoded = base64_decode($base64Data, true);

            if ($decoded === false) {
                return null;
            }

            return $this->compressAndStoreCanvas($decoded);
        }

        // 已是相对路径或公开 URL：原样返回（编辑未换图时不覆盖原值）。
        return $input;
    }

    /**
     * 将图谱二进制内容压缩并保存到 public disk，返回相对路径。
     */
    private function compressAndStoreCanvas(string $contents): string
    {
        $manager = new ImageManager(new Driver);

        $encoded = $manager->read($contents)
            ->scaleDown(width: self::CANVAS_MAX_WIDTH)
            ->toWebp(self::CANVAS_QUALITY)
            ->toString();

        $fileName = 'canvas_'.Str::random(10).'_'.time().'.webp';
        $relativePath = self::CANVAS_STORAGE_DIR.'/'.$fileName;

        Storage::disk('public')->put($relativePath, $encoded);

        return $relativePath;
    }

    /**
     * 解析 body_canvas_path 为可直接访问的完整 URL：
     * 空值返回 null；data:image / http(s) 原样返回；否则用 public disk 生成 URL。
     */
    public function resolveBodyCanvasUrl(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        if (str_starts_with($path, 'data:image') || str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return Storage::disk('public')->url($path);
    }

    /**
     * 清洗与校验评估的结构化 JSON，使其键名和值格式与 Web 端 Dot Notation 存储结构 100% 一致。
     *
     * 规则：
     *  - circumference：仅保留 7 个允许键，值转为数值（空值丢弃）；
     *  - flexibility：仅保留 7 个允许键，值必须为合法选项否则置 null；
     *  - posture_tags：仅保留侧面 7 + 背面 7 共 14 个允许键，值为数组且仅保留合法选项；
     *  - bmi：当未显式传入（键不存在）且身高/体重有效时自动计算。
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function sanitizeAssessmentData(array $data): array
    {
        if (isset($data['circumference']) && is_array($data['circumference'])) {
            $circumference = [];
            foreach (self::CIRCUMFERENCE_FIELDS as $key => $label) {
                if (array_key_exists($key, $data['circumference'])) {
                    $value = $data['circumference'][$key];
                    if ($value !== null && $value !== '' && is_numeric($value)) {
                        // 保持调用方原始类型（Web 端为字符串），与 Dot Notation 存储结构 100% 一致。
                        $circumference[$key] = $value;
                    }
                }
            }
            $data['circumference'] = $circumference;
        }

        if (isset($data['flexibility']) && is_array($data['flexibility'])) {
            $flexibility = [];
            foreach (self::FLEXIBILITY_FIELDS as $key => $label) {
                if (array_key_exists($key, $data['flexibility'])) {
                    $value = $data['flexibility'][$key];
                    $flexibility[$key] = in_array($value, self::FLEXIBILITY_OPTIONS, true) ? $value : null;
                }
            }
            $data['flexibility'] = $flexibility;
        }

        if (isset($data['posture_tags']) && is_array($data['posture_tags'])) {
            $postureTags = [];
            foreach (self::postureFields() as $key => $meta) {
                if (array_key_exists($key, $data['posture_tags'])) {
                    $raw = $data['posture_tags'][$key];
                    $values = is_array($raw) ? $raw : ($raw === null || $raw === '' ? [] : [$raw]);
                    $postureTags[$key] = array_values(array_filter(
                        $values,
                        fn ($v) => is_string($v) && in_array($v, $meta['options'], true)
                    ));
                }
            }
            $data['posture_tags'] = $postureTags;
        }

        // 仅当调用方未提供 bmi 时才自动计算（Web 表单始终带 bmi 键，故 Web 行为不变）。
        if (! array_key_exists('bmi', $data)) {
            $bmi = $this->calculateBmi($data['height'] ?? null, $data['weight'] ?? null);
            if ($bmi !== null) {
                $data['bmi'] = $bmi;
            }
        }

        return $data;
    }

    /**
     * 康复成效对比计算引擎。
     *
     * 输入同一客户的 2–5 条评估记录，按 assessment_date 升序排列，
     * 输出列头与分组行数据，并计算首尾差值、趋势方向与定性变化结果。
     *
     * @param  iterable<int, PhysicalAssessment>|array<int, PhysicalAssessment>  $records
     * @return array<string, mixed>
     */
    public function compare(iterable $records): array
    {
        $collection = $records instanceof Collection ? $records : collect($records);

        $ordered = $collection->sortBy('assessment_date')->values();
        $first = $ordered->first();
        $last = $ordered->last();

        $columns = $ordered->map(function (PhysicalAssessment $record): array {
            return [
                'id' => $record->id,
                'assessment_no' => $record->assessment_no,
                'assessment_date' => optional($record->assessment_date)->toDateString(),
                'assessment_type' => $record->assessment_type,
                'assessment_type_label' => self::ASSESSMENT_TYPES[$record->assessment_type] ?? (string) $record->assessment_type,
                'body_canvas_url' => $this->resolveBodyCanvasUrl($record->body_canvas_path),
            ];
        })->all();

        $differences = $this->computeDifferences($first, $last);
        $groups = $this->buildComparisonGroups($ordered, $first, $last);

        return [
            'patient' => $first?->patientProfile ? [
                'id' => $first->patientProfile->id,
                'name' => $first->patientProfile->name,
                'patient_id' => $first->patientProfile->patient_id ?? null,
            ] : null,
            'columns' => $columns,
            'groups' => $groups,
            // 保留 Web 端原视图依赖的结构，确保零回归。
            'differences' => $differences,
        ];
    }

    /**
     * 计算首尾两条记录的差值（Web 端原 calculateDifferences 结构）。
     *
     * @return array<string, array<string, array<string, mixed>>>
     */
    private function computeDifferences(?PhysicalAssessment $first, ?PhysicalAssessment $last): array
    {
        $differences = [
            'basic' => [],
            'circumference' => [],
            'flexibility' => [],
            'posture_side' => [],
            'posture_back' => [],
        ];

        if (! $first || ! $last) {
            return $differences;
        }

        foreach (array_keys(self::BASIC_FIELDS) as $field) {
            $firstVal = $first->{$field} ?? 0;
            $lastVal = $last->{$field} ?? 0;
            $differences['basic'][$field] = [
                'first' => $firstVal,
                'last' => $lastVal,
                'delta' => (float) $lastVal - (float) $firstVal,
                'type' => 'numeric',
            ];
        }

        foreach (self::CIRCUMFERENCE_FIELDS as $field => $label) {
            $firstVal = $first->circumference[$field] ?? 0;
            $lastVal = $last->circumference[$field] ?? 0;
            $differences['circumference'][$field] = [
                'first' => $firstVal,
                'last' => $lastVal,
                'delta' => (float) $lastVal - (float) $firstVal,
                'type' => 'numeric',
            ];
        }

        foreach (self::FLEXIBILITY_FIELDS as $field => $label) {
            $firstVal = $first->flexibility[$field] ?? null;
            $lastVal = $last->flexibility[$field] ?? null;
            $differences['flexibility'][$field] = [
                'first' => $firstVal,
                'last' => $lastVal,
                'changed' => $firstVal !== $lastVal,
                'type' => 'qualitative',
            ];
        }

        foreach (self::POSTURE_SIDE_FIELDS as $field => $meta) {
            $firstVal = $first->posture_tags[$field] ?? [];
            $lastVal = $last->posture_tags[$field] ?? [];
            sort($firstVal);
            sort($lastVal);
            $differences['posture_side'][$field] = [
                'first' => $firstVal,
                'last' => $lastVal,
                'changed' => $firstVal !== $lastVal,
                'type' => 'qualitative',
            ];
        }

        foreach (self::POSTURE_BACK_FIELDS as $field => $meta) {
            $firstVal = $first->posture_tags[$field] ?? [];
            $lastVal = $last->posture_tags[$field] ?? [];
            sort($firstVal);
            sort($lastVal);
            $differences['posture_back'][$field] = [
                'first' => $firstVal,
                'last' => $lastVal,
                'changed' => $firstVal !== $lastVal,
                'type' => 'qualitative',
            ];
        }

        return $differences;
    }

    /**
     * 构建 API 直接可渲染的分组行数据（含各次值、首尾差值文本与趋势标记）。
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildComparisonGroups(Collection $ordered, ?PhysicalAssessment $first, ?PhysicalAssessment $last): array
    {
        $groups = [];

        $groups[] = [
            'key' => 'basic',
            'label' => '基础体测',
            'rows' => $this->numericRows($ordered, $first, $last, array_keys(self::BASIC_FIELDS), 'basic', self::BASIC_FIELDS),
        ];

        $groups[] = [
            'key' => 'circumference',
            'label' => '详细围度',
            'rows' => $this->circumferenceRows($ordered, $first, $last),
        ];

        $groups[] = [
            'key' => 'flexibility',
            'label' => '柔软度评估',
            'rows' => $this->flexibilityRows($ordered, $first, $last),
        ];

        $groups[] = [
            'key' => 'posture_side',
            'label' => '体态评估-侧面',
            'rows' => $this->postureRows($ordered, $first, $last, self::POSTURE_SIDE_FIELDS, 'posture_side'),
        ];

        $groups[] = [
            'key' => 'posture_back',
            'label' => '体态评估-背面',
            'rows' => $this->postureRows($ordered, $first, $last, self::POSTURE_BACK_FIELDS, 'posture_back'),
        ];

        return $groups;
    }

    /**
     * @param  array<int, string>  $keys
     * @param  array<string, array{label: string, unit: string|null, lower_is_better: bool}>  $meta
     * @return array<int, array<string, mixed>>
     */
    private function numericRows(Collection $ordered, ?PhysicalAssessment $first, ?PhysicalAssessment $last, array $keys, string $group, array $meta): array
    {
        $rows = [];

        foreach ($keys as $key) {
            $values = $ordered->map(fn (PhysicalAssessment $r) => $this->numericValue($r->{$key} ?? null))->all();
            $firstVal = $this->numericValue($first?->{$key} ?? null);
            $lastVal = $this->numericValue($last?->{$key} ?? null);
            $delta = $firstVal === null || $lastVal === null ? null : round($lastVal - $firstVal, 2);

            $rows[] = [
                'key' => $key,
                'label' => $meta[$key]['label'],
                'unit' => $meta[$key]['unit'],
                'values' => $values,
                'delta' => $delta,
                'delta_text' => $this->formatDeltaText($delta, $meta[$key]['unit']),
                'trend' => $this->numericTrend($delta, $meta[$key]['lower_is_better']),
                'changed' => $delta !== null && abs($delta) > 0.00001,
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function circumferenceRows(Collection $ordered, ?PhysicalAssessment $first, ?PhysicalAssessment $last): array
    {
        $rows = [];

        foreach (self::CIRCUMFERENCE_FIELDS as $key => $label) {
            $values = $ordered->map(fn (PhysicalAssessment $r) => $this->numericValue($r->circumference[$key] ?? null))->all();
            $firstVal = $this->numericValue($first?->circumference[$key] ?? null);
            $lastVal = $this->numericValue($last?->circumference[$key] ?? null);
            $delta = $firstVal === null || $lastVal === null ? null : round($lastVal - $firstVal, 2);

            $rows[] = [
                'key' => $key,
                'label' => $label,
                'unit' => 'cm',
                'values' => $values,
                'delta' => $delta,
                'delta_text' => $this->formatDeltaText($delta, 'cm'),
                'trend' => $this->numericTrend($delta, true),
                'changed' => $delta !== null && abs($delta) > 0.00001,
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function flexibilityRows(Collection $ordered, ?PhysicalAssessment $first, ?PhysicalAssessment $last): array
    {
        $rows = [];

        foreach (self::FLEXIBILITY_FIELDS as $key => $label) {
            $values = $ordered->map(fn (PhysicalAssessment $r) => $r->flexibility[$key] ?? null)->all();
            $firstVal = $first?->flexibility[$key] ?? null;
            $lastVal = $last?->flexibility[$key] ?? null;
            $changed = $firstVal !== $lastVal;

            $rows[] = [
                'key' => $key,
                'label' => $label,
                'unit' => null,
                'values' => $values,
                'delta' => null,
                'delta_text' => $changed ? '有变化' : '无变化',
                'trend' => $changed ? 'changed' : 'unchanged',
                'changed' => $changed,
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, array{label: string, options: array<int, string>}>  $fields
     * @return array<int, array<string, mixed>>
     */
    private function postureRows(Collection $ordered, ?PhysicalAssessment $first, ?PhysicalAssessment $last, array $fields, string $source): array
    {
        $rows = [];

        foreach ($fields as $key => $meta) {
            $values = $ordered->map(function (PhysicalAssessment $r) use ($key) {
                $val = $r->posture_tags[$key] ?? [];

                return is_array($val) ? array_values($val) : [];
            })->all();

            $firstVal = $first?->posture_tags[$key] ?? [];
            $lastVal = $last?->posture_tags[$key] ?? [];
            $firstArr = is_array($firstVal) ? $firstVal : [];
            $lastArr = is_array($lastVal) ? $lastVal : [];
            sort($firstArr);
            sort($lastArr);
            $changed = $firstArr !== $lastArr;

            $rows[] = [
                'key' => $key,
                'label' => $meta['label'],
                'unit' => null,
                'values' => $values,
                'delta' => null,
                'delta_text' => $changed ? '有变化' : '无变化',
                'trend' => $changed ? 'changed' : 'unchanged',
                'changed' => $changed,
            ];
        }

        return $rows;
    }

    private function numericValue(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? round((float) $value, 2) : null;
    }

    /**
     * 数值型差值文本，如 "-2.50 cm"、"+1.00 kg"、"无变化"。
     */
    private function formatDeltaText(?float $delta, ?string $unit): string
    {
        if ($delta === null) {
            return '无变化';
        }

        if (abs($delta) < 0.00001) {
            return '无变化';
        }

        $sign = $delta > 0 ? '+' : '';
        $formatted = $sign.number_format($delta, 2);

        return $unit ? "{$formatted} {$unit}" : $formatted;
    }

    /**
     * 数值趋势方向：lower_is_better 时下降 improved / 上升 worsened；
     * 非 lower_is_better（如身高）只区分 changed / unchanged。
     */
    private function numericTrend(?float $delta, bool $lowerIsBetter): string
    {
        if ($delta === null || abs($delta) < 0.00001) {
            return 'unchanged';
        }

        if (! $lowerIsBetter) {
            return 'changed';
        }

        return $delta < 0 ? 'improved' : 'worsened';
    }

    /**
     * 合并侧面与背面体态字段定义（供清洗与字典复用）。
     *
     * @return array<string, array{label: string, options: array<int, string>}>
     */
    public static function postureFields(): array
    {
        return self::POSTURE_SIDE_FIELDS + self::POSTURE_BACK_FIELDS;
    }

    /**
     * 评估表单完整字典（键名、中文名、单位、选项），供 dictionaries/init 复用，避免与表单漂移。
     *
     * @return array<string, mixed>
     */
    public function dictionary(): array
    {
        $flexOptions = self::FLEXIBILITY_OPTIONS;

        return [
            'assessment_types' => array_map(
                fn ($value, $label) => ['value' => $value, 'label' => $label],
                array_keys(self::ASSESSMENT_TYPES),
                array_values(self::ASSESSMENT_TYPES)
            ),
            'statuses' => array_map(
                fn ($value, $label) => ['value' => $value, 'label' => $label],
                array_keys(self::ASSESSMENT_STATUSES),
                array_values(self::ASSESSMENT_STATUSES)
            ),
            'basic_measurements' => array_map(
                fn ($key, $meta) => ['key' => $key, 'label' => $meta['label'], 'unit' => $meta['unit']],
                array_keys(self::BASIC_FIELDS),
                array_values(self::BASIC_FIELDS)
            ),
            'circumference' => [
                'unit' => 'cm',
                'fields' => array_map(
                    fn ($key, $label) => ['key' => $key, 'label' => $label],
                    array_keys(self::CIRCUMFERENCE_FIELDS),
                    array_values(self::CIRCUMFERENCE_FIELDS)
                ),
            ],
            'flexibility' => [
                'options' => $flexOptions,
                'fields' => array_map(
                    fn ($key, $label) => ['key' => $key, 'label' => $label, 'options' => $flexOptions],
                    array_keys(self::FLEXIBILITY_FIELDS),
                    array_values(self::FLEXIBILITY_FIELDS)
                ),
            ],
            'posture_tags' => [
                'multiple' => true,
                'views' => [
                    [
                        'view' => 'side',
                        'label' => '体态评估-侧面',
                        'fields' => array_map(
                            fn ($key, $meta) => ['key' => $key, 'label' => $meta['label'], 'options' => $meta['options']],
                            array_keys(self::POSTURE_SIDE_FIELDS),
                            array_values(self::POSTURE_SIDE_FIELDS)
                        ),
                    ],
                    [
                        'view' => 'back',
                        'label' => '体态评估-背面',
                        'fields' => array_map(
                            fn ($key, $meta) => ['key' => $key, 'label' => $meta['label'], 'options' => $meta['options']],
                            array_keys(self::POSTURE_BACK_FIELDS),
                            array_values(self::POSTURE_BACK_FIELDS)
                        ),
                    ],
                ],
            ],
        ];
    }
}
