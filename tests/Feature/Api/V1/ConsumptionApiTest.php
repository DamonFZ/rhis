<?php

namespace Tests\Feature\Api\V1;

use App\Models\ConsumptionRecord;
use App\Models\PatientProfile;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ConsumptionApiTest extends Phase1ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->createPatientProfilesTable();
        $this->createConsumptionTables();
        $this->authenticatePad($this->createApiUser());
    }

    public function test_member_deduct_with_base64_signature_updates_balance_and_commissions(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-C-001', 'name' => '划扣客户']);
        $package = $patient->patientPackages()->create([
            'package_name' => '十次卡',
            'total_sessions' => 5,
            'remaining_sessions' => 5,
            'status' => 'active',
        ]);
        $therapists = User::factory()->count(2)->create();

        $response = $this->postJson('/api/v1/consumptions/deduct', [
            'patient_profile_id' => $patient->id,
            'patient_package_id' => $package->id,
            'deducted_sessions' => 2,
            'therapist_ids' => $therapists->pluck('id')->all(),
            'treatment_date' => '2026-12-11',
            'treatment_content' => '腰部康复',
            'signature' => $this->base64Png(),
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.patient_package.remaining_sessions', 3)
            ->assertJsonPath('data.record.remaining_sessions', 3)
            ->assertJsonPath('data.record.customer_signature_path', fn ($value): bool => str_starts_with($value, 'signatures/2026-12-11/'))
            ->assertJsonCount(2, 'data.record.therapists');

        $path = $response->json('data.record.customer_signature_path');
        Storage::disk('public')->assertExists($path);
        $this->assertSame(3, $package->refresh()->remaining_sessions);
        $this->assertDatabaseHas('consumption_record_user', [
            'consumption_record_id' => $response->json('data.record.id'),
            'user_id' => $therapists[0]->id,
            'commission_amount' => 15,
        ]);
    }

    public function test_member_deduct_rejects_insufficient_sessions_without_record_or_signature(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-C-002', 'name' => '余额不足客户']);
        $package = $patient->patientPackages()->create([
            'package_name' => '一次卡',
            'total_sessions' => 1,
            'remaining_sessions' => 1,
            'status' => 'active',
        ]);
        $therapist = User::factory()->create();

        $this->postJson('/api/v1/consumptions/deduct', [
            'patient_profile_id' => $patient->id,
            'patient_package_id' => $package->id,
            'deducted_sessions' => 2,
            'therapist_ids' => [$therapist->id],
            'signature' => $this->base64Png(),
        ])
            ->assertStatus(422)
            ->assertJsonPath('data.errors.deducted_sessions.0', '套餐剩余次数不足');

        $this->assertSame(1, $package->refresh()->remaining_sessions);
        $this->assertDatabaseCount('consumption_records', 0);
        $this->assertCount(0, Storage::disk('public')->allFiles());
    }

    public function test_anonymous_trial_accepts_zero_amount_and_uploaded_signature(): void
    {
        $therapist = User::factory()->create();

        $response = $this->post('/api/v1/consumptions/anonymous', [
            'amount' => 0,
            'therapist_ids' => [$therapist->id],
            'treatment_date' => '2026-12-11',
            'treatment_content' => '首次体验',
            'signature' => UploadedFile::fake()->image('signature.png', 120, 60),
        ], ['Accept' => 'application/json'])
            ->assertStatus(201)
            ->assertJsonPath('data.is_anonymous', true)
            ->assertJsonPath('data.source_type', ConsumptionRecord::SOURCE_TRIAL)
            ->assertJsonPath('data.patient_profile_id', null)
            ->assertJsonPath('data.amount', '0.00');

        $path = $response->json('data.customer_signature_path');
        Storage::disk('public')->assertExists($path);
        $this->assertStringStartsWith('signatures/2026-12-11/', $path);
    }

    public function test_invalid_signature_returns_422_and_does_not_create_record(): void
    {
        $therapist = User::factory()->create();

        $this->postJson('/api/v1/consumptions/anonymous', [
            'therapist_ids' => [$therapist->id],
            'signature' => 'data:text/plain;base64,'.base64_encode('not an image'),
        ])
            ->assertStatus(422)
            ->assertJsonPath('data.errors.signature.0', '签名文件不是有效的 PNG 或 WebP 图片');

        $this->assertDatabaseCount('consumption_records', 0);
    }

    public function test_array_signature_is_validation_error_instead_of_server_error(): void
    {
        $therapist = User::factory()->create();

        $this->postJson('/api/v1/consumptions/anonymous', [
            'therapist_ids' => [$therapist->id],
            'signature' => ['unexpected'],
        ])
            ->assertStatus(422)
            ->assertJsonPath('data.errors.signature.0', 'signature 必须是图片文件或 Base64 字符串');

        $this->assertDatabaseCount('consumption_records', 0);
    }

    public function test_consumption_list_filters_today_and_paginates(): void
    {
        $therapist = User::factory()->create();
        ConsumptionRecord::create([
            'is_anonymous' => true,
            'source_type' => 1,
            'amount' => 0,
            'deducted_sessions' => 1,
            'remaining_sessions' => 0,
            'treatment_date' => '2026-12-11',
        ]);
        ConsumptionRecord::create([
            'is_anonymous' => true,
            'source_type' => 1,
            'amount' => 0,
            'deducted_sessions' => 1,
            'remaining_sessions' => 0,
            'treatment_date' => '2026-12-10',
        ]);

        $this->getJson('/api/v1/consumptions?treatment_date=2026-12-11&source_type=1')
            ->assertOk()
            ->assertJsonCount(1, 'data.list')
            ->assertJsonPath('data.pagination.total', 1);
    }

    private function base64Png(): string
    {
        $image = imagecreatetruecolor(2, 2);
        ob_start();
        imagepng($image);
        $contents = ob_get_clean();
        imagedestroy($image);

        return 'data:image/png;base64,'.base64_encode($contents);
    }

    private function createConsumptionTables(): void
    {
        Schema::create('patient_packages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('patient_profile_id');
            $table->string('package_code')->nullable();
            $table->string('package_type')->nullable();
            $table->string('package_name');
            $table->integer('total_sessions')->default(0);
            $table->integer('remaining_sessions')->default(0);
            $table->decimal('price', 10, 2)->default(0);
            $table->decimal('original_price', 10, 2)->default(0);
            $table->decimal('average_price', 10, 2)->default(0);
            $table->string('status')->default('active');
            $table->text('description')->nullable();
            $table->boolean('is_extendable')->default(0);
            $table->integer('extension_days')->default(0);
            $table->boolean('is_shareable')->default(0);
            $table->date('purchase_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->unsignedBigInteger('salesperson_id')->nullable();
            $table->unsignedTinyInteger('sales_type')->nullable();
            $table->decimal('sales_commission', 10, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('commission_settings', function (Blueprint $table): void {
            $table->id();
            $table->decimal('service_commission', 10, 2)->default(15);
            $table->decimal('sales_type_1_rate', 5, 2)->default(3);
            $table->decimal('sales_type_2_rate', 5, 2)->default(1);
            $table->decimal('sales_type_3_rate', 5, 2)->default(2);
            $table->timestamps();
        });

        Schema::create('consumption_records', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('patient_profile_id')->nullable();
            $table->boolean('is_anonymous')->default(0);
            $table->unsignedTinyInteger('source_type')->default(0);
            $table->decimal('amount', 10, 2)->nullable();
            $table->unsignedBigInteger('patient_package_id')->nullable();
            $table->string('package_name')->nullable();
            $table->integer('deducted_sessions')->default(1);
            $table->integer('remaining_sessions')->default(0);
            $table->date('treatment_date');
            $table->text('treatment_content')->nullable();
            $table->string('customer_signature_path')->nullable();
            $table->timestamps();
        });

        Schema::create('consumption_record_user', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('consumption_record_id');
            $table->unsignedBigInteger('user_id');
            $table->decimal('commission_amount', 10, 2)->default(0);
            $table->timestamps();
        });
    }
}
