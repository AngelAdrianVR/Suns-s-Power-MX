<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceLocation;
use App\Models\Branch;
use App\Models\Setting;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    // PNG de 1x1 válido para la evidencia de prueba.
    private const PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeUser(array $permissions = []): User
    {
        $branch = Branch::firstOrCreate(['name' => 'Matriz Test'], ['is_active' => true]);
        $user = User::factory()->create([
            'branch_id' => $branch->id,
            'first_name' => 'Colaborador',
            'paternal_surname' => 'Prueba',
            'maternal_surname' => 'Uno',
        ]);

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(
                ['name' => $permission, 'guard_name' => 'web'],
                ['description' => $permission, 'module' => 'Recursos Humanos']
            );
        }

        if ($permissions) {
            $user->givePermissionTo($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    private function evidencePayload(array $overrides = []): array
    {
        return array_merge([
            'photo' => 'data:image/png;base64,'.self::PNG_BASE64,
            'signature' => 'data:image/png;base64,'.self::PNG_BASE64,
            'latitude' => 20.659698,
            'longitude' => -103.349609,
            'accuracy' => 8.5,
        ], $overrides);
    }

    public function test_employee_can_register_check_in_with_photo_location_and_signature(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:05:00'));

        $user = $this->makeUser(['attendance.clock']);

        $response = $this->actingAs($user)->post(route('attendance.check-in'), $this->evidencePayload());

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $attendance = Attendance::where('user_id', $user->id)->firstOrFail();

        $this->assertSame('2026-12-16', $attendance->work_date->toDateString());
        $this->assertSame('09:05', $attendance->check_in_at->format('H:i'));
        $this->assertNull($attendance->check_out_at);
        $this->assertFalse($attendance->is_late);
        $this->assertSame($user->branch_id, $attendance->branch_id);
        $this->assertSame(20.659698, $attendance->check_in_latitude);
        $this->assertSame(-103.349609, $attendance->check_in_longitude);
        $this->assertSame(8.5, $attendance->check_in_accuracy);
        $this->assertNotNull($attendance->check_in_ip);

        Storage::disk('local')->assertExists($attendance->check_in_photo_path);
        Storage::disk('local')->assertExists($attendance->check_in_signature_path);
    }

    public function test_check_in_requires_evidence_and_location(): void
    {
        Storage::fake('local');
        $user = $this->makeUser(['attendance.clock']);

        $response = $this->actingAs($user)->post(route('attendance.check-in'), []);

        $response->assertSessionHasErrors(['photo', 'signature', 'latitude', 'longitude']);
        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_check_in_rejects_invalid_image_payload(): void
    {
        Storage::fake('local');
        $user = $this->makeUser(['attendance.clock']);

        $response = $this->actingAs($user)->post(route('attendance.check-in'), $this->evidencePayload([
            'photo' => 'data:image/png;base64,no-es-una-imagen',
        ]));

        $response->assertSessionHasErrors('photo');
        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_employee_cannot_check_in_twice_on_the_same_day(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00:00'));
        $user = $this->makeUser(['attendance.clock']);

        $this->actingAs($user)->post(route('attendance.check-in'), $this->evidencePayload());
        $response = $this->actingAs($user)->post(route('attendance.check-in'), $this->evidencePayload());

        $response->assertSessionHasErrors('attendance');
        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_check_in_after_tolerance_is_flagged_as_late(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:20:00'));
        $user = $this->makeUser(['attendance.clock']);

        $this->actingAs($user)->post(route('attendance.check-in'), $this->evidencePayload());

        $attendance = Attendance::where('user_id', $user->id)->firstOrFail();
        $this->assertTrue($attendance->is_late);
        $this->assertContains('Retardo', $attendance->incidents);
    }

    public function test_employee_can_register_check_out_and_workday_is_calculated(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00:00'));
        $user = $this->makeUser(['attendance.clock']);

        $this->actingAs($user)->post(route('attendance.check-in'), $this->evidencePayload());

        Carbon::setTestNow(Carbon::parse('2026-12-16 18:45:00'));
        $response = $this->actingAs($user)->post(route('attendance.check-out'), $this->evidencePayload());

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $attendance = Attendance::where('user_id', $user->id)->firstOrFail();

        $this->assertNotNull($attendance->check_out_at);
        $this->assertSame(585, $attendance->worked_minutes);
        $this->assertSame(45, $attendance->overtime_minutes);
        $this->assertFalse($attendance->left_early);
        $this->assertSame('completada', $attendance->status);
        $this->assertSame('9h 45m', $attendance->worked_label);
        Storage::disk('local')->assertExists($attendance->check_out_photo_path);
        Storage::disk('local')->assertExists($attendance->check_out_signature_path);
    }

    public function test_check_out_before_schedule_end_is_flagged_as_early_leave(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00:00'));
        $user = $this->makeUser(['attendance.clock']);

        $this->actingAs($user)->post(route('attendance.check-in'), $this->evidencePayload());

        Carbon::setTestNow(Carbon::parse('2026-12-16 17:00:00'));
        $this->actingAs($user)->post(route('attendance.check-out'), $this->evidencePayload());

        $attendance = Attendance::where('user_id', $user->id)->firstOrFail();

        $this->assertTrue($attendance->left_early);
        $this->assertSame(480, $attendance->worked_minutes);
        $this->assertSame(0, $attendance->overtime_minutes);
        $this->assertContains('Salida anticipada', $attendance->incidents);
    }

    public function test_check_out_requires_an_existing_check_in_and_cannot_be_registered_twice(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00:00'));
        $user = $this->makeUser(['attendance.clock']);

        $response = $this->actingAs($user)->post(route('attendance.check-out'), $this->evidencePayload());
        $response->assertSessionHasErrors('attendance');

        $this->actingAs($user)->post(route('attendance.check-in'), $this->evidencePayload());

        Carbon::setTestNow(Carbon::parse('2026-12-16 18:00:00'));
        $this->actingAs($user)->post(route('attendance.check-out'), $this->evidencePayload());

        Carbon::setTestNow(Carbon::parse('2026-12-16 18:30:00'));
        $response = $this->actingAs($user)->post(route('attendance.check-out'), $this->evidencePayload());

        $response->assertSessionHasErrors('attendance');
        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_user_with_clock_permission_can_access_module_and_register_own_journey(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00:00'));

        $user = $this->makeUser(['attendance.clock']);

        $this->actingAs($user)
            ->get(route('attendance.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Attendance/Index')
                ->where('canClock', true)
                ->where('canManage', false)
                ->has('attendance_widget.settings')
            );

        $this->actingAs($user)
            ->post(route('attendance.check-in'), $this->evidencePayload())
            ->assertRedirect();

        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_user_without_clock_permission_cannot_access_attendance_nor_see_widget(): void
    {
        Storage::fake('local');

        // Usuario tipo Directivo: no registra asistencia.
        $directivo = $this->makeUser([]);

        $this->actingAs($directivo)
            ->get(route('attendance.index'))
            ->assertForbidden();

        $this->actingAs($directivo)
            ->post(route('attendance.check-in'), $this->evidencePayload())
            ->assertForbidden();

        $this->actingAs($directivo)
            ->post(route('attendance.check-out'), $this->evidencePayload())
            ->assertForbidden();

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_manager_can_register_attendance_and_exit_for_other_employees(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00:00'));

        $manager = $this->makeUser(['attendance.manage']);
        $employee = $this->makeUser(['attendance.clock']);

        $this->actingAs($manager)
            ->get(route('attendance.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Attendance/Index')
                ->where('canClock', false)
                ->where('canManage', true)
                ->where('attendance_widget', null)
            );

        // Quien solo gestiona asistencias de terceros no registra su propia jornada.
        $this->actingAs($manager)
            ->post(route('attendance.check-in'), $this->evidencePayload())
            ->assertForbidden();

        $this->actingAs($manager)
            ->post(route('attendance.check-in'), $this->evidencePayload(['user_id' => $employee->id]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $attendance = Attendance::where('user_id', $employee->id)->firstOrFail();
        $this->assertSame($manager->id, $attendance->registered_by);

        Carbon::setTestNow(Carbon::parse('2026-12-16 18:00:00'));

        $this->actingAs($manager)
            ->post(route('attendance.check-out'), $this->evidencePayload(['user_id' => $employee->id]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $attendance->refresh();
        $this->assertNotNull($attendance->check_out_at);
        $this->assertSame(540, $attendance->worked_minutes);

        // Un colaborador sin el permiso de gestión no puede registrar a otra persona.
        $this->actingAs($employee)
            ->post(route('attendance.check-in'), $this->evidencePayload(['user_id' => $manager->id]))
            ->assertForbidden();
    }

    public function test_breaks_can_be_registered_when_enabled_and_are_deducted_from_worked_time(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00:00'));
        $user = $this->makeUser(['attendance.clock']);

        $this->actingAs($user)->post(route('attendance.check-in'), $this->evidencePayload())->assertSessionHasNoErrors();

        Carbon::setTestNow(Carbon::parse('2026-12-16 13:00:00'));
        $this->actingAs($user)
            ->post(route('attendance.break-start'), $this->evidencePayload())
            ->assertSessionHasNoErrors();

        $attendance = Attendance::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('13:00', $attendance->break_start_at->format('H:i'));
        $this->assertSame('en_break', $attendance->status);

        Carbon::setTestNow(Carbon::parse('2026-12-16 14:00:00'));
        $this->actingAs($user)
            ->post(route('attendance.break-end'), $this->evidencePayload())
            ->assertSessionHasNoErrors();

        $attendance->refresh();
        $this->assertSame('14:00', $attendance->break_end_at->format('H:i'));
        $this->assertSame(60, $attendance->break_minutes);

        Carbon::setTestNow(Carbon::parse('2026-12-16 18:00:00'));
        $this->actingAs($user)->post(route('attendance.check-out'), $this->evidencePayload())->assertSessionHasNoErrors();

        $attendance->refresh();
        $this->assertSame(480, $attendance->worked_minutes);
        $this->assertSame('completada', $attendance->status);
    }

    public function test_break_actions_validate_order_and_can_be_disabled(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00:00'));
        $user = $this->makeUser(['attendance.clock']);

        // No hay entrada todavía
        $this->actingAs($user)
            ->post(route('attendance.break-start'), $this->evidencePayload())
            ->assertSessionHasErrors('attendance');

        $this->actingAs($user)->post(route('attendance.check-in'), $this->evidencePayload());

        // No se puede finalizar un break no iniciado
        $this->actingAs($user)
            ->post(route('attendance.break-end'), $this->evidencePayload())
            ->assertSessionHasErrors('attendance');

        Setting::setValue('attendance.breaks_enabled', false, 'human_resources');

        $this->actingAs($user)
            ->post(route('attendance.break-start'), $this->evidencePayload())
            ->assertSessionHasErrors('attendance');

        $attendance = Attendance::where('user_id', $user->id)->firstOrFail();
        $this->assertNull($attendance->break_start_at);
    }

    public function test_checkout_during_open_break_closes_break_automatically(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00:00'));
        $user = $this->makeUser(['attendance.clock']);

        $this->actingAs($user)->post(route('attendance.check-in'), $this->evidencePayload());

        Carbon::setTestNow(Carbon::parse('2026-12-16 13:00:00'));
        $this->actingAs($user)->post(route('attendance.break-start'), $this->evidencePayload());

        Carbon::setTestNow(Carbon::parse('2026-12-16 18:00:00'));
        $this->actingAs($user)->post(route('attendance.check-out'), $this->evidencePayload())->assertSessionHasNoErrors();

        $attendance = Attendance::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('18:00', $attendance->break_end_at->format('H:i'));
        $this->assertSame(300, $attendance->break_minutes);
        $this->assertSame(240, $attendance->worked_minutes);
    }

    public function test_evidence_can_be_optional_per_setting(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00:00'));

        Setting::setValue('attendance.require_photo', false, 'human_resources');
        Setting::setValue('attendance.require_signature', false, 'human_resources');
        Setting::setValue('attendance.require_location', false, 'human_resources');

        $user = $this->makeUser(['attendance.clock']);

        $response = $this->actingAs($user)->post(route('attendance.check-in'), []);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $attendance = Attendance::where('user_id', $user->id)->firstOrFail();
        $this->assertNull($attendance->check_in_photo_path);
        $this->assertNull($attendance->check_in_signature_path);
        $this->assertNull($attendance->check_in_latitude);
        $this->assertNotNull($attendance->check_in_at);
    }

    public function test_general_settings_page_can_be_viewed_and_updated_with_permission(): void
    {
        $admin = $this->makeUser(['settings.general']);

        $this->actingAs($admin)
            ->get(route('settings.general.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Setting/General/Index')
                ->has('sections', 1)
                ->where('sections.0.key', 'human_resources')
                ->has('sections.0.items', 4)
            );

        $this->actingAs($admin)
            ->put(route('settings.general.update'), [
                'settings' => [
                    'attendance.breaks_enabled' => false,
                    'attendance.require_photo' => false,
                    'attendance.require_signature' => true,
                    'attendance.require_location' => true,
                ],
            ])
            ->assertRedirect();

        $this->assertFalse(Setting::getBool('attendance.breaks_enabled', true));
        $this->assertFalse(Setting::getBool('attendance.require_photo', true));
        $this->assertTrue(Setting::getBool('attendance.require_signature', false));

        $userWithoutPermission = $this->makeUser(['attendance.clock']);

        $this->actingAs($userWithoutPermission)
            ->get(route('settings.general.index'))
            ->assertForbidden();
    }

    public function test_hr_panel_filters_records_by_collaborator_date_and_incident(): void
    {
        $admin = $this->makeUser(['attendance.manage', 'attendance.index', 'attendance.export']);
        $lateUser = $this->makeUser(['attendance.clock']);
        $cleanUser = $this->makeUser(['attendance.clock']);

        Attendance::create([
            'user_id' => $lateUser->id,
            'branch_id' => $admin->branch_id,
            'work_date' => '2026-12-15',
            'check_in_at' => '2026-12-15 09:30:00',
            'check_out_at' => '2026-12-15 18:00:00',
            'worked_minutes' => 510,
            'is_late' => true,
            'left_early' => false,
        ]);

        Attendance::create([
            'user_id' => $cleanUser->id,
            'branch_id' => $admin->branch_id,
            'work_date' => '2026-12-15',
            'check_in_at' => '2026-12-15 09:00:00',
            'check_out_at' => '2026-12-15 18:00:00',
            'worked_minutes' => 540,
            'is_late' => false,
            'left_early' => false,
        ]);

        $this->actingAs($admin)
            ->get(route('attendance.index', [
                'date_from' => '2026-12-01',
                'date_to' => '2026-12-31',
                'incident' => 'retardo',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Attendance/Index')
                ->where('canManage', true)
                ->has('records.data', 1)
                ->where('records.data.0.user.id', $lateUser->id)
                ->where('records.data.0.is_late', true)
                ->where('stats.incidents', 1)
            );

        $this->actingAs($admin)
            ->get(route('attendance.index', [
                'date_from' => '2026-12-01',
                'date_to' => '2026-12-31',
                'collaborator_id' => $cleanUser->id,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('records.data', 1)
                ->where('records.data.0.user.id', $cleanUser->id)
            );
    }

    public function test_hr_panel_exports_attendance_to_excel_and_pdf(): void
    {
        $admin = $this->makeUser(['attendance.manage', 'attendance.index', 'attendance.export']);
        $employee = $this->makeUser(['attendance.clock']);

        Attendance::create([
            'user_id' => $employee->id,
            'branch_id' => $admin->branch_id,
            'work_date' => '2026-12-15',
            'check_in_at' => '2026-12-15 09:00:00',
            'check_out_at' => '2026-12-15 18:00:00',
            'worked_minutes' => 540,
            'is_late' => false,
            'left_early' => false,
        ]);

        $query = ['date_from' => '2026-12-01', 'date_to' => '2026-12-31'];

        $excel = $this->actingAs($admin)->get(route('attendance.export.excel', $query));
        $excel->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', $excel->headers->get('content-type'));
        $this->assertStringStartsWith('PK', $excel->getContent());
        $this->assertStringContainsString('Colaborador', $excel->getContent());

        $pdf = $this->actingAs($admin)->get(route('attendance.export.pdf', $query));
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_export_requires_permission(): void
    {
        $user = $this->makeUser(['attendance.clock']);

        $this->actingAs($user)->get(route('attendance.export.excel'))->assertForbidden();
        $this->actingAs($user)->get(route('attendance.export.pdf'))->assertForbidden();
    }

    public function test_evidence_is_only_accessible_to_owner_or_hr_personnel(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00:00'));

        $owner = $this->makeUser(['attendance.clock']);
        $other = $this->makeUser(['attendance.clock']);
        $hr = $this->makeUser(['attendance.index']);

        $this->actingAs($owner)->post(route('attendance.check-in'), $this->evidencePayload());
        $attendance = Attendance::where('user_id', $owner->id)->firstOrFail();

        $url = route('attendance.evidence', ['attendance' => $attendance->id, 'type' => 'check-in-photo']);

        $this->actingAs($owner)->get($url)->assertOk();
        $this->actingAs($hr)->get($url)->assertOk();
        $this->actingAs($other)->get($url)->assertForbidden();
        $this->actingAs($owner)
            ->get(route('attendance.evidence', ['attendance' => $attendance->id, 'type' => 'invalido']))
            ->assertNotFound();
    }

    public function test_workday_schedule_and_zero_tolerance_can_be_configured_from_general_settings(): void
    {
        $admin = $this->makeUser(['settings.general']);

        $this->actingAs($admin)
            ->put(route('settings.general.update'), [
                'settings' => [
                    'attendance.breaks_enabled' => true,
                    'attendance.require_photo' => true,
                    'attendance.require_signature' => true,
                    'attendance.require_location' => true,
                ],
                'schedule' => [
                    'start' => '08:00',
                    'end' => '17:00',
                    'late_tolerance_minutes' => 0,
                    'early_leave_tolerance_minutes' => 0,
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('08:00', Setting::getValue('attendance.schedule_start'));
        $this->assertSame('17:00', Setting::getValue('attendance.schedule_end'));
        $this->assertSame('0', Setting::getValue('attendance.late_tolerance_minutes'));
        $this->assertSame('0', Setting::getValue('attendance.early_leave_tolerance_minutes'));

        $schedule = app(AttendanceService::class)->schedule();
        $this->assertSame('08:00', $schedule['start']);
        $this->assertSame('17:00', $schedule['end']);
        $this->assertSame(0, $schedule['late_tolerance_minutes']);
        $this->assertSame(0, $schedule['early_leave_tolerance_minutes']);

        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-16 08:00:00'));
        $onTimeUser = $this->makeUser(['attendance.clock']);

        $this->actingAs($onTimeUser)
            ->post(route('attendance.check-in'), $this->evidencePayload())
            ->assertSessionHasNoErrors();

        $this->assertFalse(Attendance::where('user_id', $onTimeUser->id)->firstOrFail()->is_late);

        Carbon::setTestNow(Carbon::parse('2026-12-16 08:01:00'));
        $lateUser = $this->makeUser(['attendance.clock']);

        $this->actingAs($lateUser)
            ->post(route('attendance.check-in'), $this->evidencePayload())
            ->assertSessionHasNoErrors();

        $this->assertTrue(Attendance::where('user_id', $lateUser->id)->firstOrFail()->is_late);
    }

    public function test_attendance_locations_crud_requires_manage_locations_permission(): void
    {
        $admin = $this->makeUser(['settings.general', 'attendance.manage_locations']);
        $settingsOnly = $this->makeUser(['settings.general']);
        $user = $this->makeUser(['attendance.clock']);

        $payload = [
            'name' => 'Oficina Matriz',
            'address' => 'Av. Principal 123',
            'latitude' => 20.659698,
            'longitude' => -103.349609,
            'is_active' => true,
        ];

        $this->actingAs($user)->post(route('attendance-locations.store'), $payload)->assertForbidden();

        $this->actingAs($admin)
            ->get(route('settings.general.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Setting/General/Index')
                ->where('canManageLocations', true)
                ->has('locations', 0)
            );

        $this->actingAs($settingsOnly)
            ->get(route('settings.general.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManageLocations', false)
                ->has('locations', 0)
            );

        $this->actingAs($admin)
            ->post(route('attendance-locations.store'), $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $location = AttendanceLocation::where('name', 'Oficina Matriz')->firstOrFail();
        $this->assertSame(20.659698, $location->latitude);

        $this->actingAs($admin)
            ->get(route('settings.general.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManageLocations', true)
                ->has('locations', 1)
                ->where('locations.0.name', 'Oficina Matriz')
            );

        $this->actingAs($admin)
            ->put(route('attendance-locations.update', $location), [
                'name' => 'Oficina Matriz Actualizada',
                'address' => 'Nueva dirección',
                'latitude' => 19.432608,
                'longitude' => -99.133209,
                'is_active' => false,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $location->refresh();
        $this->assertSame('Oficina Matriz Actualizada', $location->name);
        $this->assertFalse($location->is_active);

        $this->actingAs($admin)
            ->delete(route('attendance-locations.destroy', $location))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('attendance_locations', ['id' => $location->id]);
    }

    public function test_user_with_select_location_permission_can_choose_registered_location(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00:00'));

        $location = AttendanceLocation::create([
            'name' => 'Sucursal Norte',
            'address' => 'Av. Norte 50',
            'latitude' => 20.7,
            'longitude' => -103.3,
            'is_active' => true,
        ]);

        // Permiso de selección manual independiente del permiso para gestionar ubicaciones.
        $permitted = $this->makeUser(['attendance.clock', 'attendance.select_location']);

        $this->actingAs($permitted)
            ->get(route('attendance.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canSelectLocation', true)
                ->has('locations', 1)
                ->where('locations.0.id', $location->id)
                ->where('attendance_widget.can_select_location', true)
                ->has('attendance_widget.locations', 1)
            );

        $this->actingAs($permitted)
            ->post(route('attendance.check-in'), [
                'photo' => 'data:image/png;base64,'.self::PNG_BASE64,
                'signature' => 'data:image/png;base64,'.self::PNG_BASE64,
                'location_id' => $location->id,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $attendance = Attendance::where('user_id', $permitted->id)->firstOrFail();
        $this->assertSame($location->id, $attendance->check_in_location_id);
        $this->assertSame(20.7, $attendance->check_in_latitude);
        $this->assertSame(-103.3, $attendance->check_in_longitude);

        $other = $this->makeUser(['attendance.clock']);

        $this->actingAs($other)
            ->get(route('attendance.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canSelectLocation', false)
                ->has('locations', 0)
                ->where('attendance_widget.can_select_location', false)
                ->has('attendance_widget.locations', 0)
            );

        $this->actingAs($other)
            ->post(route('attendance.check-in'), [
                'photo' => 'data:image/png;base64,'.self::PNG_BASE64,
                'signature' => 'data:image/png;base64,'.self::PNG_BASE64,
                'location_id' => $location->id,
            ])
            ->assertForbidden();

        // Gestionar ubicaciones no otorga automáticamente la selección manual.
        $managerOnly = $this->makeUser(['attendance.clock', 'attendance.manage_locations']);

        $this->actingAs($managerOnly)
            ->get(route('attendance.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canSelectLocation', false)
                ->has('locations', 0)
            );

        $this->actingAs($managerOnly)
            ->post(route('attendance.check-in'), [
                'photo' => 'data:image/png;base64,'.self::PNG_BASE64,
                'signature' => 'data:image/png;base64,'.self::PNG_BASE64,
                'location_id' => $location->id,
            ])
            ->assertForbidden();
    }

    public function test_attendance_index_defaults_to_current_week_monday_to_saturday(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-18 10:00:00'));

        $hr = $this->makeUser(['attendance.index']);
        $employee = $this->makeUser(['attendance.clock']);

        Attendance::create([
            'user_id' => $employee->id,
            'branch_id' => $employee->branch_id,
            'work_date' => '2026-12-10',
            'check_in_at' => '2026-12-10 09:00:00',
            'check_out_at' => '2026-12-10 18:00:00',
            'worked_minutes' => 540,
            'is_late' => false,
            'left_early' => false,
        ]);

        Attendance::create([
            'user_id' => $employee->id,
            'branch_id' => $employee->branch_id,
            'work_date' => '2026-12-15',
            'check_in_at' => '2026-12-15 09:00:00',
            'check_out_at' => '2026-12-15 18:00:00',
            'worked_minutes' => 540,
            'is_late' => false,
            'left_early' => false,
        ]);

        $this->actingAs($hr)
            ->get(route('attendance.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.date_from', '2026-12-14')
                ->where('filters.date_to', '2026-12-19')
                ->has('records.data', 1)
                ->where('records.data.0.work_date_iso', '2026-12-15')
            );
    }

    public function test_attendance_pdf_report_groups_by_day_and_summarizes_weekly_totals(): void
    {
        $employee = $this->makeUser(['attendance.clock']);
        $employee->update([
            'first_name' => 'Ana',
            'paternal_surname' => 'López',
            'maternal_surname' => '',
        ]);

        $location = AttendanceLocation::create([
            'name' => 'Oficina Matriz',
            'address' => 'Av. Principal 123',
            'latitude' => 20.6,
            'longitude' => -103.3,
            'is_active' => true,
        ]);

        Attendance::create([
            'user_id' => $employee->id,
            'branch_id' => $employee->branch_id,
            'work_date' => '2026-12-16',
            'check_in_at' => '2026-12-16 09:00:00',
            'check_out_at' => '2026-12-16 18:00:00',
            'check_in_location_id' => $location->id,
            'check_in_latitude' => 20.6,
            'check_in_longitude' => -103.3,
            'worked_minutes' => 540,
            'is_late' => false,
            'left_early' => false,
        ]);

        Attendance::create([
            'user_id' => $employee->id,
            'branch_id' => $employee->branch_id,
            'work_date' => '2026-12-15',
            'check_in_at' => '2026-12-15 09:20:00',
            'check_out_at' => '2026-12-15 17:00:00',
            'check_in_latitude' => 20.659698,
            'check_in_longitude' => -103.349609,
            'worked_minutes' => 460,
            'is_late' => true,
            'left_early' => true,
        ]);

        Attendance::create([
            'user_id' => $employee->id,
            'branch_id' => $employee->branch_id,
            'work_date' => '2026-12-23',
            'check_in_at' => '2026-12-23 09:00:00',
            'check_out_at' => '2026-12-23 18:00:00',
            'worked_minutes' => 540,
            'is_late' => false,
            'left_early' => false,
        ]);

        $attendances = Attendance::query()
            ->with(['user', 'checkInLocation', 'checkOutLocation', 'breakStartLocation', 'breakEndLocation'])
            ->orderBy('work_date')
            ->orderBy('id')
            ->get();

        $service = app(AttendanceService::class);
        $weeklyTotals = $service->weeklyTotals($attendances);

        $this->assertCount(2, $weeklyTotals);
        $this->assertSame(1000, $weeklyTotals[0]['total_minutes']);
        $this->assertSame('16h 40m', $weeklyTotals[0]['total_label']);
        $this->assertSame(540, $weeklyTotals[1]['total_minutes']);
        $this->assertSame('9h 0m', $weeklyTotals[1]['total_label']);

        $records = $attendances
            ->map(fn (Attendance $attendance) => $service->serializeRecord($attendance, true))
            ->all();

        $baseData = [
            'records' => $records,
            'weeklyTotals' => $weeklyTotals,
            'filters' => ['date_from' => '2026-12-01', 'date_to' => '2026-12-31', 'incident' => null],
            'collaboratorLabel' => null,
            'schedule' => $service->schedule(),
            'generatedAt' => now(),
            'generatedBy' => 'Test',
            'logo' => public_path('images/isologo-suns-power-mx.png'),
        ];

        $htmlWithoutBreaks = view('pdf.attendance-report', $baseData + [
            'settings' => ['breaks_enabled' => false],
        ])->render();

        $this->assertStringContainsString('isologo-suns-power-mx.png', $htmlWithoutBreaks);
        $this->assertStringContainsString('Ana López', $htmlWithoutBreaks);
        $this->assertStringContainsString('Oficina Matriz', $htmlWithoutBreaks);
        $this->assertStringContainsString('20.6000000', $htmlWithoutBreaks);
        $this->assertStringContainsString('20.6596980', $htmlWithoutBreaks);
        $this->assertStringContainsString('16h 40m', $htmlWithoutBreaks);
        $this->assertStringContainsString('9h 0m', $htmlWithoutBreaks);
        $this->assertStringContainsString('class="badge tag-late"', $htmlWithoutBreaks);
        $this->assertStringContainsString('class="badge tag-early"', $htmlWithoutBreaks);
        $this->assertStringNotContainsString('Entrada: foto', $htmlWithoutBreaks);
        $this->assertStringNotContainsString('Break</th>', $htmlWithoutBreaks);
        $this->assertStringNotContainsString('>#</th>', $htmlWithoutBreaks);
        $this->assertStringNotContainsString('Evidencia</th>', $htmlWithoutBreaks);
        $this->assertLessThan(
            strpos($htmlWithoutBreaks, '16 de diciembre de 2026'),
            strpos($htmlWithoutBreaks, '15 de diciembre de 2026')
        );

        $htmlWithBreaks = view('pdf.attendance-report', $baseData + [
            'settings' => ['breaks_enabled' => true],
        ])->render();

        $this->assertStringContainsString('Break</th>', $htmlWithBreaks);
    }
}
