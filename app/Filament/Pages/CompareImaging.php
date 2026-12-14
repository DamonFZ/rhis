<?php

namespace App\Filament\Pages;

use App\Models\ImagingRecord;
use App\Services\ImagingService;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Request;

class CompareImaging extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-photo';

    protected static string $view = 'filament.pages.compare-imaging';

    protected static ?string $title = '康复影像对比';

    protected static bool $shouldRegisterNavigation = false;

    public $records = [];

    public bool $hasError = false;

    public string $errorMessage = '';

    public $photoLabels = ImagingService::WEB_PHOTO_LABELS;

    public function mount(): void
    {
        $idsParam = Request::query('ids');

        if (! $idsParam) {
            $this->hasError = true;
            $this->errorMessage = '缺少必要的记录ID参数';

            return;
        }

        $idsArray = explode(',', $idsParam);
        $idsArray = array_filter(array_map('intval', $idsArray));

        if (empty($idsArray) || count($idsArray) < 2 || count($idsArray) > 5) {
            $this->hasError = true;
            $this->errorMessage = '请选择 2 到 5 条记录进行对比';

            return;
        }

        $this->records = ImagingRecord::whereIn('id', $idsArray)
            ->orderBy('treatment_date', 'asc')
            ->get();

        if ($this->records->isEmpty()) {
            $this->hasError = true;
            $this->errorMessage = '找不到指定的记录';

            return;
        }

        $patientIds = $this->records->pluck('patient_profile_id')->unique();
        if ($patientIds->count() > 1) {
            $this->hasError = true;
            $this->errorMessage = '只能对比同一客户的记录';

            return;
        }
    }

    public function getPhotoUrl($record, $photoKey): ?string
    {
        return app(ImagingService::class)->photoUrl($record->photo_urls, $photoKey);
    }

    public function getVideoUrl($record): ?string
    {
        return app(ImagingService::class)->resolveUrl($record->video_url);
    }

    public function getRecordTypeLabel($record): string
    {
        return ImagingService::RECORD_TYPES[$record->record_type] ?? (string) $record->record_type;
    }
}
