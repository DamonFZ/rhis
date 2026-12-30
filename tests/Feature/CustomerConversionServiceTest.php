<?php

namespace Tests\Feature;

use App\Models\PatientPackage;
use App\Models\PatientProfile;
use App\Services\CustomerConversionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerConversionServiceTest extends TestCase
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

        abort_unless(DB::getDriverName() === 'sqlite' && DB::getDatabaseName() === ':memory:', 500, '转化统计测试必须运行在内存 SQLite。');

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

        $this->seedFixtures();
    }

    public function test_annual_report_computes_cohort_conversion_and_buckets(): void
    {
        $report = (new CustomerConversionService)->getAnnualReport(2026, false);
        $summary = $report['summary'];

        // 7 个新增，6 个转化，1 个未转化
        $this->assertSame(7, $summary['new_customers']);
        $this->assertSame(6, $summary['converted_customers']);
        $this->assertSame(1, $summary['unconverted_customers']);
        $this->assertSame(85.7, $summary['conversion_rate']);

        // 当天(0天)：p1/p4/p6 = 3，占已转化 50%
        $this->assertSame(3, $summary['same_day_customers']);
        $this->assertSame(50.0, $summary['same_day_share']);

        // 周期 [0,0,0,1,21,37]：平均 9.8，中位 0.5
        $this->assertSame(9.8, $summary['average_cycle_days']);
        $this->assertSame(0.5, $summary['median_cycle_days']);

        $distribution = $summary['cycle_distribution'];
        $this->assertSame(3, $distribution['same_day']['count']);
        $this->assertSame(1, $distribution['days_1_7']['count']);
        $this->assertSame(1, $distribution['days_8_30']['count']);
        $this->assertSame(1, $distribution['days_over_30']['count']);

        // 1 月明细：新增 5、转化 4、率 80%、当日 2、1-7 为 1、8-30 为 1、30+ 为 0
        $january = collect($report['monthly'])->firstWhere('month', 1);
        $this->assertSame(5, $january['new_customers']);
        $this->assertSame(4, $january['converted_customers']);
        $this->assertSame(80.0, $january['conversion_rate']);
        $this->assertSame(2, $january['same_day_customers']);
        $this->assertSame(1, $january['bucket_days_1_7']);
        $this->assertSame(1, $january['bucket_days_8_30']);
        $this->assertSame(0, $january['bucket_days_over_30']);

        // 2 月明细：新增 2、转化 2、率 100%、当日 1（负周期兜底）、30+ 为 1
        $february = collect($report['monthly'])->firstWhere('month', 2);
        $this->assertSame(2, $february['new_customers']);
        $this->assertSame(2, $february['converted_customers']);
        $this->assertSame(100.0, $february['conversion_rate']);
        $this->assertSame(1, $february['same_day_customers']);
        $this->assertSame(1, $february['bucket_days_over_30']);
    }

    public function test_exclude_single_package_removes_single_purchase_from_conversion(): void
    {
        $summary = (new CustomerConversionService)->getAnnualReport(2026, true)['summary'];

        // 单次客户 p4 不计入转化 -> 5 个转化
        $this->assertSame(7, $summary['new_customers']);
        $this->assertSame(5, $summary['converted_customers']);
        $this->assertSame(71.4, $summary['conversion_rate']);
    }

    public function test_month_details_support_status_filter(): void
    {
        $details = (new CustomerConversionService)->getMonthCustomerDetails(2026, 1, false, 'unconverted');

        $this->assertCount(1, $details);
        $this->assertSame('未转化客户', $details->first()['name']);
        $this->assertFalse($details->first()['converted']);
        $this->assertNull($details->first()['first_purchase_date']);
    }

    public function test_negative_cycle_from_backdated_purchase_is_clamped_to_zero(): void
    {
        $details = (new CustomerConversionService)->getMonthCustomerDetails(2026, 2, false, 'converted');

        $backdated = $details->firstWhere('name', '补录负周期');
        $this->assertSame(0, $backdated['cycle_days']);

        $longCycle = $details->firstWhere('name', '长期转化');
        $this->assertSame(37, $longCycle['cycle_days']);
    }

    public function test_available_years_always_includes_current_year(): void
    {
        $years = (new CustomerConversionService)->getAvailableYears();

        $this->assertContains((int) now()->year, $years);
        $this->assertContains(2026, $years);
    }

    private function seedFixtures(): void
    {
        // 1 月 cohort（5 人）
        $p1 = $this->createProfile('LSJK-001', '当天购卡', '2026-01-05');
        $p2 = $this->createProfile('LSJK-002', '次日转化', '2026-01-05');
        $this->createProfile('LSJK-003', '未转化客户', '2026-01-05');
        $p4 = $this->createProfile('LSJK-004', '单次购卡', '2026-01-20');
        $p5 = $this->createProfile('LSJK-005', '月度转化', '2026-01-20');

        // 2 月 cohort（2 人）
        $p6 = $this->createProfile('LSJK-006', '补录负周期', '2026-02-10');
        $p7 = $this->createProfile('LSJK-007', '长期转化', '2026-02-01');

        $this->createPackage($p1, '疗程卡', '2026-01-05'); // 0 天
        $this->createPackage($p2, '疗程卡', '2026-01-06'); // 1 天
        $this->createPackage($p2, '次卡', '2026-02-10');    // 不影响首购
        $this->createPackage($p4, '单次', '2026-01-20');   // 0 天（单次）
        $this->createPackage($p5, '疗程卡', '2026-02-10'); // 21 天
        $this->createPackage($p6, '疗程卡', '2026-02-08'); // 负周期 -> 0
        $this->createPackage($p7, '疗程卡', '2026-03-10'); // 37 天
    }

    private function createProfile(string $no, string $name, string $joinDate): PatientProfile
    {
        return PatientProfile::create([
            'patient_id' => $no,
            'name' => $name,
            'phone' => '13800000000',
            'join_date' => $joinDate,
        ]);
    }

    private function createPackage(PatientProfile $profile, string $type, string $purchaseDate): void
    {
        PatientPackage::create([
            'patient_profile_id' => $profile->id,
            'package_name' => $type.'套餐',
            'package_type' => $type,
            'price' => 199.00,
            'purchase_date' => $purchaseDate,
        ]);
    }
}
