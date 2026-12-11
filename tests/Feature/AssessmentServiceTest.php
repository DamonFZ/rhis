<?php

namespace Tests\Feature;

use App\Models\PatientProfile;
use App\Models\PhysicalAssessment;
use App\Services\AssessmentService;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AssessmentServiceTest extends TestCase
{
    private function service(): AssessmentService
    {
        return app(AssessmentService::class);
    }

    public function test_generate_assessment_no_format(): void
    {
        $no = $this->service()->generateAssessmentNo();

        $this->assertStringStartsWith('PA', $no);
        $this->assertSame(19, strlen($no)); // PA(2) + YmdHis(14) + 3 位随机
    }

    public function test_calculate_bmi(): void
    {
        $this->assertSame(22.49, $this->service()->calculateBmi(170, 65));
        $this->assertNull($this->service()->calculateBmi(null, 65));
        $this->assertNull($this->service()->calculateBmi(170, 0));
    }

    public function test_sanitize_is_noop_for_valid_web_shaped_data(): void
    {
        $input = [
            'height' => '170',
            'weight' => '65',
            'bmi' => null, // Web 端空字段会传 null，不应被自动覆盖
            'body_fat_rate' => '20',
            'circumference' => ['chest' => '95', 'waist' => '80', 'hip' => '96', 'left_arm' => '28', 'right_arm' => '28', 'left_thigh' => '52', 'right_thigh' => '52'],
            'flexibility' => ['trunk' => '好', 'hamstrings' => '一般', 'iliopsoas' => '差', 'quadriceps' => '好', 'calf' => '一般', 'shoulder_1' => '差', 'shoulder_2' => '好'],
            'posture_tags' => [
                'side_head' => ['中立位'],
                'side_cervical' => ['中心轴'],
                'side_scapula' => ['中立位'],
                'side_thoracic' => ['中心轴'],
                'side_lumbar' => ['中心轴'],
                'side_pelvis' => ['中立位'],
                'side_knee' => ['中立位'],
                'back_cervical' => ['中立位'],
                'back_shoulder' => ['中立位'],
                'back_scapula' => ['中立位'],
                'back_thoracolumbar' => ['中立位'],
                'back_pelvis' => ['中立位'],
                'back_knee' => ['中立位'],
                'back_foot' => ['有足弓'],
            ],
        ];

        $out = $this->service()->sanitizeAssessmentData($input);

        // bmi 键存在（即使为 null）→ 不自动计算，Web 行为不变
        $this->assertArrayHasKey('bmi', $out);
        $this->assertNull($out['bmi']);

        // Web 端传入的基础体测与围度值保持原始类型不变（零回归）
        $this->assertSame('170', $out['height']);
        $this->assertSame('65', $out['weight']);
        $this->assertSame('95', $out['circumference']['chest']);
        $this->assertSame('好', $out['flexibility']['trunk']);
        $this->assertSame(['中立位'], $out['posture_tags']['side_head']);
    }

    public function test_sanitize_strips_invalid_keys_and_auto_computes_bmi_when_absent(): void
    {
        $out = $this->service()->sanitizeAssessmentData([
            'height' => '170',
            'weight' => '65', // 没有传 bmi
            'circumference' => ['chest' => '95', 'evil' => '666'],
            'flexibility' => ['trunk' => '好', 'evil' => 'x'],
            'posture_tags' => ['side_head' => ['前引'], 'evil' => ['x']],
            'extra_garbage' => 'should be removed',
        ]);

        $this->assertSame(22.49, $out['bmi']); // 缺省时自动计算
        $this->assertArrayNotHasKey('evil', $out['circumference']);
        $this->assertArrayNotHasKey('evil', $out['flexibility']);
        $this->assertArrayNotHasKey('evil', $out['posture_tags']);
        $this->assertSame('95', $out['circumference']['chest']);
    }

    public function test_store_body_canvas_from_base64_writes_webp(): void
    {
        $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $path = $this->service()->storeBodyCanvas('data:image/png;base64,'.$png);

        try {
            $this->assertNotNull($path);
            $this->assertStringStartsWith('assessments/canvas_', $path);
            $this->assertStringEndsWith('.webp', $path);
            $this->assertTrue(Storage::disk('public')->exists($path));
        } finally {
            Storage::disk('public')->delete($path);
        }
    }

    public function test_store_body_canvas_blank_returns_null(): void
    {
        $this->assertNull($this->service()->storeBodyCanvas(null));
        $this->assertNull($this->service()->storeBodyCanvas(''));
    }

    public function test_store_body_canvas_preserves_existing_path(): void
    {
        // 编辑时未改画板：传入的 URL / 相对路径原样保留
        $this->assertSame('assessments/canvas_abc.webp', $this->service()->storeBodyCanvas('assessments/canvas_abc.webp'));
    }

    public function test_compare_structure_and_trends(): void
    {
        $patient = (new PatientProfile)->forceFill(['id' => 1, 'name' => '测试客户', 'patient_id' => 'P001']);

        $a1 = new PhysicalAssessment([
            'patient_profile_id' => 1,
            'assessment_no' => 'PA00000000000001',
            'assessment_date' => '2026-01-01',
            'assessment_type' => 1,
            'height' => 170,
            'weight' => 80,
            'bmi' => 27.68,
            'body_fat_rate' => 25,
            'circumference' => ['chest' => 100, 'waist' => 90, 'hip' => 100, 'left_arm' => 30, 'right_arm' => 30, 'left_thigh' => 55, 'right_thigh' => 55],
            'flexibility' => ['trunk' => '差', 'hamstrings' => '差', 'iliopsoas' => '一般', 'quadriceps' => '好', 'calf' => '一般', 'shoulder_1' => '好', 'shoulder_2' => '差'],
            'posture_tags' => [
                'side_head' => ['前引'], 'side_cervical' => ['过于前曲'], 'side_scapula' => ['内旋'], 'side_thoracic' => ['过于后凸'],
                'side_lumbar' => ['过于前曲'], 'side_pelvis' => ['前倾'], 'side_knee' => ['超伸'],
                'back_cervical' => ['旋转'], 'back_shoulder' => ['右高'], 'back_scapula' => ['前引'], 'back_thoracolumbar' => ['C形'],
                'back_pelvis' => ['右侧倾'], 'back_knee' => ['膝外翻'], 'back_foot' => ['扁平足'],
            ],
            'status' => 1,
        ]);
        $a1->forceFill(['id' => 1])->setRelation('patientProfile', $patient);

        $a2 = new PhysicalAssessment([
            'patient_profile_id' => 1,
            'assessment_no' => 'PA00000000000002',
            'assessment_date' => '2026-02-01',
            'assessment_type' => 2,
            'height' => 170, // 不变
            'weight' => 75, // 下降 → 好转
            'bmi' => 25.95,
            'body_fat_rate' => 22,
            'circumference' => ['chest' => 98, 'waist' => 85, 'hip' => 99, 'left_arm' => 29, 'right_arm' => 29, 'left_thigh' => 53, 'right_thigh' => 53],
            'flexibility' => ['trunk' => '好', 'hamstrings' => '差', 'iliopsoas' => '一般', 'quadriceps' => '好', 'calf' => '一般', 'shoulder_1' => '好', 'shoulder_2' => '差'],
            'posture_tags' => [
                'side_head' => ['中立位'], 'side_cervical' => ['中心轴'], 'side_scapula' => ['内旋'], 'side_thoracic' => ['过于后凸'],
                'side_lumbar' => ['过于前曲'], 'side_pelvis' => ['前倾'], 'side_knee' => ['超伸'],
                'back_cervical' => ['旋转'], 'back_shoulder' => ['右高'], 'back_scapula' => ['前引'], 'back_thoracolumbar' => ['C形'],
                'back_pelvis' => ['右侧倾'], 'back_knee' => ['膝外翻'], 'back_foot' => ['扁平足'],
            ],
            'status' => 1,
        ]);
        $a2->forceFill(['id' => 2])->setRelation('patientProfile', $patient);

        $result = $this->service()->compare([$a2, $a1]); // 故意乱序传入，验证按日期升序排列

        // 列头按日期升序
        $this->assertSame([1, 2], array_column($result['columns'], 'id'));
        $this->assertCount(5, $result['groups']);

        $groups = collect($result['groups'])->keyBy('key');

        // 基础体测：体重下降 → improved
        $weight = collect($groups['basic']['rows'])->firstWhere('key', 'weight');
        $this->assertSame([80.0, 75.0], $weight['values']);
        $this->assertSame(-5.0, $weight['delta']);
        $this->assertSame('-5.00 kg', $weight['delta_text']);
        $this->assertSame('improved', $weight['trend']);
        $this->assertTrue($weight['changed']);

        // 身高不变 → unchanged
        $height = collect($groups['basic']['rows'])->firstWhere('key', 'height');
        $this->assertSame('unchanged', $height['trend']);
        $this->assertFalse($height['changed']);

        // 围度腰围下降 → improved
        $waist = collect($groups['circumference']['rows'])->firstWhere('key', 'waist');
        $this->assertSame('improved', $waist['trend']);
        $this->assertSame('-5.00 cm', $waist['delta_text']);

        // 柔软度：躯干由差→好 → changed
        $trunk = collect($groups['flexibility']['rows'])->firstWhere('key', 'trunk');
        $this->assertSame('changed', $trunk['trend']);
        $this->assertTrue($trunk['changed']);

        // 侧面头部由前引→中立位 → changed
        $sideHead = collect($groups['posture_side']['rows'])->firstWhere('key', 'side_head');
        $this->assertSame('changed', $sideHead['trend']);

        // 背面肩部不变 → unchanged
        $backShoulder = collect($groups['posture_back']['rows'])->firstWhere('key', 'back_shoulder');
        $this->assertSame('unchanged', $backShoulder['trend']);
        $this->assertFalse($backShoulder['changed']);

        // Web 端视图依赖的 legacy 结构必须保留
        $legacy = $result['differences'];
        $this->assertArrayHasKey('basic', $legacy);
        $this->assertArrayHasKey('circumference', $legacy);
        $this->assertArrayHasKey('flexibility', $legacy);
        $this->assertArrayHasKey('posture_side', $legacy);
        $this->assertArrayHasKey('posture_back', $legacy);
        $this->assertSame(-5.0, $legacy['basic']['weight']['delta']);
        $this->assertTrue($legacy['flexibility']['trunk']['changed']);
    }

    public function test_dictionary_complete(): void
    {
        $dict = $this->service()->dictionary();

        $this->assertSame(['好', '一般', '差'], $dict['flexibility']['options']);
        $this->assertCount(7, $dict['circumference']['fields']);
        $this->assertCount(7, $dict['flexibility']['fields']);
        $this->assertCount(2, $dict['posture_tags']['views']);

        $side = collect($dict['posture_tags']['views'])->firstWhere('view', 'side');
        $back = collect($dict['posture_tags']['views'])->firstWhere('view', 'back');
        $this->assertCount(7, $side['fields']);
        $this->assertCount(7, $back['fields']);

        // 与表单规范的键名完全一致
        $this->assertSame('side_head', $side['fields'][0]['key']);
        $this->assertSame('back_foot', $back['fields'][6]['key']);
        $this->assertContains(['value' => 0, 'label' => '草稿'], $dict['statuses']);
    }
}
