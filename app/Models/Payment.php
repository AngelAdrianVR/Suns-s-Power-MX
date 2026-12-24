<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use App\Traits\BelongsToBranchTrait; // Trait Multi-sucursal
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Payment extends Model implements HasMedia
{
    use InteractsWithMedia;
    use BelongsToBranchTrait;

    protected $fillable = [
        'client_id',
        'service_order_id',
        'installment_number',
        'amount',
        'interest_amount',
        'payment_date',
        'method', // Enum: Efectivo, Transferencia...
        'reference',
        'notes',
        'branch_id',
        'portal_payment_id',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'amount' => 'decimal:2',
        'interest_amount' => 'decimal:2',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function serviceOrder()
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    /**
     * Recepción con confirmación que originó este pago (null en pagos anteriores al flujo).
     */
    public function paymentReception(): HasOne
    {
        return $this->hasOne(PaymentReception::class, 'payment_id');
    }
}