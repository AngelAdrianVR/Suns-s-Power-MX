<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Firma digital de cada paso del flujo de recepción y confirmación de pagos en efectivo.
 */
class PaymentReceptionSignature extends Model
{
    public const ACTION_RECEPTION = 'recepcion';
    public const ACTION_HANDOFF = 'traspaso'; // Flujo anterior (solo lectura de datos históricos)
    public const ACTION_VERIFICATION = 'verificacion'; // Flujo anterior (solo lectura de datos históricos)
    public const ACTION_GERENCIA_COMERCIAL = 'gerencia_comercial';
    public const ACTION_GERENCIA_OPERACIONES = 'gerencia_operaciones';
    public const ACTION_RESOLUTION = 'resolucion';
    public const ACTION_CONFIRMATION = 'confirmacion';

    public const MANAGEMENT_ROLE_COMERCIAL = 'comercial';
    public const MANAGEMENT_ROLE_OPERACIONES = 'operaciones';

    public const MANAGEMENT_ACTION_BY_ROLE = [
        self::MANAGEMENT_ROLE_COMERCIAL => self::ACTION_GERENCIA_COMERCIAL,
        self::MANAGEMENT_ROLE_OPERACIONES => self::ACTION_GERENCIA_OPERACIONES,
    ];

    public const MANAGEMENT_LABELS = [
        self::MANAGEMENT_ROLE_COMERCIAL => 'Gerente Comercial',
        self::MANAGEMENT_ROLE_OPERACIONES => 'Gerente de Operaciones',
    ];

    public const ACTION_LABELS = [
        self::ACTION_RECEPTION => 'Recepción registrada',
        self::ACTION_HANDOFF => 'Traspaso a Gerencia',
        self::ACTION_VERIFICATION => 'Verificación de monto',
        self::ACTION_GERENCIA_COMERCIAL => 'Confirmación · Gerente Comercial',
        self::ACTION_GERENCIA_OPERACIONES => 'Confirmación · Gerente de Operaciones',
        self::ACTION_RESOLUTION => 'Resolución de irregularidad · Director General',
        self::ACTION_CONFIRMATION => 'Confirmación de recibido · Director General',
    ];

    protected $fillable = [
        'payment_reception_id',
        'user_id',
        'action',
        'position',
        'signature_path',
        'signed_at',
        'notes',
        'meta',
    ];

    protected $casts = [
        'signed_at' => 'datetime',
        'meta' => 'array',
    ];

    public function paymentReception(): BelongsTo
    {
        return $this->belongsTo(PaymentReception::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actionLabel(): string
    {
        return self::ACTION_LABELS[$this->action] ?? $this->action;
    }

    public function signatureUrl(): ?string
    {
        if (! $this->signature_path) {
            return null;
        }

        return Storage::disk('public')->url($this->signature_path);
    }
}
