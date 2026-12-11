<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AnonymousConsumptionRequest;
use App\Http\Requests\Api\V1\DeductConsumptionRequest;
use App\Http\Resources\Api\V1\ConsumptionRecordResource;
use App\Models\ConsumptionRecord;
use App\Models\PatientPackage;
use App\Models\PatientProfile;
use App\Services\ConsumptionService;
use App\Support\ApiResponse;
use App\Support\SignatureStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Throwable;

class ConsumptionController extends Controller
{
    public function __construct(private readonly ConsumptionService $consumptionService) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'treatment_date' => ['nullable', 'date_format:Y-m-d'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'source_type' => ['nullable', 'integer', 'in:0,1'],
            'patient_profile_id' => ['nullable', 'integer', 'exists:patient_profiles,id'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $records = ConsumptionRecord::query()
            ->with(['patient', 'employees'])
            ->when($validated['treatment_date'] ?? null, function ($query, string $date): void {
                $query->whereDate('treatment_date', $date);
            })
            ->when($validated['start_date'] ?? null, function ($query, string $date): void {
                $query->whereDate('treatment_date', '>=', $date);
            })
            ->when($validated['end_date'] ?? null, function ($query, string $date): void {
                $query->whereDate('treatment_date', '<=', $date);
            })
            ->when(isset($validated['source_type']), function ($query) use ($validated): void {
                $query->where('source_type', $validated['source_type']);
            })
            ->when(isset($validated['patient_profile_id']), function ($query) use ($validated): void {
                $query->where('patient_profile_id', $validated['patient_profile_id']);
            })
            ->orderByDesc('treatment_date')
            ->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 20));

        return ApiResponse::success([
            'list' => ConsumptionRecordResource::collection($records->getCollection())->resolve(),
            'pagination' => [
                'current_page' => $records->currentPage(),
                'per_page' => $records->perPage(),
                'total' => $records->total(),
                'last_page' => $records->lastPage(),
            ],
        ]);
    }

    public function deduct(DeductConsumptionRequest $request): JsonResponse
    {
        $patient = PatientProfile::findOrFail($request->integer('patient_profile_id'));
        $package = PatientPackage::findOrFail($request->integer('patient_package_id'));
        $signaturePath = null;

        try {
            $record = DB::transaction(function () use ($request, $patient, $package, &$signaturePath): ConsumptionRecord {
                $signaturePath = SignatureStorage::store($request->file('signature') ?? $request->input('signature'));

                $record = $this->consumptionService->deductPackage(
                    $patient,
                    $package,
                    [
                        'deducted_sessions' => $request->input('deducted_sessions', 1),
                        'treatment_date' => $request->input('treatment_date', now()->toDateString()),
                        'treatment_content' => $request->input('treatment_content'),
                        'source_type' => ConsumptionRecord::SOURCE_MEMBER,
                    ],
                    $request->input('therapist_ids'),
                    ConsumptionService::INSUFFICIENT_STRICT,
                    'split_total'
                );

                if ($signaturePath) {
                    $record->update(['customer_signature_path' => $signaturePath]);
                }

                return $record;
            });
        } catch (InvalidArgumentException $exception) {
            $this->deleteSignature($signaturePath);

            return ApiResponse::error(422, $exception->getMessage(), [
                'errors' => ['signature' => [$exception->getMessage()]],
            ]);
        } catch (Throwable $exception) {
            $this->deleteSignature($signaturePath);

            if ($exception instanceof \RuntimeException && $exception->getMessage() === '次数不足') {
                return ApiResponse::error(422, '套餐剩余次数不足', [
                    'errors' => ['deducted_sessions' => ['套餐剩余次数不足']],
                ]);
            }

            if ($exception instanceof \RuntimeException && $exception->getMessage() === '所选套餐不属于当前客户') {
                return ApiResponse::error(422, '所选套餐不属于当前客户', [
                    'errors' => ['patient_package_id' => ['所选套餐不属于当前客户']],
                ]);
            }

            if ($exception instanceof \InvalidArgumentException) {
                return ApiResponse::error(422, $exception->getMessage(), [
                    'errors' => ['deducted_sessions' => [$exception->getMessage()]],
                ]);
            }

            throw $exception;
        }

        $record->load(['patient', 'employees']);
        $package->refresh();

        return ApiResponse::success([
            'record' => (new ConsumptionRecordResource($record))->resolve(),
            'patient_package' => [
                'id' => $package->id,
                'remaining_sessions' => (int) $package->remaining_sessions,
                'status' => $package->status,
            ],
        ], '划扣成功', 201);
    }

    public function anonymous(AnonymousConsumptionRequest $request): JsonResponse
    {
        $signaturePath = null;

        try {
            $record = DB::transaction(function () use ($request, &$signaturePath): ConsumptionRecord {
                $signaturePath = SignatureStorage::store($request->file('signature') ?? $request->input('signature'));

                $record = $this->consumptionService->createAnonymousTrial([
                    'amount' => $request->input('amount', 0),
                    'treatment_date' => $request->input('treatment_date', now()->toDateString()),
                    'treatment_content' => $request->input('treatment_content'),
                ], $request->input('therapist_ids'));

                if ($signaturePath) {
                    $record->update(['customer_signature_path' => $signaturePath]);
                }

                return $record;
            });
        } catch (InvalidArgumentException $exception) {
            $this->deleteSignature($signaturePath);

            return ApiResponse::error(422, $exception->getMessage(), [
                'errors' => ['signature' => [$exception->getMessage()]],
            ]);
        } catch (Throwable $exception) {
            $this->deleteSignature($signaturePath);
            throw $exception;
        }

        $record->load(['patient', 'employees']);

        return ApiResponse::success(
            (new ConsumptionRecordResource($record))->resolve(),
            '体验开单成功',
            201
        );
    }

    private function deleteSignature(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }
}
