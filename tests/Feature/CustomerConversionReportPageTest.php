<?php

namespace Tests\Feature;

use App\Filament\Pages\CustomerConversionReport;
use App\Models\PatientPackage;
use App\Models\PatientProfile;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerConversionReportPageTest extends TestCase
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

        abort_unless(DB::getDriverName() === 'sqlite' && DB::getDatabaseName() === ':memory:', 500, '转化报表页面测试必须运行在内存 SQLite。');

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
            $table->timestamps();
        });

        Schema::create('patient_packages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('patient_profile_id');
            $table->string('package_name')->nullable();
            $table->string('package_type')->nullable();
            $table->decimal('price', 10, 2)->default(0);
            $table->date('purchase_date')->nullable();
            $table->decimal('sales_commission', 10, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('commission_settings', function (Blueprint $table): void {
            $table->id();
            $table->decimal('service_commission', 10, 2)->default(15);
            $table->decimal('sales_type_1_rate', 5, 2)->default(3);
            $table->decimal('sales_type_2_rate', 5, 2)->default(1);
            $table->decimal('sales_type_3_rate', 5, 2)->default(1);
            $table->timestamps();
        });

        $this->actingAs(User::create([
            'name' => '管理员',
            'email' => 'conversion-report-test@example.com',
            'password' => bcrypt('password'),
        ]));

        $profile = PatientProfile::create([
            'patient_id' => 'LSJK-001',
            'name' => '当天购卡',
            'join_date' => '2026-01-05',
        ]);
        PatientPackage::create([
            'patient_profile_id' => $profile->id,
            'package_name' => '疗程卡',
            'package_type' => '疗程卡',
            'price' => 199,
            'purchase_date' => '2026-01-05',
        ]);
    }

    public function test_page_renders_report_and_filter_state(): void
    {
        Livewire::test(CustomerConversionReport::class)
            ->set('year', 2026)
            ->assertOk()
            ->assertSee('年度新增客户')
            ->assertSee('已转化客户')
            ->assertSee('年度整体转化率')
            ->assertSee('当日转化（0天）')
            ->assertSee('月度同期群明细')
            ->assertSet('year', 2026);
    }

    public function test_opening_month_details_populates_customers(): void
    {
        Livewire::test(CustomerConversionReport::class)
            ->set('year', 2026)
            ->call('openMonthDetails', 1, 'all')
            ->assertSet('detailMonth', 1)
            ->assertSet('detailStatus', 'all')
            ->assertSee('当天购卡');
    }

    public function test_detail_status_filter_switches(): void
    {
        Livewire::test(CustomerConversionReport::class)
            ->set('year', 2026)
            ->call('openMonthDetails', 1, 'all')
            ->call('updateDetailStatus', 'unconverted')
            ->assertSet('detailStatus', 'unconverted');
    }
}
