<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Solicitud Arco CFE · Orden {{ $order->id }}</title>
    <style>
        @page { size: letter; margin: 22mm 20mm; }

        * { font-family: 'DejaVu Sans', sans-serif; font-size: 14px; color: #111827; }
        body { margin: 0; padding: 0; line-height: 1.55; }

        .letter-head { text-align: right; margin-bottom: 10px; color: #374151; }
        .addressee { font-size: 15px; font-weight: bold; color: #111827; margin-bottom: 14px; }
        .paragraph { margin-bottom: 12px; text-align: justify; }
        .list { margin: 0 0 12px; padding-left: 0; list-style: none; }
        .list li { margin-bottom: 10px; text-align: justify; }
        strong { font-weight: bold; color: #000; }
        a { color: #1e3a8a; }
        .signature { margin-top: 70px; }
        .signature .line { width: 65%; border-top: 1px solid #000; margin: 0 auto; text-align: center; }
        .signature .label { margin-top: 5px; text-align: center; font-size: 13px; color: #374151; }
        .signature .signer-name { margin-top: 12px; text-align: center; font-size: 13px; font-weight: bold; color: #000; }
    </style>
</head>
<body>
    @php
        $removed = $removedFields ?? [];
        $isRemoved = fn (string $key) => in_array($key, $removed, true);
    @endphp

    <div class="letter-head">
        @if (!$isRemoved('fecha')){{ $fields['fecha'] ?: '&nbsp;' }}@endif
    </div>

    <div class="addressee">{{ $fields['t_addressee'] ?? 'Comisión Federal de Electricidad' }}</div>

    <p class="paragraph">
        {{ $fields['t_solicito'] ?? 'Por medio del presente solicito que el servicio no.' }}
        @if (!$isRemoved('servicio'))<strong>{{ $fields['servicio'] ?: '______' }}</strong>@endif
        {{ $fields['t_a_nombre_de'] ?? 'a nombre de' }}
        @if (!$isRemoved('cliente'))<strong>{{ $fields['cliente'] ?: '______' }}</strong>@endif
        {{ $fields['t_ubicado_en'] ?? 'ubicado en' }}
        @if (!$isRemoved('domicilio'))<strong>{{ $fields['domicilio'] ?: '______' }}</strong>,@endif
        @if (!empty($fields['maps_url']))
            <a href="{{ $fields['maps_url'] }}">{{ $fields['t_ver'] ?? 'VER' }}</a>
        @else
            <strong>{{ $fields['t_ver'] ?? 'VER' }}</strong>
        @endif
        {{ $fields['t_sea_rectificado'] ?? 'sea rectificado y/o actualizado de la siguiente forma:' }}
    </p>

    <ul class="list">
        <li>
            {{ $fields['t_datos_fiscales'] ?? '• Actualizados los datos fiscales con timbrado, RFC:' }}
            @if (!$isRemoved('rfc'))<strong>{{ $fields['rfc'] ?: '______' }}</strong>.@endif
            {{ $fields['t_regimen'] ?? 'Régimen fiscal:' }}
            @if (!$isRemoved('regimen'))<strong>{{ $fields['regimen'] ?: '______' }}</strong>,@endif
            {{ $fields['t_uso_cfdi'] ?? 'Uso de CFDI:' }}
            @if (!$isRemoved('uso_cfdi'))<strong>{{ $fields['uso_cfdi'] ?: '______' }}</strong>.@endif
        </li>
        <li>
            {{ $fields['t_medios_contacto'] ?? '• Actualizado los medios de contacto: número de teléfono:' }}
            @if (!$isRemoved('telefono'))<strong>{{ $fields['telefono'] ?: '______' }}</strong>@endif
            {{ $fields['t_y_correo'] ?? 'y correo electrónico:' }}
            @if (!$isRemoved('correo'))<strong>{{ $fields['correo'] ?: '______' }}</strong>.@endif
        </li>
        <li>
            {{ $fields['t_actualizado_calle'] ?? '• Actualizado' }}
            @if (!$isRemoved('calle'))<strong>{{ $fields['calle'] ?: '______' }}</strong>@endif
            {{ $fields['t_entre_calles'] ?? 'a entre calles' }}
            @if (!$isRemoved('entre_calles'))<strong>{{ $fields['entre_calles'] ?: '______' }}</strong>.@endif
        </li>
        <li>
            {{ $fields['t_rectificado_titular'] ?? '• Rectificado nombre del titular' }}
            @if (!$isRemoved('titular'))<strong>{{ $fields['titular'] ?: '______' }}</strong>.@endif
        </li>
    </ul>

    <div class="signature">
        <div class="line">&nbsp;</div>
        @if (!$isRemoved('firma_nombre'))
            <div class="signer-name">{{ $fields['firma_nombre'] ?? '' }}</div>
        @endif
    </div>

</body>
</html>
