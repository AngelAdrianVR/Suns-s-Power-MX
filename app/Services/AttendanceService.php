<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceLocation;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;

class AttendanceService
{
    public function schedule(): array
    {
        $defaults = [
            'start' => (string) config('attendance.schedule.start', '09:00'),
            'end' => (string) config('attendance.schedule.end', '18:00'),
            'late_tolerance_minutes' => (int) config('attendance.schedule.late_tolerance_minutes', 10),
            'early_leave_tolerance_minutes' => (int) config('attendance.schedule.early_leave_tolerance_minutes', 10),
        ];

        $values = Setting::query()
            ->whereIn('key', [
                'attendance.schedule_start',
                'attendance.schedule_end',
                'attendance.late_tolerance_minutes',
                'attendance.early_leave_tolerance_minutes',
            ])
            ->pluck('value', 'key');

        $time = static function (string $key, string $default) use ($values): string {
            $value = $values->get($key);

            return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1
                ? $value
                : $default;
        };

        $minutes = static function (string $key, int $default) use ($values): int {
            $value = $values->get($key);

            if ($value === null || $value === '' || ! is_numeric($value)) {
                return $default;
            }

            return max(0, (int) $value);
        };

        return [
            'start' => $time('attendance.schedule_start', $defaults['start']),
            'end' => $time('attendance.schedule_end', $defaults['end']),
            'late_tolerance_minutes' => $minutes('attendance.late_tolerance_minutes', $defaults['late_tolerance_minutes']),
            'early_leave_tolerance_minutes' => $minutes('attendance.early_leave_tolerance_minutes', $defaults['early_leave_tolerance_minutes']),
        ];
    }

    public function locations(): array
    {
        return AttendanceLocation::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (AttendanceLocation $location) => [
                'id' => $location->id,
                'name' => $location->name,
                'address' => $location->address,
                'latitude' => $location->latitude,
                'longitude' => $location->longitude,
                'maps_url' => $location->mapsUrl(),
            ])
            ->values()
            ->all();
    }

    /**
     * Total de minutos trabajados por colaborador y semana (lunes a domingo).
     *
     * @param  iterable<int, Attendance>  $attendances
     * @return array<int, array{collaborator_id:int|null, collaborator:string, week_start:string, week_end:string, week_label:string, total_minutes:int, total_label:string|null, days:int}>
     */
    public function weeklyTotals(iterable $attendances): array
    {
        $groups = [];

        foreach ($attendances as $attendance) {
            if (! $attendance->work_date) {
                continue;
            }

            $weekStart = $attendance->work_date->copy()->startOfWeek();
            $weekEnd = $weekStart->copy()->endOfWeek();
            $key = $weekStart->toDateString().'|'.$attendance->user_id;
            $name = $attendance->user
                ? ($attendance->user->full_name_label ?: $attendance->user->name)
                : '—';

            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'collaborator_id' => $attendance->user_id,
                    'collaborator' => $name,
                    'week_start' => $weekStart->toDateString(),
                    'week_end' => $weekEnd->toDateString(),
                    'week_label' => $weekStart->format('d/m/Y').' - '.$weekEnd->format('d/m/Y'),
                    'total_minutes' => 0,
                    'total_label' => null,
                    'days' => 0,
                ];
            }

            $groups[$key]['total_minutes'] += max(0, (int) ($attendance->worked_minutes ?? 0));
            $groups[$key]['days']++;
        }

        return collect($groups)
            ->map(function (array $group) {
                $group['total_label'] = Attendance::formatMinutes($group['total_minutes']);

                return $group;
            })
            ->sortBy(fn (array $group) => mb_strtolower($group['collaborator']).'|'.$group['week_start'])
            ->values()
            ->all();
    }

    public function settings(): array
    {
        $values = Setting::query()
            ->whereIn('key', [
                'attendance.breaks_enabled',
                'attendance.require_photo',
                'attendance.require_signature',
                'attendance.require_location',
            ])
            ->pluck('value', 'key');

        $bool = static function (string $key, bool $default) use ($values): bool {
            if (! $values->has($key) || $values->get($key) === null) {
                return $default;
            }

            return filter_var($values->get($key), FILTER_VALIDATE_BOOLEAN);
        };

        return [
            'breaks_enabled' => $bool('attendance.breaks_enabled', true),
            'require_photo' => $bool('attendance.require_photo', true),
            'require_signature' => $bool('attendance.require_signature', true),
            'require_location' => $bool('attendance.require_location', true),
        ];
    }

    public function todayRecord(User $user): ?Attendance
    {
        return Attendance::query()
            ->with(['checkInLocation:id,name', 'checkOutLocation:id,name', 'breakStartLocation:id,name', 'breakEndLocation:id,name'])
            ->where('user_id', $user->id)
            ->whereDate('work_date', today()->toDateString())
            ->first();
    }

    /**
     * Datos que consume el widget rápido de la barra superior (AppLayout).
     */
    public function widget(User $user): array
    {
        $now = now();
        $record = $this->todayRecord($user);
        $canSelectLocation = $user->can('attendance.select_location');

        return [
            'date_iso' => $now->toDateString(),
            'date_label' => ucfirst($now->copy()->locale('es')->translatedFormat('l j \d\e F \d\e Y')),
            'server_now' => $now->toIso8601String(),
            'record' => $record ? $this->serializeRecord($record, true) : null,
            'settings' => $this->settings(),
            'schedule' => $this->schedule(),
            'can_select_location' => $canSelectLocation,
            'locations' => $canSelectLocation ? $this->locations() : [],
        ];
    }

    public function serializedLocation(?float $latitude, ?float $longitude, ?float $accuracy, ?string $name = null): ?array
    {
        if ($latitude === null || $longitude === null) {
            return null;
        }

        return [
            'latitude' => $latitude,
            'longitude' => $longitude,
            'accuracy' => $accuracy,
            'maps_url' => 'https://www.google.com/maps?q='.$latitude.','.$longitude,
            'name' => $name,
        ];
    }

    public function locationText(?float $latitude, ?float $longitude, ?float $accuracy, ?string $name = null): string
    {
        if ($latitude === null || $longitude === null) {
            return '—';
        }

        $text = $name ? $name.' — ' : '';
        $text .= number_format($latitude, 7, '.', '').', '.number_format($longitude, 7, '.', '');

        if ($accuracy !== null) {
            $text .= ' (±'.round($accuracy).' m)';
        }

        return $text;
    }

    public function serializeRecord(Attendance $attendance, bool $detailed = false): array
    {
        $user = $attendance->user;
        $evidenceBase = ['attendance' => $attendance->id];

        $payload = [
            'id' => $attendance->id,
            'user' => [
                'id' => $attendance->user_id,
                'name' => $user ? ($user->full_name_label ?: $user->name) : '—',
                'photo' => $user?->profile_photo_url,
            ],
            'work_date' => $attendance->work_date?->format('d/m/Y'),
            'work_date_iso' => $attendance->work_date?->toDateString(),
            'check_in_at' => $attendance->check_in_at?->format('H:i'),
            'check_out_at' => $attendance->check_out_at?->format('H:i'),
            'check_in_iso' => $attendance->check_in_at?->toIso8601String(),
            'check_out_iso' => $attendance->check_out_at?->toIso8601String(),
            'break_start_at' => $attendance->break_start_at?->format('H:i'),
            'break_end_at' => $attendance->break_end_at?->format('H:i'),
            'break_start_iso' => $attendance->break_start_at?->toIso8601String(),
            'break_end_iso' => $attendance->break_end_at?->toIso8601String(),
            'break_minutes' => $attendance->break_minutes,
            'break_label' => $attendance->break_label,
            'worked_minutes' => $attendance->worked_minutes,
            'worked_label' => $attendance->worked_label,
            'overtime_minutes' => $attendance->overtime_minutes,
            'overtime_label' => $attendance->overtime_label,
            'status' => $attendance->status,
            'status_label' => $attendance->status_label,
            'is_late' => (bool) $attendance->is_late,
            'left_early' => (bool) $attendance->left_early,
            'incidents' => $attendance->incidents,
            'notes' => $attendance->notes,
            'registered_by' => $attendance->registered_by,
            'check_in_location' => $this->serializedLocation(
                $attendance->check_in_latitude,
                $attendance->check_in_longitude,
                $attendance->check_in_accuracy,
                $attendance->checkInLocation?->name
            ),
            'check_out_location' => $this->serializedLocation(
                $attendance->check_out_latitude,
                $attendance->check_out_longitude,
                $attendance->check_out_accuracy,
                $attendance->checkOutLocation?->name
            ),
            'break_start_location' => $this->serializedLocation(
                $attendance->break_start_latitude,
                $attendance->break_start_longitude,
                $attendance->break_start_accuracy,
                $attendance->breakStartLocation?->name
            ),
            'break_end_location' => $this->serializedLocation(
                $attendance->break_end_latitude,
                $attendance->break_end_longitude,
                $attendance->break_end_accuracy,
                $attendance->breakEndLocation?->name
            ),
            'evidence' => [
                'check_in_photo' => $attendance->check_in_photo_path
                    ? route('attendance.evidence', $evidenceBase + ['type' => 'check-in-photo'])
                    : null,
                'check_in_signature' => $attendance->check_in_signature_path
                    ? route('attendance.evidence', $evidenceBase + ['type' => 'check-in-signature'])
                    : null,
                'check_out_photo' => $attendance->check_out_photo_path
                    ? route('attendance.evidence', $evidenceBase + ['type' => 'check-out-photo'])
                    : null,
                'check_out_signature' => $attendance->check_out_signature_path
                    ? route('attendance.evidence', $evidenceBase + ['type' => 'check-out-signature'])
                    : null,
                'break_start_photo' => $attendance->break_start_photo_path
                    ? route('attendance.evidence', $evidenceBase + ['type' => 'break-start-photo'])
                    : null,
                'break_start_signature' => $attendance->break_start_signature_path
                    ? route('attendance.evidence', $evidenceBase + ['type' => 'break-start-signature'])
                    : null,
                'break_end_photo' => $attendance->break_end_photo_path
                    ? route('attendance.evidence', $evidenceBase + ['type' => 'break-end-photo'])
                    : null,
                'break_end_signature' => $attendance->break_end_signature_path
                    ? route('attendance.evidence', $evidenceBase + ['type' => 'break-end-signature'])
                    : null,
            ],
        ];

        if ($detailed) {
            $payload['check_in_ip'] = $attendance->check_in_ip;
            $payload['check_in_device'] = $attendance->check_in_device;
            $payload['check_out_ip'] = $attendance->check_out_ip;
            $payload['check_out_device'] = $attendance->check_out_device;
            $payload['break_start_ip'] = $attendance->break_start_ip;
            $payload['break_start_device'] = $attendance->break_start_device;
            $payload['break_end_ip'] = $attendance->break_end_ip;
            $payload['break_end_device'] = $attendance->break_end_device;
        }

        return $payload;
    }
}
