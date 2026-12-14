<?php

namespace Tests\Feature;

use App\Models\ConsumptionRecord;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MonthlyServiceMetricsTest extends TestCase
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

        abort_unless(DB::getDriverName() === 'sqlite' && DB::getDatabaseName() === ':memory:', 500, '统计测试必须运行在内存 SQLite。');

        Schema::create('consumption_records', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('patient_profile_id')->nullable();
            $table->boolean('is_anonymous')->default(false);
            $table->tinyInteger('source_type')->default(0);
            $table->integer('deducted_sessions')->nullable();
            $table->date('treatment_date');
            $table->timestamps();
        });
    }

    public function test_monthly_metrics_match_card_distinct_clients_and_count_all_sessions(): void
    {
        $year = now()->year;
        $month = now()->month;
        $date = sprintf('%04d-%02d-15', $year, $month);

        // 客户 1 两条记录，客户 2 一条；人次应为 2，次数 2+3=5。
        $this->createRecord(1, 2, $date);
        $this->createRecord(1, 3, $date);
        $this->createRecord(2, 1, $date);

        // 散客 patient_profile_id=NULL：不计去重人次，但每次记录计入服务次数。
        $this->createRecord(null, 1, $date);

        // 0 与 NULL 扣减次数兜底为 1。
        $this->createRecord(3, 0, $date);
        $this->createRecord(3, null, $date);

        // 另一月份不计入当月。
        $otherMonth = $month === 1 ? 2 : 1;
        $this->createRecord(1, 8, sprintf('%04d-%02d-10', $year, $otherMonth));

        $metrics = ConsumptionRecord::monthlyServiceMetrics($year);

        $this->assertCount(12, $metrics);
        $this->assertSame(['clients' => 3, 'sessions' => 9], $metrics[$month]);
        $this->assertSame(['clients' => 1, 'sessions' => 8], $metrics[$otherMonth]);

        // 与顶部卡片原查询完全一致：COUNT(DISTINCT patient_profile_id) 自动忽略 NULL。
        $cardClients = ConsumptionRecord::whereMonth('treatment_date', $month)
            ->whereYear('treatment_date', $year)
            ->distinct('patient_profile_id')
            ->count('patient_profile_id');
        $this->assertSame($cardClients, $metrics[$month]['clients']);

        $emptyMonth = 6;
        if ($emptyMonth === $month || $emptyMonth === $otherMonth) {
            $emptyMonth = 7;
        }
        $this->assertSame(['clients' => 0, 'sessions' => 0], $metrics[$emptyMonth]);
    }

    private function createRecord(?int $patientId, ?int $sessions, string $date): void
    {
        ConsumptionRecord::create([
            'patient_profile_id' => $patientId,
            'is_anonymous' => $patientId === null,
            'source_type' => $patientId === null ? 1 : 0,
            'deducted_sessions' => $sessions,
            'treatment_date' => $date,
        ]);
    }
}
