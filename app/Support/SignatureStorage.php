<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class SignatureStorage
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    /**
     * 支持上传文件或 data:image/png;base64 / data:image/webp;base64 / 纯 Base64。
     */
    public static function store(UploadedFile|string|null $signature): ?string
    {
        if ($signature === null || $signature === '') {
            return null;
        }

        if ($signature instanceof UploadedFile) {
            if (! $signature->isValid() || $signature->getSize() > self::MAX_BYTES) {
                throw new InvalidArgumentException('签名图片不能超过 5 MB');
            }

            $extension = strtolower($signature->getClientOriginalExtension());
            $mime = $signature->getMimeType();
            $map = [
                'image/png' => 'png',
                'image/webp' => 'webp',
            ];

            if (! isset($map[$mime])) {
                throw new InvalidArgumentException('签名仅支持 PNG 或 WebP 图片');
            }

            $extension = $map[$mime];
            $contents = file_get_contents($signature->getRealPath());
        } else {
            if (strlen($signature) > 7 * 1024 * 1024) {
                throw new InvalidArgumentException('签名 Base64 内容过大');
            }

            $extension = self::extensionFromBase64($signature);
            $contents = self::decodeBase64($signature);

            if ($contents === false || strlen($contents) > self::MAX_BYTES) {
                throw new InvalidArgumentException('签名图片无效或超过 5 MB');
            }
        }

        if (! self::isSupportedImage($contents, $extension)) {
            throw new InvalidArgumentException('签名文件不是有效的 PNG 或 WebP 图片');
        }

        $directory = 'signatures/'.now()->format('Y-m-d');
        $path = $directory.'/'.Str::uuid()->toString().'.'.$extension;
        Storage::disk('public')->put($path, $contents);

        return $path;
    }

    private static function extensionFromBase64(string $value): string
    {
        if (preg_match('/^data:image\/(png|webp);base64,/i', $value, $matches) === 1) {
            return strtolower($matches[1]);
        }

        return 'png';
    }

    private static function decodeBase64(string $value): string|false
    {
        if (str_starts_with($value, 'data:')) {
            $parts = explode(',', $value, 2);
            $value = $parts[1] ?? '';
        }

        $value = preg_replace('/\s+/', '', $value);

        return base64_decode($value, true);
    }

    private static function isSupportedImage(string $contents, string $extension): bool
    {
        $imageInfo = @getimagesizefromstring($contents);

        if ($imageInfo === false) {
            return false;
        }

        $expectedType = $extension === 'png' ? IMAGETYPE_PNG : IMAGETYPE_WEBP;

        return ($imageInfo[2] ?? null) === $expectedType;
    }
}
