<?php

namespace Tests\Feature;

use App\Filament\Resources\PatientProfileResource\Pages\ListPatientProfiles;
use App\Models\ConsumptionRecord;
use App\Models\PatientProfile;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class PatientProfileRehabCountTest extends TestCase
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

        abort_unless(DB::getDriverName() === 'sqlite' && DB::getDatabaseName() === ':memory:', 500, '客户列表测试必须运行在内存 SQLite。');

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('patient_profiles', function (Blueprint $table): void {
            $table->id();
            $table->string('patient_id')->unique();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->date('join_date')->nullable();
            $table->string('membership_no')->nullable();
            $table->text('initial_symptoms')->nullable();
            $table->timestamps();
        });

        Schema::create('patient_packages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('patient_profile_id');
            $table->string('package_name');
            $table->integer('total_sessions')->default(0);
            $table->integer('remaining_sessions')->default(0);
            $table->decimal('price', 10, 2)->default(0);
            $table->string('status')->default('active');
            $table->date('expiry_date')->nullable();
            $table->timestamps();
        });

        Schema::create('consumption_records', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('patient_profile_id')->nullable();
            $table->boolean('is_anonymous')->default(false);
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

        Schema::create('rehab_packages', function (Blueprint $table): void {
            $table->id();
            $table->string('package_code')->nullable();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('price', 10, 2)->default(0);
            $table->integer('total_sessions')->default(0);
            $table->integer('validity_days')->default(0);
            $table->boolean('status')->default(true);
            $table->string('package_type')->default('single');
            $table->decimal('original_price', 10, 2)->default(0);
            $table->decimal('average_price', 10, 2)->default(0);
            $table->boolean('is_extendable')->default(false);
            $table->integer('extension_days')->default(0);
            $table->boolean('is_shareable')->default(false);
            $table->decimal('service_commission', 10, 2)->default(15);
            $table->date('valid_start_date')->nullable();
            $table->date('valid_end_date')->nullable();
            $table->timestamps();
        });

        Schema::create('physical_assessments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('patient_profile_id');
            $table->timestamps();
        });

        Schema::create('imaging_records', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('patient_profile_id');
            $table->timestamps();
        });

        $this->actingAs(User::create([
            'name' => '管理员',
            'email' => 'patient-list-test@example.com',
            'password' => bcrypt('password'),
        ]));
    }

    public function test_list_shows_rehab_session_count_between_remaining_sessions_and_latest_date(): void
    {
        $withMultipleSessions = PatientProfile::create([
            'patient_id' => 'LSJK-TEST-001',
            'name' => '多次康复',
            'join_date' => '2026-12-01',
        ]);
        $withOneVisit = PatientProfile::create([
            'patient_id' => 'LSJK-TEST-002',
            'name' => '一次康复',
            'join_date' => '2026-12-02',
        ]);

        foreach ([
            ['date' => '2026-12-10', 'sessions' => 1],
            ['date' => '2026-12-15', 'sessions' => 2],
            ['date' => '2026-12-20', 'sessions' => 0],
        ] as $item) {
            ConsumptionRecord::create([
                'patient_profile_id' => $withMultipleSessions->id,
                'treatment_date' => $item['date'],
                'deducted_sessions' => $item['sessions'],
            ]);
        }

        ConsumptionRecord::create([
            'patient_profile_id' => $withOneVisit->id,
            'treatment_date' => '2026-12-18',
            'deducted_sessions' => 1,
        ]);

        $component = Livewire::test(ListPatientProfiles::class)
            ->assertOk()
            ->assertSeeHtmlInOrder(['可用总次数', '康复次数', '最近康复日期']);

        $records = $component->instance()->getTableRecords();
        $counts = $records->mapWithKeys(fn (PatientProfile $record): array => [
            $record->id => (int) $record->rehab_session_count,
        ]);

        $this->assertSame(4, $counts[$withMultipleSessions->id]);
        $this->assertSame(1, $counts[$withOneVisit->id]);
    }
}
