<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use App\Models\Branch; // Asegúrate de importar tu modelo Branch
use App\Models\PaymentReception;
use App\Models\ServiceOrderBreakdown;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        // Alertas del sidenav: pagos en efectivo que requieren la firma del rol del usuario logueado.
        $paymentReceptionAlerts = null;
        $materialBreakdownAlerts = null;
        if ($user) {
            $canViewConfirmations = $user->canAccessPaymentConfirmations();
            $branchId = $request->session()->get('current_branch_id') ?? $user->branch_id;

            $paymentReceptionAlerts = [
                'can_view' => $canViewConfirmations,
                'pending_for_me' => $user->hasPaymentConfirmationRole()
                    ? PaymentReception::countPendingForUser($user)
                    : 0,
                'pending_total' => $canViewConfirmations
                    ? PaymentReception::query()
                        ->where('branch_id', $branchId)
                        ->where('status', '!=', PaymentReception::STATUS_CONFIRMED)
                        ->count()
                    : 0,
            ];

            $canViewPendingBreakdowns = $user->canViewPendingMaterialBreakdowns();
            $materialBreakdownAlerts = [
                'can_view' => $canViewPendingBreakdowns,
                'can_approve' => $user->isDirectorGeneral(),
                'pending_count' => $canViewPendingBreakdowns
                    ? ServiceOrderBreakdown::query()
                        ->where('status', ServiceOrderBreakdown::STATUS_PENDING_CONFIRMATION)
                        ->whereHas('serviceOrder', fn ($query) => $query->where('branch_id', $branchId))
                        ->count()
                    : 0,
            ];
        }

        $effectivePermissions = $user ? $user->getAllPermissions()->pluck('name') : collect();
        if ($user) {
            $rolePermissions = collect();
            if ($user->canViewClientsDirectory()) {
                $rolePermissions->push('clients.index');
            }
            if ($user->canViewSalesAmounts()) {
                $rolePermissions->push('sales.view_sales_amount');
            }
            if ($user->canViewClientBalance()) {
                $rolePermissions->push('clients.view_balance');
            }
            if ($user->canViewPaymentSchedule()) {
                $rolePermissions->push('collection.show');
            }
            if ($user->canViewMaterialReconciliations()) {
                $rolePermissions->push('warehouse.reconciliation');
            }

            $effectivePermissions = $effectivePermissions
                ->merge($rolePermissions)
                ->unique()
                ->values();
        }

        return [
            ...parent::share($request),

            // Token CSRF actual para que axios lo use incluso después de navegaciones Inertia.
            'csrf_token' => $request->session()->token(),

            'auth' => [
                'user' => $user,
                
                // Enviamos los roles (ej: ['admin', 'vendedor'])
                'roles' => $user ? $user->getRoleNames() : [],

                // Permiso coleccionable para ver totales y proyecciones generales de dinero
                'can_view_global_money_totals' => $user ? $user->canViewGlobalMoneyTotals() : false,
                
                // Enviamos TODOS los permisos directos y heredados (ej: ['crear_producto', 'ver_reportes'])
                // pluck('name') extrae solo el string del nombre para no enviar objetos pesados
                'permissions' => $effectivePermissions,

                // Enviamos la sucursal actual seleccionada en la sesión
                'current_branch' => $request->session()->get('current_branch_id'),
            ],

            // Lista de sucursales para el dropdown (solo si hay usuario logueado)
            // Filtramos solo id y nombre por seguridad y rendimiento
            'branches' => $user 
                ? Branch::select('id', 'name')->where('is_active', true)->get() 
                : [],

            // Compartir datos flasheados (success, error, new_service_order_id, etc.)
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'new_service_order_id' => $request->session()->get('new_service_order_id'),
            ],

            // Inyectamos las últimas notificaciones
            'notifications' => $user 
                ? $user->notifications()->latest()->take(20)->get() 
                : [],

            // Widget rápido de asistencia en la barra superior (AppLayout).
            // Solo para usuarios con permiso de registrar su propia jornada.
            'attendance_widget' => $user && $user->can('attendance.clock')
                ? app(\App\Services\AttendanceService::class)->widget($user)
                : null,

            'payment_reception_alerts' => $paymentReceptionAlerts,
            'material_breakdown_alerts' => $materialBreakdownAlerts,
        ];
    }
}