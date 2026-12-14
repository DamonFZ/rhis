<?php

namespace Tests\Feature\Api\V1;

use App\Models\Campaign;
use App\Models\ConsumptionRecord;
use App\Models\PatientPackage;
use App\Models\PatientProfile;
use App\Models\RehabPackage;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class PatientApiTest extends Phase1ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createPatientProfilesTable();
        $this->createPackageTables();
        $this->createConsumptionTables();
        $this->createImagingRecordsTable();

        $this->authenticatePad($this->createApiUser());
    }

    public function test_patient_list_searches_and_aggregates_active_packages_and_last_treatment(): void
    {
        $patient = PatientProfile::create([
            'patient_id' => 'LS-SEARCH-001',
            'name' => '张客户',
            'phone' => '13800138000',
        ]);
        $other = PatientProfile::create([
            'patient_id' => 'LS-SEARCH-002',
            'name' => '李客户',
            'phone' => '13900139000',
        ]);

        $patient->patientPackages()->create([
            'package_name' => '有效卡A',
            'total_sessions' => 10,
            'remaining_sessions' => 6,
            'status' => 'active',
            'expiry_date' => null,
        ]);
        $patient->patientPackages()->create([
            'package_name' => '有效卡B',
            'total_sessions' => 5,
            'remaining_sessions' => 2,
            'status' => 'active',
            'expiry_date' => now()->addDay()->toDateString(),
        ]);
        $patient->patientPackages()->create([
            'package_name' => '已过期卡',
            'total_sessions' => 5,
            'remaining_sessions' => 5,
            'status' => 'active',
            'expiry_date' => now()->subDay()->toDateString(),
        ]);
        $patient->patientPackages()->create([
            'package_name' => '已完成卡',
            'total_sessions' => 5,
            'remaining_sessions' => 0,
            'status' => 'completed',
        ]);

        ConsumptionRecord::create([
            'patient_profile_id' => $patient->id,
            'deducted_sessions' => 1,
            'remaining_sessions' => 5,
            'treatment_date' => '2026-12-10',
        ]);
        ConsumptionRecord::create([
            'patient_profile_id' => $patient->id,
            'deducted_sessions' => 1,
            'remaining_sessions' => 4,
            'treatment_date' => '2026-12-11',
        ]);

        $this->getJson('/api/v1/patients?keyword=13800138000')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.list.0.id', $patient->id)
            ->assertJsonCount(2, 'data.list.0.active_packages')
            ->assertJsonPath('data.list.0.active_package_count', 2)
            ->assertJsonPath('data.list.0.total_remaining_sessions', 8)
            ->assertJsonPath('data.list.0.last_treatment_date', '2026-12-11');

        $this->getJson('/api/v1/patients?keyword=LS-SEARCH-002')
            ->assertOk()
            ->assertJsonPath('data.list.0.id', $other->id);
    }

    public function test_patient_list_includes_imaging_count_and_has_imaging_filter(): void
    {
        $withTwo = PatientProfile::create(['patient_id' => 'LS-IMG-CNT-2', 'name' => '两张影像']);
        $withOne = PatientProfile::create(['patient_id' => 'LS-IMG-CNT-1', 'name' => '一张影像']);
        $without = PatientProfile::create(['patient_id' => 'LS-IMG-CNT-0', 'name' => '没有影像']);

        foreach ([[$withTwo, 1], [$withTwo, 3], [$withOne, 2]] as [$patient, $type]) {
            $patient->imagingRecords()->create([
                'record_no' => 'IR-CNT-'.uniqid(),
                'record_type' => $type,
                'treatment_date' => '2026-12-14',
            ]);
        }

        $this->getJson('/api/v1/patients?keyword=LS-IMG-CNT')
            ->assertOk()
            ->assertJsonPath('data.list.0.imaging_records_count', 0)
            ->assertJsonPath('data.list.1.imaging_records_count', 1)
            ->assertJsonPath('data.list.2.imaging_records_count', 2);

        $response = $this->getJson('/api/v1/patients?has_imaging=1&per_page=100')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 2);

        $list = collect($response->json('data.list'));
        $this->assertSame([2, 1], $list->pluck('imaging_records_count')->all());
        $this->assertFalse($list->contains('id', $without->id));

        $this->getJson('/api/v1/patients?has_imaging=0&keyword=LS-IMG-CNT')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 3);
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

    public function test_create_patient_generates_unique_number_and_detail_returns_all_packages_and_records(): void
    {
        $response = $this->postJson('/api/v1/patients', [
            'name' => '新建客户',
            'phone' => '13700137000',
            'initial_symptoms' => '腰部不适',
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.name', '新建客户')
            ->assertJsonPath('data.active_package_count', 0);

        $patientId = $response->json('data.id');
        $this->assertStringStartsWith('LS'.now()->format('Ymd'), $response->json('data.patient_id'));

        $patient = PatientProfile::findOrFail($patientId);
        $package = $patient->patientPackages()->create([
            'package_name' => '历史套餐',
            'total_sessions' => 2,
            'remaining_sessions' => 0,
            'status' => 'completed',
        ]);
        ConsumptionRecord::create([
            'patient_profile_id' => $patient->id,
            'patient_package_id' => $package->id,
            'deducted_sessions' => 1,
            'remaining_sessions' => 0,
            'treatment_date' => now()->toDateString(),
        ]);

        $this->getJson('/api/v1/patients/'.$patient->id)
            ->assertOk()
            ->assertJsonPath('data.patient.id', $patient->id)
            ->assertJsonCount(1, 'data.packages')
            ->assertJsonPath('data.packages.0.is_active', false)
            ->assertJsonCount(1, 'data.recent_consumptions');
    }

    public function test_purchase_applies_campaign_permanent_expiry_and_splits_sales(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-BUY-001', 'name' => '购卡客户']);
        $rehabPackage = $this->createRehabPackage([
            'price' => 1000,
            'total_sessions' => 10,
            'validity_days' => 0,
        ]);
        $campaign = Campaign::create([
            'name' => '购卡赠送',
            'start_date' => now()->subHour(),
            'end_date' => now()->addHour(),
            'is_active' => true,
        ]);
        $campaign->rehabPackages()->attach($rehabPackage->id, ['extra_count' => 3]);
        $sales = User::factory()->count(2)->create();

        $this->postJson('/api/v1/patients/'.$patient->id.'/packages/purchase', [
            'rehab_package_id' => $rehabPackage->id,
            'sales_employee_ids' => $sales->pluck('id')->all(),
            'sales_type' => 1,
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.total_sessions', 13)
            ->assertJsonPath('data.remaining_sessions', 13)
            ->assertJsonPath('data.expiry_date', null)
            ->assertJsonPath('data.is_permanent', true)
            ->assertJsonCount(2, 'data.sales_employees');

        $package = PatientPackage::firstOrFail();
        $this->assertSame(30.0, (float) $package->sales_commission);
        $this->assertDatabaseHas('patient_package_sales', [
            'patient_package_id' => $package->id,
            'user_id' => $sales[0]->id,
            'commission_amount' => 15,
        ]);
    }

    public function test_upgrade_accumulates_sessions_and_rejects_package_from_other_patient(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'LS-UP-001', 'name' => '升级客户']);
        $otherPatient = PatientProfile::create(['patient_id' => 'LS-UP-002', 'name' => '其他客户']);
        $oldPackage = $patient->patientPackages()->create([
            'package_name' => '旧卡',
            'total_sessions' => 10,
            'remaining_sessions' => 4,
            'price' => 500,
            'status' => 'active',
        ]);
        $newRehabPackage = $this->createRehabPackage([
            'package_code' => 'RP-UP-API',
            'price' => 1000,
            'total_sessions' => 20,
            'validity_days' => 0,
        ]);
        $sales = User::factory()->create();

        $payload = [
            'rehab_package_id' => $newRehabPackage->id,
            'sales_employee_ids' => [$sales->id],
            'sales_type' => 2,
        ];

        $this->postJson('/api/v1/patients/'.$otherPatient->id.'/packages/'.$oldPackage->id.'/upgrade', $payload)
            ->assertStatus(404);

        $this->postJson('/api/v1/patients/'.$patient->id.'/packages/'.$oldPackage->id.'/upgrade', $payload)
            ->assertStatus(201)
            ->assertJsonPath('data.total_sessions', 30)
            ->assertJsonPath('data.remaining_sessions', 18)
            ->assertJsonPath('data.expiry_date', null);

        $this->assertSame('upgraded', $oldPackage->refresh()->status);
    }

    private function createRehabPackage(array $overrides = []): RehabPackage
    {
        return RehabPackage::create(array_merge([
            'package_code' => 'RP-API-001',
            'name' => 'API 康复套餐',
            'price' => 100,
            'original_price' => 100,
            'average_price' => 100,
            'total_sessions' => 1,
            'validity_days' => 30,
            'status' => 1,
            'package_type' => '疗程卡',
        ], $overrides));
    }

    private function createPackageTables(): void
    {
        Schema::create('rehab_packages', function (Blueprint $table): void {
            $table->id();
            $table->string('package_code')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('price', 10, 2)->default(0);
            $table->integer('total_sessions')->default(0);
            $table->integer('validity_days')->default(0);
            $table->date('valid_start_date')->nullable();
            $table->date('valid_end_date')->nullable();
            $table->boolean('status')->default(1);
            $table->string('package_type')->default('single');
            $table->decimal('original_price', 10, 2)->default(0);
            $table->decimal('average_price', 10, 2)->default(0);
            $table->boolean('is_extendable')->default(0);
            $table->integer('extension_days')->default(0);
            $table->boolean('is_shareable')->default(0);
            $table->decimal('service_commission', 10, 2)->default(15);
            $table->timestamps();
        });

        Schema::create('campaigns', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->dateTime('start_date');
            $table->dateTime('end_date');
            $table->boolean('is_active')->default(1);
            $table->timestamps();
        });

        Schema::create('campaign_rehab_package', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('campaign_id');
            $table->unsignedBigInteger('rehab_package_id');
            $table->integer('extra_count')->default(0);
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

        Schema::create('patient_package_sales', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('patient_package_id');
            $table->unsignedBigInteger('user_id');
            $table->decimal('commission_amount', 10, 2)->default(0);
            $table->timestamps();
        });
    }

    private function createConsumptionTables(): void
    {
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
