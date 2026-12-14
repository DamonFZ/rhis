<?php

namespace Tests\Feature\Api\V1;

use App\Models\ImagingRecord;
use App\Models\PatientProfile;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ImagingApiTest extends Phase1ApiTestCase
{
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createPatientProfilesTable();
        $this->createImagingRecordsTable();

        Storage::fake('public');

        $this->token = $this->authenticatePad($this->createApiUser());
    }

    public function test_global_index_filters_sorts_keyword_and_resolves_media_urls(): void
    {
        $patientA = PatientProfile::create(['patient_id' => 'LS-IMG-A', 'name' => '影像王客户']);
        $patientB = PatientProfile::create(['patient_id' => 'LS-IMG-B', 'name' => '影像赵客户']);

        $a1 = $this->createRecord($patientA, [
            'record_no' => 'IR-GLB-001',
            'record_type' => 1,
            'treatment_date' => '2026-02-01',
            'photo_urls' => ['front' => 'imaging/a-front.webp'],
            'video_url' => 'imaging/videos/2026-02-01/a.mp4',
        ]);
        $this->createRecord($patientB, ['record_no' => 'IR-GLB-002', 'record_type' => 2, 'treatment_date' => '2026-03-01']);
        $this->createRecord($patientA, ['record_no' => 'IR-GLB-003', 'record_type' => 1, 'treatment_date' => '2026-01-01']);

        $this->getJson('/api/v1/imaging')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 3)
            ->assertJsonPath('data.list.0.record_no', 'IR-GLB-002')
            ->assertJsonPath('data.list.0.patient.name', '影像赵客户');

        $this->getJson('/api/v1/imaging?patient_profile_id='.$patientA->id)
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 2);

        $this->getJson('/api/v1/imaging?record_type=2')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1);

        $this->getJson('/api/v1/imaging?keyword=影像王')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 2);

        $this->getJson('/api/v1/imaging?keyword=LS-IMG-B')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1);

        $response = $this->getJson('/api/v1/imaging?keyword=IR-GLB-001')
            ->assertOk()
            ->assertJsonPath('data.list.0.id', $a1->id)
            ->assertJsonPath('data.list.0.has_video', true)
            ->assertJsonPath('data.list.0.photo_count', 1)
            ->assertJsonPath('data.list.0.video_url', url('storage/imaging/videos/2026-02-01/a.mp4'));

        $this->assertSame(url('storage/imaging/a-front.webp'), $response->json('data.list.0.photo_urls.front'));
    }

    public function test_patient_index_returns_group_counts_and_scoped_desc_list(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-IMG-PI', 'name' => '列表影像客户']);
        $other = PatientProfile::create(['patient_id' => 'LS-IMG-OTHER', 'name' => '其他影像客户']);

        $this->createRecord($patient, ['record_no' => 'IR-PI-001', 'record_type' => 1, 'treatment_date' => '2026-01-01']);
        $this->createRecord($patient, ['record_no' => 'IR-PI-002', 'record_type' => 2, 'treatment_date' => '2026-02-01']);
        $this->createRecord($patient, ['record_no' => 'IR-PI-003', 'record_type' => 3, 'treatment_date' => '2026-03-01']);
        $this->createRecord($other, ['record_no' => 'IR-PI-004', 'record_type' => 1, 'treatment_date' => '2026-03-01']);

        $this->getJson('/api/v1/patients/'.$patient->id.'/imaging')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 3)
            ->assertJsonPath('data.counts.before', 1)
            ->assertJsonPath('data.counts.after', 1)
            ->assertJsonPath('data.counts.during', 1)
            ->assertJsonPath('data.counts.total', 3)
            ->assertJsonPath('data.list.0.record_no', 'IR-PI-003');

        $this->getJson('/api/v1/patients/'.$patient->id.'/imaging?record_type=1')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1);

        $this->getJson('/api/v1/patients/999999/imaging')->assertNotFound();
    }

    public function test_show_returns_six_ordered_angles_and_full_video_url(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-IMG-SHOW', 'name' => '详情影像客户']);
        $record = $this->createRecord($patient, [
            'record_no' => 'IR-SHOW-001',
            'record_type' => 1,
            'photo_urls' => ['front' => 'imaging/show-front.webp', 'side_sitting' => 'imaging/legacy-sit.webp'],
            'video_url' => 'imaging_videos/legacy.mp4',
            'remark' => '初次记录',
        ]);

        $response = $this->getJson('/api/v1/imaging/'.$record->id)
            ->assertOk()
            ->assertJsonPath('data.record_no', 'IR-SHOW-001')
            ->assertJsonPath('data.record_type_label', '康复前')
            ->assertJsonPath('data.patient.name', '详情影像客户')
            ->assertJsonPath('data.video_url', url('storage/imaging_videos/legacy.mp4'))
            ->assertJsonPath('data.photos.5.key', 'back_sitting')
            ->assertJsonPath('data.photos.5.label', '侧坐')
            ->assertJsonPath('data.photos.5.url', url('storage/imaging/legacy-sit.webp'));

        $this->assertSame(
            ['left_side', 'right_side', 'front', 'forward_bending', 'back', 'back_sitting'],
            array_column($response->json('data.photos'), 'key')
        );
        $this->assertSame('imaging/show-front.webp', $response->json('data.photo_paths.front'));
    }

    public function test_store_multipart_photos_and_video_compresses_and_persists(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-IMG-NEW', 'name' => '新建影像客户']);

        $response = $this->call('POST', '/api/v1/patients/'.$patient->id.'/imaging', [
            'record_type' => 1,
            'treatment_date' => '2026-04-20',
            'remark' => '首次评估影像',
            'photos' => [
                'front' => UploadedFile::fake()->image('front.jpg', 2000, 1000),
                'left_side' => UploadedFile::fake()->image('left.jpg', 1200, 1600),
            ],
            'video' => UploadedFile::fake()->create('walk.mp4', 1000, 'video/mp4'),
        ], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->token,
            'HTTP_ACCEPT' => 'application/json',
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.record_type', 1)
            ->assertJsonPath('data.treatment_date', '2026-04-20')
            ->assertJsonPath('data.photo_count', 2)
            ->assertJsonPath('data.has_video', true);

        $id = $response->json('data.id');
        $record = ImagingRecord::findOrFail($id);

        $this->assertSame($patient->id, $record->patient_profile_id);
        $this->assertStringStartsWith('IR', $record->record_no);
        $this->assertCount(2, $record->photo_urls);
        $this->assertArrayHasKey('front', $record->photo_urls);
        $this->assertArrayHasKey('left_side', $record->photo_urls);

        foreach ($record->photo_urls as $path) {
            $this->assertStringStartsWith('imaging/'.date('Y/m/d').'/', $path);
            $this->assertStringEndsWith('.webp', $path);
            Storage::disk('public')->assertExists($path);
        }

        $this->assertStringStartsWith('imaging/videos/'.date('Y-m-d').'/', $record->video_url);
        Storage::disk('public')->assertExists($record->video_url);
    }

    public function test_store_without_any_photo_is_allowed_for_partial_sop(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-IMG-DRAFT', 'name' => '补传客户']);

        $this->postJson('/api/v1/patients/'.$patient->id.'/imaging', [
            'record_type' => 1,
            'remark' => '先建记录，稍后补图',
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.photo_paths', [])
            ->assertJsonPath('data.photo_count', 0)
            ->assertJsonPath('data.video_url', null);
    }

    public function test_update_json_preserves_untransmitted_photos_and_video(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-IMG-UPD', 'name' => '更新影像客户']);
        $record = $this->createRecord($patient, [
            'record_no' => 'IR-UPD-001',
            'record_type' => 1,
            'photo_urls' => ['front' => 'imaging/keep-front.webp', 'back' => 'imaging/keep-back.webp'],
            'video_url' => 'imaging/videos/keep.mp4',
            'remark' => '旧备注',
        ]);

        $this->putJson('/api/v1/imaging/'.$record->id, [
            'remark' => '新备注',
            'treatment_date' => '2026-05-01',
        ])
            ->assertOk()
            ->assertJsonPath('data.remark', '新备注')
            ->assertJsonPath('data.treatment_date', '2026-05-01');

        $record->refresh();
        $this->assertSame('imaging/keep-front.webp', $record->photo_urls['front']);
        $this->assertSame('imaging/keep-back.webp', $record->photo_urls['back']);
        $this->assertSame('imaging/videos/keep.mp4', $record->video_url);
    }

    public function test_update_multipart_replaces_one_angle_and_video_but_keeps_other_angles(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-IMG-REPL', 'name' => '替换影像客户']);
        $record = $this->createRecord($patient, [
            'record_no' => 'IR-REPL-001',
            'photo_urls' => ['front' => 'imaging/old-front.webp', 'back' => 'imaging/keep-back.webp'],
            'video_url' => 'imaging/videos/old.mp4',
        ]);

        $response = $this->call('POST', '/api/v1/imaging/'.$record->id, [
            'photos' => ['front' => UploadedFile::fake()->image('new-front.jpg')],
            'video' => UploadedFile::fake()->create('new.mov', 500, 'video/quicktime'),
        ], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->token,
            'HTTP_ACCEPT' => 'application/json',
        ])
            ->assertOk()
            ->assertJsonPath('data.photo_count', 2);

        $record->refresh();
        $this->assertNotSame('imaging/old-front.webp', $record->photo_urls['front']);
        $this->assertStringEndsWith('.webp', $record->photo_urls['front']);
        $this->assertSame('imaging/keep-back.webp', $record->photo_urls['back']);
        $this->assertStringEndsWith('.mov', $record->video_url);
        $this->assertStringStartsWith('imaging/videos/'.date('Y-m-d').'/', $record->video_url);
        $this->assertNotSame('imaging/videos/old.mp4', $record->video_url);

        $this->assertSame(url('storage/'.$record->video_url), $response->json('data.video_url'));
    }

    public function test_update_can_clear_video_and_selected_photos(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-IMG-CLR', 'name' => '清空影像客户']);
        $record = $this->createRecord($patient, [
            'record_no' => 'IR-CLR-001',
            'photo_urls' => ['front' => 'imaging/a.webp', 'back' => 'imaging/b.webp'],
            'video_url' => 'imaging/videos/a.mp4',
        ]);

        $this->putJson('/api/v1/imaging/'.$record->id, [
            'clear_video' => true,
            'clear_photos' => ['front'],
        ])
            ->assertOk()
            ->assertJsonPath('data.has_video', false)
            ->assertJsonPath('data.photo_count', 1);

        $record->refresh();
        $this->assertNull($record->video_url);
        $this->assertArrayNotHasKey('front', $record->photo_urls);
        $this->assertArrayHasKey('back', $record->photo_urls);

        // 字符串 "false"（multipart 常见）不得误清空
        $record->update(['video_url' => 'imaging/videos/keep.mp4']);
        $this->putJson('/api/v1/imaging/'.$record->id, ['clear_video' => 'false'])
            ->assertOk();
        $this->assertSame('imaging/videos/keep.mp4', $record->refresh()->video_url);
    }

    public function test_compare_explicit_pair_returns_six_aligned_angles_dates_remarks_and_videos(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-IMG-CMP', 'name' => '对比影像客户']);
        $before = $this->createRecord($patient, [
            'record_no' => 'IR-CMP-B',
            'record_type' => 1,
            'treatment_date' => '2026-01-01',
            'photo_urls' => ['front' => 'imaging/b-front.webp', 'side_sitting' => 'imaging/b-sit.webp'],
            'video_url' => 'imaging_videos/before.mp4',
            'remark' => '康复前备注',
        ]);
        $after = $this->createRecord($patient, [
            'record_no' => 'IR-CMP-A',
            'record_type' => 2,
            'treatment_date' => '2026-02-01',
            'photo_urls' => ['front' => 'imaging/a-front.webp', 'back_sitting' => 'imaging/a-sit.webp'],
            'video_url' => 'imaging/videos/after.mp4',
            'remark' => '康复后备注',
        ]);

        $response = $this->getJson('/api/v1/patients/'.$patient->id.'/imaging/compare?before_id='.$before->id.'&after_id='.$after->id)
            ->assertOk()
            ->assertJsonPath('data.before.id', $before->id)
            ->assertJsonPath('data.after.id', $after->id)
            ->assertJsonPath('data.before.remark', '康复前备注')
            ->assertJsonPath('data.after.treatment_date', '2026-02-01')
            ->assertJsonPath('data.videos.before', url('storage/imaging_videos/before.mp4'))
            ->assertJsonPath('data.videos.after', url('storage/imaging/videos/after.mp4'));

        $angles = $response->json('data.angles');
        $this->assertCount(6, $angles);
        $front = collect($angles)->firstWhere('key', 'front');
        $this->assertSame(url('storage/imaging/b-front.webp'), $front['before_url']);
        $this->assertSame(url('storage/imaging/a-front.webp'), $front['after_url']);
        $this->assertNull(collect($angles)->firstWhere('key', 'back')['before_url']);

        $sixth = $angles[5];
        $this->assertSame('侧坐', $sixth['before_label']);
        $this->assertSame('背坐', $sixth['after_label']);
        $this->assertSame(url('storage/imaging/b-sit.webp'), $sixth['before_url']);
        $this->assertSame(url('storage/imaging/a-sit.webp'), $sixth['after_url']);
    }

    public function test_compare_defaults_to_earliest_before_and_latest_after_and_exposes_available_records(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-IMG-AUTO', 'name' => '自动对比客户']);
        $earliestBefore = $this->createRecord($patient, ['record_no' => 'IR-AUTO-B-OLD', 'record_type' => 1, 'treatment_date' => '2026-01-01']);
        $this->createRecord($patient, ['record_no' => 'IR-AUTO-B-NEW', 'record_type' => 1, 'treatment_date' => '2026-03-01']);
        $latestAfter = $this->createRecord($patient, ['record_no' => 'IR-AUTO-A', 'record_type' => 2, 'treatment_date' => '2026-04-01']);

        $response = $this->getJson('/api/v1/patients/'.$patient->id.'/imaging/compare')
            ->assertOk()
            ->assertJsonPath('data.can_compare', true)
            ->assertJsonPath('data.left_record.id', $earliestBefore->id)
            ->assertJsonPath('data.right_record.id', $latestAfter->id)
            ->assertJsonPath('data.before_record.id', $earliestBefore->id)
            ->assertJsonPath('data.after_record.id', $latestAfter->id)
            ->assertJsonCount(3, 'data.available_records')
            ->assertJsonPath('data.available_records.0.record_no', 'IR-AUTO-B-OLD')
            ->assertJsonPath('data.available_records.0.record_type_label', '康复前');

        $this->assertArrayHasKey('photo_count', $response->json('data.available_records.0'));
        $this->assertArrayHasKey('has_video', $response->json('data.available_records.0'));
    }

    public function test_compare_supports_before_vs_during_and_left_right_aliases(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-IMG-DURING', 'name' => '康复中对比客户']);
        $before = $this->createRecord($patient, ['record_no' => 'IR-D-B', 'record_type' => 1, 'treatment_date' => '2026-01-01']);
        $during = $this->createRecord($patient, ['record_no' => 'IR-D-D', 'record_type' => 3, 'treatment_date' => '2026-02-01']);

        $this->getJson('/api/v1/patients/'.$patient->id.'/imaging/compare?left_id='.$before->id.'&right_id='.$during->id)
            ->assertOk()
            ->assertJsonPath('data.can_compare', true)
            ->assertJsonPath('data.left_record.record_type', 1)
            ->assertJsonPath('data.right_record.record_type', 3)
            ->assertJsonPath('data.before.id', $before->id)
            ->assertJsonPath('data.after.id', $during->id);

        $this->getJson('/api/v1/patients/'.$patient->id.'/imaging/compare?left_id='.$before->id)
            ->assertOk()
            ->assertJsonPath('data.left_record.id', $before->id)
            ->assertJsonPath('data.right_record.id', $during->id);

        // 不传参数且没有康复后时：最早康复前 vs 最新康复中。
        $this->getJson('/api/v1/patients/'.$patient->id.'/imaging/compare')
            ->assertOk()
            ->assertJsonPath('data.left_record.id', $before->id)
            ->assertJsonPath('data.right_record.id', $during->id);
    }

    public function test_compare_supports_two_same_type_records_and_falls_back_to_earliest_latest(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-IMG-SAME', 'name' => '同类型对比客户']);
        $first = $this->createRecord($patient, ['record_no' => 'IR-SAME-1', 'record_type' => 3, 'treatment_date' => '2026-01-01']);
        $second = $this->createRecord($patient, ['record_no' => 'IR-SAME-2', 'record_type' => 3, 'treatment_date' => '2026-02-01']);
        $third = $this->createRecord($patient, ['record_no' => 'IR-SAME-3', 'record_type' => 3, 'treatment_date' => '2026-03-01']);

        $this->getJson('/api/v1/patients/'.$patient->id.'/imaging/compare?before_id='.$second->id.'&after_id='.$third->id)
            ->assertOk()
            ->assertJsonPath('data.left_record.id', $second->id)
            ->assertJsonPath('data.right_record.id', $third->id);

        $this->getJson('/api/v1/patients/'.$patient->id.'/imaging/compare')
            ->assertOk()
            ->assertJsonPath('data.left_record.id', $first->id)
            ->assertJsonPath('data.right_record.id', $third->id);
    }

    public function test_compare_with_zero_or_one_record_returns_200_structured_prompt(): void
    {
        $empty = PatientProfile::create(['patient_id' => 'LS-IMG-EMPTY', 'name' => '无影像客户']);
        $single = PatientProfile::create(['patient_id' => 'LS-IMG-ONE', 'name' => '单影像客户']);
        $record = $this->createRecord($single, [
            'record_no' => 'IR-ONLY-1',
            'photo_urls' => ['front' => 'imaging/only.webp'],
            'video_url' => 'imaging/videos/only.mp4',
        ]);

        $this->getJson('/api/v1/patients/'.$empty->id.'/imaging/compare')
            ->assertOk()
            ->assertJsonPath('data.can_compare', false)
            ->assertJsonPath('data.reason', '该客户当前仅有 0 条影像记录，至少需要 2 条记录才能进行对比')
            ->assertJsonCount(0, 'data.available_records')
            ->assertJsonCount(0, 'data.angles');

        $this->getJson('/api/v1/patients/'.$single->id.'/imaging/compare')
            ->assertOk()
            ->assertJsonPath('data.can_compare', false)
            ->assertJsonPath('data.reason', '该客户当前仅有 1 条影像记录，至少需要 2 条记录才能进行对比')
            ->assertJsonCount(1, 'data.available_records')
            ->assertJsonPath('data.available_records.0.id', $record->id)
            ->assertJsonPath('data.available_records.0.photo_count', 1)
            ->assertJsonPath('data.available_records.0.has_video', true);
    }

    public function test_compare_rejects_other_patients_and_same_record(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-IMG-OWN', 'name' => '本人客户']);
        $other = PatientProfile::create(['patient_id' => 'LS-IMG-FOREIGN', 'name' => '他人客户']);
        $before = $this->createRecord($patient, ['record_no' => 'IR-OWN-B', 'record_type' => 1]);
        $this->createRecord($patient, ['record_no' => 'IR-OWN-SECOND', 'record_type' => 3]);
        $foreignAfter = $this->createRecord($other, ['record_no' => 'IR-OTHER-A', 'record_type' => 2]);

        $this->getJson('/api/v1/patients/'.$patient->id.'/imaging/compare?before_id='.$before->id.'&after_id='.$foreignAfter->id)
            ->assertStatus(422)
            ->assertJsonPath('message', '所选影像记录不全部属于该客户');

        $second = $this->createRecord($patient, ['record_no' => 'IR-OWN-2', 'record_type' => 3]);
        $this->getJson('/api/v1/patients/'.$patient->id.'/imaging/compare?left_id='.$before->id.'&right_id='.$before->id)
            ->assertStatus(422)
            ->assertJsonPath('message', '请选择两条不同的影像记录进行对比');

        $this->assertNotSame($before->id, $second->id);
    }

    public function test_imaging_routes_require_imaging_ability(): void
    {
        $user = $this->createApiUser();
        $this->authenticatePad($user, ['pad:assessments']);

        $this->getJson('/api/v1/imaging')->assertForbidden();
    }

    private function createRecord(PatientProfile $patient, array $overrides = []): ImagingRecord
    {
        return ImagingRecord::create(array_merge([
            'patient_profile_id' => $patient->id,
            'record_no' => 'IR-'.uniqid(),
            'record_type' => 1,
            'treatment_date' => now()->toDateString(),
        ], $overrides));
    }

    private function createImagingRecordsTable(): void
    {
        Schema::create('imaging_records', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('patient_profile_id');
            $table->string('record_no', 50)->unique();
            $table->tinyInteger('record_type')->default(1);
            $table->date('treatment_date');
            $table->json('photo_urls')->nullable();
            $table->string('video_url', 255)->nullable();
            $table->text('remark')->nullable();
            $table->timestamps();
        });
    }
}
