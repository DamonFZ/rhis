<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppVersion;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AppVersionController extends Controller
{
    /**
     * 公开版本检测：无需登录，登录页/Token 失效时也可检查更新。
     */
    public function check(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'platform' => ['nullable', 'string', 'max:20'],
            'current_version_code' => ['nullable', 'integer', 'min:0'],
        ]);

        $platform = $validated['platform'] ?? 'android';
        $currentVersionCode = (int) ($validated['current_version_code'] ?? 0);

        $latest = AppVersion::query()
            ->where('platform', $platform)
            ->where('is_active', true)
            ->orderByDesc('version_code')
            ->first();

        if (! $latest) {
            return ApiResponse::success([
                'has_update' => false,
                'latest' => null,
            ]);
        }

        return ApiResponse::success([
            'has_update' => $latest->version_code > $currentVersionCode,
            'latest' => $this->versionPayload($latest),
        ]);
    }

    /**
     * APK 流式下载，显式提供精确 Content-Length 与规范文件名。
     */
    public function download(int $id): StreamedResponse|Response|JsonResponse
    {
        $version = AppVersion::query()->find($id);

        if (! $version) {
            return ApiResponse::error(404, '版本不存在');
        }

        $disk = Storage::disk('public');
        if (blank($version->apk_path) || ! $disk->exists($version->apk_path)) {
            return ApiResponse::error(404, 'APK 文件不存在或已被移除');
        }

        $size = $version->apk_size > 0 ? $version->apk_size : (int) $disk->size($version->apk_path);
        $headers = [
            'Content-Type' => 'application/vnd.android.package-archive',
            'Content-Length' => (string) $size,
            'Content-Disposition' => 'attachment; filename="'.$version->apk_file_name.'"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ];

        return $disk->download($version->apk_path, $version->apk_file_name, $headers);
    }

    /**
     * @return array<string, mixed>
     */
    private function versionPayload(AppVersion $version): array
    {
        return [
            'id' => $version->id,
            'platform' => $version->platform,
            'version_name' => $version->version_name,
            'version_code' => $version->version_code,
            'apk_size' => $version->apk_size,
            'formatted_size' => $version->formatted_size,
            'apk_sha256' => $version->apk_sha256,
            'release_notes' => $version->release_notes,
            'is_force' => $version->is_force,
            'download_url' => $version->download_url,
            'published_at' => $version->created_at?->toIso8601String(),
        ];
    }
}
