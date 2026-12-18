<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Horario laboral de referencia (valores por defecto)
    |--------------------------------------------------------------------------
    | La jornada y las tolerancias se configuran en Configuraciones generales >
    | Recursos Humanos. Estos valores solo se usan cuando no hay configuración
    | guardada. El registro de entrada/salida siempre utiliza la hora del
    | servidor (zona horaria de la app).
    */
    'schedule' => [
        'start' => env('ATTENDANCE_START_TIME', '09:00'),
        'end' => env('ATTENDANCE_END_TIME', '18:00'),
        'late_tolerance_minutes' => (int) env('ATTENDANCE_LATE_TOLERANCE_MINUTES', 10),
        'early_leave_tolerance_minutes' => (int) env('ATTENDANCE_EARLY_LEAVE_TOLERANCE_MINUTES', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Evidencia digital (fotografía y firma)
    |--------------------------------------------------------------------------
    | Se guarda en el disco privado "local" y solo se entrega a través del
    | controlador autenticado, nunca por URL pública directa.
    */
    'evidence' => [
        'disk' => 'local',
        'directory' => 'attendance-evidence',
        'max_photo_bytes' => 3 * 1024 * 1024,
        'max_signature_bytes' => 1 * 1024 * 1024,
    ],

];
