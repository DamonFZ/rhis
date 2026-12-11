<?php

namespace App\Filament\Pages;

use App\Models\PhysicalAssessment;
use App\Services\AssessmentService;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Request;

class CompareAssessments extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static string $view = 'filament.pages.compare-assessments';

    protected static ?string $title = '康复成效对比';

    protected static bool $shouldRegisterNavigation = false;

    public $records = [];

    public $firstRecord = null;

    public $lastRecord = null;

    public $differences = [];

    public bool $hasError = false;

    public string $errorMessage = '';

    public function mount(): void
    {
        $idsParam = Request::query('ids');

        if (! $idsParam) {
            $this->hasError = true;
            $this->errorMessage = '缺少必要的评估记录ID参数';

            return;
        }

        $idsArray = explode(',', $idsParam);
        $idsArray = array_filter(array_map('intval', $idsArray));

        if (empty($idsArray) || count($idsArray) < 2) {
            $this->hasError = true;
            $this->errorMessage = '至少需要2条记录进行对比';

            return;
        }

        if (count($idsArray) > 5) {
            $this->hasError = true;
            $this->errorMessage = '最多仅支持5条记录对比';

            return;
        }

        $this->records = PhysicalAssessment::whereIn('id', $idsArray)
            ->orderBy('assessment_date', 'asc')
            ->get();

        if ($this->records->isEmpty()) {
            $this->hasError = true;
            $this->errorMessage = '找不到指定的评估记录';

            return;
        }

        $patientIds = $this->records->pluck('patient_profile_id')->unique();
        if ($patientIds->count() > 1) {
            $this->hasError = true;
            $this->errorMessage = '只能对比同一客户的评估记录';

            return;
        }

        $this->firstRecord = $this->records->first();
        $this->lastRecord = $this->records->last();

        $this->differences = $this->calculateDifferences();
    }

    /**
     * 成效对比计算统一收敛到 AssessmentService，返回结构与原视图依赖完全一致，确保零回归。
     *
     * @return array<string, mixed>
     */
    protected function calculateDifferences(): array
    {
        return app(AssessmentService::class)->compare($this->records)['differences'];
    }
}
