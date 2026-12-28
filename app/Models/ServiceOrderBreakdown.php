<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceOrderBreakdown extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_PENDING_CONFIRMATION = 'pending_confirmation';
    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_LABELS = [
        self::STATUS_DRAFT => 'Borrador',
        self::STATUS_PENDING_CONFIRMATION => 'Pendiente de confirmación',
        self::STATUS_CONFIRMED => 'Confirmado',
    ];

    public const STATUS_COLORS = [
        self::STATUS_DRAFT => 'default',
        self::STATUS_PENDING_CONFIRMATION => 'warning',
        self::STATUS_CONFIRMED => 'success',
    ];

    protected $fillable = [
        'service_order_id',
        'status',
        'created_by',
        'confirmed_by',
        'confirmed_at',
        'public_token',
    ];

    protected $casts = [
        'confirmed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $breakdown) {
            if (empty($breakdown->public_token)) {
                $breakdown->public_token = static::generatePublicToken();
            }
        });
    }

    public static function generatePublicToken(): string
    {
        return \Illuminate\Support\Str::random(48);
    }

    public function ensurePublicToken(): string
    {
        if (empty($this->public_token)) {
            $this->public_token = static::generatePublicToken();
            $this->saveQuietly();
        }

        return $this->public_token;
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ServiceOrderBreakdownItem::class);
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(ServiceOrderBreakdownSignature::class)->orderBy('id');
    }

    public function materialLogs(): HasMany
    {
        return $this->hasMany(ServiceOrderMaterialLog::class, 'service_order_breakdown_id')->latest('id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function statusColor(): string
    {
        return self::STATUS_COLORS[$this->status] ?? 'default';
    }

    public function isConfirmed(): bool
    {
        return $this->status === self::STATUS_CONFIRMED;
    }

    public function signature(string $action): ?ServiceOrderBreakdownSignature
    {
        return $this->signatures->firstWhere('action', $action);
    }

    /**
     * Representación para el frontend y el formato del cliente.
     */
    public function presentFor(?User $user = null): array
    {
        $this->loadMissing([
            'items.product.category',
            'items.product.subcategory',
            'items.product.media',
            'signatures.user',
            'createdBy',
            'confirmedBy',
        ]);

        $canViewCosts = $user?->canViewProductCosts() ?? false;

        $items = $this->items
            ->sortBy('id')
            ->map(function (ServiceOrderBreakdownItem $item) use ($canViewCosts) {
                $product = $item->product;
                $quantity = (float) $item->quantity;
                $purchasePrice = $canViewCosts ? (float) ($product?->purchase_price ?? 0) : null;

                $presented = [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'name' => $product?->name ?? 'Producto eliminado',
                    'sku' => $product?->sku ?? 'N/A',
                    'description' => $product?->description,
                    'category_id' => $product?->category_id,
                    'category_name' => $product?->category?->name ?? 'Sin categoría',
                    'subcategory_id' => $product?->subcategory_id,
                    'subcategory_name' => $product?->subcategory?->name,
                    'image_url' => $product ? $product->getFirstMediaUrl('product_images') : '',
                    'attachments' => $product ? $product->getMedia('product_attachments')->map(fn ($media) => [
                        'id' => $media->id,
                        'name' => $media->file_name,
                        'url' => $media->getUrl(),
                        'mime_type' => $media->mime_type,
                        'size' => $media->human_readable_size,
                    ])->values()->all() : [],
                    'quantity' => $quantity,
                    'unit' => $item->unit,
                    'unit_label' => ServiceOrderBreakdownItem::UNIT_LABELS[$item->unit] ?? $item->unit,
                ];

                if ($canViewCosts) {
                    $presented['purchase_price'] = $purchasePrice;
                    $presented['subtotal'] = round($purchasePrice * $quantity, 2);
                }

                return $presented;
            })
            ->values();

        $groups = $items
            ->groupBy(fn ($item) => ($item['category_name'] ?? 'Sin categoría') . '|' . ($item['subcategory_name'] ?? 'Sin subcategoría'))
            ->map(fn ($group) => [
                'category' => $group->first()['category_name'] ?? 'Sin categoría',
                'subcategory' => $group->first()['subcategory_name'] ?? null,
                'items' => $group->values()->all(),
                'totals_by_unit' => $group->groupBy('unit')
                    ->map(fn ($unitItems, $unit) => [
                        'unit' => $unit,
                        'label' => ServiceOrderBreakdownItem::UNIT_LABELS[$unit] ?? $unit,
                        'quantity' => round($unitItems->sum('quantity'), 2),
                    ])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();

        $totalsByUnit = $items
            ->groupBy('unit')
            ->map(fn ($unitItems, $unit) => [
                'unit' => $unit,
                'label' => ServiceOrderBreakdownItem::UNIT_LABELS[$unit] ?? $unit,
                'quantity' => round($unitItems->sum('quantity'), 2),
            ])
            ->values()
            ->all();

        $signatures = $this->signatures->map(function (ServiceOrderBreakdownSignature $signature) {
            return [
                'id' => $signature->id,
                'action' => $signature->action,
                'action_label' => $signature->actionLabel(),
                'user_id' => $signature->user_id,
                'user_name' => $signature->signer_name ?? $signature->user?->name ?? 'Usuario',
                'position' => $signature->position,
                'signed_at' => $signature->signed_at?->format('d/m/Y H:i'),
                'signature_url' => $signature->signatureUrl(),
                'notes' => $signature->notes,
            ];
        })->values()->all();

        $elaboration = $this->signature(ServiceOrderBreakdownSignature::ACTION_ELABORATION);
        $confirmation = $this->signature(ServiceOrderBreakdownSignature::ACTION_CONFIRMATION);
        $clientSignature = $this->signature(ServiceOrderBreakdownSignature::ACTION_CLIENT);
        $internalSignature = $this->signature(ServiceOrderBreakdownSignature::ACTION_INTERNAL);
        $corrections = $this->signatures
            ->where('action', ServiceOrderBreakdownSignature::ACTION_CORRECTION)
            ->map(fn (ServiceOrderBreakdownSignature $signature) => [
                'id' => $signature->id,
                'user_name' => $signature->user?->name ?? $signature->signer_name ?? 'Usuario',
                'position' => $signature->position,
                'signed_at' => $signature->signed_at?->format('d/m/Y H:i'),
                'signature_url' => $signature->signatureUrl(),
                'notes' => $signature->notes,
            ])
            ->values()
            ->all();

        $canCreate = $user?->canCreateMaterialBreakdown() ?? false;
        $canCorrect = $user?->canCorrectMaterialBreakdown() ?? false;
        $canApprove = $user?->canApproveMaterialBreakdown() ?? false;
        $isDirector = $user?->isDirectorGeneral() ?? false;
        $canSign = $user?->canSignMaterialBreakdownModifications() ?? false;
        $canManageItems = $user?->canManageMaterialBreakdownItems() ?? false;

        $canEditDraft = $canCreate && $this->status === self::STATUS_DRAFT;
        $canCorrectNow = ($canCorrect && $this->status === self::STATUS_PENDING_CONFIRMATION)
            || ($isDirector && $this->status === self::STATUS_CONFIRMED);

        return [
            'id' => $this->id,
            'service_order_id' => $this->service_order_id,
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'status_color' => $this->statusColor(),
            'is_confirmed' => $this->isConfirmed(),
            'items' => $items->all(),
            'groups' => $groups,
            'totals_by_unit' => $totalsByUnit,
            'total_cost' => $canViewCosts ? round($items->sum('subtotal'), 2) : null,
            'created_by' => $this->createdBy ? [
                'id' => $this->createdBy->id,
                'name' => $this->createdBy->name,
                'position' => $elaboration?->position ?? $this->createdBy->jobPositionLabel(),
            ] : null,
            'confirmed_by' => $this->confirmedBy ? [
                'id' => $this->confirmedBy->id,
                'name' => $this->confirmedBy->name,
                'position' => $confirmation?->position ?? $this->confirmedBy->jobPositionLabel(),
            ] : null,
            'confirmed_at' => $this->confirmed_at?->format('d/m/Y H:i'),
            'elaboration_signature' => $elaboration ? [
                'user_name' => $elaboration->user?->name ?? $this->createdBy?->name ?? 'Usuario',
                'position' => $elaboration->position,
                'signed_at' => $elaboration->signed_at?->format('d/m/Y H:i'),
                'signature_url' => $elaboration->signatureUrl(),
            ] : null,
            'confirmation_signature' => $confirmation ? [
                'user_name' => $confirmation->user?->name ?? $this->confirmedBy?->name ?? 'Usuario',
                'position' => $confirmation->position,
                'signed_at' => $confirmation->signed_at?->format('d/m/Y H:i'),
                'signature_url' => $confirmation->signatureUrl(),
                'notes' => $confirmation->notes,
            ] : null,
            'client_signature' => $clientSignature ? [
                'signer_name' => $clientSignature->signer_name,
                'signed_at' => $clientSignature->signed_at?->format('d/m/Y H:i'),
                'signature_url' => $clientSignature->signatureUrl(),
                'captured_by' => $clientSignature->user?->name,
                'notes' => $clientSignature->notes,
                'no_observations' => (bool) ($clientSignature->meta['no_observations'] ?? false),
            ] : null,
            'internal_signature' => $internalSignature ? [
                'user_name' => $internalSignature->user?->name ?? $internalSignature->signer_name ?? 'Usuario interno',
                'position' => $internalSignature->position,
                'signed_at' => $internalSignature->signed_at?->format('d/m/Y H:i'),
                'signature_url' => $internalSignature->signatureUrl(),
            ] : null,
            'corrections' => $corrections,
            'last_correction' => $corrections ? end($corrections) : null,
            'signatures' => $signatures,
            'can' => [
                'edit' => $canEditDraft,
                'manage_items' => $canManageItems && $this->exists,
                'correct' => $canCorrectNow,
                'confirm' => $canApprove && $this->status === self::STATUS_PENDING_CONFIRMATION,
                'sign' => $canSign,
                'sign_client' => $user !== null
                    && $this->isConfirmed()
                    && $clientSignature === null
                    && ($user->canCreateMaterialBreakdown()
                        || $user->canCorrectMaterialBreakdown()
                        || $user->canApproveMaterialBreakdown()),
                'view_costs' => $canViewCosts,
            ],
        ];
    }
}
