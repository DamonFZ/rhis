<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PurchasePackageRequest;
use App\Http\Requests\Api\V1\StorePatientRequest;
use App\Http\Requests\Api\V1\UpgradePackageRequest;
use App\Http\Resources\Api\V1\ConsumptionRecordResource;
use App\Http\Resources\Api\V1\PatientPackageResource;
use App\Models\PatientPackage;
use App\Models\PatientProfile;
use App\Models\RehabPackage;
use App\Services\PackageService;
use App\Support\ApiResponse;
use App\Support\PatientNumberGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PatientController extends Controller
{
    public function __construct(private readonly PackageService $packageService) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'keyword' => ['nullable', 'string', 'max:100'],
            'has_imaging' => ['nullable', 'in:0,1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $keyword = trim((string) ($validated['keyword'] ?? ''));
        $escapedKeyword = addcslashes($keyword, '%_\\');
        $perPage = (int) ($validated['per_page'] ?? 15);

        $patients = PatientProfile::query()
            ->with(['activePackages' => function ($query): void {
                $query->orderByDesc('id');
            }])
            ->withCount('activePackages as active_package_count')
            ->withCount('imagingRecords')
            ->withSum('activePackages as total_remaining_sessions', 'remaining_sessions')
            ->withMax('consumptionRecords as last_treatment_date', 'treatment_date')
            ->when(! empty($validated['has_imaging']), function ($query): void {
                $query->has('imagingRecords');
            })
            ->when($keyword !== '', function ($query) use ($escapedKeyword): void {
                $query->where(function ($query) use ($escapedKeyword): void {
                    $query->where('name', 'like', "%{$escapedKeyword}%")
                        ->orWhere('phone', 'like', "%{$escapedKeyword}%")
                        ->orWhere('patient_id', 'like', "%{$escapedKeyword}%");
                });
            })
            ->when(! empty($validated['has_imaging']), function ($query): void {
                $query->orderByDesc('imaging_records_count');
            })
            ->orderByDesc('id')
            ->paginate($perPage);

        $list = $patients->getCollection()->map(function (PatientProfile $patient): array {
            return $this->patientSummary($patient);
        })->values();

        return ApiResponse::success([
            'list' => $list,
            'pagination' => [
                'current_page' => $patients->currentPage(),
                'per_page' => $patients->perPage(),
                'total' => $patients->total(),
                'last_page' => $patients->lastPage(),
            ],
        ]);
    }

    public function store(StorePatientRequest $request): JsonResponse
    {
        $patient = DB::transaction(function () use ($request): PatientProfile {
            return PatientProfile::create([
                'patient_id' => $request->input('patient_id') ?: PatientNumberGenerator::generate(),
                'name' => $request->input('name'),
                'phone' => $request->input('phone'),
                'join_date' => $request->input('join_date', now()->toDateString()),
                'membership_no' => $request->input('membership_no'),
                'initial_symptoms' => $request->input('initial_symptoms'),
            ]);
        });

        return ApiResponse::success($this->patientSummary($patient), '客户档案创建成功', 201);
    }

    public function show(PatientProfile $patient): JsonResponse
    {
        $patient->loadCount('activePackages as active_package_count')
            ->loadSum('activePackages as total_remaining_sessions', 'remaining_sessions')
            ->loadMax('consumptionRecords as last_treatment_date', 'treatment_date');

        $packages = $patient->patientPackages()
            ->with('salespersons')
            ->orderByDesc('id')
            ->get();

        $recentRecords = $patient->consumptionRecords()
            ->with(['employees', 'patient'])
            ->orderByDesc('treatment_date')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        return ApiResponse::success([
            'patient' => array_merge($this->patientBase($patient), [
                'active_package_count' => (int) $patient->active_package_count,
                'total_remaining_sessions' => (int) ($patient->total_remaining_sessions ?? 0),
                'last_treatment_date' => $this->dateOnly($patient->last_treatment_date),
            ]),
            'packages' => PatientPackageResource::collection($packages)->resolve(),
            'recent_consumptions' => ConsumptionRecordResource::collection($recentRecords)->resolve(),
        ]);
    }

    public function purchase(
        PurchasePackageRequest $request,
        PatientProfile $patient
    ): JsonResponse {
        $rehabPackage = RehabPackage::query()
            ->where('status', 1)
            ->findOrFail($request->input('rehab_package_id'));

        $package = $this->packageService->purchase($patient, $rehabPackage, [
            'salesperson_ids' => $request->input('sales_employee_ids'),
            'sales_type' => $request->input('sales_type'),
            'purchase_date' => $request->input('purchase_date', now()->toDateString()),
            'zero_validity_as_permanent' => true,
        ]);
        $package->load('salespersons');

        return ApiResponse::success(
            (new PatientPackageResource($package))->resolve(),
            '套餐购买成功',
            201
        );
    }

    public function upgrade(
        UpgradePackageRequest $request,
        PatientProfile $patient,
        PatientPackage $package
    ): JsonResponse {
        abort_unless($package->patient_profile_id === $patient->id, 404, '套餐不属于该客户');

        $newRehabPackage = RehabPackage::query()
            ->where('status', 1)
            ->findOrFail($request->input('rehab_package_id'));

        $usedSessions = $request->has('used_sessions')
            ? (int) $request->input('used_sessions')
            : max(0, (int) $package->total_sessions - (int) $package->remaining_sessions);
        $diff = $request->has('diff')
            ? (float) $request->input('diff')
            : max(0, (float) $newRehabPackage->price - (float) $package->price);

        $newPackage = $this->packageService->upgrade($package, $newRehabPackage, [
            'used_sessions' => $usedSessions,
            'sales_ids' => $request->input('sales_employee_ids'),
            'sales_type' => $request->input('sales_type'),
            'diff' => $diff,
            'zero_validity_as_permanent' => true,
        ]);
        $newPackage->load('salespersons');

        return ApiResponse::success(
            (new PatientPackageResource($newPackage))->resolve(),
            '套餐升级成功',
            201
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function patientSummary(PatientProfile $patient): array
    {
        return array_merge($this->patientBase($patient), [
            'active_packages' => PatientPackageResource::collection($patient->activePackages)->resolve(),
            'active_package_count' => (int) ($patient->active_package_count ?? 0),
            'imaging_records_count' => (int) ($patient->imaging_records_count ?? 0),
            'total_remaining_sessions' => (int) ($patient->total_remaining_sessions ?? 0),
            'last_treatment_date' => $this->dateOnly($patient->last_treatment_date),
        ]);
    }

    private function dateOnly(?string $value): ?string
    {
        return $value ? substr($value, 0, 10) : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function patientBase(PatientProfile $patient): array
    {
        return [
            'id' => $patient->id,
            'patient_id' => $patient->patient_id,
            'name' => $patient->name,
            'phone' => $patient->phone,
            'join_date' => $patient->join_date?->toDateString(),
            'membership_no' => $patient->membership_no,
            'initial_symptoms' => $patient->initial_symptoms,
        ];
    }
}
