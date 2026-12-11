<?php

namespace Tests\Feature\Api\V1;

use App\Models\Appointment;
use App\Models\PatientProfile;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AppointmentApiTest extends Phase1ApiTestCase
{
    private User $therapist;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createPatientProfilesTable();
        Schema::create('appointments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('patient_profile_id')->nullable();
            $table->boolean('is_guest')->default(0);
            $table->string('guest_name')->nullable();
            $table->unsignedBigInteger('therapist_id')->nullable();
            $table->dateTime('start_time');
            $table->dateTime('end_time');
            $table->text('remark')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        $user = $this->createApiUser();
        $this->authenticatePad($user);
        $this->therapist = $this->createApiUser(['name' => '王康复师']);
    }

    public function test_appointment_list_filters_and_normalizes_guest_client_name(): void
    {
        $patient = PatientProfile::create(['patient_id' => 'P-API-1', 'name' => '李客户']);

        Appointment::create([
            'patient_profile_id' => $patient->id,
            'therapist_id' => $this->therapist->id,
            'start_time' => '2026-12-11 09:00:00',
            'end_time' => '2026-12-11 10:00:00',
            'status' => Appointment::STATUS_BOOKED,
        ]);
        Appointment::create([
            'is_guest' => true,
            'guest_name' => '赵散客',
            'therapist_id' => $this->therapist->id,
            'start_time' => '2026-12-12 11:00:00',
            'end_time' => '2026-12-12 12:00:00',
            'status' => Appointment::STATUS_FULFILLED,
        ]);

        $this->getJson('/api/v1/appointments?start_date=2026-12-11&end_date=2026-12-11')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.client_name', '李客户')
            ->assertJsonPath('data.0.therapist.name', '王康复师');

        $this->getJson('/api/v1/appointments?start_date=2026-12-12&status=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.client_name', '赵散客 (无档案)')
            ->assertJsonPath('data.0.is_guest', true)
            ->assertJsonPath('data.0.guest_name', '赵散客');

        $this->getJson('/api/v1/appointments?therapist_id='.$this->therapist->id)
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_create_guest_and_member_appointments_with_validation(): void
    {
        $response = $this->postJson('/api/v1/appointments', [
            'is_guest' => true,
            'therapist_id' => $this->therapist->id,
            'start_time' => '2026-12-13 09:00:00',
            'end_time' => '2026-12-13 10:00:00',
            'remark' => '首次到店',
        ])
            ->assertStatus(422)
            ->assertJsonPath('data.errors.guest_name.0', '无档案预约必须填写散客姓名');

        $this->postJson('/api/v1/appointments', [
            'is_guest' => true,
            'guest_name' => '钱散客',
            'therapist_id' => $this->therapist->id,
            'start_time' => '2026-12-13 09:00:00',
            'end_time' => '2026-12-13 10:00:00',
        ])
            ->assertStatus(201)
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.client_name', '钱散客 (无档案)')
            ->assertJsonPath('data.patient_profile_id', null)
            ->assertJsonPath('data.status', Appointment::STATUS_BOOKED);

        $this->postJson('/api/v1/appointments', [
            'is_guest' => false,
            'start_time' => '2026-12-13 11:00:00',
            'end_time' => '2026-12-13 10:00:00',
        ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['errors' => ['patient_profile_id', 'end_time']]]);
    }

    public function test_update_appointment_and_patch_status(): void
    {
        $appointment = Appointment::create([
            'is_guest' => true,
            'guest_name' => '孙散客',
            'start_time' => '2026-12-14 09:00:00',
            'end_time' => '2026-12-14 10:00:00',
            'status' => Appointment::STATUS_BOOKED,
        ]);

        $this->putJson('/api/v1/appointments/'.$appointment->id, [
            'remark' => '仅更新备注',
        ])
            ->assertOk()
            ->assertJsonPath('data.remark', '仅更新备注')
            ->assertJsonPath('data.client_name', '孙散客 (无档案)');

        $this->patchJson('/api/v1/appointments/'.$appointment->id.'/status', [
            'status' => Appointment::STATUS_FULFILLED,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 2)
            ->assertJsonPath('data.status_label', '已履约');

        $this->putJson('/api/v1/appointments/'.$appointment->id, [
            'is_guest' => false,
        ])->assertStatus(422)
            ->assertJsonPath('data.errors.patient_profile_id.0', '会员预约必须选择客户档案');

        $this->putJson('/api/v1/appointments/'.$appointment->id, [
            'start_time' => '2026-12-14 10:30:00',
        ])
            ->assertStatus(422)
            ->assertJsonPath('data.errors.end_time.0', '结束时间必须晚于开始时间');

        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'start_time' => '2026-12-14 09:00:00',
        ]);

        $patient = PatientProfile::create(['patient_id' => 'P-API-2', 'name' => '周客户']);

        $this->post('/api/v1/appointments/'.$appointment->id, [
            '_method' => 'PUT',
            'is_guest' => 'false',
            'patient_profile_id' => $patient->id,
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.is_guest', false)
            ->assertJsonPath('data.guest_name', null)
            ->assertJsonPath('data.client_name', '周客户');

        $this->patchJson('/api/v1/appointments/'.$appointment->id.'/status', [
            'status' => 99,
        ])->assertStatus(422);
    }

    public function test_appointment_route_requires_specific_ability(): void
    {
        $this->app['auth']->forgetGuards();
        $readonlyUser = $this->createApiUser();
        $this->authenticatePad($readonlyUser, ['pad:patients']);

        $this->getJson('/api/v1/appointments')
            ->assertStatus(403)
            ->assertJsonPath('code', 403);
    }
}
