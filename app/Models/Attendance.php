<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    protected $fillable = [
        'user_id',
        'branch_id',
        'registered_by',
        'work_date',
        'check_in_at',
        'check_out_at',
        'break_start_at',
        'break_end_at',
        'break_minutes',
        'check_in_photo_path',
        'check_in_signature_path',
        'check_in_latitude',
        'check_in_longitude',
        'check_in_accuracy',
        'check_in_location_id',
        'check_in_ip',
        'check_in_device',
        'check_out_photo_path',
        'check_out_signature_path',
        'check_out_latitude',
        'check_out_longitude',
        'check_out_accuracy',
        'check_out_location_id',
        'check_out_ip',
        'check_out_device',
        'break_start_photo_path',
        'break_start_signature_path',
        'break_start_latitude',
        'break_start_longitude',
        'break_start_accuracy',
        'break_start_location_id',
        'break_start_ip',
        'break_start_device',
        'break_end_photo_path',
        'break_end_signature_path',
        'break_end_latitude',
        'break_end_longitude',
        'break_end_accuracy',
        'break_end_location_id',
        'break_end_ip',
        'break_end_device',
        'worked_minutes',
        'overtime_minutes',
        'is_late',
        'left_early',
        'notes',
    ];

    protected $casts = [
        'work_date' => 'date',
        'check_in_at' => 'datetime',
        'check_out_at' => 'datetime',
        'break_start_at' => 'datetime',
        'break_end_at' => 'datetime',
        'check_in_latitude' => 'float',
        'check_in_longitude' => 'float',
        'check_in_accuracy' => 'float',
        'check_out_latitude' => 'float',
        'check_out_longitude' => 'float',
        'check_out_accuracy' => 'float',
        'break_start_latitude' => 'float',
        'break_start_longitude' => 'float',
        'break_start_accuracy' => 'float',
        'break_end_latitude' => 'float',
        'break_end_longitude' => 'float',
        'break_end_accuracy' => 'float',
        'check_in_location_id' => 'integer',
        'check_out_location_id' => 'integer',
        'break_start_location_id' => 'integer',
        'break_end_location_id' => 'integer',
        'worked_minutes' => 'integer',
        'overtime_minutes' => 'integer',
        'break_minutes' => 'integer',
        'registered_by' => 'integer',
        'is_late' => 'boolean',
        'left_early' => 'boolean',
    ];

    public const EVIDENCE_TYPES = [
        'check-in-photo',
        'check-in-signature',
        'check-out-photo',
        'check-out-signature',
        'break-start-photo',
        'break-start-signature',
        'break-end-photo',
        'break-end-signature',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function checkInLocation(): BelongsTo
    {
        return $this->belongsTo(AttendanceLocation::class, 'check_in_location_id');
    }

    public function checkOutLocation(): BelongsTo
    {
        return $this->belongsTo(AttendanceLocation::class, 'check_out_location_id');
    }

    public function breakStartLocation(): BelongsTo
    {
        return $this->belongsTo(AttendanceLocation::class, 'break_start_location_id');
    }

    public function breakEndLocation(): BelongsTo
    {
        return $this->belongsTo(AttendanceLocation::class, 'break_end_location_id');
    }

    public function isOpen(): bool
    {
        return $this->check_in_at !== null && $this->check_out_at === null;
    }

    public function isMissingCheckout(): bool
    {
        if ($this->check_in_at === null || $this->check_out_at !== null || ! $this->work_date) {
            return false;
        }

        return $this->work_date->lt(today());
    }

    public function isOnBreak(): bool
    {
        return $this->break_start_at !== null
            && $this->break_end_at === null
            && $this->check_out_at === null;
    }

    public function getStatusAttribute(): string
    {
        if ($this->check_in_at === null) {
            return 'pendiente';
        }

        if ($this->check_out_at !== null) {
            return 'completada';
        }

        if ($this->isMissingCheckout()) {
            return 'sin_salida';
        }

        return $this->isOnBreak() ? 'en_break' : 'en_jornada';
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'en_jornada' => 'En jornada',
            'en_break' => 'En break/comida',
            'completada' => 'Completada',
            'sin_salida' => 'Sin salida',
            default => 'Pendiente',
        };
    }

    public function getIncidentsAttribute(): array
    {
        $incidents = [];

        if ($this->is_late) {
            $incidents[] = 'Retardo';
        }

        if ($this->left_early) {
            $incidents[] = 'Salida anticipada';
        }

        if ($this->isMissingCheckout()) {
            $incidents[] = 'Sin salida';
        }

        if ($this->break_start_at !== null && $this->break_end_at === null && $this->check_out_at !== null) {
            $incidents[] = 'Break sin regreso';
        }

        return $incidents;
    }

    public function getBreakLabelAttribute(): ?string
    {
        return self::formatMinutes($this->break_minutes);
    }

    public function getWorkedLabelAttribute(): ?string
    {
        return self::formatMinutes($this->worked_minutes);
    }

    public function getOvertimeLabelAttribute(): ?string
    {
        return self::formatMinutes($this->overtime_minutes);
    }

    public static function formatMinutes(?int $minutes): ?string
    {
        if ($minutes === null) {
            return null;
        }

        $hours = intdiv($minutes, 60);
        $remaining = $minutes % 60;

        return $hours > 0 ? "{$hours}h {$remaining}m" : "{$remaining}m";
    }

    public function evidencePath(string $type): ?string
    {
        return match ($type) {
            'check-in-photo' => $this->check_in_photo_path,
            'check-in-signature' => $this->check_in_signature_path,
            'check-out-photo' => $this->check_out_photo_path,
            'check-out-signature' => $this->check_out_signature_path,
            'break-start-photo' => $this->break_start_photo_path,
            'break-start-signature' => $this->break_start_signature_path,
            'break-end-photo' => $this->break_end_photo_path,
            'break-end-signature' => $this->break_end_signature_path,
            default => null,
        };
    }
}
