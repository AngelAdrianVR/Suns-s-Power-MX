<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceOrderMaterialLog extends Model
{
    public const ACTION_ADDED = 'added';
    public const ACTION_UPDATED = 'updated';
    public const ACTION_REMOVED = 'removed';

    public const ACTION_LABELS = [
        self::ACTION_ADDED => 'agregó',
        self::ACTION_UPDATED => 'editó',
        self::ACTION_REMOVED => 'eliminó',
    ];

    protected $table = 'service_order_material_logs';

    protected $fillable = [
        'service_order_id',
        'service_order_breakdown_id',
        'product_id',
        'product_name',
        'product_sku',
        'action',
        'previous_quantity',
        'new_quantity',
        'previous_unit',
        'new_unit',
        'user_id',
        'context',
    ];

    protected $casts = [
        'previous_quantity' => 'decimal:2',
        'new_quantity' => 'decimal:2',
    ];

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    public function breakdown(): BelongsTo
    {
        return $this->belongsTo(ServiceOrderBreakdown::class, 'service_order_breakdown_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actionLabel(): string
    {
        return self::ACTION_LABELS[$this->action] ?? $this->action;
    }

    public function quantitySummary(): string
    {
        $unitLabel = function (?string $unit): string {
            if ($unit === ServiceOrderBreakdownItem::UNIT_METER) return 'metros';
            if ($unit === ServiceOrderBreakdownItem::UNIT_PIECE) return 'piezas';
            return $unit ?: 'piezas';
        };

        $format = function ($quantity): string {
            if ($quantity === null) return '';
            $number = (float) $quantity;
            return rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
        };

        if ($this->action === self::ACTION_ADDED) {
            return 'Cantidad: '.$format($this->new_quantity).' '.$unitLabel($this->new_unit);
        }

        if ($this->action === self::ACTION_REMOVED) {
            return 'Cantidad eliminada: '.$format($this->previous_quantity).' '.$unitLabel($this->previous_unit);
        }

        $quantityChanged = (float) $this->previous_quantity !== (float) $this->new_quantity;
        $unitChanged = $this->previous_unit !== $this->new_unit;

        if ($quantityChanged && $unitChanged) {
            return 'Cantidad: '.$format($this->previous_quantity).' '.$unitLabel($this->previous_unit)
                .' → '.$format($this->new_quantity).' '.$unitLabel($this->new_unit);
        }

        if ($quantityChanged) {
            return 'Cantidad: '.$format($this->previous_quantity).' → '.$format($this->new_quantity)
                .' '.$unitLabel($this->new_unit ?: $this->previous_unit);
        }

        return 'Unidad: '.$unitLabel($this->previous_unit).' → '.$unitLabel($this->new_unit);
    }
}
