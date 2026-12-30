<?php

namespace App\Notifications;

use App\Models\ServiceOrderBreakdown;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class BreakdownApprovalNotification extends Notification
{
    use Queueable;

    public function __construct(public ServiceOrderBreakdown $breakdown)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $this->breakdown->loadMissing([
            'serviceOrder.client',
            'createdBy',
        ]);

        $order = $this->breakdown->serviceOrder;
        $author = $this->breakdown->createdBy?->name ?? 'Un usuario';
        $orderLabel = $order?->service_number ?: ('#' . ($order?->id ?? ''));
        $clientName = $order?->client?->name;
        $clientText = $clientName ? " del cliente <b>{$clientName}</b>" : '';

        return [
            'title' => 'Despiece pendiente de aprobación',
            'message' => "<b>{$author}</b> creó el despiece de la orden <b>{$orderLabel}</b>{$clientText}. Requiere tu firma como Director General.",
            'icon' => 'fa-solid fa-file-signature',
            'url' => $order
                ? route('service-orders.show', ['serviceOrder' => $order->id, 'tab' => 'items'], false)
                : route('service-orders.index', [], false),
            'type' => 'breakdown_approval',
            'service_order_id' => $order?->id,
            'breakdown_id' => $this->breakdown->id,
        ];
    }
}
