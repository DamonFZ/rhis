<?php

namespace Tests\Feature\Api\V1;

use App\Models\PatientProfile;
use App\Models\PhysicalAssessment;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class AssessmentApiTest extends Phase1ApiTestCase
{
    private const PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createPatientProfilesTable();
        $this->createPhysicalAssessmentsTable();

        Storage::fake('public');

        $this->token = $this->authenticatePad($this->createApiUser());
    }

    public function test_global_index_filters_sorts_and_includes_patient_brief(): void
    {
        $patientA = PatientProfile::create(['patient_id' => 'LS-A-001', 'name' => '王客户']);
        $patientB = PatientProfile::create(['patient_id' => 'LS-B-001', 'name' => '赵客户']);

        $a1 = $this->createAssessment($patientA, ['assessment_no' => 'PA-GLB-001', 'assessment_date' => '2026-02-01', 'assessment_type' => 2, 'status' => 1]);
        $this->createAssessment($patientB, ['assessment_no' => 'PA-GLB-002', 'assessment_date' => '2026-03-01', 'assessment_type' => 1, 'status' => 0]);
        $this->createAssessment($patientA, ['assessment_no' => 'PA-GLB-003', 'assessment_date' => '2026-01-01', 'assessment_type' => 1, 'status' => 1]);

        // 默认按日期倒序
        $this->getJson('/api/v1/assessments')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 3)
            ->assertJsonPath('data.list.0.assessment_no', 'PA-GLB-002')
            ->assertJsonPath('data.list.0.patient.id', $patientB->id)
            ->assertJsonPath('data.list.0.patient.name', '赵客户')
            ->assertJsonPath('data.list.0.patient.patient_id', 'LS-B-001');

        // 按客户筛选
        $this->getJson('/api/v1/assessments?patient_profile_id='.$patientA->id)
            ->assertJsonPath('data.pagination.total', 2);

        // 按类型 + 状态筛选
        $this->getJson('/api/v1/assessments?assessment_type=2')
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.list.0.id', $a1->id);
        $this->getJson('/api/v1/assessments?status=0')
            ->assertJsonPath('data.pagination.total', 1);

        // 关键词：客户姓名 / 客户编号 / 评估编号
        $this->getJson('/api/v1/assessments?keyword=王客户')
            ->assertJsonPath('data.pagination.total', 2);
        $this->getJson('/api/v1/assessments?keyword=LS-B-001')
            ->assertJsonPath('data.pagination.total', 1);
        $this->getJson('/api/v1/assessments?keyword=PA-GLB-001')
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.list.0.id', $a1->id);
    }

    public function test_patient_index_scoped_and_desc_sorted(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-PI-001', 'name' => '列表客户']);
        $other = PatientProfile::create(['patient_id' => 'LS-PI-002', 'name' => '其他客户']);

        $this->createAssessment($patient, ['assessment_no' => 'PA-PI-001', 'assessment_date' => '2026-01-10', 'assessment_type' => 1, 'status' => 1]);
        $this->createAssessment($patient, ['assessment_no' => 'PA-PI-002', 'assessment_date' => '2026-02-10', 'assessment_type' => 2, 'status' => 1]);
        $this->createAssessment($other, ['assessment_no' => 'PA-PI-003', 'assessment_date' => '2026-02-10', 'assessment_type' => 1, 'status' => 1]);

        $this->getJson('/api/v1/patients/'.$patient->id.'/assessments')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.list.0.assessment_no', 'PA-PI-002'); // 倒序

        $this->getJson('/api/v1/patients/'.$patient->id.'/assessments?assessment_type=1')
            ->assertJsonPath('data.pagination.total', 1);
    }

    public function test_show_returns_full_detail_with_canvas_url(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-SHOW-1', 'name' => '详情客户']);
        $assessment = $this->createAssessment($patient, [
            'assessment_no' => 'PA-SHOW-001',
            'height' => 170,
            'weight' => 65,
            'circumference' => ['chest' => 95, 'waist' => 80],
            'body_canvas_path' => null,
        ]);

        $this->getJson('/api/v1/assessments/'.$assessment->id)
            ->assertOk()
            ->assertJsonPath('data.id', $assessment->id)
            ->assertJsonPath('data.assessment_no', 'PA-SHOW-001')
            ->assertJsonPath('data.patient.name', '详情客户')
            ->assertJsonPath('data.circumference.chest', 95)
            ->assertJsonPath('data.body_canvas_url', null);
    }

    public function test_store_draft_with_base64_canvas_auto_computes_bmi(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-NEW-1', 'name' => '新建客户']);

        $response = $this->postJson('/api/v1/patients/'.$patient->id.'/assessments', [
            'assessment_type' => 1,
            'assessment_date' => '2026-04-01',
            'status' => 0, // 草稿
            'height' => 170,
            'weight' => 65,
            'body_canvas_base64' => 'data:image/png;base64,'.self::PNG_BASE64,
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 0)
            ->assertJsonPath('data.bmi', '22.49') // 未传 bmi → 自动计算（decimal 以字符串返回）
            ->assertJsonPath('data.assessment_type_label', '初评')
            ->assertJsonPath('data.patient.id', $patient->id);

        $assessmentNo = $response->json('data.assessment_no');
        $this->assertStringStartsWith('PA', $assessmentNo);

        $canvasPath = $response->json('data.body_canvas_path');
        $this->assertNotNull($canvasPath);
        $this->assertTrue(Storage::disk('public')->exists($canvasPath));
        $this->assertStringEndsWith('.webp', $canvasPath);

        // 落库校验：数据被正确清洗持久化
        $record = PhysicalAssessment::findOrFail($response->json('data.id'));
        $this->assertSame($patient->id, $record->patient_profile_id);
        $this->assertSame(22.49, (float) $record->bmi);
        $this->assertNotNull($record->body_canvas_path);
    }

    public function test_store_with_uploaded_file_canvas(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-NEW-2', 'name' => '文件客户']);
        $file = UploadedFile::fake()->image('canvas.png', 100, 100);

        $response = $this->call(
            'POST',
            '/api/v1/patients/'.$patient->id.'/assessments',
            ['assessment_type' => 3, 'status' => 1],
            [],
            ['body_canvas_image' => $file],
            ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$this->token]
        )->assertStatus(201);

        $canvasPath = $response->json('data.body_canvas_path');
        $this->assertNotNull($canvasPath);
        $this->assertTrue(Storage::disk('public')->exists($canvasPath));
        $this->assertSame(1, (int) $response->json('data.status'));
    }

    public function test_store_rejects_invalid_flexibility_value(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-VAL-1', 'name' => '校验客户']);

        $this->postJson('/api/v1/patients/'.$patient->id.'/assessments', [
            'assessment_type' => 1,
            'flexibility' => ['trunk' => '超级差'], // 不在选项中
        ])->assertStatus(422)->assertJsonValidationErrors(['flexibility.trunk'], 'data.errors');
    }

    public function test_update_without_canvas_preserves_existing_path(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-UP-1', 'name' => '保留客户']);
        $assessment = $this->createAssessment($patient, [
            'assessment_no' => 'PA-UP-001',
            'body_canvas_path' => 'assessments/existing_canvas.webp',
            'remark' => '原备注',
        ]);

        // 仅更新备注，不传画板 → 原路径必须保留
        $this->putJson('/api/v1/assessments/'.$assessment->id, [
            'remark' => '新备注',
        ])
            ->assertOk()
            ->assertJsonPath('data.remark', '新备注')
            ->assertJsonPath('data.body_canvas_path', 'assessments/existing_canvas.webp');

        $this->assertSame('assessments/existing_canvas.webp', $assessment->refresh()->body_canvas_path);
    }

    public function test_update_clear_body_canvas_empties_path(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-CLR-1', 'name' => '清空客户']);
        $assessment = $this->createAssessment($patient, ['body_canvas_path' => 'assessments/old.webp']);

        $this->putJson('/api/v1/assessments/'.$assessment->id, [
            'clear_body_canvas' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.body_canvas_path', null);

        $this->assertNull($assessment->refresh()->body_canvas_path);
    }

    public function test_update_with_new_canvas_replaces_path(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-REP-1', 'name' => '替换客户']);
        $assessment = $this->createAssessment($patient, ['body_canvas_path' => 'assessments/old.webp']);

        $this->putJson('/api/v1/assessments/'.$assessment->id, [
            'body_canvas_base64' => 'data:image/png;base64,'.self::PNG_BASE64,
        ])
            ->assertOk()
            ->assertJsonPath('data.body_canvas_path', function ($path) {
                return $path !== 'assessments/old.webp' && str_ends_with($path, '.webp');
            });

        $newPath = $assessment->refresh()->body_canvas_path;
        $this->assertNotSame('assessments/old.webp', $newPath);
        $this->assertTrue(Storage::disk('public')->exists($newPath));
    }

    public function test_update_via_post_multipart_route_with_file(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-MP-1', 'name' => '多部分客户']);
        $assessment = $this->createAssessment($patient, ['remark' => '旧']);

        $file = UploadedFile::fake()->image('canvas.jpg', 80, 80);
        $response = $this->call(
            'POST',
            '/api/v1/assessments/'.$assessment->id,
            ['remark' => '多部分更新'],
            [],
            ['body_canvas_image' => $file],
            ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$this->token]
        )->assertOk()->assertJsonPath('data.remark', '多部分更新');

        $this->assertNotNull($response->json('data.body_canvas_path'));
        $this->assertTrue(Storage::disk('public')->exists($response->json('data.body_canvas_path')));
    }

    public function test_sanitize_strips_invalid_keys_on_store(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-SAN-1', 'name' => '清洗客户']);

        $this->postJson('/api/v1/patients/'.$patient->id.'/assessments', [
            'assessment_type' => 1,
            'circumference' => ['chest' => 95, 'evil' => 999],
            'posture_tags' => ['side_head' => ['前引'], 'evil' => ['x']],
        ])->assertStatus(201);

        $record = PhysicalAssessment::latest('id')->firstOrFail();
        $this->assertArrayNotHasKey('evil', $record->circumference);
        $this->assertArrayNotHasKey('evil', $record->posture_tags);
        $this->assertSame(['前引'], $record->posture_tags['side_head']);
    }

    public function test_ability_without_assessments_is_forbidden(): void
    {
        $limited = $this->createApiUser();
        $this->authenticatePad($limited, ['pad:patients']);

        $this->getJson('/api/v1/assessments')->assertStatus(403);
    }

    public function test_not_found_for_missing_resources(): void
    {
        $this->getJson('/api/v1/assessments/99999')->assertStatus(404);
        $this->getJson('/api/v1/patients/99999/assessments')->assertStatus(404);
        $this->postJson('/api/v1/patients/99999/assessments', ['assessment_type' => 1])->assertStatus(404);
        $this->putJson('/api/v1/assessments/99999', ['remark' => 'x'])->assertStatus(404);
    }

    private function createAssessment(PatientProfile $patient, array $overrides = []): PhysicalAssessment
    {
        return PhysicalAssessment::create(array_merge([
            'patient_profile_id' => $patient->id,
            'assessment_no' => 'PA-'.uniqid(),
            'assessment_date' => now()->toDateString(),
            'assessment_type' => 1,
            'status' => 1,
        ], $overrides));
    }

    private function createPhysicalAssessmentsTable(): void
    {
        Schema::create('physical_assessments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('patient_profile_id');
            $table->string('assessment_no', 50)->unique();
            $table->date('assessment_date');
            $table->tinyInteger('assessment_type')->default(1);
            $table->decimal('height', 5, 2)->nullable();
            $table->decimal('weight', 5, 2)->nullable();
            $table->decimal('bmi', 5, 2)->nullable();
            $table->decimal('body_fat_rate', 5, 2)->nullable();
            $table->json('circumference')->nullable();
            $table->json('flexibility')->nullable();
            $table->json('posture_tags')->nullable();
            $table->string('body_canvas_path', 255)->nullable();
            $table->text('remark')->nullable();
            $table->tinyInteger('status')->default(0);
            $table->timestamps();
        });
    }
}
