<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class AppVersion extends Model
{
    protected $fillable = [
        'platform',
        'version_name',
        'version_code',
        'apk_path',
        'apk_size',
        'apk_sha256',
        'release_notes',
        'is_force',
        'is_active',
    ];

    protected $casts = [
        'version_code' => 'integer',
        'apk_size' => 'integer',
        'is_force' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected $appends = [
        'formatted_size',
        'download_url',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $version): void {
            if (! $version->isDirty('apk_path') || blank($version->apk_path)) {
                return;
            }

            $disk = Storage::disk('public');
            if (! $disk->exists($version->apk_path)) {
                return;
            }

            $version->apk_size = (int) $disk->size($version->apk_path);
            $version->apk_sha256 = hash_file('sha256', $disk->path($version->apk_path)) ?: null;
        });
    }

    public function getFormattedSizeAttribute(): string
    {
        $bytes = max(0, (int) $this->apk_size);

        if ($bytes >= 1024 * 1024) {
            return number_format($bytes / (1024 * 1024), 1).' MB';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1).' KB';
        }

        return $bytes.' B';
    }

    public function getDownloadUrlAttribute(): ?string
    {
        if (! $this->id) {
            return null;
        }

        return url('/api/v1/app/version/'.$this->id.'/download');
    }

    public function getApkFileNameAttribute(): string
    {
        return 'rhis-pad-v'.$this->version_name.'.apk';
    }
}
