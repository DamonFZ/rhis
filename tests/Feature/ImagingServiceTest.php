<?php

namespace Tests\Feature;

use App\Models\ImagingRecord;
use App\Models\PatientProfile;
use App\Services\ImagingService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImagingServiceTest extends TestCase
{
    protected function setUp(): void
    {
        putenv('DB_CONNECTION=sqlite');
        putenv('DB_DATABASE=:memory:');
        $_ENV['DB_CONNECTION'] = 'sqlite';
        $_ENV['DB_DATABASE'] = ':memory:';
        $_SERVER['DB_CONNECTION'] = 'sqlite';
        $_SERVER['DB_DATABASE'] = ':memory:';

        parent::setUp();

        abort_unless(DB::getDriverName() === 'sqlite' && DB::getDatabaseName() === ':memory:', 500, '影像测试必须运行在内存 SQLite。');

        Schema::create('patient_profiles', function ($table): void {
            $table->id();
            $table->string('patient_id')->unique();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('imaging_records', function ($table): void {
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

        Storage::fake('public');
    }

    public function test_generate_record_no_format(): void
    {
        $no = app(ImagingService::class)->generateRecordNo();

        $this->assertStringStartsWith('IR', $no);
        $this->assertSame(19, strlen($no)); // IR(2) + YmdHis(14) + 3 位随机
    }

    public function test_resolve_url_handles_relative_prefixed_and_absolute_paths(): void
    {
        $service = app(ImagingService::class);

        $this->assertNull($service->resolveUrl(null));
        $this->assertNull($service->resolveUrl(''));
        $this->assertSame('https://cdn.example.com/a.webp', $service->resolveUrl('https://cdn.example.com/a.webp'));
        $this->assertSame(url('storage/imaging/a.webp'), $service->resolveUrl('imaging/a.webp'));
        $this->assertSame(url('storage/imaging/a.webp'), $service->resolveUrl('storage/imaging/a.webp'));
        $this->assertSame(url('/imaging/a.webp'), $service->resolveUrl('/imaging/a.webp'));
    }

    public function test_photo_display_uses_sop_order_and_sixth_angle_type_labels(): void
    {
        $service = app(ImagingService::class);
        $photos = [
            'front' => 'imaging/front.webp',
            'forward_bending' => 'imaging/bend.webp',
            'back' => 'imaging/back.webp',
            'left_side' => 'imaging/left.webp',
            'right_side' => 'imaging/right.webp',
            'back_sitting' => 'imaging/sit.webp',
        ];

        $before = $service->photosForDisplay($photos, 1);
        $this->assertSame(
            ['left_side', 'right_side', 'front', 'forward_bending', 'back', 'back_sitting'],
            array_column($before, 'key')
        );
        $this->assertSame('侧坐', $before[5]['label']);
        $this->assertSame(url('storage/imaging/sit.webp'), $before[5]['url']);

        $after = $service->photosForDisplay($photos, 2);
        $this->assertSame('背坐', $after[5]['label']);

        // Web 对比页既有行顺序保持不变
        $this->assertSame(
            ['front', 'back', 'left_side', 'right_side', 'forward_bending', 'back_sitting'],
            array_keys(ImagingService::WEB_PHOTO_LABELS)
        );
    }

    public function test_sixth_angle_reads_historical_side_sitting_alias_without_mutating_storage(): void
    {
        $service = app(ImagingService::class);

        $url = $service->photoUrl(['side_sitting' => 'imaging/legacy.webp'], 'back_sitting');

        $this->assertSame(url('storage/imaging/legacy.webp'), $url);
    }

    public function test_store_photo_compresses_to_webp_under_dated_directory(): void
    {
        $file = UploadedFile::fake()->image('front.jpg', 2000, 1000);

        $path = app(ImagingService::class)->storePhoto($file, 'front');

        $this->assertStringStartsWith('imaging/'.date('Y/m/d').'/front_', $path);
        $this->assertStringEndsWith('.webp', $path);
        Storage::disk('public')->assertExists($path);

        $binary = Storage::disk('public')->get($path);
        $this->assertSame('webp', getimagesizefromstring($binary)['mime'] === 'image/webp' ? 'webp' : 'unknown');
    }

    public function test_store_video_uses_dated_video_directory(): void
    {
        $file = UploadedFile::fake()->create('walk.mp4', 1000, 'video/mp4');

        $path = app(ImagingService::class)->storeVideo($file);

        $this->assertStringStartsWith('imaging/videos/'.date('Y-m-d').'/', $path);
        $this->assertStringEndsWith('.mp4', $path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_compare_aligns_six_angles_and_videos_for_same_patient(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-IMG-SVC', 'name' => '影像客户']);

        $before = ImagingRecord::create([
            'patient_profile_id' => $patient->id,
            'record_no' => 'IR-BEFORE-1',
            'record_type' => 1,
            'treatment_date' => '2026-01-01',
            'photo_urls' => ['front' => 'imaging/b-front.webp', 'side_sitting' => 'imaging/b-sit.webp'],
            'video_url' => 'imaging_videos/before.mp4',
            'remark' => '前',
        ]);
        $after = ImagingRecord::create([
            'patient_profile_id' => $patient->id,
            'record_no' => 'IR-AFTER-1',
            'record_type' => 2,
            'treatment_date' => '2026-02-01',
            'photo_urls' => ['front' => 'imaging/a-front.webp', 'back_sitting' => 'imaging/a-sit.webp'],
            'video_url' => 'imaging/videos/2026-02-01/after.mp4',
            'remark' => '后',
        ]);

        $result = app(ImagingService::class)->compare($before->fresh('patientProfile'), $after->fresh('patientProfile'));

        $this->assertSame($patient->id, $result['patient']['id']);
        $this->assertCount(6, $result['angles']);
        $this->assertSame(['left_side', 'right_side', 'front', 'forward_bending', 'back', 'back_sitting'], array_column($result['angles'], 'key'));

        $front = collect($result['angles'])->firstWhere('key', 'front');
        $this->assertSame(url('storage/imaging/b-front.webp'), $front['before_url']);
        $this->assertSame(url('storage/imaging/a-front.webp'), $front['after_url']);

        $sixth = $result['angles'][5];
        $this->assertSame('侧坐', $sixth['before_label']);
        $this->assertSame('背坐', $sixth['after_label']);
        $this->assertSame(url('storage/imaging/b-sit.webp'), $sixth['before_url']);
        $this->assertSame(url('storage/imaging/a-sit.webp'), $sixth['after_url']);

        $this->assertSame(url('storage/imaging_videos/before.mp4'), $result['videos']['before']);
        $this->assertSame(url('storage/imaging/videos/2026-02-01/after.mp4'), $result['videos']['after']);
    }

    public function test_latest_pair_picks_latest_before_and_after_by_date_then_id(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-IMG-LATEST', 'name' => '最新客户']);

        ImagingRecord::create(['patient_profile_id' => $patient->id, 'record_no' => 'IR-B-OLD', 'record_type' => 1, 'treatment_date' => '2026-01-01']);
        $latestBefore = ImagingRecord::create(['patient_profile_id' => $patient->id, 'record_no' => 'IR-B-NEW', 'record_type' => 1, 'treatment_date' => '2026-03-01']);
        ImagingRecord::create(['patient_profile_id' => $patient->id, 'record_no' => 'IR-A-OLD', 'record_type' => 2, 'treatment_date' => '2026-02-01']);
        $latestAfter = ImagingRecord::create(['patient_profile_id' => $patient->id, 'record_no' => 'IR-A-NEW', 'record_type' => 2, 'treatment_date' => '2026-04-01']);

        $pair = app(ImagingService::class)->latestPair($patient->id);

        $this->assertSame($latestBefore->id, $pair['before']->id);
        $this->assertSame($latestAfter->id, $pair['after']->id);
    }
}
