<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceOrderBreakdownItem extends Model
{
    public const UNIT_PIECE = 'pieza';
    public const UNIT_METER = 'metro';

    public const UNIT_LABELS = [
        self::UNIT_PIECE => 'Pieza',
        self::UNIT_METER => 'Metro',
    ];

    protected $fillable = [
        'service_order_breakdown_id',
        'product_id',
        'quantity',
        'unit',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
    ];

    public function breakdown(): BelongsTo
    {
        return $this->belongsTo(ServiceOrderBreakdown::class, 'service_order_breakdown_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function unitLabel(): string
    {
        return self::UNIT_LABELS[$this->unit] ?? $this->unit;
    }
}
