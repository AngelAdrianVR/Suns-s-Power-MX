export const ATTENDANCE_ACTION_LABELS = {
    'check-in': 'Registrar entrada',
    'break-start': 'Salida a comer',
    'break-end': 'Regreso de comida',
    'check-out': 'Registrar salida',
};

export const ATTENDANCE_ACTION_SUBTITLES = {
    'check-in': 'Comienza tu jornada de hoy',
    'break-start': 'Inicia tu descanso o comida',
    'break-end': 'Reanuda tus actividades',
    'check-out': 'Finaliza tu jornada laboral',
};

export const ATTENDANCE_ACTION_ROUTES = {
    'check-in': 'attendance.check-in',
    'break-start': 'attendance.break-start',
    'break-end': 'attendance.break-end',
    'check-out': 'attendance.check-out',
};

export const breaksEnabled = (settings) => {
    return settings ? settings.breaks_enabled !== false : true;
};

/**
 * Acciones disponibles según el estado del día y la configuración de breaks.
 */
export function allowedAttendanceActions(record, settings) {
    if (!record || !record.check_in_iso) {
        return ['check-in'];
    }

    if (record.check_out_iso) {
        return [];
    }

    const actions = [];

    if (breaksEnabled(settings)) {
        if (!record.break_start_iso) {
            actions.push('break-start');
        } else if (!record.break_end_iso) {
            actions.push('break-end');
        }
    }

    actions.push('check-out');

    return actions;
}

/**
 * Pasos del día para el resumen "Tu día" (entrada, break opcional y salida).
 */
export function attendanceSteps(record, settings) {
    const steps = [
        {
            key: 'check-in',
            label: 'Registrar entrada',
            time: record?.check_in_at || null,
            done: Boolean(record?.check_in_iso),
        },
    ];

    if (breaksEnabled(settings)) {
        steps.push(
            {
                key: 'break-start',
                label: 'Salida a comer',
                time: record?.break_start_at || null,
                done: Boolean(record?.break_start_iso),
            },
            {
                key: 'break-end',
                label: 'Regreso de comida',
                time: record?.break_end_at || null,
                done: Boolean(record?.break_end_iso),
            }
        );
    }

    steps.push({
        key: 'check-out',
        label: 'Salida de jornada',
        time: record?.check_out_at || null,
        done: Boolean(record?.check_out_iso),
    });

    return steps;
}

export const attendanceStatusTagType = (status) => {
    switch (status) {
        case 'en_jornada':
            return 'info';
        case 'en_break':
            return 'warning';
        case 'completada':
            return 'success';
        case 'sin_salida':
            return 'error';
        default:
            return 'default';
    }
};
