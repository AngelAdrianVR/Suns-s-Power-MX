<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Formato de conformidad · Orden de Servicio {{ $order['service_number'] ?? $order['id'] }}</title>
    <style>
        * { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5px; color: #1f2937; }
        body { margin: 0; padding: 20px 24px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 5px; }
        th, td { border: 1px solid #e5e7eb; padding: 3px 5px; text-align: left; vertical-align: top; }
        th { background: #f3f4f6; color: #374151; font-size: 7.5px; text-transform: uppercase; letter-spacing: .2px; }
        .head { border-bottom: 2px solid #111827; padding-bottom: 7px; margin-bottom: 10px; }
        .head > tbody > tr > td { border: none; padding: 0; vertical-align: middle; }
        .brand-table { width: auto; border-collapse: collapse; margin: 0 0 4px 0; }
        .brand-table td { border: none; padding: 0; vertical-align: middle; }
        .logo-cell { width: auto; padding-right: 8px !important; }
        .logo { height: 44px; }
        .company-name { font-size: 14px; font-weight: bold; color: #111827; white-space: nowrap; }
        .doc-title { text-align: right; }
        .doc-title h1 { margin: 0 0 2px; font-size: 14px; color: #111827; }
        .doc-title div { font-size: 8.5px; color: #6b7280; }
        .doc-heading { font-size: 12px; font-weight: bold; color: #111827; margin-top: 2px; }
        .section-title { font-size: 10.5px; font-weight: bold; color: #111827; margin: 10px 0 4px; }
        .muted { color: #6b7280; font-size: 8.5px; }
        .info-box { border: 1px solid #e5e7eb; padding: 6px 8px; margin-bottom: 6px; }
        .materials { margin-bottom: 4px; }
        .materials th { padding: 2px 5px; font-size: 7px; }
        .materials td { padding: 2px 5px; font-size: 8.5px; line-height: 1.25; }
        .totals td { padding: 3px 6px; font-size: 8.5px; }
        .legal { text-align: justify; line-height: 1.45; margin: 7px 0; }
        .legal ol { margin: 5px 0 5px 14px; padding: 0; }
        .legal li { margin-bottom: 3px; line-height: 1.4; }
        .signatures { margin-top: 14px; }
        .signatures td { width: 50%; border: 1px solid #d1d5db; padding: 7px; text-align: center; vertical-align: top; }
        .signature-img { height: 54px; margin-top: 3px; }
        .signature-line { margin-top: 24px; border-top: 1px solid #6b7280; padding-top: 2px; font-size: 7.5px; color: #6b7280; }
        .lock-note { margin-top: 8px; padding: 5px 7px; border: 1px solid #bbf7d0; background: #ecfdf5; color: #166534; font-size: 8px; }
        .footer { margin-top: 12px; padding-top: 4px; border-top: 1px solid #e5e7eb; font-size: 7.5px; color: #9ca3af; text-align: center; }
    </style>
</head>
<body>
    <table class="head">
        <tr>
            <td>
                <table class="brand-table">
                    <tr>
                        @if (! empty($logo) && file_exists($logo))
                            <td class="logo-cell">
                                <img class="logo" src="{{ $logo }}" alt="Logo" />
                            </td>
                        @endif
                        <td>
                            <div class="company-name">{{ $company_name ?? "Sun's Power MX" }}</div>
                        </td>
                    </tr>
                </table>
                <div class="doc-heading">Formato de materiales eléctricos utilizados</div>
                <div class="muted">Conformidad del cliente con el trabajo realizado y despiece</div>
            </td>
            <td class="doc-title">
                {{-- <h1>Orden de Servicio {{ $order['service_number'] ?? $order['id'] }}</h1> --}}
                @if (! empty($order['completion_date']))
                    <div>Fecha de servicio: {{ $order['completion_date'] }}</div>
                @else
                    <div>Fecha de emisión: {{ $order['created_at'] }}</div>
                @endif
            </td>
        </tr>
    </table>

    <table>
        <tr>
            <td style="width: 50%; border: 1px solid #e5e7eb; padding: 6px 8px;">
                <div class="muted" style="text-transform: uppercase; font-weight: bold;">Cliente</div>
                <div style="font-weight: bold;">{{ $order['client']['name'] ?? 'Sin cliente' }}</div>
                @if (! empty($order['client']['contact_name']))
                    <div>Contacto: {{ $order['client']['contact_name'] }}</div>
                @endif
                @if (! empty($order['client']['phone']))
                    <div>Tel. {{ $order['client']['phone'] }}</div>
                @endif
                @if (! empty($order['client']['tax_id']))
                    <div>RFC: {{ $order['client']['tax_id'] }}</div>
                @endif
            </td>
            <td style="width: 50%; border: 1px solid #e5e7eb; padding: 6px 8px;">
                <div class="muted" style="text-transform: uppercase; font-weight: bold;">Instalación</div>
                <div>{{ $order['installation_address'] ?: 'Sin dirección registrada' }}</div>
                @if (! empty($order['technician']))
                    <div>Técnico: {{ $order['technician'] }}</div>
                @endif
                @if (! empty($order['system_type']))
                    <div>Sistema: {{ $order['system_type'] }}</div>
                @endif
            </td>
        </tr>
    </table>

    <div class="section-title">Materiales y productos utilizados</div>
    @if (! empty($breakdown['items']))
        <table class="materials">
            <thead>
                <tr>
                    <th>Concepto</th>
                    <th style="width: 18%;">SKU</th>
                    <th style="width: 13%; text-align: right;">Cantidad</th>
                    <th style="width: 13%; text-align: right;">Unidad</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($breakdown['items'] as $item)
                    <tr>
                        <td>
                            {{ $item['name'] }}
                            @if (! empty($item['product_deleted']) && empty($is_public))
                                <span style="color: #dc2626; font-size: 9px;">(Producto eliminado)</span>
                            @endif
                        </td>
                        <td>{{ $item['sku'] }}</td>
                        <td style="text-align: right; font-weight: bold;">{{ rtrim(rtrim(number_format((float) $item['quantity'], 2, '.', ''), '0'), '.') }}</td>
                        <td style="text-align: right;">{{ $item['unit_label'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if (! empty($breakdown['totals_by_unit']))
            <table class="totals">
                <tr>
                    <td style="border: 1px solid #bbf7d0; background: #ecfdf5; color: #166534;">
                        <strong>Totales:</strong>
                        @foreach ($breakdown['totals_by_unit'] as $total)
                            {{ rtrim(rtrim(number_format((float) $total['quantity'], 2, '.', ''), '0'), '.') }} {{ $total['unit'] === 'metro' ? 'metros' : 'piezas' }}@if (! $loop->last) &nbsp;·&nbsp; @endif
                        @endforeach
                    </td>
                </tr>
            </table>
        @endif
    @else
        <div class="info-box muted">No hay materiales registrados en el despiece de esta instalación.</div>
    @endif

    <div class="section-title" style="margin-top: 14px; border-top: 1px solid #e5e7eb; padding-top: 9px; font-size: 11.5px; text-transform: uppercase;">Firma de conformidad</div>

    @php
        $clientSignature = $breakdown['client_signature'] ?? null;
        $confirmedBy = $breakdown['confirmed_by'] ?? null;
        $internalSignature = $breakdown['internal_signature'] ?? null;
        $clientName = $clientSignature['signer_name'] ?? ($order['client']['name'] ?? '____________________');
        $clientCompany = ! empty($order['client']['tax_id']) ? ($order['client']['name'] ?? 'no aplica') : 'no aplica';
        $orderNumber = $order['service_number'] ?? ('#'.($order['id'] ?? ''));
        $installationAddress = $order['installation_address'] ?: 'domicilio registrado en la orden de servicio';
        $spmxName = $internalSignature['user_name'] ?? null;
        $spmxPosition = $internalSignature['position'] ?? null;
        $spmxSignedAt = $internalSignature['signed_at'] ?? null;
        $observationsText = 'Sin observaciones';
        if ($clientSignature) {
            $observationsText = ! empty($clientSignature['no_observations'])
                ? 'Sin observaciones'
                : ($clientSignature['notes'] ?: 'Sin observaciones');
        }
        $placeDateTime = implode(' · ', array_filter([
            $order['installation_location'] ?? null,
            $clientSignature['signed_at'] ?? ($order['generated_at'] ?? null),
        ]));
    @endphp

    <div class="legal">
        Yo, <strong>{{ $clientName }}</strong>, por mi propio derecho o en representación de
        <strong>{{ $clientCompany }}</strong>, respecto de la orden de servicio
        <strong>{{ $orderNumber }}</strong>, realizada en <strong>{{ $installationAddress }}</strong>, manifiesto que:
    </div>

    <div class="legal">
        <ol>
            <li>
                <strong>Lugar:</strong> los equipos se instalaron en el domicilio indicado y en las ubicaciones que autoricé,
                las cuales se muestran en las evidencias fotográficas publicadas en el portal de clientes.
            </li>
            <li>
                <strong>Forma de instalación:</strong> revisé el trabajo terminado y estoy de acuerdo con la manera en que se realizó,
                incluidos la colocación de los equipos, el montaje y las trayectorias visibles de tubería y cableado.
            </li>
            <li>
                <strong>Productos instalados:</strong> revisé el despiece anexo y reconozco que los equipos, productos, materiales e insumos
                ahí descritos, en las cantidades señaladas, corresponden a los utilizados en mi instalación.
            </li>
            <li>
                <strong>Aclaraciones:</strong> tuve oportunidad de hacer preguntas y observaciones antes de firmar,
                y las que tuve quedaron anotadas en este documento.
            </li>
        </ol>
    </div>

    <div class="legal">
        En consecuencia, otorgo mi conformidad expresa con la instalación, su ubicación y los productos utilizados.
        El despiece y las evidencias fotográficas publicadas en el portal de clientes forman parte de este documento.
        Esta conformidad no limita las garantías aplicables ni los derechos que la ley me otorga.
    </div>

    <table>
        <tr>
            <td style="border: none; padding: 3px 0;">
                <strong>Observaciones:</strong>
                @if ($clientSignature)
                    {{ $observationsText }}
                @else
                    ____________________________________________
                @endif
            </td>
        </tr>
        <tr>
            <td style="border: none; padding: 3px 0;">
                <strong>Lugar, fecha y hora:</strong> {{ $placeDateTime }}
                <span class="muted">(automáticas)</span>
            </td>
        </tr>
    </table>

    <table class="signatures">
        <tr>
            <td>
                <div style="font-weight: bold; text-transform: uppercase;">Cliente</div>
                <div style="margin-top: 4px;"><strong>Nombre:</strong> {{ $clientSignature['signer_name'] ?? ($order['client']['name'] ?? '—') }}</div>
                <div style="margin-top: 2px;"><strong>Firma:</strong></div>
                @if (! empty($signature_data_uris['cliente']))
                    <img class="signature-img" src="{{ $signature_data_uris['cliente'] }}" alt="Firma del cliente" />
                    @if (! empty($clientSignature['signed_at']))
                        <div class="muted">{{ $clientSignature['signed_at'] }}</div>
                    @endif
                @elseif (! empty($can_embed_images) && ! empty($signature_paths['cliente']) && file_exists($signature_paths['cliente']))
                    <img class="signature-img" src="{{ $signature_paths['cliente'] }}" alt="Firma del cliente" />
                    @if (! empty($clientSignature['signed_at']))
                        <div class="muted">{{ $clientSignature['signed_at'] }}</div>
                    @endif
                @else
                    <div class="signature-line">Firma del cliente</div>
                @endif
            </td>
            <td>
                <div style="font-weight: bold; text-transform: uppercase;">Por SPMX</div>
                <div style="margin-top: 4px;">
                    <strong>Nombre y puesto:</strong>
                    {{ $spmxName ?? '—' }}@if (! empty($spmxPosition)) · {{ $spmxPosition }}@endif
                </div>
                <div style="margin-top: 2px;"><strong>Firma:</strong></div>
                @if (! empty($signature_data_uris['interno']))
                    <img class="signature-img" src="{{ $signature_data_uris['interno'] }}" alt="Firma SPMX" />
                    @if (! empty($spmxSignedAt))
                        <div class="muted">{{ $spmxSignedAt }}</div>
                    @endif
                @elseif (! empty($can_embed_images) && ! empty($signature_paths['interno']) && file_exists($signature_paths['interno']))
                    <img class="signature-img" src="{{ $signature_paths['interno'] }}" alt="Firma SPMX" />
                    @if (! empty($spmxSignedAt))
                        <div class="muted">{{ $spmxSignedAt }}</div>
                    @endif
                @else
                    <div class="signature-line">Firma y puesto</div>
                @endif
            </td>
        </tr>
    </table>

    @if ($clientSignature)
        <div class="lock-note">
            El cliente ya firmó de conformidad. Este documento quedó bloqueado y se emite como copia en PDF.
        </div>
    @endif

    <div class="footer">
        Documento generado desde el sistema de {{ $company_name ?? "Sun's Power MX" }}
    </div>
</body>
</html>
