<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ServiceOrderBreakdownSignature extends Model
{
    public const ACTION_ELABORATION = 'elaboracion';
    public const ACTION_CONFIRMATION = 'confirmacion';
    public const ACTION_CORRECTION = 'correccion';
    public const ACTION_CLIENT = 'cliente';
    public const ACTION_INTERNAL = 'interno';

    public const ACTION_LABELS = [
        self::ACTION_ELABORATION => 'Elaborado y firmado por',
        self::ACTION_CONFIRMATION => 'Aprobación de despiece de técnico instalador',
        self::ACTION_CORRECTION => 'Corrección de lista de despiece',
        self::ACTION_CLIENT => 'Conformidad del cliente',
        self::ACTION_INTERNAL => 'Firma interna ERP',
    ];

    protected $fillable = [
        'service_order_breakdown_id',
        'user_id',
        'action',
        'signer_name',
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

    public function breakdown(): BelongsTo
    {
        return $this->belongsTo(ServiceOrderBreakdown::class, 'service_order_breakdown_id');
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
