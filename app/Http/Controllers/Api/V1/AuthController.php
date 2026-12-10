<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public const PAD_ABILITIES = [
        'pad:appointments',
        'pad:patients',
        'pad:consumptions',
        'pad:assessments',
        'pad:imaging',
    ];

    public function login(LoginRequest $request): JsonResponse
    {
        $account = $request->input('account');
        $user = User::query()
            ->where(function ($query) use ($account): void {
                $query->where('username', $account)->orWhere('email', $account);
            })
            ->first();

        if (! $user || ! Hash::check($request->input('password'), $user->password)) {
            return ApiResponse::error(401, '账号或密码错误');
        }

        if ($user->hasResigned()) {
            return ApiResponse::error(403, '该员工已离职，禁止登录 Pad');
        }

        $deviceName = $request->input('device_name', '门店 Pad');
        $token = $user->createToken($deviceName, self::PAD_ABILITIES);

        return ApiResponse::success([
            'token_type' => 'Bearer',
            'access_token' => $token->plainTextToken,
            'expires_at' => null,
            'device_name' => $deviceName,
            'abilities' => self::PAD_ABILITIES,
            'user' => $this->userData($user),
        ], '登录成功');
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return ApiResponse::success(null, '已退出登录');
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user->currentAccessToken();

        return ApiResponse::success([
            'user' => $this->userData($user),
            'device_name' => $token->name,
            'abilities' => $token->abilities,
            'last_used_at' => $token->last_used_at?->toIso8601String(),
            'expires_at' => $token->expires_at?->toIso8601String(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function userData(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'position' => $user->position,
            'resigned_at' => $user->resigned_at?->toDateString(),
        ];
    }
}
