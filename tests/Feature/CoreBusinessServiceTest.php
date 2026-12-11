<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Campaign;
use App\Models\CommissionSetting;
use App\Models\ConsumptionRecord;
use App\Models\PatientPackage;
use App\Models\PatientProfile;
use App\Models\RehabPackage;
use App\Models\User;
use App\Services\AppointmentService;
use App\Services\ConsumptionService;
use App\Services\PackageService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CoreBusinessServiceTest extends TestCase
{
    private PatientProfile $patient;

    protected function setUp(): void
    {
        putenv('DB_CONNECTION=sqlite');
        putenv('DB_DATABASE=:memory:');
        $_ENV['DB_CONNECTION'] = 'sqlite';
        $_ENV['DB_DATABASE'] = ':memory:';
        $_SERVER['DB_CONNECTION'] = 'sqlite';
        $_SERVER['DB_DATABASE'] = ':memory:';

        parent::setUp();

        abort_unless(DB::getDriverName() === 'sqlite' && DB::getDatabaseName() === ':memory:', 500, '业务测试必须运行在内存 SQLite。');

        $this->createBusinessTables();

        CommissionSetting::create([
            'service_commission' => 15,
            'sales_type_1_rate' => 3,
            'sales_type_2_rate' => 1,
            'sales_type_3_rate' => 2,
        ]);

        $this->patient = PatientProfile::create([
            'patient_id' => 'P-TEST-001',
            'name' => '测试客户',
        ]);
    }

    public function test_purchase_applies_campaign_and_splits_sales_commission(): void
    {
        $rehabPackage = $this->createRehabPackage(['price' => 1000, 'total_sessions' => 10]);
        $campaign = Campaign::create([
            'name' => '十二月赠送',
            'start_date' => now()->subDay(),
            'end_date' => now()->addDay(),
            'is_active' => true,
        ]);
        $campaign->rehabPackages()->attach($rehabPackage->id, ['extra_count' => 2]);
        $sales = User::factory()->count(2)->create();

        $package = app(PackageService::class)->purchase($this->patient, $rehabPackage, [
            'salesperson_ids' => $sales->pluck('id')->all(),
            'sales_type' => 1,
        ]);

        $this->assertSame(12, $package->total_sessions);
        $this->assertSame(12, $package->remaining_sessions);
        $this->assertSame('1000.00', $package->price);
        $this->assertSame(30.0, (float) $package->sales_commission);
        $this->assertSame($sales->first()->id, $package->salesperson_id);
        $this->assertDatabaseHas('patient_package_sales', [
            'patient_package_id' => $package->id,
            'user_id' => $sales[0]->id,
            'commission_amount' => 15,
        ]);
        $this->assertDatabaseHas('patient_package_sales', [
            'patient_package_id' => $package->id,
            'user_id' => $sales[1]->id,
            'commission_amount' => 15,
        ]);
    }

    public function test_zero_validity_is_permanent_only_when_explicitly_requested(): void
    {
        $rehabPackage = $this->createRehabPackage([
            'package_code' => 'RP-ZERO-DAYS',
            'validity_days' => 0,
            'extension_days' => 0,
        ]);
        $service = app(PackageService::class);

        $webPackage = $service->purchase($this->patient, $rehabPackage, [
            'salesperson_ids' => [],
            'sales_type' => 1,
        ]);
        $this->assertSame(now()->toDateString(), $webPackage->expiry_date?->toDateString());

        $padPackage = $service->purchase($this->patient, $rehabPackage, [
            'salesperson_ids' => [],
            'sales_type' => 1,
            'zero_validity_as_permanent' => true,
        ]);
        $this->assertNull($padPackage->expiry_date);
    }

    public function test_strict_deduct_completes_package_and_splits_service_commission(): void
    {
        $package = $this->patient->patientPackages()->create([
            'package_name' => '十次卡',
            'total_sessions' => 2,
            'remaining_sessions' => 2,
            'status' => 'active',
        ]);
        $therapists = User::factory()->count(2)->create();

        $record = app(ConsumptionService::class)->deductPackage(
            $this->patient,
            $package,
            ['deducted_sessions' => 2, 'treatment_date' => '2026-12-10'],
            $therapists->pluck('id')->all(),
            ConsumptionService::INSUFFICIENT_STRICT,
            'split_total'
        );

        $this->assertSame(0, $package->refresh()->remaining_sessions);
        $this->assertSame('completed', $package->status);
        $this->assertSame(0, $record->remaining_sessions);
        $this->assertSame(2, $record->deducted_sessions);
        $this->assertDatabaseHas('consumption_record_user', [
            'consumption_record_id' => $record->id,
            'user_id' => $therapists[0]->id,
            'commission_amount' => 15,
        ]);
    }

    public function test_strict_deduct_rejects_insufficient_balance_without_changes(): void
    {
        $package = $this->patient->patientPackages()->create([
            'package_name' => '一次卡',
            'total_sessions' => 1,
            'remaining_sessions' => 1,
            'status' => 'active',
        ]);

        try {
            app(ConsumptionService::class)->deductPackage(
                $this->patient,
                $package,
                ['deducted_sessions' => 2, 'treatment_date' => '2026-12-10'],
                [],
                ConsumptionService::INSUFFICIENT_STRICT
            );
            $this->fail('余额不足时应抛出异常');
        } catch (\RuntimeException $exception) {
            $this->assertSame('次数不足', $exception->getMessage());
        }

        $this->assertSame(1, $package->refresh()->remaining_sessions);
        $this->assertSame('active', $package->status);
        $this->assertDatabaseCount('consumption_records', 0);
    }

    public function test_deduct_rejects_non_positive_sessions_and_cross_customer_package(): void
    {
        $package = $this->patient->patientPackages()->create([
            'package_name' => '安全校验套餐',
            'total_sessions' => 3,
            'remaining_sessions' => 3,
            'status' => 'active',
        ]);

        try {
            app(ConsumptionService::class)->deductPackage(
                $this->patient,
                $package,
                ['deducted_sessions' => -1, 'treatment_date' => '2026-12-10']
            );
            $this->fail('负数扣次应被拒绝');
        } catch (\InvalidArgumentException $exception) {
            $this->assertSame('扣减次数必须为大于 0 的整数', $exception->getMessage());
        }

        $otherPatient = PatientProfile::create([
            'patient_id' => 'P-TEST-OTHER',
            'name' => '其他客户',
        ]);

        try {
            app(ConsumptionService::class)->deductPackage(
                $otherPatient,
                $package,
                ['deducted_sessions' => 1, 'treatment_date' => '2026-12-10']
            );
            $this->fail('跨客户套餐扣次应被拒绝');
        } catch (\RuntimeException $exception) {
            $this->assertSame('所选套餐不属于当前客户', $exception->getMessage());
        }

        $this->assertSame(3, $package->refresh()->remaining_sessions);
        $this->assertDatabaseCount('consumption_records', 0);
    }

    public function test_zero_actual_deduction_does_not_create_positive_service_commission(): void
    {
        $package = $this->patient->patientPackages()->create([
            'package_name' => '已完成套餐',
            'total_sessions' => 1,
            'remaining_sessions' => 0,
            'status' => 'completed',
        ]);
        $therapist = User::factory()->create();

        $record = app(ConsumptionService::class)->deductPackage(
            $this->patient,
            $package,
            ['deducted_sessions' => 1, 'treatment_date' => '2026-12-10'],
            [$therapist->id],
            ConsumptionService::INSUFFICIENT_CLAMP,
            'split_total'
        );

        $this->assertSame(0, $record->deducted_sessions);
        $this->assertSame(0.0, (float) $record->employees()->first()->pivot->commission_amount);
    }

    public function test_signature_url_accessor_returns_public_storage_url(): void
    {
        $record = ConsumptionRecord::create([
            'is_anonymous' => true,
            'source_type' => ConsumptionRecord::SOURCE_TRIAL,
            'deducted_sessions' => 1,
            'remaining_sessions' => 0,
            'treatment_date' => '2026-12-11',
            'customer_signature_path' => 'signatures/2026-12-11/test.png',
        ]);

        $this->assertSame(
            asset('storage/signatures/2026-12-11/test.png'),
            $record->customer_signature_url
        );

        $record->update(['customer_signature_path' => null]);
        $this->assertNull($record->refresh()->customer_signature_url);
    }

    public function test_filament_package_create_action_uses_service_and_syncs_sales(): void
    {
        $this->actingAs(User::factory()->create());
        $sales = User::factory()->count(2)->create();

        \Livewire\Livewire::test(
            \App\Filament\Resources\PatientProfileResource\RelationManagers\PatientPackagesRelationManager::class,
            ['ownerRecord' => $this->patient, 'pageClass' => \App\Filament\Resources\PatientProfileResource\Pages\EditPatientProfile::class]
        )
            ->callTableAction('create', null, [
                'package_name' => 'Web 表单套餐',
                'package_type' => '单次',
                'total_sessions' => 2,
                'remaining_sessions' => 2,
                'price' => 1000,
                'original_price' => 1000,
                'average_price' => 500,
                'purchase_date' => '2026-12-10',
                'status' => 'active',
                'salesperson_ids' => $sales->pluck('id')->all(),
                'sales_type' => 1,
            ])
            ->assertHasNoTableActionErrors();

        $package = PatientPackage::query()->where('package_name', 'Web 表单套餐')->firstOrFail();
        $this->assertSame($sales->first()->id, $package->salesperson_id);
        $this->assertSame(2, $package->salespersons()->count());
        $this->assertDatabaseHas('patient_package_sales', [
            'patient_package_id' => $package->id,
            'user_id' => $sales[0]->id,
            'commission_amount' => 15,
        ]);
    }

    public function test_filament_consumption_create_action_deducts_and_syncs_employees(): void
    {
        $this->actingAs(User::factory()->create());
        $package = $this->patient->patientPackages()->create([
            'package_name' => 'Web 划扣套餐',
            'total_sessions' => 5,
            'remaining_sessions' => 5,
            'status' => 'active',
        ]);
        $therapists = User::factory()->count(2)->create();

        \Livewire\Livewire::test(
            \App\Filament\Resources\PatientProfileResource\RelationManagers\ConsumptionRecordsRelationManager::class,
            ['ownerRecord' => $this->patient, 'pageClass' => \App\Filament\Resources\PatientProfileResource\Pages\EditPatientProfile::class]
        )
            ->callTableAction('create', null, [
                'patient_package_id' => $package->id,
                'employee_ids' => $therapists->pluck('id')->all(),
                'deducted_sessions' => 2,
                'treatment_date' => '2026-12-10',
                'treatment_content' => 'Web Action 测试',
                'remaining_sessions' => 0,
                'package_name' => '',
                'source_type' => ConsumptionRecord::SOURCE_MEMBER,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame(3, $package->refresh()->remaining_sessions);
        $record = ConsumptionRecord::query()->where('treatment_content', 'Web Action 测试')->firstOrFail();
        $this->assertSame('Web 划扣套餐', $record->package_name);
        $this->assertSame(3, $record->remaining_sessions);
        $this->assertSame(2, $record->employees()->count());
        $this->assertDatabaseHas('consumption_record_user', [
            'consumption_record_id' => $record->id,
            'user_id' => $therapists[0]->id,
            'commission_amount' => 15,
        ]);
    }

    public function test_upgrade_accumulates_sessions_and_creates_transfer_record_without_rededuction(): void
    {
        $oldPackage = $this->patient->patientPackages()->create([
            'package_name' => '旧十次卡',
            'total_sessions' => 10,
            'remaining_sessions' => 4,
            'status' => 'active',
            'expiry_date' => now()->addMonth()->toDateString(),
        ]);
        $newRehabPackage = $this->createRehabPackage([
            'package_code' => 'RP-UPGRADE-001',
            'price' => 2000,
            'total_sessions' => 20,
            'validity_days' => 30,
        ]);
        $sales = User::factory()->count(2)->create();

        $newPackage = app(PackageService::class)->upgrade($oldPackage, $newRehabPackage, [
            'used_sessions' => 6,
            'sales_ids' => $sales->pluck('id')->all(),
            'sales_type' => 2,
            'diff' => 1000,
        ]);

        $this->assertSame(30, $newPackage->total_sessions);
        $this->assertSame(18, $newPackage->remaining_sessions);
        $this->assertSame('active', $newPackage->status);
        $this->assertSame('upgraded', $oldPackage->refresh()->status);
        $this->assertSame(0, $oldPackage->remaining_sessions);
        $this->assertSame(10.0, (float) $newPackage->sales_commission);
        $this->assertDatabaseHas('consumption_records', [
            'patient_package_id' => $newPackage->id,
            'deducted_sessions' => 0,
            'remaining_sessions' => 18,
        ]);
        $this->assertSame(18, $newPackage->refresh()->remaining_sessions);
    }

    public function test_anonymous_trial_creates_standalone_record_and_splits_commission(): void
    {
        $therapists = User::factory()->count(2)->create();

        $record = app(ConsumptionService::class)->createAnonymousTrial([
            'amount' => 99,
            'treatment_date' => '2026-12-10',
            'treatment_content' => '首次体验',
        ], $therapists->pluck('id')->all());

        $this->assertTrue($record->is_anonymous);
        $this->assertNull($record->patient_profile_id);
        $this->assertNull($record->patient_package_id);
        $this->assertSame(ConsumptionRecord::SOURCE_TRIAL, $record->source_type);
        $this->assertSame('99.00', $record->amount);
        $this->assertSame(7.5, (float) $record->employees()->first()->pivot->commission_amount);
    }

    public function test_guest_appointment_can_be_created_and_updated(): void
    {
        $service = app(AppointmentService::class);
        $appointment = $service->create([
            'is_guest' => true,
            'guest_name' => '散客王先生',
            'therapist_id' => null,
            'start_time' => '2026-12-11 09:00:00',
            'end_time' => '2026-12-11 10:00:00',
            'status' => Appointment::STATUS_BOOKED,
        ]);

        $this->assertTrue($appointment->is_guest);
        $this->assertNull($appointment->patient_profile_id);
        $this->assertSame('散客王先生 (无档案)', $appointment->client_name);

        $service->update($appointment, ['status' => Appointment::STATUS_FULFILLED]);
        $this->assertSame(Appointment::STATUS_FULFILLED, $appointment->refresh()->status);
    }

    private function createBusinessTables(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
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

        Schema::create('patient_profiles', function (Blueprint $table): void {
            $table->id();
            $table->string('patient_id')->unique();
            $table->string('name');
            $table->timestamps();
        });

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
            $table->boolean('is_extendable')->default(false);
            $table->integer('extension_days')->default(0);
            $table->boolean('is_shareable')->default(false);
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

        Schema::create('appointments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('patient_profile_id')->nullable();
            $table->boolean('is_guest')->default(0);
            $table->string('guest_name')->nullable();
            $table->unsignedBigInteger('therapist_id')->nullable();
            $table->dateTime('start_time');
            $table->dateTime('end_time');
            $table->text('remark')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createRehabPackage(array $overrides = []): RehabPackage
    {
        return RehabPackage::create(array_merge([
            'package_code' => 'RP-TEST-001',
            'name' => '测试康复套餐',
            'price' => 100,
            'original_price' => 100,
            'average_price' => 100,
            'total_sessions' => 1,
            'validity_days' => 30,
            'status' => 1,
            'package_type' => '单次',
        ], $overrides));
    }
}
