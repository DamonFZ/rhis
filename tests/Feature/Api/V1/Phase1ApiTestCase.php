<?php

namespace Tests\Feature\Api\V1;

use App\Http\Controllers\Api\V1\AuthController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

abstract class Phase1ApiTestCase extends TestCase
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

        abort_unless(DB::getDriverName() === 'sqlite' && DB::getDatabaseName() === ':memory:', 500, 'Phase 1 API 测试必须运行在内存 SQLite。');

        $this->createAuthTables();
    }

    protected function createApiUser(array $attributes = []): User
    {
        return User::factory()->create($attributes);
    }

    protected function authenticatePad(User $user, array $abilities = AuthController::PAD_ABILITIES): string
    {
        $token = $user->createToken('测试Pad', $abilities)->plainTextToken;
        $this->withToken($token);

        return $token;
    }

    protected function createPatientProfilesTable(): void
    {
        Schema::create('patient_profiles', function (Blueprint $table): void {
            $table->id();
            $table->string('wechat_openid')->nullable();
            $table->string('bind_token')->nullable();
            $table->string('patient_id')->unique();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->date('join_date')->nullable();
            $table->string('membership_no')->nullable();
            $table->text('initial_symptoms')->nullable();
            $table->timestamps();
        });
    }

    private function createAuthTables(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable()->unique();
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('position')->nullable();
            $table->date('resigned_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }
}
