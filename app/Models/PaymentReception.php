<?php

namespace App\Models;

use App\Traits\BelongsToBranchTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * Recepción de un pago en efectivo entregado por el cliente a un colaborador.
 *
 * Flujo de confirmación por rol:
 *  1. Recepción: el receptor registra monto, firma y foto opcional.
 *  2. Gerencia: Gerente Comercial y Gerente de Operaciones confirman cada uno con su firma
 *     e indican si el monto coincide o no.
 *     - Si ambos coinciden → pendiente de confirmación de recibido.
 *     - Si alguno no coincide → irregularidad registrada con fecha y hora.
 *  3. Director General resuelve la irregularidad (si existe) y confirma el recibido.
 *  4. Efectivo confirmado → se crea el Payment real.
 */
class PaymentReception extends Model
{
    use BelongsToBranchTrait;

    public const STATUS_RECEIVED = 'recibido';
    public const STATUS_IN_MANAGEMENT = 'en_gerencia'; // Estado legado: se trata como pendiente de Gerencia
    public const STATUS_IRREGULARITY = 'irregularidad';
    public const STATUS_PENDING_CONFIRMATION = 'en_confirmacion';
    public const STATUS_CONFIRMED = 'confirmado';

    public const STATUS_LABELS = [
        self::STATUS_RECEIVED => 'Pendiente de Gerencia',
        self::STATUS_IN_MANAGEMENT => 'Pendiente de Gerencia',
        self::STATUS_IRREGULARITY => 'Irregularidad registrada',
        self::STATUS_PENDING_CONFIRMATION => 'Pendiente de Dirección',
        self::STATUS_CONFIRMED => 'Efectivo confirmado',
    ];

    public const STATUS_COLORS = [
        self::STATUS_RECEIVED => 'info',
        self::STATUS_IN_MANAGEMENT => 'info',
        self::STATUS_IRREGULARITY => 'error',
        self::STATUS_PENDING_CONFIRMATION => 'warning',
        self::STATUS_CONFIRMED => 'success',
    ];

    protected $fillable = [
        'branch_id',
        'client_id',
        'service_order_id',
        'payment_installment_id',
        'payment_id',
        'amount',
        'method',
        'is_liquidation',
        'payment_date',
        'status',
        'received_by',
        'received_position',
        'photo_path',
        'notes',
        'amount_matches',
        'verified_by',
        'verified_at',
        'irregularity_note',
        'irregularity_registered_at',
        'irregularity_resolved_by',
        'irregularity_resolved_at',
        'resolution_note',
        'confirmed_by',
        'confirmed_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'payment_date' => 'date',
        'is_liquidation' => 'boolean',
        'amount_matches' => 'boolean',
        'verified_at' => 'datetime',
        'irregularity_registered_at' => 'datetime',
        'irregularity_resolved_at' => 'datetime',
        'confirmed_at' => 'datetime',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function paymentInstallment(): BelongsTo
    {
        return $this->belongsTo(PaymentInstallment::class, 'payment_installment_id');
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function irregularityResolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'irregularity_resolved_by');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(PaymentReceptionSignature::class)->orderBy('id');
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    /**
     * ¿El pago está pendiente de la confirmación de Gerencia?
     * Basta la firma de Gerente Comercial o de Gerente de Operaciones.
     */
    public function isPendingManagement(): bool
    {
        return in_array($this->status, [self::STATUS_RECEIVED, self::STATUS_IN_MANAGEMENT], true);
    }

    private function managementSignature(string $roleKey): ?PaymentReceptionSignature
    {
        $action = PaymentReceptionSignature::MANAGEMENT_ACTION_BY_ROLE[$roleKey] ?? null;

        if (! $action) {
            return null;
        }

        return $this->signatures->firstWhere('action', $action);
    }

    public function hasManagementSignature(): bool
    {
        return $this->signatures->contains(
            fn (PaymentReceptionSignature $signature) => in_array(
                $signature->action,
                array_values(PaymentReceptionSignature::MANAGEMENT_ACTION_BY_ROLE),
                true
            )
        );
    }

    /**
     * ¿Existe alguna firma/confirmación distinta a la recepción inicial del creador?
     */
    public function hasSignaturesFromOthers(): bool
    {
        $this->loadMissing('signatures');

        return $this->signatures->contains(function (PaymentReceptionSignature $signature) {
            if ($signature->action !== PaymentReceptionSignature::ACTION_RECEPTION) {
                return true;
            }

            return $signature->user_id !== null
                && (int) $signature->user_id !== (int) $this->received_by;
        });
    }

    /**
     * Solo el usuario que registró el abono puede cancelarlo, siempre que
     * nadie más lo haya confirmado y todavía no exista un pago generado.
     */
    public function canBeCancelledBy(?User $user): bool
    {
        if (! $user || ! $this->exists) {
            return false;
        }

        if ($this->payment_id) {
            return false;
        }

        if ((int) $this->received_by !== (int) $user->id) {
            return false;
        }

        if (! $this->isPendingManagement()) {
            return false;
        }

        return ! $this->hasSignaturesFromOthers();
    }

    /**
     * Roles de Gerencia que todavía pueden firmar su confirmación.
     * Con una sola firma de Gerencia el paso queda cubierto.
     */
    public function pendingManagementRoles(): array
    {
        if (! $this->isPendingManagement() || $this->hasManagementSignature()) {
            return [];
        }

        return array_keys(PaymentReceptionSignature::MANAGEMENT_ACTION_BY_ROLE);
    }

    /**
     * Roles de Gerencia con los que el usuario puede firmar (solo si tiene el rol,
     * está pendiente y no ha firmado ya la otra confirmación de Gerencia).
     */
    public function managementRolesForUser(?User $user): array
    {
        if (! $user || ! $this->isPendingManagement() || $this->hasManagementSignature()) {
            return [];
        }

        $alreadySignedByUser = $this->signatures
            ->whereIn('action', array_values(PaymentReceptionSignature::MANAGEMENT_ACTION_BY_ROLE))
            ->contains(fn (PaymentReceptionSignature $signature) => (int) $signature->user_id === (int) $user->id);

        if ($alreadySignedByUser) {
            return [];
        }

        // El acceso a la confirmación de Gerencia se controla con el permiso (no con el nombre del rol).
        if (! $user->checkPermissionTo('collection.confirm_receptions')) {
            return [];
        }

        $available = [];

        foreach ($this->pendingManagementRoles() as $roleKey) {
            if ($roleKey === PaymentReceptionSignature::MANAGEMENT_ROLE_COMERCIAL && $user->isGerenteComercial()) {
                $available[] = $roleKey;
            }

            if ($roleKey === PaymentReceptionSignature::MANAGEMENT_ROLE_OPERACIONES && $user->isGerenteOperaciones()) {
                $available[] = $roleKey;
            }
        }

        // Si los roles de Gerencia fueron renombrados, el permiso es suficiente.
        if (empty($available)) {
            $available = $this->pendingManagementRoles();
        }

        return $available;
    }

    /**
     * ¿La recepción requiere la firma de este usuario en su etapa actual?
     */
    public function requiresSignatureFrom(User $user): bool
    {
        if ($this->isPendingManagement()) {
            return count($this->managementRolesForUser($user)) > 0;
        }

        if ($this->status === self::STATUS_IRREGULARITY || $this->status === self::STATUS_PENDING_CONFIRMATION) {
            return $user->isDirectorGeneral();
        }

        return false;
    }

    /**
     * Cantidad de pagos pendientes que requieren la firma del usuario según su rol.
     */
    public static function countPendingForUser(User $user): int
    {
        $branchId = session('current_branch_id') ?? $user->branch_id;

        return static::query()
            ->where('branch_id', $branchId)
            ->where('status', '!=', self::STATUS_CONFIRMED)
            ->with('signatures')
            ->get()
            ->filter(fn (PaymentReception $reception) => $reception->requiresSignatureFrom($user))
            ->count();
    }

    /**
     * Etiqueta del siguiente paso / roles que faltan para completar el flujo.
     */
    public function nextStepLabel(): string
    {
        if ($this->isPendingManagement()) {
            $pending = $this->pendingManagementRoles();

            if (! $pending) {
                return 'Pendiente de Gerencia';
            }

            $labels = array_map(
                fn ($roleKey) => PaymentReceptionSignature::MANAGEMENT_LABELS[$roleKey] ?? $roleKey,
                $pending
            );

            return 'Confirmación de Gerencia ('.implode(' o ', $labels).')';
        }

        return match ($this->status) {
            self::STATUS_IRREGULARITY => 'Resolver irregularidad · Director General',
            self::STATUS_PENDING_CONFIRMATION => 'Confirmar recibido · Director General',
            self::STATUS_CONFIRMED => 'Efectivo confirmado',
            default => '—',
        };
    }

    /**
     * Representación para el frontend (Dashboard, tabla de confirmaciones, modal).
     */
    public function presentFor(?User $user = null): array
    {
        $this->loadMissing([
            'client.contacts',
            'serviceOrder',
            'paymentInstallment',
            'receivedBy',
            'verifiedBy',
            'irregularityResolvedBy',
            'confirmedBy',
            'signatures.user',
        ]);

        $contact = $this->client?->contacts?->firstWhere('is_primary', true)
            ?? $this->client?->contacts?->first();

        $status = $this->status;

        $managementRoles = collect(array_keys(PaymentReceptionSignature::MANAGEMENT_ACTION_BY_ROLE))
            ->map(function ($roleKey) {
                $signature = $this->managementSignature($roleKey);

                return [
                    'key' => $roleKey,
                    'role_label' => PaymentReceptionSignature::MANAGEMENT_LABELS[$roleKey] ?? $roleKey,
                    'signed' => $signature !== null,
                    'user_name' => $signature?->user?->name,
                    'signed_at' => $signature?->signed_at?->format('d/m/Y H:i'),
                    'amount_matches' => $signature?->meta['amount_matches'] ?? null,
                    'notes' => $signature?->notes,
                    'signature_url' => $signature?->signatureUrl(),
                ];
            })
            ->values()
            ->all();

        $availableManagementRoles = $this->managementRolesForUser($user);

        return [
            'id' => $this->id,
            'client_id' => $this->client_id,
            'service_order_id' => $this->service_order_id,
            'payment_installment_id' => $this->payment_installment_id,
            'is_liquidation' => (bool) $this->is_liquidation,
            'status' => $status,
            'status_label' => $this->statusLabel(),
            'confirmation_status' => $status === self::STATUS_CONFIRMED ? 'confirmed' : 'pending',
            'confirmation_status_label' => $status === self::STATUS_CONFIRMED ? 'Confirmado' : 'Pendiente por confirmar',
            'status_color' => self::STATUS_COLORS[$status] ?? 'default',
            'next_step' => $this->nextStepLabel(),
            'amount' => (float) $this->amount,
            'method' => $this->method,
            'payment_date' => $this->payment_date?->format('Y-m-d'),
            'notes' => $this->notes,
            'photo_url' => $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null,
            'payment_id' => $this->payment_id,
            'has_confirmation_info' => true,
            'payment_installment' => $this->paymentInstallment ? [
                'id' => $this->paymentInstallment->id,
                'installment_number' => $this->paymentInstallment->installment_number,
                'label' => $this->paymentInstallment->label,
            ] : null,
            'client' => $this->client ? [
                'id' => $this->client->id,
                'name' => $this->client->name,
                'tax_id' => $this->client->tax_id,
                'phone' => $contact?->phone,
            ] : null,
            'service_order' => $this->serviceOrder ? [
                'id' => $this->serviceOrder->id,
                'identifier' => 'OS #'.$this->serviceOrder->id,
                'service_number' => $this->serviceOrder->service_number,
            ] : null,
            'received_by' => $this->receivedBy ? [
                'id' => $this->receivedBy->id,
                'name' => $this->receivedBy->name,
                'position' => $this->received_position,
            ] : null,
            'created_at' => $this->created_at?->format('d/m/Y H:i'),
            'amount_matches' => $this->amount_matches,
            'verified_by' => $this->verifiedBy ? [
                'id' => $this->verifiedBy->id,
                'name' => $this->verifiedBy->name,
            ] : null,
            'verified_at' => $this->verified_at?->format('d/m/Y H:i'),
            'irregularity_note' => $this->irregularity_note,
            'irregularity_registered_at' => $this->irregularity_registered_at?->format('d/m/Y H:i'),
            'irregularity_resolved_by' => $this->irregularityResolvedBy ? [
                'id' => $this->irregularityResolvedBy->id,
                'name' => $this->irregularityResolvedBy->name,
            ] : null,
            'irregularity_resolved_at' => $this->irregularity_resolved_at?->format('d/m/Y H:i'),
            'resolution_note' => $this->resolution_note,
            'confirmed_by' => $this->confirmedBy ? [
                'id' => $this->confirmedBy->id,
                'name' => $this->confirmedBy->name,
            ] : null,
            'confirmed_at' => $this->confirmed_at?->format('d/m/Y H:i'),
            'management_roles' => $managementRoles,
            'signatures' => $this->signatures->map(fn (PaymentReceptionSignature $signature) => [
                'id' => $signature->id,
                'action' => $signature->action,
                'action_label' => $signature->actionLabel(),
                'user_name' => $signature->user?->name ?? 'Usuario',
                'position' => $signature->position,
                'signed_at' => $signature->signed_at?->format('d/m/Y H:i'),
                'signature_url' => $signature->signatureUrl(),
                'notes' => $signature->notes,
                'amount_matches' => $signature->meta['amount_matches'] ?? null,
            ])->values(),
            'can' => [
                'sign_management' => ! empty($availableManagementRoles),
                'management_roles' => $availableManagementRoles,
                'resolve' => $user !== null && $status === self::STATUS_IRREGULARITY && $user->isDirectorGeneral(),
                'confirm' => $user !== null && $status === self::STATUS_PENDING_CONFIRMATION && $user->isDirectorGeneral(),
                'cancel' => $this->canBeCancelledBy($user),
            ],
        ];
    }
}
