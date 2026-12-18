<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\AttendanceLocation;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\XlsxExporter;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    public function __construct(private AttendanceService $attendanceService)
    {
    }

    public function index(Request $request): Response
    {
        $user = Auth::user();
        $branchId = session('current_branch_id') ?? $user->branch_id;

        $canClock = $user->can('attendance.clock');
        $canManage = $user->can('attendance.manage');
        $canViewPanel = $user->can('attendance.index') || $canManage;
        $canExport = $user->can('attendance.export');
        $canSelectLocation = $user->can('attendance.select_location');

        $today = $canClock ? $this->attendanceService->todayRecord($user) : null;

        $myRecords = $canClock
            ? Attendance::query()
                ->with(['checkInLocation:id,name', 'checkOutLocation:id,name', 'breakStartLocation:id,name', 'breakEndLocation:id,name'])
                ->where('user_id', $user->id)
                ->orderByDesc('work_date')
                ->limit(10)
                ->get()
                ->map(fn (Attendance $attendance) => $this->attendanceService->serializeRecord($attendance))
                ->values()
            : collect();

        $filters = $this->filtersFromRequest($request, true);
        $records = null;
        $collaborators = [];
        $stats = null;

        if ($canViewPanel) {
            $query = $this->filteredQuery($filters, $branchId);

            $stats = [
                'total' => (clone $query)->count(),
                'collaborators' => (clone $query)->distinct()->count('user_id'),
                'in_progress' => (clone $query)
                    ->whereDate('work_date', today()->toDateString())
                    ->whereNotNull('check_in_at')
                    ->whereNull('check_out_at')
                    ->count(),
                'incidents' => (clone $query)->where(function (Builder $incidentQuery) {
                    $incidentQuery->where('is_late', true)
                        ->orWhere('left_early', true)
                        ->orWhere(function (Builder $openQuery) {
                            $openQuery->whereNotNull('check_in_at')
                                ->whereNull('check_out_at')
                                ->whereDate('work_date', '<', today()->toDateString());
                        });
                })->count(),
            ];

            $records = $query->paginate(15)
                ->withQueryString()
                ->through(fn (Attendance $attendance) => $this->attendanceService->serializeRecord($attendance));

            $collaborators = User::query()
                ->when($branchId, fn (Builder $query) => $query->where('branch_id', $branchId))
                ->orderBy('name')
                ->get(['id', 'name', 'first_name', 'paternal_surname', 'maternal_surname'])
                ->map(fn (User $collaborator) => [
                    'value' => $collaborator->id,
                    'label' => $collaborator->full_name_label ?: $collaborator->name,
                ])
                ->values();
        }

        return Inertia::render('Attendance/Index', [
            'today' => $today ? $this->attendanceService->serializeRecord($today, true) : null,
            'myRecords' => $myRecords,
            'records' => $records,
            'filters' => $filters,
            'collaborators' => $collaborators,
            'stats' => $stats,
            'schedule' => $this->attendanceService->schedule(),
            'settings' => $this->attendanceService->settings(),
            'serverNow' => now()->toIso8601String(),
            'canClock' => $canClock,
            'canViewPanel' => $canViewPanel,
            'canManage' => $canManage,
            'canExport' => $canExport,
            'canSelectLocation' => $canSelectLocation,
            'locations' => $canSelectLocation ? $this->attendanceService->locations() : [],
            'incidentOptions' => [
                ['value' => 'con_incidencia', 'label' => 'Con incidencia'],
                ['value' => 'retardo', 'label' => 'Retardo'],
                ['value' => 'salida_anticipada', 'label' => 'Salida anticipada'],
                ['value' => 'sin_salida', 'label' => 'Sin salida'],
                ['value' => 'en_jornada', 'label' => 'En jornada'],
                ['value' => 'sin_incidencias', 'label' => 'Sin incidencias'],
            ],
        ]);
    }

    public function checkIn(Request $request)
    {
        $auth = Auth::user();
        $target = $this->resolveTargetUser($request);
        $now = now();
        $workDate = $now->toDateString();

        $existing = Attendance::query()
            ->where('user_id', $target->id)
            ->whereDate('work_date', $workDate)
            ->first();

        if ($existing && $existing->check_in_at) {
            throw ValidationException::withMessages([
                'attendance' => 'Ya se registró la entrada de este colaborador el día de hoy.',
            ]);
        }

        $evidence = $this->validateEvidence($request, $this->attendanceService->settings(), $auth);

        $schedule = $this->attendanceService->schedule();
        $lateThreshold = Carbon::parse($workDate.' '.$schedule['start'], config('app.timezone'))
            ->addMinutes($schedule['late_tolerance_minutes']);

        $columns = $this->evidenceColumns('check-in', $evidence, $request, $target->id, $workDate);

        Attendance::updateOrCreate(
            ['user_id' => $target->id, 'work_date' => $workDate],
            array_merge([
                'branch_id' => $this->resolveBranchId($auth, $target),
                'registered_by' => $auth->id,
                'check_in_at' => $now,
                'is_late' => $now->greaterThan($lateThreshold),
            ], $columns)
        );

        return back()->with('success', 'Entrada registrada correctamente.');
    }

    public function checkOut(Request $request)
    {
        $auth = Auth::user();
        $target = $this->resolveTargetUser($request);
        $now = now();
        $workDate = $now->toDateString();

        $record = Attendance::query()
            ->where('user_id', $target->id)
            ->whereDate('work_date', $workDate)
            ->first();

        if (! $record || ! $record->check_in_at) {
            throw ValidationException::withMessages([
                'attendance' => 'No hay una entrada registrada el día de hoy para este colaborador.',
            ]);
        }

        if ($record->check_out_at) {
            throw ValidationException::withMessages([
                'attendance' => 'Ya se registró la salida de este colaborador el día de hoy.',
            ]);
        }

        $evidence = $this->validateEvidence($request, $this->attendanceService->settings(), $auth);

        $schedule = $this->attendanceService->schedule();
        $scheduledEnd = Carbon::parse($workDate.' '.$schedule['end'], config('app.timezone'));

        $totalMinutes = max(0, (int) round(($now->getTimestamp() - $record->check_in_at->getTimestamp()) / 60));
        $breakEndAt = $record->break_end_at;
        $breakMinutes = $record->break_minutes ?? 0;

        // Si la salida se registra durante un break abierto, se cierra automáticamente.
        if ($record->break_start_at && ! $record->break_end_at) {
            $breakEndAt = $now;
            $breakMinutes = max(0, (int) round(($now->getTimestamp() - $record->break_start_at->getTimestamp()) / 60));
        }

        $workedMinutes = max(0, $totalMinutes - $breakMinutes);
        $overtimeMinutes = max(0, (int) round(($now->getTimestamp() - $scheduledEnd->getTimestamp()) / 60));
        $leftEarly = $now->lessThan($scheduledEnd->copy()->subMinutes($schedule['early_leave_tolerance_minutes']));

        $columns = $this->evidenceColumns('check-out', $evidence, $request, $target->id, $workDate);

        $record->update(array_merge([
            'check_out_at' => $now,
            'break_end_at' => $breakEndAt,
            'break_minutes' => $breakMinutes,
            'worked_minutes' => $workedMinutes,
            'overtime_minutes' => $overtimeMinutes,
            'left_early' => $leftEarly,
            'registered_by' => $auth->id,
        ], $columns));

        return back()->with('success', 'Salida registrada correctamente.');
    }

    public function breakStart(Request $request)
    {
        $auth = Auth::user();
        $target = $this->resolveTargetUser($request);
        $now = now();
        $workDate = $now->toDateString();

        $this->ensureBreaksEnabled();

        $record = Attendance::query()
            ->where('user_id', $target->id)
            ->whereDate('work_date', $workDate)
            ->first();

        if (! $record || ! $record->check_in_at) {
            throw ValidationException::withMessages([
                'attendance' => 'Se necesita una entrada registrada para iniciar un break/comida.',
            ]);
        }

        if ($record->check_out_at) {
            throw ValidationException::withMessages([
                'attendance' => 'La jornada de este colaborador ya fue finalizada.',
            ]);
        }

        if ($record->break_start_at) {
            throw ValidationException::withMessages([
                'attendance' => 'Ya se registró un break/comida para este colaborador el día de hoy.',
            ]);
        }

        $evidence = $this->validateEvidence($request, $this->attendanceService->settings(), $auth);
        $columns = $this->evidenceColumns('break-start', $evidence, $request, $target->id, $workDate);

        $record->update(array_merge([
            'break_start_at' => $now,
            'registered_by' => $auth->id,
        ], $columns));

        return back()->with('success', 'Inicio de break/comida registrado correctamente.');
    }

    public function breakEnd(Request $request)
    {
        $auth = Auth::user();
        $target = $this->resolveTargetUser($request);
        $now = now();
        $workDate = $now->toDateString();

        $this->ensureBreaksEnabled();

        $record = Attendance::query()
            ->where('user_id', $target->id)
            ->whereDate('work_date', $workDate)
            ->first();

        if (! $record || ! $record->check_in_at) {
            throw ValidationException::withMessages([
                'attendance' => 'No hay una entrada registrada el día de hoy para este colaborador.',
            ]);
        }

        if (! $record->break_start_at) {
            throw ValidationException::withMessages([
                'attendance' => 'No hay un break/comida iniciado para finalizar.',
            ]);
        }

        if ($record->break_end_at) {
            throw ValidationException::withMessages([
                'attendance' => 'El break/comida de este colaborador ya fue finalizado.',
            ]);
        }

        if ($record->check_out_at) {
            throw ValidationException::withMessages([
                'attendance' => 'La jornada de este colaborador ya fue finalizada.',
            ]);
        }

        $evidence = $this->validateEvidence($request, $this->attendanceService->settings(), $auth);
        $columns = $this->evidenceColumns('break-end', $evidence, $request, $target->id, $workDate);

        $breakMinutes = max(0, (int) round(($now->getTimestamp() - $record->break_start_at->getTimestamp()) / 60));

        $record->update(array_merge([
            'break_end_at' => $now,
            'break_minutes' => $breakMinutes,
            'registered_by' => $auth->id,
        ], $columns));

        return back()->with('success', 'Fin de break/comida registrado correctamente.');
    }

    public function evidence(Request $request, Attendance $attendance, string $type)
    {
        $user = $request->user();

        abort_unless(
            $user && (
                $user->id === $attendance->user_id
                || $user->can('attendance.manage')
                || $user->can('attendance.index')
            ),
            403
        );
        abort_unless(in_array($type, Attendance::EVIDENCE_TYPES, true), 404);

        $path = $attendance->evidencePath($type);
        $disk = Storage::disk(config('attendance.evidence.disk', 'local'));

        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, basename($path), [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function exportExcel(Request $request, XlsxExporter $exporter)
    {
        $records = $this->exportRecords($request);

        $rows = $records->map(fn (Attendance $attendance) => [
            $attendance->user ? ($attendance->user->full_name_label ?: $attendance->user->name) : '—',
            $attendance->work_date?->format('d/m/Y'),
            $attendance->check_in_at?->format('H:i') ?? '—',
            $attendance->break_start_at?->format('H:i') ?? '—',
            $attendance->break_end_at?->format('H:i') ?? '—',
            $attendance->break_label ?? '—',
            $attendance->check_out_at?->format('H:i') ?? '—',
            $attendance->worked_label ?? '—',
            $attendance->overtime_label ?? '—',
            $attendance->is_late ? 'Sí' : 'No',
            $attendance->left_early ? 'Sí' : 'No',
            implode(', ', $attendance->incidents) ?: 'Sin incidencia',
            $this->attendanceService->locationText($attendance->check_in_latitude, $attendance->check_in_longitude, $attendance->check_in_accuracy, $attendance->checkInLocation?->name),
            $this->attendanceService->locationText($attendance->check_out_latitude, $attendance->check_out_longitude, $attendance->check_out_accuracy, $attendance->checkOutLocation?->name),
            $attendance->notes ?? '',
        ])->all();

        $content = $exporter->build(
            'Asistencias',
            [
                'Colaborador',
                'Fecha',
                'Entrada',
                'Break inicio',
                'Break fin',
                'Break',
                'Salida',
                'Jornada',
                'Tiempo extra',
                'Retardo',
                'Salida anticipada',
                'Incidencias',
                'Ubicación entrada',
                'Ubicación salida',
                'Observaciones',
            ],
            $rows,
            [28, 12, 10, 12, 12, 10, 10, 12, 12, 10, 16, 26, 36, 36, 30]
        );

        $filename = 'reporte-asistencias-'.now()->format('Ymd-Hi').'.xlsx';

        return response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    public function exportPdf(Request $request)
    {
        $filters = $this->filtersFromRequest($request, true);
        $attendanceRecords = $this->exportRecords($request)
            ->sortBy(fn (Attendance $attendance) => ($attendance->work_date?->toDateString() ?? '0000-00-00').'|'.str_pad((string) $attendance->id, 10, '0', STR_PAD_LEFT))
            ->values();

        $weeklyTotals = $this->attendanceService->weeklyTotals($attendanceRecords);
        $records = $attendanceRecords
            ->map(fn (Attendance $attendance) => $this->attendanceService->serializeRecord($attendance, true))
            ->all();

        $collaboratorLabel = null;
        if (! empty($filters['collaborator_id'])) {
            $collaborator = User::find($filters['collaborator_id']);
            $collaboratorLabel = $collaborator ? ($collaborator->full_name_label ?: $collaborator->name) : null;
        }

        $pdf = Pdf::loadView('pdf.attendance-report', [
            'records' => $records,
            'weeklyTotals' => $weeklyTotals,
            'filters' => $filters,
            'collaboratorLabel' => $collaboratorLabel,
            'schedule' => $this->attendanceService->schedule(),
            'settings' => $this->attendanceService->settings(),
            'generatedAt' => now(),
            'generatedBy' => Auth::user()->name,
            'logo' => extension_loaded('gd') ? public_path('images/isologo-suns-power-mx.png') : null,
        ])->setPaper('letter', 'landscape');

        return $pdf->download('reporte-asistencias-'.now()->format('Ymd-Hi').'.pdf');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, Attendance>
     */
    private function exportRecords(Request $request)
    {
        $filters = $this->filtersFromRequest($request, true);
        $branchId = session('current_branch_id') ?? Auth::user()->branch_id;

        return $this->filteredQuery($filters, $branchId)->get();
    }

    private function resolveTargetUser(Request $request): User
    {
        $auth = Auth::user();
        $targetId = $request->input('user_id');

        if ($targetId && (int) $targetId !== (int) $auth->id) {
            abort_unless($auth->can('attendance.manage'), 403);
            $target = User::find($targetId);

            abort_unless($target, 404);

            return $target;
        }

        // La propia jornada solo puede registrarse con el permiso de reloj checador.
        abort_unless($auth->can('attendance.clock'), 403);

        return $auth;
    }

    private function resolveBranchId(User $auth, User $target): ?int
    {
        if ((int) $target->id !== (int) $auth->id) {
            return $target->branch_id ?? session('current_branch_id');
        }

        return session('current_branch_id') ?? $target->branch_id;
    }

    private function ensureBreaksEnabled(): void
    {
        if (! $this->attendanceService->settings()['breaks_enabled']) {
            throw ValidationException::withMessages([
                'attendance' => 'El registro de breaks/comida está deshabilitado por configuración.',
            ]);
        }
    }

    private function filteredQuery(array $filters, ?int $branchId): Builder
    {
        $query = Attendance::query()
            ->with([
                'user:id,name,first_name,paternal_surname,maternal_surname,profile_photo_path,branch_id',
                'checkInLocation:id,name',
                'checkOutLocation:id,name',
                'breakStartLocation:id,name',
                'breakEndLocation:id,name',
            ]);

        if ($branchId) {
            $query->where('branch_id', $branchId);
        }

        if (! empty($filters['collaborator_id'])) {
            $query->where('user_id', $filters['collaborator_id']);
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('work_date', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('work_date', '<=', $filters['date_to']);
        }

        switch ($filters['incident'] ?? null) {
            case 'con_incidencia':
                $query->where(function (Builder $incidentQuery) {
                    $incidentQuery->where('is_late', true)
                        ->orWhere('left_early', true)
                        ->orWhere(function (Builder $openQuery) {
                            $openQuery->whereNotNull('check_in_at')
                                ->whereNull('check_out_at')
                                ->whereDate('work_date', '<', today()->toDateString());
                        });
                });
                break;

            case 'retardo':
                $query->where('is_late', true);
                break;

            case 'salida_anticipada':
                $query->where('left_early', true);
                break;

            case 'sin_salida':
                $query->whereNotNull('check_in_at')
                    ->whereNull('check_out_at')
                    ->whereDate('work_date', '<', today()->toDateString());
                break;

            case 'en_jornada':
                $query->whereDate('work_date', today()->toDateString())
                    ->whereNotNull('check_in_at')
                    ->whereNull('check_out_at');
                break;

            case 'sin_incidencias':
                $query->where('is_late', false)
                    ->where('left_early', false)
                    ->whereNotNull('check_out_at');
                break;
        }

        return $query->orderByDesc('work_date')->orderByDesc('id');
    }

    private function filtersFromRequest(Request $request, bool $defaultCurrentWeek = true): array
    {
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');

        $dateRange = $request->input('date_range');
        if (is_array($dateRange)) {
            $dateFrom = $dateFrom ?: ($dateRange[0] ?? null);
            $dateTo = $dateTo ?: ($dateRange[count($dateRange) - 1] ?? null);
        }

        $dateFrom = $this->parseDate($dateFrom);
        $dateTo = $this->parseDate($dateTo);

        if ($defaultCurrentWeek) {
            $weekStart = today()->startOfWeek();
            $dateFrom = $dateFrom ?? $weekStart->toDateString();
            $dateTo = $dateTo ?? $weekStart->copy()->addDays(5)->toDateString();
        }

        return [
            'collaborator_id' => $request->input('collaborator_id') ?: null,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'incident' => $request->input('incident') ?: null,
        ];
    }

    private function parseDate($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            if (is_numeric($value)) {
                return Carbon::createFromTimestampMs((int) $value)->toDateString();
            }

            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Valida la evidencia digital según la configuración (obligatoria u opcional).
     *
     * @return array{photo: array{binary:string,ext:string}|null, signature: array{binary:string,ext:string}|null, latitude: float|null, longitude: float|null, accuracy: float|null, location_id: int|null}
     */
    private function validateEvidence(Request $request, array $settings, User $auth): array
    {
        $required = $settings['require_photo'] ? 'required' : 'nullable';
        $signatureRequired = $settings['require_signature'] ? 'required' : 'nullable';
        $locationRequired = $settings['require_location'] ? 'required_without:location_id' : 'nullable';

        $validated = $request->validate([
            'photo' => [$required, 'string'],
            'signature' => [$signatureRequired, 'string'],
            'location_id' => ['nullable', 'integer'],
            'latitude' => [$locationRequired, 'numeric', 'between:-90,90'],
            'longitude' => [$locationRequired, 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ]);

        $locationId = isset($validated['location_id']) && $validated['location_id'] !== null
            ? (int) $validated['location_id']
            : null;

        if ($locationId !== null) {
            abort_unless(
                $auth->can('attendance.select_location'),
                403,
                'No tienes permiso para seleccionar una ubicación manual.'
            );

            $location = AttendanceLocation::query()
                ->where('is_active', true)
                ->find($locationId);

            if (! $location) {
                throw ValidationException::withMessages([
                    'location_id' => 'La ubicación seleccionada no está disponible.',
                ]);
            }

            $latitude = $location->latitude;
            $longitude = $location->longitude;
            $accuracy = null;
        } else {
            $latitude = isset($validated['latitude']) ? (float) $validated['latitude'] : null;
            $longitude = isset($validated['longitude']) ? (float) $validated['longitude'] : null;
            $accuracy = isset($validated['accuracy']) ? (float) $validated['accuracy'] : null;

            if (($latitude === null) !== ($longitude === null)) {
                throw ValidationException::withMessages([
                    'latitude' => 'La geolocalización debe incluir latitud y longitud.',
                ]);
            }
        }

        $evidenceConfig = config('attendance.evidence');
        $photo = null;
        $signature = null;

        if (! empty($validated['photo'])) {
            [$binary, $extension] = $this->decodeImageDataUrl(
                (string) $validated['photo'],
                ['image/jpeg', 'image/png', 'image/webp'],
                (int) ($evidenceConfig['max_photo_bytes'] ?? 3 * 1024 * 1024),
                'photo'
            );
            $photo = ['binary' => $binary, 'ext' => $extension];
        }

        if (! empty($validated['signature'])) {
            [$binary, $extension] = $this->decodeImageDataUrl(
                (string) $validated['signature'],
                ['image/png', 'image/jpeg'],
                (int) ($evidenceConfig['max_signature_bytes'] ?? 1024 * 1024),
                'signature'
            );
            $signature = ['binary' => $binary, 'ext' => $extension];
        }

        return [
            'photo' => $photo,
            'signature' => $signature,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'accuracy' => $accuracy,
            'location_id' => $locationId,
        ];
    }

    /**
     * Construye las columnas de evidencia para un evento (check-in, check-out, break-start, break-end).
     */
    private function evidenceColumns(string $prefix, array $evidence, Request $request, int $userId, string $workDate): array
    {
        $columnPrefix = str_replace('-', '_', $prefix);

        return [
            "{$columnPrefix}_photo_path" => $this->storeEvidenceFile($evidence['photo'], $userId, $workDate, "{$prefix}-photo"),
            "{$columnPrefix}_signature_path" => $this->storeEvidenceFile($evidence['signature'], $userId, $workDate, "{$prefix}-signature"),
            "{$columnPrefix}_latitude" => $evidence['latitude'],
            "{$columnPrefix}_longitude" => $evidence['longitude'],
            "{$columnPrefix}_accuracy" => $evidence['accuracy'],
            "{$columnPrefix}_location_id" => $evidence['location_id'],
            "{$columnPrefix}_ip" => $request->ip(),
            "{$columnPrefix}_device" => Str::limit((string) $request->userAgent(), 255, ''),
        ];
    }

    private function storeEvidenceFile(?array $decoded, int $userId, string $workDate, string $prefix): ?string
    {
        if (! $decoded) {
            return null;
        }

        $path = $this->userEvidenceDirectory($userId, $workDate).'/'.$prefix.'-'.Str::random(16).'.'.$decoded['ext'];

        Storage::disk(config('attendance.evidence.disk', 'local'))->put($path, $decoded['binary']);

        return $path;
    }

    /**
     * @return array{0:string,1:string}
     */
    private function decodeImageDataUrl(string $dataUrl, array $allowedMimes, int $maxBytes, string $field): array
    {
        if (! preg_match('/^data:(image\/(?:jpeg|jpg|png|webp));base64,(.+)$/s', $dataUrl, $matches)) {
            throw ValidationException::withMessages([
                $field => 'La imagen debe enviarse como data URL base64 válida.',
            ]);
        }

        $mime = strtolower($matches[1]);
        if ($mime === 'image/jpg') {
            $mime = 'image/jpeg';
        }

        if (! in_array($mime, $allowedMimes, true)) {
            throw ValidationException::withMessages([
                $field => 'El formato de imagen no es válido.',
            ]);
        }

        $binary = base64_decode($matches[2], true);

        if ($binary === false || $binary === '') {
            throw ValidationException::withMessages([
                $field => 'No se pudo leer la imagen enviada.',
            ]);
        }

        if (strlen($binary) > $maxBytes) {
            throw ValidationException::withMessages([
                $field => 'La imagen excede el tamaño máximo permitido.',
            ]);
        }

        $info = @getimagesizefromstring($binary);
        if ($info === false || ! in_array($info['mime'] ?? '', $allowedMimes, true)) {
            throw ValidationException::withMessages([
                $field => 'El archivo enviado no es una imagen válida.',
            ]);
        }

        $extension = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };

        return [$binary, $extension];
    }

    private function userEvidenceDirectory(int $userId, string $workDate): string
    {
        $root = trim((string) config('attendance.evidence.directory', 'attendance-evidence'), '/');

        return "{$root}/{$userId}/{$workDate}";
    }
}
