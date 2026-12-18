<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Reporte de Asistencias · Sun's Power MX</title>
    <style>
        * { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #1f2937; }
        body { margin: 0; padding: 16px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #e5e7eb; padding: 4px 5px; text-align: left; vertical-align: top; }
        th { background: #eef2ff; color: #1e3a8a; font-size: 8px; text-transform: uppercase; }
        .head { border-bottom: 3px solid #1e3a8a; padding-bottom: 8px; margin-bottom: 10px; }
        .head-table td { border: none; padding: 0; }
        .brand-title { font-size: 16px; font-weight: bold; color: #1e3a8a; }
        .brand-sub { font-size: 8px; color: #6b7280; }
        .doc-title { text-align: right; }
        .doc-title h1 { margin: 0 0 2px; font-size: 15px; color: #1e3a8a; }
        .doc-title div { font-size: 8px; color: #6b7280; }
        .meta { margin-bottom: 8px; }
        .meta td { border: none; padding: 1px 0; font-size: 8.5px; color: #4b5563; }
        .center { text-align: center; }
        .brand-cell { width: 55%; }
        .brand-inner { width: auto; }
        .brand-inner td { border: none; padding: 0; vertical-align: middle; }
        .logo { height: 46px; width: auto; margin-right: 10px; }
        .section-title { margin: 12px 0 5px; font-size: 11px; font-weight: bold; color: #1e3a8a; text-transform: uppercase; letter-spacing: 0.4px; }
        .weekly-table { margin-bottom: 12px; }
        .weekly-table th, .weekly-table td { font-size: 8px; padding: 3px 5px; }
        .weekly-table .total-cell { font-weight: bold; color: #1e3a8a; text-align: right; }
        .day-row td { background: #e0e7ff; border-color: #c7d2fe; padding: 4px 6px; }
        .day-label { font-size: 9px; font-weight: bold; color: #1e3a8a; }
        .day-count { font-size: 7.5px; color: #4b5563; margin-left: 6px; }
        .badge { display: inline-block; padding: 1px 4px; margin: 1px 2px 1px 0; border: 1px solid transparent; border-radius: 3px; font-size: 7px; font-weight: bold; }
        .tag-ok { color: #15803d; background: #dcfce7; border-color: #86efac; }
        .tag-late { color: #b45309; background: #fef3c7; border-color: #fcd34d; }
        .tag-early { color: #b91c1c; background: #fee2e2; border-color: #fca5a5; }
        .tag-missing { color: #6d28d9; background: #ede9fe; border-color: #c4b5fd; }
        .tag-break { color: #c2410c; background: #ffedd5; border-color: #fdba74; }
        .tag-warning { color: #b45309; font-weight: bold; }
        .tag-danger { color: #b91c1c; font-weight: bold; }
        .empty { text-align: center; color: #6b7280; padding: 14px; }
        .footer { margin-top: 10px; padding-top: 5px; border-top: 1px solid #e5e7eb; font-size: 7.5px; color: #9ca3af; text-align: center; }
    </style>
</head>
<body>
    <table class="head-table head">
        <tr>
            <td class="brand-cell">
                <table class="brand-inner">
                    <tr>
                        @if (! empty($logo) && file_exists($logo))
                            <td><img class="logo" src="{{ $logo }}" alt="Logo Sun's Power MX" /></td>
                        @endif
                        <td>
                            <div class="brand-title">Sun's Power MX</div>
                            <div class="brand-sub">Recursos Humanos · Control de jornada</div>
                        </td>
                    </tr>
                </table>
            </td>
            <td class="doc-title">
                <h1>Reporte de Asistencias</h1>
                <div>Generado el {{ $generatedAt->format('d/m/Y H:i') }} por {{ $generatedBy }}</div>
            </td>
        </tr>
    </table>

    <table class="meta">
        <tr>
            <td><strong>Periodo:</strong>
                {{ $filters['date_from'] ? \Carbon\Carbon::parse($filters['date_from'])->format('d/m/Y') : 'Sin límite' }}
                al
                {{ $filters['date_to'] ? \Carbon\Carbon::parse($filters['date_to'])->format('d/m/Y') : 'Sin límite' }}
            </td>
            <td><strong>Colaborador:</strong> {{ $collaboratorLabel ?: 'Todos' }}</td>
            <td><strong>Filtro de incidencia:</strong> {{ $filters['incident'] ?: 'Todos' }}</td>
            <td><strong>Horario:</strong> {{ $schedule['start'] }} - {{ $schedule['end'] }} · Tolerancia {{ $schedule['late_tolerance_minutes'] }} min</td>
            <td><strong>Registros:</strong> {{ count($records) }}</td>
        </tr>
    </table>

    @if (! empty($weeklyTotals))
        <div class="section-title">Total de tiempo por semana</div>
        <table class="weekly-table">
            <thead>
                <tr>
                    <th style="width: 34%;">Colaborador</th>
                    <th style="width: 26%;">Semana</th>
                    <th style="width: 12%;" class="center">Días</th>
                    <th style="width: 28%;" class="center">Total trabajado</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($weeklyTotals as $total)
                    <tr>
                        <td>{{ $total['collaborator'] }}</td>
                        <td>{{ $total['week_label'] }}</td>
                        <td class="center">{{ $total['days'] }}</td>
                        <td class="total-cell">{{ $total['total_label'] ?? '0m' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @php
        $showBreakColumn = $settings['breaks_enabled'] ?? true;
        $columnCount = $showBreakColumn ? 9 : 8;
        $groupedRecords = collect($records)->groupBy('work_date_iso');
        $incidentClasses = [
            'Retardo' => 'tag-late',
            'Salida anticipada' => 'tag-early',
            'Sin salida' => 'tag-missing',
            'Break sin regreso' => 'tag-break',
        ];
    @endphp

    <table>
        <thead>
            <tr>
                <th style="width: 16%;">Colaborador</th>
                <th style="width: 8%;">Fecha</th>
                <th style="width: 6%;">Entrada</th>
                @if ($showBreakColumn)
                    <th style="width: 10%;">Break</th>
                @endif
                <th style="width: 6%;">Salida</th>
                <th style="width: 7%;">Jornada</th>
                <th style="width: 7%;">Extra</th>
                <th style="width: 18%;">Incidencias</th>
                <th style="width: 22%;">Ubicación entrada</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($groupedRecords as $dayIso => $dayRecords)
                @php
                    $dayDate = $dayIso ? \Carbon\Carbon::parse($dayIso) : null;
                    $dayLabel = $dayDate
                        ? ucfirst($dayDate->copy()->locale('es')->translatedFormat('l j \d\e F \d\e Y'))
                        : 'Sin fecha';
                @endphp
                <tr class="day-row">
                    <td colspan="{{ $columnCount }}">
                        <span class="day-label">{{ $dayLabel }}</span>
                        <span class="day-count">· {{ count($dayRecords) }} registro(s)</span>
                    </td>
                </tr>
                @foreach ($dayRecords as $record)
                    <tr>
                        <td>{{ $record['user']['name'] }}</td>
                        <td>{{ $record['work_date'] }}</td>
                        <td>{{ $record['check_in_at'] ?? '—' }}</td>
                        @if ($showBreakColumn)
                            <td>
                                @if (! empty($record['break_start_at']))
                                    {{ $record['break_start_at'] }} - {{ $record['break_end_at'] ?? '—' }}
                                    @if (! empty($record['break_label']))
                                        <br><span>({{ $record['break_label'] }})</span>
                                    @endif
                                @else
                                    —
                                @endif
                            </td>
                        @endif
                        <td>{{ $record['check_out_at'] ?? '—' }}</td>
                        <td>{{ $record['worked_label'] ?? '—' }}</td>
                        <td>{{ $record['overtime_label'] ?? '—' }}</td>
                        <td>
                            @if (! empty($record['incidents']))
                                @foreach ($record['incidents'] as $incident)
                                    <span class="badge {{ $incidentClasses[$incident] ?? 'tag-warning' }}">{{ $incident }}</span>
                                @endforeach
                            @else
                                <span class="badge tag-ok">Sin incidencia</span>
                            @endif
                        </td>
                        <td>
                            @if ($record['check_in_location'])
                                @if (! empty($record['check_in_location']['name']))
                                    <strong>{{ $record['check_in_location']['name'] }}</strong><br>
                                @endif
                                {{ number_format($record['check_in_location']['latitude'], 7, '.', '') }},
                                {{ number_format($record['check_in_location']['longitude'], 7, '.', '') }}
                                @if ($record['check_in_location']['accuracy'] !== null)
                                    (±{{ round($record['check_in_location']['accuracy']) }} m)
                                @endif
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @endforeach
            @empty
                <tr>
                    <td colspan="{{ $columnCount }}" class="empty">No hay registros de asistencia para los filtros seleccionados.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">
        Documento generado automáticamente por Sun's Power MX. La evidencia digital de cada registro
        (fotografía, firma y geolocalización) queda resguardada y verificable dentro del sistema.
    </div>
</body>
</html>
