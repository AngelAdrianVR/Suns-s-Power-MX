<?php

namespace App\Http\Controllers;

use App\Models\AttendanceLocation;
use App\Models\Setting;
use App\Services\AttendanceService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SettingController extends Controller
{
    private const ATTENDANCE_SETTINGS = [
        'attendance.breaks_enabled' => [
            'label' => 'Registro de breaks / comida',
            'description' => 'Si está activado, los colaboradores con entrada registrada podrán iniciar y finalizar un break o comida (opcional). Si está desactivado, solo se registra entrada y salida de jornada.',
            'default' => true,
        ],
        'attendance.require_photo' => [
            'label' => 'Evidencia fotográfica obligatoria',
            'description' => 'Requiere capturar una fotografía del rostro al registrar una entrada, salida o break.',
            'default' => true,
        ],
        'attendance.require_signature' => [
            'label' => 'Firma digital obligatoria',
            'description' => 'Requiere trazar la firma en el pad táctil o con el cursor al registrar la asistencia.',
            'default' => true,
        ],
        'attendance.require_location' => [
            'label' => 'Geolocalización obligatoria',
            'description' => 'Requiere obtener la ubicación del dispositivo (latitud, longitud y precisión) como evidencia.',
            'default' => true,
        ],
    ];

    public function generalIndex(Request $request, AttendanceService $attendanceService)
    {
        $items = [];

        foreach (self::ATTENDANCE_SETTINGS as $key => $definition) {
            $items[] = [
                'key' => $key,
                'label' => $definition['label'],
                'description' => $definition['description'],
                'value' => Setting::getBool($key, $definition['default']),
            ];
        }

        $canManageLocations = $request->user()?->can('attendance.manage_locations') ?? false;

        $locations = $canManageLocations
            ? AttendanceLocation::query()
                ->orderBy('name')
                ->get()
                ->map(fn (AttendanceLocation $location) => $location->toFrontendArray())
                ->values()
            : [];

        return Inertia::render('Setting/General/Index', [
            'sections' => [
                [
                    'key' => 'human_resources',
                    'title' => 'Recursos Humanos',
                    'description' => 'Control de jornada, breaks y evidencia de asistencia.',
                    'items' => $items,
                ],
            ],
            'schedule' => $attendanceService->schedule(),
            'canManageLocations' => $canManageLocations,
            'locations' => $locations,
        ]);
    }

    public function generalUpdate(Request $request)
    {
        $validated = $request->validate([
            'settings' => ['required', 'array'],
            'settings.*' => ['boolean'],
            'schedule' => ['sometimes', 'array'],
            'schedule.start' => ['required_with:schedule', 'date_format:H:i'],
            'schedule.end' => ['required_with:schedule', 'date_format:H:i'],
            'schedule.late_tolerance_minutes' => ['required_with:schedule', 'integer', 'min:0', 'max:720'],
            'schedule.early_leave_tolerance_minutes' => ['required_with:schedule', 'integer', 'min:0', 'max:720'],
        ]);

        foreach (self::ATTENDANCE_SETTINGS as $key => $definition) {
            if (array_key_exists($key, $validated['settings'])) {
                Setting::setValue(
                    $key,
                    filter_var($validated['settings'][$key], FILTER_VALIDATE_BOOLEAN),
                    'human_resources'
                );
            }
        }

        if (array_key_exists('schedule', $validated)) {
            $schedule = $validated['schedule'];

            Setting::setValue('attendance.schedule_start', $schedule['start'], 'human_resources');
            Setting::setValue('attendance.schedule_end', $schedule['end'], 'human_resources');
            Setting::setValue('attendance.late_tolerance_minutes', (int) $schedule['late_tolerance_minutes'], 'human_resources');
            Setting::setValue('attendance.early_leave_tolerance_minutes', (int) $schedule['early_leave_tolerance_minutes'], 'human_resources');
        }

        return back()->with('success', 'Configuración general actualizada correctamente.');
    }
}
