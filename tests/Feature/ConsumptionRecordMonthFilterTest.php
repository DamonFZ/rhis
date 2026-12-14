<?php

namespace Tests\Feature;

use App\Filament\Resources\ConsumptionRecordResource\Pages\ManageConsumptionRecords;
use App\Models\ConsumptionRecord;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class ConsumptionRecordMonthFilterTest extends TestCase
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

        abort_unless(DB::getDriverName() === 'sqlite' && DB::getDatabaseName() === ':memory:', 500, '筛选测试必须运行在内存 SQLite。');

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
            $table->timestamps();
        });

        Schema::create('consumption_records', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('patient_profile_id')->nullable();
            $table->boolean('is_anonymous')->default(false);
            $table->tinyInteger('source_type')->default(0);
            $table->string('package_name')->nullable();
            $table->decimal('amount', 10, 2)->nullable();
            $table->unsignedInteger('deducted_sessions')->default(1);
            $table->unsignedInteger('remaining_sessions')->default(0);
            $table->date('treatment_date');
            $table->text('treatment_content')->nullable();
            $table->string('customer_signature_path')->nullable();
            $table->timestamps();
        });

        Schema::create('consumption_record_user', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('consumption_record_id');
            $table->unsignedBigInteger('user_id');
            $table->decimal('commission_amount', 10, 2)->nullable();
            $table->timestamps();
        });

        $this->actingAs(User::create([
            'name' => '筛选测试管理员',
            'email' => 'filter-test@example.com',
            'password' => bcrypt('password'),
        ]));
    }

    public function test_month_filter_options_current_month_and_badge(): void
    {
        ConsumptionRecord::create(['treatment_date' => '2026-10-31', 'deducted_sessions' => 1]);
        ConsumptionRecord::create(['treatment_date' => '2026-11-01', 'deducted_sessions' => 1]);

        $component = Livewire::test(ManageConsumptionRecords::class);

        $component->assertTableFilterExists('treatment_month', function ($filter): bool {
            $schema = $filter->getFormSchema();
            $select = collect($schema)->first(fn ($component): bool => $component instanceof \Filament\Forms\Components\Select);
            $this->assertNotNull($select);
            $options = $select->getOptions();

            $this->assertSame(now()->format('Y-m'), array_key_first($options));
            $this->assertSame(now()->format('Y年m月'), $options[now()->format('Y-m')]);
            $this->assertSame('2026-11', array_keys($options)[1]);
            $this->assertSame('2026年11月', $options['2026-11']);
            $this->assertSame('2026-10', array_keys($options)[2]);

            return true;
        });
    }

    public function test_month_filter_only_shows_selected_month_including_boundary_dates(): void
    {
        $october = $this->createRecord('2026-10-31');
        $novemberStart = $this->createRecord('2026-11-01');
        $novemberEnd = $this->createRecord('2026-11-30');
        $december = $this->createRecord('2026-12-01');

        Livewire::test(ManageConsumptionRecords::class)
            ->assertCanSeeTableRecords([$october, $novemberStart, $novemberEnd, $december])
            ->filterTable('treatment_month', ['month' => '2026-11'])
            ->assertCanSeeTableRecords([$novemberStart, $novemberEnd])
            ->assertCanNotSeeTableRecords([$october, $december])
            ->assertSee('康复月份: 2026年11月')
            ->removeTableFilter('treatment_month')
            ->assertCanSeeTableRecords([$october, $novemberStart, $novemberEnd, $december]);
    }

    private function createRecord(string $date): ConsumptionRecord
    {
        return ConsumptionRecord::create([
            'source_type' => 1,
            'is_anonymous' => true,
            'deducted_sessions' => 1,
            'treatment_date' => $date,
        ]);
    }
}
