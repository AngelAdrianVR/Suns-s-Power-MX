<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\PaymentInstallment;
use App\Models\PaymentReception;
use App\Models\PortalPayment;
use App\Models\PurchaseOrder;
use App\Models\ServiceOrder;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB; // Importante para las consultas directas a pivote
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        // Recuperar el ID de la sucursal desde la sesión o del usuario
        $branchId = session('current_branch_id') ?? Auth::user()->branch_id;
        $canViewAllTasks = Auth::user()->can('pms.view_all');
        $canViewGlobalMoneyTotals = Auth::user()->canViewGlobalMoneyTotals();

        // 1. Órdenes de Servicio Pendientes
        $pendingServiceOrders = ServiceOrder::with(['client:id,name', 'technician:id,name'])
            ->where('branch_id', $branchId)
            ->whereIn('status', ['Cotización', 'Aceptado', 'En Proceso'])
            ->orderBy('start_date', 'asc')
            ->take(5)
            ->get()
            ->map(function ($order) {
                return [
                    'id' => $order->id,
                    'client_name' => $order->client->name,
                    'status' => $order->status,
                    'start_date' => $order->start_date ? $order->start_date->format('d/m/Y') : 'Por programar',
                    'technician' => $order->technician ? $order->technician->name : 'Sin asignar',
                    'total_amount' => $order->total_amount,
                ];
            });

        // 2. Productos con Stock Bajo (un mínimo de 0 desactiva las alertas)
        $lowStockProducts = DB::table('branch_product')
            ->join('products', 'branch_product.product_id', '=', 'products.id')
            ->whereNull('products.deleted_at')
            ->where('branch_product.branch_id', $branchId)
            ->where('branch_product.min_stock_alert', '>', 0)
            ->whereRaw('branch_product.current_stock <= branch_product.min_stock_alert')
            ->select(
                'products.id',
                'products.sku',
                'products.name',
                'branch_product.current_stock',
                'branch_product.min_stock_alert'
            )
            ->orderBy('branch_product.current_stock', 'asc')
            ->limit(5)
            ->get()
            ->map(function ($row) {
                return [
                    'id' => $row->id,
                    'sku' => $row->sku,
                    'name' => $row->name,
                    'current_stock' => $row->current_stock,
                    'min_stock_alert' => $row->min_stock_alert,
                    'status' => $row->current_stock == 0 ? 'Agotado' : 'Bajo',
                ];
            });

        // 3. Órdenes de Compra por Recibir
        $pendingPurchaseOrders = PurchaseOrder::with('supplier:id,company_name')
            ->where('branch_id', $branchId)
            ->where('status', 'Solicitada')
            ->orderBy('expected_date', 'asc')
            ->take(5)
            ->get()
            ->map(function ($po) {
                return [
                    'id' => $po->id,
                    'supplier' => $po->supplier->company_name,
                    'expected_date' => $po->expected_date ? $po->expected_date->format('d/m/Y') : 'Sin fecha',
                    'total_cost' => $po->total_cost,
                    'currency' => $po->currency,
                ];
            });

        // 4. Clientes con Saldos (OPTIMIZADO EN SQL)
        $clientsWithBalance = Client::where('branch_id', $branchId)
            ->select(['clients.id', 'clients.name', 'clients.branch_id'])
            ->withSum(['serviceOrders as total_debt' => function($query) {
                $query->whereNotIn('status', ['Cotización', 'Cancelado']);
            }], 'total_amount')
            ->withSum('payments as total_paid', 'amount')
            ->withSum('payments as total_interest', 'interest_amount')
            ->groupBy('clients.id', 'clients.name', 'clients.branch_id')
            ->havingRaw('(IFNULL(total_debt, 0) - (IFNULL(total_paid, 0) - IFNULL(total_interest, 0))) > 0')
            ->get()
            ->map(function ($client) {
                $paid = ($client->total_paid ?? 0) - ($client->total_interest ?? 0);
                return [
                    'id' => $client->id,
                    'name' => $client->name,
                    'phone' => $client->phone,
                    'balance' => ($client->total_debt ?? 0) - $paid,
                ];
            })
            ->sortByDesc('balance')
            ->take(5)
            ->values();

        // 5. TAREAS (VISTA POR DÍA Y VISTA SEMANAL)
        $today = now()->startOfDay();
        $weekStart = now()->startOfWeek();
        $weekEnd = $weekStart->copy()->addDays(5)->endOfDay();

        // Filtros disponibles para quienes pueden ver las tareas de todos
        $taskFilters = [
            'assignee' => $request->filled('assignee') ? (int) $request->input('assignee') : null,
            'service_order' => $request->filled('service_order') ? (int) $request->input('service_order') : null,
            'hide_completed' => $request->boolean('hide_completed'),
        ];

        $filterUsers = [];
        $filterServiceOrders = [];

        if ($canViewAllTasks) {
            $filterUsers = User::where('branch_id', $branchId)
                ->where('is_active', true)
                ->where('id', '!=', 1)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (User $user) => ['value' => $user->id, 'label' => $user->name])
                ->values();
        }

        // El filtro por orden de servicio (con el cliente en la etiqueta) aplica a
        // todos, pero quien no puede ver todas las tareas solo ve sus propias órdenes.
        $orderIdsQuery = Task::where('branch_id', $branchId)
            ->where('taskable_type', ServiceOrder::class)
            ->whereNotNull('taskable_id');

        if (! $canViewAllTasks) {
            $orderIdsQuery->whereHas('assignees', function ($q) {
                $q->where('users.id', Auth::id());
            });
        }

        $orderIds = $orderIdsQuery->distinct()->pluck('taskable_id');

        $filterServiceOrders = ServiceOrder::with('client:id,name')
            ->whereIn('id', $orderIds)
            ->orderByDesc('id')
            ->limit(300)
            ->get()
            ->map(fn (ServiceOrder $order) => [
                'value' => $order->id,
                'label' => 'OS-' . $order->id . ' / ' . ($order->client?->name ?? 'Sin cliente'),
            ])
            ->values();

        $weekDays = [];
        for ($i = 0; $i <= 5; $i++) {
            $currentDay = $weekStart->copy()->addDays($i);
            $weekDays[] = [
                'date' => $currentDay->format('Y-m-d'),
                'day_name' => ucfirst($currentDay->locale('es')->isoFormat('dddd')),
                'day_number' => $currentDay->format('d'),
                'month_name' => ucfirst($currentDay->locale('es')->isoFormat('MMM')),
                'year' => $currentDay->format('Y'),
            ];
        }

        // Se incluyen las tareas que iniciaron antes de la semana pero siguen vigentes
        // (mismo criterio que el módulo de tareas), no solo las que inician esta semana.
        $weeklyTasks = $this->dashboardTasksQuery($branchId, $taskFilters)
            ->where('start_date', '<=', $weekEnd)
            ->where(function ($query) use ($weekStart) {
                $query->where('due_date', '>=', $weekStart->copy()->startOfDay())
                    ->orWhereNull('due_date')
                    ->orWhere('start_date', '>=', $weekStart->copy()->startOfDay());
            })
            ->orderBy('start_date')
            ->orderBy('id')
            ->get()
            ->filter(fn (Task $task) => $this->taskCoversRange($task, $weekStart->copy()->startOfDay(), $weekEnd))
            ->map(fn (Task $task) => $this->serializeDashboardTask($task))
            ->groupBy(fn (array $task) => Carbon::parse($task['start_date'])->format('Y-m-d'));

        // Resumen General (KPIs rápidos)
        $kpis = [
            'total_pending_services' => ServiceOrder::where('branch_id', $branchId)->where('status', 'En Proceso')->count(),
            
            'total_low_stock' => DB::table('branch_product')
                ->join('products', 'branch_product.product_id', '=', 'products.id')
                ->whereNull('products.deleted_at')
                ->where('branch_product.branch_id', $branchId)
                ->where('branch_product.min_stock_alert', '>', 0)
                ->whereRaw('branch_product.current_stock <= branch_product.min_stock_alert')
                ->count(),

            'monthly_sales' => $canViewGlobalMoneyTotals
                ? ServiceOrder::where('branch_id', $branchId)
                    ->whereNotIn('status', ['Cotización', 'Cancelado'])
                    ->whereMonth('created_at', now()->month)
                    ->sum('total_amount')
                : 0,
        ];

        // 6. PAGOS PRÓXIMOS / VENCIDOS
        $upcomingPayments = PaymentInstallment::with([
                'serviceOrder.client.contacts',
                'serviceOrder:id,client_id,branch_id,total_amount,payment_method'
            ])
            ->whereHas('serviceOrder', function ($q) use ($branchId) {
                $q->where('branch_id', $branchId)
                  ->whereNotIn('status', ['Cancelado', 'Cotización']);
            })
            ->whereNull('payment_id')
            ->whereNotIn('status', ['paid', 'on_time'])
            ->where(function ($q) {
                $q->whereBetween('projected_date', [now()->subDays(60), now()->addDays(10)])
                  ->orWhere('projected_date', '>=', now()->subDays(60));
            })
            ->orderBy('projected_date', 'asc')
            ->take(30)
            ->get()
            ->map(function ($inst) {
                $projDate = Carbon::parse($inst->projected_date)->startOfDay();
                $daysDiff = (int) $projDate->diffInDays(now()->startOfDay(), false);
                $isOverdue = $daysDiff >= 0;
                $client = $inst->serviceOrder->client ?? null;
                $primaryContact = $client?->contacts->firstWhere('is_primary', true) ?? $client?->contacts->first();

                return [
                    'id' => $inst->id,
                    'installment' => $inst->installment_number,
                    'label' => $inst->label,
                    'amount' => (float) $inst->amount,
                    'projected_date' => $inst->projected_date->format('Y-m-d'),
                    'status' => $inst->status,
                    'days_until_due' => $isOverdue ? -$daysDiff : -$daysDiff,
                    'is_overdue' => $isOverdue,
                    'days_abs' => abs($daysDiff),
                    'client' => $client ? [
                        'id' => $client->id,
                        'name' => $client->name,
                    ] : null,
                    'service_order_id' => $inst->service_order_id,
                    'service_order_total' => (float) ($inst->serviceOrder->total_amount ?? 0),
                    'has_email' => $primaryContact && !empty($primaryContact->email),
                    'has_phone' => $primaryContact && !empty($primaryContact->phone),
                    'contact_email' => $primaryContact->email ?? null,
                    'contact_phone' => $primaryContact->phone ?? null,
                ];
            })
            ->filter(fn($p) => $p['client'] !== null)
            ->values();

        // 7. ABONOS DEL PORTAL DE CLIENTES PENDIENTES DE VALIDACIÓN
        // Solo se carga el payload para usuarios con permiso validar_abonos.
        $pendingPortalPayments = collect();

        if (Auth::user()->can('validar_abonos')) {
            $pendingPortalPayments = PortalPayment::with(['client:id,name', 'serviceOrder:id,service_number'])
                ->where('status', PortalPayment::STATUS_IN_REVIEW)
                ->where('branch_id', $branchId)
                ->latest()
                ->take(10)
                ->get()
                ->map(fn (PortalPayment $p) => [
                    'id' => $p->id,
                    'client_id' => $p->client?->id,
                    'client_name' => $p->client?->name,
                    'service_number' => $p->serviceOrder?->service_number,
                    'amount' => (float) $p->amount,
                    'payment_date' => $p->payment_date?->format('d/m/Y'),
                    'method' => $p->method,
                    'reference' => $p->reference,
                    'notes' => $p->notes,
                    'created_at' => $p->created_at?->format('d/m/Y H:i'),
                    'receipt' => (($media = $p->getFirstMedia('receipts')) !== null)
                        ? ['url' => $media->getUrl(), 'name' => $media->file_name]
                        : null,
                ])
                ->values();
        }

        // 8. Pagos en efectivo pendientes por confirmar (solo pendientes en el Dashboard)
        // El widget se controla con el permiso "Ver pagos por confirmar" (Cobranza).
        $paymentReceptions = collect();

        if (Auth::user()->can('collection.view_pending_payments')) {
            $receptionRelations = ['client.contacts', 'serviceOrder', 'receivedBy', 'signatures.user'];
            $paymentReceptions = PaymentReception::query()
                ->where('branch_id', $branchId)
                ->where('status', '!=', PaymentReception::STATUS_CONFIRMED)
                ->with($receptionRelations)
                ->orderByDesc('created_at')
                ->limit(20)
                ->get()
                ->map(fn (PaymentReception $reception) => $reception->presentFor($request->user()))
                ->values();
        }

        return Inertia::render('Dashboard/Index', [
            'pendingServiceOrders' => $pendingServiceOrders,
            'lowStockProducts' => $lowStockProducts,
            'pendingPurchaseOrders' => $pendingPurchaseOrders,
            'clientsWithBalance' => $clientsWithBalance,
            'kpis' => $kpis,
            'weeklyTasks' => $weeklyTasks,
            'weekDays' => $weekDays,
            'today' => $today->format('Y-m-d'),
            'taskFilters' => $taskFilters,
            'filterUsers' => $filterUsers,
            'filterServiceOrders' => $filterServiceOrders,
            'upcomingPayments' => $upcomingPayments,
            'pendingPortalPayments' => $pendingPortalPayments,
            'paymentReceptions' => $paymentReceptions,
        ]);
    }

    /**
     * Tareas de un día específico (usado al navegar fuera de la semana cargada).
     */
    public function dayTasks(Request $request)
    {
        $validated = $request->validate([
            'date' => 'required|date',
        ]);

        $branchId = session('current_branch_id') ?? Auth::user()->branch_id;
        $day = Carbon::parse($validated['date'])->startOfDay();

        $filters = [
            'assignee' => $request->filled('assignee') ? (int) $request->input('assignee') : null,
            'service_order' => $request->filled('service_order') ? (int) $request->input('service_order') : null,
            'hide_completed' => $request->boolean('hide_completed'),
        ];

        $tasks = $this->dashboardTasksQuery($branchId, $filters)
            ->where('start_date', '<=', $day->copy()->endOfDay())
            ->where(function ($query) use ($day) {
                $query->where('due_date', '>=', $day->copy()->startOfDay())
                    ->orWhereNull('due_date');
            })
            ->orderBy('start_date')
            ->orderBy('id')
            ->get()
            ->filter(fn (Task $task) => $this->taskCoversRange($task, $day->copy()->startOfDay(), $day->copy()->endOfDay()));

        // Las tareas que inician ese día van primero; después las que siguen en curso.
        $startingToday = $tasks->filter(fn (Task $task) => $task->start_date->isSameDay($day));
        $ongoing = $tasks->reject(fn (Task $task) => $task->start_date->isSameDay($day));

        $tasks = $startingToday->concat($ongoing)
            ->values()
            ->map(fn (Task $task) => $this->serializeDashboardTask($task));

        return response()->json($tasks);
    }

    private function dashboardTasksQuery(string $branchId, array $filters = [])
    {
        $query = Task::with([
            'assignees',
            'comments.user',
            'requiredEvidences.media',
            'taskable' => function (MorphTo $morphTo) {
                $morphTo->morphWith([
                    ServiceOrder::class => ['client.contacts', 'technician'],
                    Ticket::class => ['client.contacts', 'serviceOrder'],
                ]);
            },
        ])
            ->where('branch_id', $branchId)
            ->has('assignees')
            ->whereNotNull('start_date');

        // Restricción: sin view_all solo ve las tareas donde esté asignado
        if (!Auth::user()->can('pms.view_all')) {
            $query->whereHas('assignees', function ($q) {
                $q->where('users.id', Auth::id());
            });
        }

        // Filtros exclusivos para usuarios que pueden ver las tareas de todos
        if (!empty($filters['assignee'])) {
            $query->whereHas('assignees', function ($q) use ($filters) {
                $q->where('users.id', $filters['assignee']);
            });
        }

        if (!empty($filters['service_order'])) {
            $query->where('taskable_type', ServiceOrder::class)
                ->where('taskable_id', $filters['service_order']);
        }

        if (!empty($filters['hide_completed'])) {
            $query->where('status', '!=', 'Completado');
        }

        return $query;
    }

    /**
     * Indica si la tarea está vigente en algún momento del rango indicado.
     */
    private function taskCoversRange(Task $task, Carbon $rangeStart, Carbon $rangeEnd): bool
    {
        if (!$task->start_date) {
            return false;
        }

        $taskStart = $task->start_date->copy()->startOfDay();
        $taskEnd = $task->due_date ? $task->due_date->copy()->startOfDay() : $taskStart->copy();

        if ($taskEnd->lt($taskStart)) {
            $taskEnd = $taskStart->copy();
        }

        return $taskStart->lte($rangeEnd->copy()->endOfDay())
            && $taskEnd->gte($rangeStart->copy()->startOfDay());
    }

    private function serializeDashboardTask(Task $task): array
    {
        $taskable = null;
        $client = null;
        $address = null;
        $mapsUrl = null;

        if ($task->taskable instanceof ServiceOrder) {
            $order = $task->taskable;

            $address = $order->full_installation_address ?: null;
            if ($order->installation_lat && $order->installation_lng) {
                $mapsUrl = 'https://www.google.com/maps/search/?api=1&query='
                    . $order->installation_lat . ',' . $order->installation_lng;
            }

            $taskable = [
                'id' => $order->id,
                'system_type' => $order->system_type,
                'meter_number' => $order->meter_number,
                'service_number' => $order->service_number,
                'installation_street' => $order->installation_street,
                'installation_exterior_number' => $order->installation_exterior_number,
                'installation_neighborhood' => $order->installation_neighborhood,
                'installation_municipality' => $order->installation_municipality,
                'installation_state' => $order->installation_state,
                'installation_lat' => $order->installation_lat,
                'installation_lng' => $order->installation_lng,
                'technician' => $order->technician?->name,
                'client' => $this->serializeDashboardClient($order->client),
            ];
        } elseif ($task->taskable instanceof Ticket) {
            $ticket = $task->taskable;

            $taskable = [
                'id' => $ticket->id,
                'title' => $ticket->title,
                'status' => $ticket->status,
                'service_number' => $ticket->serviceOrder?->service_number,
                'client' => $this->serializeDashboardClient($ticket->client),
                'serviceOrder' => $ticket->serviceOrder ? [
                    'id' => $ticket->serviceOrder->id,
                    'service_number' => $ticket->serviceOrder->service_number,
                ] : null,
            ];
        }

        $client = $taskable['client'] ?? null;

        if ($client) {
            $address = $address ?: $client['address'];
            $mapsUrl = $mapsUrl ?: $client['maps_url'];
        }

        return [
            'id' => $task->id,
            'title' => $task->title ?? $task->name ?? '',
            'description' => $task->description,
            'order' => (int) ($task->order ?? 0),
            'start_date' => $task->start_date?->toIso8601String(),
            'due_date' => $task->due_date?->toIso8601String(),
            'finish_date' => $task->finish_date?->toIso8601String(),
            'status' => $task->status,
            'priority' => $task->priority,
            'service_type' => $task->service_type,
            'is_recurring' => (bool) $task->is_recurring,
            'recurring_interval' => $task->recurring_interval,
            'recurring_unit' => $task->recurring_unit,
            'taskable_id' => $task->taskable_id,
            'taskable_type' => $task->taskable_type,
            'client' => $client ? array_merge($client, [
                'address' => $address,
                'maps_url' => $mapsUrl,
            ]) : null,
            'technician' => $taskable['technician'] ?? null,
            'system_type' => $taskable['system_type'] ?? null,
            'service_number' => $taskable['service_number'] ?? null,
            'required_evidences' => $task->requiredEvidences->map(fn ($evidence) => [
                'id' => $evidence->id,
                'title' => $evidence->title,
                'description' => $evidence->description,
                'comment' => $evidence->comment,
                'allows_multiple' => (bool) $evidence->allows_multiple,
                'media' => $evidence->media->map(fn ($media) => [
                    'id' => $media->id,
                    'file_name' => $media->file_name,
                    'mime_type' => $media->mime_type,
                    'url' => $media->getUrl(),
                    'original_url' => $media->getUrl(),
                ])->values(),
            ])->values(),
            'assignees' => $task->assignees->map(fn ($user) => [
                'id' => $user->id,
                'name' => $user->name,
                'profile_photo_url' => $user->profile_photo_url,
                'profile_photo_path' => $user->profile_photo_path,
            ])->values(),
            'taskable' => $taskable,
            'comments' => $task->comments->map(fn ($comment) => [
                'id' => $comment->id,
                'body' => $comment->body,
                'created_at' => $comment->created_at->format('Y-m-d H:i'),
                'user' => [
                    'id' => $comment->user->id,
                    'name' => $comment->user->name,
                ],
            ])->values(),
        ];
    }

    private function serializeDashboardClient(?Client $client): ?array
    {
        if (!$client) {
            return null;
        }

        $primaryContact = $client->contacts->firstWhere('is_primary', true) ?? $client->contacts->first();
        $latitude = $client->latitude;
        $longitude = $client->longitude;

        return [
            'id' => $client->id,
            'name' => $client->name,
            'phone' => $primaryContact?->phone,
            'address' => $client->full_address ?: null,
            'maps_url' => ($latitude && $longitude)
                ? 'https://www.google.com/maps/search/?api=1&query=' . $latitude . ',' . $longitude
                : null,
        ];
    }
}