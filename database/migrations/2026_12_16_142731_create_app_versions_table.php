<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_versions', function (Blueprint $table): void {
            $table->id();
            $table->string('platform', 20)->default('android')->comment('平台：android');
            $table->string('version_name', 50)->comment('版本名，如 1.0.2');
            $table->unsignedInteger('version_code')->comment('版本号，同一平台内递增且唯一');
            $table->string('apk_path', 255)->comment('APK 在 public 磁盘的相对路径');
            $table->unsignedBigInteger('apk_size')->default(0)->comment('APK 字节数');
            $table->string('apk_sha256', 64)->nullable()->comment('APK SHA-256 校验值');
            $table->text('release_notes')->nullable()->comment('更新日志');
            $table->boolean('is_force')->default(false)->comment('是否强制更新');
            $table->boolean('is_active')->default(true)->comment('是否发布生效');
            $table->timestamps();

            $table->index('platform');
            $table->index('version_code');
            $table->unique(['platform', 'version_code'], 'app_versions_platform_version_unique');
            $table->index(['platform', 'is_active', 'version_code'], 'app_versions_latest_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_versions');
    }
};
