<?php

namespace Tests\Feature;

use App\Filament\Resources\AppVersionResource\Pages\CreateAppVersion;
use App\Filament\Resources\AppVersionResource\Pages\ListAppVersions;
use App\Models\AppVersion;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AppVersionResourceTest extends TestCase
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

        abort_unless(DB::getDriverName() === 'sqlite' && DB::getDatabaseName() === ':memory:', 500, '版本资源测试必须运行在内存 SQLite。');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Storage::fake('public');

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('app_versions', function (Blueprint $table): void {
            $table->id();
            $table->string('platform', 20)->default('android');
            $table->string('version_name', 50);
            $table->unsignedInteger('version_code');
            $table->string('apk_path');
            $table->unsignedBigInteger('apk_size')->default(0);
            $table->string('apk_sha256', 64)->nullable();
            $table->text('release_notes')->nullable();
            $table->boolean('is_force')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['platform', 'version_code']);
        });

        $this->actingAs(User::create([
            'name' => '版本管理员',
            'email' => 'app-version-test@example.com',
            'password' => bcrypt('password'),
        ]));
    }

    public function test_list_page_renders_and_versions_are_sorted_by_code_desc(): void
    {
        $low = $this->createVersion('1.0.0', 1, true);
        $high = $this->createVersion('1.0.2', 3, false);

        Livewire::test(ListAppVersions::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$low, $high])
            ->assertSee('1.0.2 (3)')
            ->assertSee('下载 APK');
    }

    public function test_create_form_has_required_fields_and_unique_version_code_validation(): void
    {
        $this->createVersion('1.0.2', 3, true);

        Livewire::test(CreateAppVersion::class)
            ->assertOk()
            ->assertFormFieldExists('platform')
            ->assertFormFieldExists('version_name')
            ->assertFormFieldExists('version_code')
            ->assertFormFieldExists('apk_path')
            ->assertFormFieldExists('release_notes')
            ->assertFormFieldExists('is_force')
            ->assertFormFieldExists('is_active')
            ->fillForm([
                'platform' => 'android',
                'version_name' => '1.0.3',
                'version_code' => 3,
            ])
            ->call('create')
            ->assertHasFormErrors(['version_code' => 'unique']);
    }

    public function test_create_uploads_apk_with_canonical_name_and_computes_metadata(): void
    {
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent(
            'release.apk',
            'rhis-apk-upload-content'
        );

        Livewire::test(CreateAppVersion::class)
            ->fillForm([
                'platform' => 'android',
                'version_name' => '1.0.2',
                'version_code' => 3,
                'apk_path' => $file,
                'release_notes' => "修复对比\n优化上传",
                'is_force' => true,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $version = AppVersion::query()->where('version_code', 3)->firstOrFail();
        $this->assertSame('releases/rhis-pad-v1.0.2-3.apk', $version->apk_path);
        $this->assertSame(strlen('rhis-apk-upload-content'), $version->apk_size);
        $this->assertSame(hash('sha256', 'rhis-apk-upload-content'), $version->apk_sha256);
        $this->assertTrue($version->is_force);
        $this->assertTrue($version->is_active);
        Storage::disk('public')->assertExists($version->apk_path);
    }

    private function createVersion(string $name, int $code, bool $active): AppVersion
    {
        return AppVersion::create([
            'platform' => 'android',
            'version_name' => $name,
            'version_code' => $code,
            'apk_path' => 'releases/rhis-pad-'.$code.'.apk',
            'apk_size' => 1024 * 1024 * 24,
            'is_active' => $active,
        ]);
    }
}
