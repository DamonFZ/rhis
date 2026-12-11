<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AppointmentRequest;
use App\Http\Requests\Api\V1\UpdateAppointmentStatusRequest;
use App\Http\Resources\Api\V1\AppointmentResource;
use App\Models\Appointment;
use App\Services\AppointmentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppointmentController extends Controller
{
    public function __construct(private readonly AppointmentService $appointmentService) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'therapist_id' => ['nullable', 'integer', 'exists:users,id'],
            'status' => ['nullable', 'integer', 'in:0,1,2'],
        ]);

        $appointments = Appointment::query()
            ->with(['patientProfile', 'therapist'])
            ->when($validated['start_date'] ?? null, function ($query, string $startDate): void {
                $query->where('start_time', '>=', $startDate.' 00:00:00');
            })
            ->when($validated['end_date'] ?? null, function ($query, string $endDate): void {
                $query->where('start_time', '<=', $endDate.' 23:59:59');
            })
            ->when(isset($validated['therapist_id']), function ($query) use ($validated): void {
                $query->where('therapist_id', $validated['therapist_id']);
            })
            ->when(isset($validated['status']), function ($query) use ($validated): void {
                $query->where('status', $validated['status']);
            })
            ->orderBy('start_time')
            ->orderBy('id')
            ->get();

        return ApiResponse::success(AppointmentResource::collection($appointments)->resolve());
    }

    public function store(AppointmentRequest $request): JsonResponse
    {
        $appointment = $this->appointmentService->create($this->normalizedData($request));
        $appointment->load(['patientProfile', 'therapist']);

        return ApiResponse::success(
            (new AppointmentResource($appointment))->resolve(),
            '预约创建成功',
            201
        );
    }

    public function update(AppointmentRequest $request, Appointment $appointment): JsonResponse
    {
        $data = array_merge($appointment->only([
            'patient_profile_id',
            'is_guest',
            'guest_name',
            'therapist_id',
            'start_time',
            'end_time',
            'remark',
            'status',
        ]), $request->validated());

        $appointment = $this->appointmentService->update($appointment, $this->normalizedData($request, $data));
        $appointment->load(['patientProfile', 'therapist']);

        return ApiResponse::success((new AppointmentResource($appointment))->resolve(), '预约更新成功');
    }

    public function updateStatus(UpdateAppointmentStatusRequest $request, Appointment $appointment): JsonResponse
    {
        $appointment = $this->appointmentService->update($appointment, [
            'status' => (int) $request->input('status'),
        ]);
        $appointment->load(['patientProfile', 'therapist']);

        return ApiResponse::success((new AppointmentResource($appointment))->resolve(), '预约状态已更新');
    }

    /**
     * @param  array<string, mixed>|null  $mergedData
     * @return array<string, mixed>
     */
    private function normalizedData(AppointmentRequest $request, ?array $mergedData = null): array
    {
        $data = $mergedData ?? $request->validated();
        $data['is_guest'] = filter_var($data['is_guest'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $data['status'] = (int) ($data['status'] ?? Appointment::STATUS_BOOKED);

        if ($data['is_guest']) {
            $data['patient_profile_id'] = null;
        } else {
            $data['guest_name'] = null;
        }

        if (array_key_exists('therapist_id', $data) && blank($data['therapist_id'])) {
            $data['therapist_id'] = null;
        }

        return $data;
    }
}
