<?php

namespace Tests\Feature\Api\V1;

use App\Models\AppVersion;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AppVersionApiTest extends TestCase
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

        abort_unless(DB::getDriverName() === 'sqlite' && DB::getDatabaseName() === ':memory:', 500, '版本 API 测试必须运行在内存 SQLite。');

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

        Storage::fake('public');
    }

    public function test_check_is_public_and_returns_null_when_no_active_version(): void
    {
        $this->getJson('/api/v1/app/version/check')
            ->assertOk()
            ->assertJsonPath('data.has_update', false)
            ->assertJsonPath('data.latest', null);
    }

    public function test_check_returns_highest_active_version_and_update_flag(): void
    {
        $this->createVersion('1.0.0', 1, true, false);
        $latest = $this->createVersion('1.0.2', 3, true, true);
        $this->createVersion('1.0.9', 9, false, false);

        $this->getJson('/api/v1/app/version/check?current_version_code=2')
            ->assertOk()
            ->assertJsonPath('data.has_update', true)
            ->assertJsonPath('data.latest.id', $latest->id)
            ->assertJsonPath('data.latest.version_name', '1.0.2')
            ->assertJsonPath('data.latest.version_code', 3)
            ->assertJsonPath('data.latest.apk_size', 22)
            ->assertJsonPath('data.latest.formatted_size', '22 B')
            ->assertJsonPath('data.latest.apk_sha256', hash('sha256', 'rhis-apk-smoke-content'))
            ->assertJsonPath('data.latest.is_force', true)
            ->assertJsonPath('data.latest.download_url', url('/api/v1/app/version/'.$latest->id.'/download'))
            ->assertJsonPath('data.latest.published_at', fn ($value): bool => is_string($value) && $value !== '');

        $this->getJson('/api/v1/app/version/check?current_version_code=3')
            ->assertOk()
            ->assertJsonPath('data.has_update', false);

        $this->getJson('/api/v1/app/version/check?platform=ios')
            ->assertOk()
            ->assertJsonPath('data.latest', null);
    }

    public function test_download_returns_apk_with_exact_length_and_filename(): void
    {
        $version = $this->createVersion('1.0.2', 3, true, false);

        $response = $this->get('/api/v1/app/version/'.$version->id.'/download');

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.android.package-archive')
            ->assertHeader('Content-Length', '22')
            ->assertHeader('Content-Disposition', 'attachment; filename="rhis-pad-v1.0.2.apk"');

        $this->assertSame('rhis-apk-smoke-content', $response->streamedContent());
    }

    public function test_download_returns_404_for_missing_version_or_file(): void
    {
        $this->getJson('/api/v1/app/version/999/download')
            ->assertNotFound()
            ->assertJsonPath('message', '版本不存在');

        $version = AppVersion::create([
            'platform' => 'android',
            'version_name' => '9.9.9',
            'version_code' => 99,
            'apk_path' => 'releases/missing.apk',
            'is_active' => true,
        ]);

        $this->getJson('/api/v1/app/version/'.$version->id.'/download')
            ->assertNotFound()
            ->assertJsonPath('message', 'APK 文件不存在或已被移除');
    }

    private function createVersion(string $name, int $code, bool $active, bool $force): AppVersion
    {
        Storage::disk('public')->put('releases/test-'.$code.'.apk', 'rhis-apk-smoke-content');

        return AppVersion::create([
            'platform' => 'android',
            'version_name' => $name,
            'version_code' => $code,
            'apk_path' => 'releases/test-'.$code.'.apk',
            'release_notes' => "1. 修复对比\n2. 优化上传",
            'is_active' => $active,
            'is_force' => $force,
        ]);
    }
}
