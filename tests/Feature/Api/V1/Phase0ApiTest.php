<?php

namespace Tests\Feature\Api\V1;

use App\Http\Controllers\Api\V1\AuthController;
use App\Models\Campaign;
use App\Models\RehabPackage;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class Phase0ApiTest extends TestCase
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

        abort_unless(DB::getDriverName() === 'sqlite' && DB::getDatabaseName() === ':memory:', 500, 'API 测试必须运行在内存 SQLite。');

        $this->createApiTables();
    }

    public function test_login_issues_scoped_token_and_me_returns_device_permissions(): void
    {
        $user = User::factory()->create([
            'username' => 'pad_doctor',
            'email' => 'doctor@example.com',
            'password' => Hash::make('secret123'),
            'resigned_at' => null,
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'account' => 'pad_doctor',
            'password' => 'secret123',
            'device_name' => '门店1号Pad',
        ]);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('message', '登录成功')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.device_name', '门店1号Pad')
            ->assertJsonPath('data.abilities', AuthController::PAD_ABILITIES)
            ->assertJsonPath('data.user.id', $user->id);

        $token = $response->json('data.access_token');
        $this->assertNotEmpty($token);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => '门店1号Pad',
        ]);

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.device_name', '门店1号Pad')
            ->assertJsonPath('data.user.username', 'pad_doctor')
            ->assertJsonCount(5, 'data.abilities');
    }

    public function test_login_supports_email_and_rejects_resigned_employee(): void
    {
        $user = User::factory()->create([
            'username' => 'email_login_user',
            'email' => 'email-login@example.com',
            'password' => Hash::make('secret123'),
        ]);

        $this->postJson('/api/v1/auth/login', [
            'account' => 'email-login@example.com',
            'password' => 'secret123',
        ])->assertOk()->assertJsonPath('data.user.id', $user->id);

        $user->update(['resigned_at' => now()->toDateString()]);
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/v1/auth/login', [
            'account' => 'email-login@example.com',
            'password' => 'secret123',
        ])->assertStatus(403)->assertJsonPath('code', 403);
    }

    public function test_login_validation_and_invalid_credentials_return_standard_json(): void
    {
        $this->postJson('/api/v1/auth/login', [])
            ->assertStatus(422)
            ->assertJsonPath('code', 422)
            ->assertJsonPath('message', '请求参数校验失败')
            ->assertJsonStructure(['data' => ['errors' => ['account', 'password']]]);

        User::factory()->create([
            'username' => 'pad_doctor',
            'password' => Hash::make('correct-password'),
        ]);

        $this->postJson('/api/v1/auth/login', [
            'account' => 'pad_doctor',
            'password' => 'wrong-password',
        ])
            ->assertStatus(401)
            ->assertJsonPath('code', 401)
            ->assertJsonPath('message', '账号或密码错误')
            ->assertJsonMissingPath('data.access_token');
    }

    public function test_http_client_errors_and_rate_limit_use_standard_json(): void
    {
        $this->getJson('/api/v1/auth/login')
            ->assertStatus(405)
            ->assertJsonPath('code', 405)
            ->assertJsonPath('message', '请求方法不被允许');

        User::factory()->create([
            'username' => 'throttled_user',
            'password' => Hash::make('correct-password'),
        ]);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'account' => 'throttled_user',
                'password' => 'wrong-password',
            ])->assertStatus(401);
        }

        $this->postJson('/api/v1/auth/login', [
            'account' => 'throttled_user',
            'password' => 'wrong-password',
        ])
            ->assertStatus(429)
            ->assertJsonPath('code', 429)
            ->assertJsonPath('message', '请求过于频繁，请稍后再试');
    }

    public function test_unauthenticated_api_returns_401_instead_of_redirect(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('code', 401)
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_dictionaries_init_returns_active_data_and_exact_assessment_keys(): void
    {
        $activeEmployee = User::factory()->create(['name' => '在职康复师', 'resigned_at' => null]);
        User::factory()->create(['name' => '已离职康复师', 'resigned_at' => now()->subDay()]);
        User::factory()->create(['name' => '未来离职康复师', 'resigned_at' => now()->addDay()]);

        $rehabPackage = RehabPackage::create([
            'package_code' => 'RP-API-001',
            'name' => 'Pad 字典套餐',
            'price' => 299,
            'original_price' => 399,
            'average_price' => 299,
            'total_sessions' => 8,
            'validity_days' => 30,
            'status' => 1,
            'package_type' => '疗程卡',
        ]);
        RehabPackage::create([
            'package_code' => 'RP-API-DISABLED',
            'name' => '停用套餐',
            'status' => 0,
            'package_type' => '单次',
        ]);

        $campaign = Campaign::create([
            'name' => 'Pad 活动',
            'start_date' => now()->subHour(),
            'end_date' => now()->addHour(),
            'is_active' => true,
        ]);
        $campaign->rehabPackages()->attach($rehabPackage->id, ['extra_count' => 3]);

        $token = $activeEmployee->createToken('测试Pad', AuthController::PAD_ABILITIES)->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/v1/dictionaries/init');

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonCount(1, 'data.employees')
            ->assertJsonCount(1, 'data.rehab_packages')
            ->assertJsonPath('data.rehab_packages.0.id', $rehabPackage->id)
            ->assertJsonCount(1, 'data.campaigns')
            ->assertJsonPath('data.campaigns.0.rules.0.extra_count', 3)
            ->assertJsonCount(7, 'data.assessment_dictionary.circumference.fields')
            ->assertJsonCount(7, 'data.assessment_dictionary.flexibility.fields')
            ->assertJsonCount(7, 'data.assessment_dictionary.posture_tags.views.0.fields')
            ->assertJsonCount(7, 'data.assessment_dictionary.posture_tags.views.1.fields');

        $postureKeys = collect($response->json('data.assessment_dictionary.posture_tags.views'))
            ->flatMap(fn (array $view): array => $view['fields'])
            ->pluck('key')
            ->all();

        $this->assertSame([
            'side_head',
            'side_cervical',
            'side_scapula',
            'side_thoracic',
            'side_lumbar',
            'side_pelvis',
            'side_knee',
            'back_cervical',
            'back_shoulder',
            'back_scapula',
            'back_thoracolumbar',
            'back_pelvis',
            'back_knee',
            'back_foot',
        ], $postureKeys);
    }

    public function test_logout_revokes_only_current_device_token(): void
    {
        $user = User::factory()->create();
        $current = $user->createToken('当前Pad', AuthController::PAD_ABILITIES);
        $other = $user->createToken('另一台Pad', AuthController::PAD_ABILITIES);

        $this->withToken($current->plainTextToken)
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('code', 0);

        $this->assertNull(PersonalAccessToken::findToken($current->plainTextToken));
        $this->assertNotNull(PersonalAccessToken::findToken($other->plainTextToken));

        $this->app['auth']->forgetGuards();

        $this->withToken($current->plainTextToken)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(401);
    }

    public function test_resigned_users_existing_token_is_rejected_and_deleted(): void
    {
        $user = User::factory()->create(['resigned_at' => now()->subDay()]);
        $token = $user->createToken('旧Pad', AuthController::PAD_ABILITIES);

        $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/dictionaries/init')
            ->assertStatus(403)
            ->assertJsonPath('code', 403);

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->accessToken->id]);
    }

    private function createApiTables(): void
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
    }
}
