<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Payment;
use App\Models\PaymentInstallment;
use App\Models\PaymentReception;
use App\Models\PaymentReceptionSignature;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

/**
 * Registro de pagos en efectivo con flujo de confirmación por rol:
 *
 *  1. Recepción: el receptor registra monto, firma digital y foto opcional.
 *  2. Gerencia: Gerente Comercial y Gerente de Operaciones confirman con su firma
 *     e indican si el monto coincide o no.
 *     - Alguno no coincide → irregularidad registrada con fecha y hora.
 *  3. Director General resuelve la irregularidad (si existe).
 *  4. Director General confirma el recibido → se crea el Payment real (Efectivo confirmado).
 */
class PaymentReceptionController extends Controller
{
    private function branchId(): int
    {
        return (int) (session('current_branch_id') ?? Auth::user()->branch_id);
    }

    private function ensureAccess(PaymentReception $reception): void
    {
        abort_unless(
            $reception->branch_id === $this->branchId(),
            403,
            'No tienes permiso para acceder a este pago.'
        );
    }

    private function fail(string $message, int $status = 422)
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'error' => $message,
        ], $status);
    }

    /**
     * Búsqueda de clientes para el registro de pagos desde el Dashboard
     * (por nombre, RFC o teléfono de contacto).
     */
    public function searchClients(Request $request)
    {
        $query = trim((string) $request->query('q', ''));

        if (mb_strlen($query) < 2) {
            return response()->json([]);
        }

        $like = '%'.$query.'%';

        $clients = Client::query()
            ->where('branch_id', $this->branchId())
            ->with('contacts')
            ->where(function ($builder) use ($like) {
                $builder->where('name', 'like', $like)
                    ->orWhere('tax_id', 'like', $like)
                    ->orWhereHas('contacts', function ($contacts) use ($like) {
                        $contacts->where('phone', 'like', $like)
                            ->orWhere('email', 'like', $like);
                    });
            })
            ->orderBy('name')
            ->limit(15)
            ->get()
            ->map(function (Client $client) {
                $contact = $client->contacts->firstWhere('is_primary', true) ?? $client->contacts->first();

                return [
                    'id' => $client->id,
                    'name' => $client->name,
                    'tax_id' => $client->tax_id,
                    'phone' => $contact?->phone,
                    'email' => $contact?->email,
                ];
            })
            ->values();

        return response()->json($clients);
    }

    /**
     * Últimas 15 órdenes de servicio con saldo pendiente (para el selector del modal de pago).
     */
    public function recentOrders()
    {
        $orders = ServiceOrder::query()
            ->where('branch_id', $this->branchId())
            ->whereNotIn('status', ['Cotización', 'Cancelado'])
            ->with(['client.contacts'])
            ->withSum('payments', 'amount')
            ->withSum('payments as total_interest', 'interest_amount')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(60)
            ->get()
            ->map(function (ServiceOrder $order) {
                $paid = (float) ($order->payments_sum_amount ?? 0) - (float) ($order->total_interest ?? 0);
                $pending = max(0, (float) $order->total_amount - $paid);
                $contact = $order->client?->contacts?->firstWhere('is_primary', true)
                    ?? $order->client?->contacts?->first();

                return [
                    'order_id' => $order->id,
                    'identifier' => 'OS #'.$order->id,
                    'pending_balance' => round($pending, 2),
                    'client' => $order->client ? [
                        'id' => $order->client->id,
                        'name' => $order->client->name,
                        'tax_id' => $order->client->tax_id,
                        'phone' => $contact?->phone,
                    ] : null,
                ];
            })
            ->filter(fn (array $row) => $row['client'] !== null && $row['pending_balance'] > 1)
            ->take(15)
            ->values();

        return response()->json($orders);
    }

    /**
     * Vista "Confirmación de pagos" (Cobranza): listado de pagos confirmados y por confirmar
     * con filtros por cliente, usuario que registró, rango de fechas y estatus.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        abort_unless(
            $user && $user->canAccessPaymentConfirmations(),
            403,
            'No tienes permiso para ver la confirmación de pagos.'
        );

        $branchId = $this->branchId();

        $filters = [
            'client_id' => $request->filled('client_id') ? (int) $request->input('client_id') : null,
            'received_by' => $request->filled('received_by') ? (int) $request->input('received_by') : null,
            'status' => $request->filled('status') ? (string) $request->input('status') : null,
            'date_from' => $request->filled('date_from') ? (string) $request->input('date_from') : null,
            'date_to' => $request->filled('date_to') ? (string) $request->input('date_to') : null,
        ];

        $query = PaymentReception::query()
            ->where('branch_id', $branchId)
            ->with([
                'client.contacts',
                'serviceOrder',
                'receivedBy',
                'verifiedBy',
                'irregularityResolvedBy',
                'confirmedBy',
                'signatures.user',
            ]);

        if ($filters['client_id']) {
            $query->where('client_id', $filters['client_id']);
        }

        if ($filters['received_by']) {
            $query->where('received_by', $filters['received_by']);
        }

        if ($filters['status']) {
            if ($filters['status'] === PaymentReception::STATUS_RECEIVED) {
                $query->whereIn('status', [PaymentReception::STATUS_RECEIVED, PaymentReception::STATUS_IN_MANAGEMENT]);
            } else {
                $query->where('status', $filters['status']);
            }
        }

        if ($filters['date_from']) {
            $query->whereDate('payment_date', '>=', $filters['date_from']);
        }

        if ($filters['date_to']) {
            $query->whereDate('payment_date', '<=', $filters['date_to']);
        }

        $receptions = $query
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (PaymentReception $reception) => $reception->presentFor($user));

        $filterClient = null;
        if ($filters['client_id']) {
            $client = Client::query()
                ->where('branch_id', $branchId)
                ->with('contacts')
                ->find($filters['client_id']);

            if ($client) {
                $contact = $client->contacts->firstWhere('is_primary', true) ?? $client->contacts->first();
                $filterClient = [
                    'id' => $client->id,
                    'name' => $client->name,
                    'tax_id' => $client->tax_id,
                    'phone' => $contact?->phone,
                ];
            }
        }

        $registeredByIds = PaymentReception::query()
            ->where('branch_id', $branchId)
            ->whereNotNull('received_by')
            ->distinct()
            ->pluck('received_by');

        $users = User::query()
            ->whereIn('id', $registeredByIds)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $u) => ['value' => $u->id, 'label' => $u->name])
            ->values();

        $statuses = [
            ['value' => '', 'label' => 'Todos los estatus'],
            ['value' => PaymentReception::STATUS_RECEIVED, 'label' => 'Pendiente de Gerencia'],
            ['value' => PaymentReception::STATUS_PENDING_CONFIRMATION, 'label' => 'Pendiente de Dirección'],
            ['value' => PaymentReception::STATUS_IRREGULARITY, 'label' => 'Irregularidad registrada'],
            ['value' => PaymentReception::STATUS_CONFIRMED, 'label' => 'Efectivo confirmado'],
        ];

        return Inertia::render('PaymentReceptions/Index', [
            'receptions' => $receptions,
            'filters' => $filters,
            'filterClient' => $filterClient,
            'users' => $users,
            'statuses' => $statuses,
        ]);
    }

    /**
     * Registra la recepción del efectivo (firma digital obligatoria, foto opcional).
     */
    public function store(Request $request)
    {
        $user = $request->user();
        $branchId = $this->branchId();

        $validated = $request->validate([
            'service_order_id' => ['required', 'exists:service_orders,id'],
            'payment_installment_id' => ['nullable', 'integer', 'exists:payment_installments,id'],
            'liquidate' => ['nullable', 'boolean'],
            'amount' => ['required', 'numeric', 'min:1'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'signature' => ['required', 'string'],
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ], [
            'service_order_id.required' => 'Selecciona la orden de servicio a la que pertenece el pago.',
            'amount.required' => 'Ingresa el monto recibido.',
            'amount.min' => 'El monto debe ser mayor a cero.',
            'signature.required' => 'La firma digital es obligatoria para registrar la recepción.',
            'photo.required' => 'La foto del efectivo o comprobante es obligatoria.',
            'photo.image' => 'La foto debe ser una imagen válida.',
            'photo.mimes' => 'La foto debe ser una imagen JPG, PNG o WEBP.',
            'photo.max' => 'La foto no debe superar 8 MB.',
            'payment_installment_id.exists' => 'La cuota proyectada seleccionada no existe.',
        ]);

        $order = ServiceOrder::query()
            ->where('branch_id', $branchId)
            ->whereKey($validated['service_order_id'])
            ->first();

        if (! $order) {
            throw ValidationException::withMessages([
                'service_order_id' => 'La orden de servicio seleccionada no pertenece a tu sucursal.',
            ]);
        }

        if (in_array($order->status, ['Cotización', 'Cancelado'], true)) {
            throw ValidationException::withMessages([
                'service_order_id' => 'No se pueden registrar pagos para una orden en Cotización o Cancelada.',
            ]);
        }

        $installment = null;
        if (! empty($validated['payment_installment_id'])) {
            $installment = $order->paymentInstallments()
                ->whereKey($validated['payment_installment_id'])
                ->first();

            if (! $installment) {
                throw ValidationException::withMessages([
                    'payment_installment_id' => 'La cuota proyectada no pertenece a la orden de servicio seleccionada.',
                ]);
            }

            if ($installment->payment_id || in_array($installment->status, ['paid', 'on_time'], true)) {
                throw ValidationException::withMessages([
                    'payment_installment_id' => 'La cuota proyectada seleccionada ya fue pagada.',
                ]);
            }
        }

        $liquidate = (bool) ($validated['liquidate'] ?? false);

        if ($liquidate && ! $installment) {
            $pendingCount = $order->paymentInstallments()
                ->whereNull('payment_id')
                ->whereNotIn('status', ['paid', 'on_time'])
                ->count();

            if ($pendingCount === 0) {
                throw ValidationException::withMessages([
                    'liquidate' => 'La orden no tiene cuotas pendientes por liquidar.',
                ]);
            }
        }

        // Evitar recepciones duplicadas mientras una está pendiente de confirmación.
        $pendingReceptions = PaymentReception::query()
            ->where('service_order_id', $order->id)
            ->whereNull('payment_id')
            ->where('status', '!=', PaymentReception::STATUS_CONFIRMED);

        if ($installment) {
            if ((clone $pendingReceptions)->where('payment_installment_id', $installment->id)->exists()) {
                throw ValidationException::withMessages([
                    'payment_installment_id' => 'Ya existe una recepción pendiente de confirmación para esta cuota.',
                ]);
            }
        } elseif ($liquidate) {
            if ((clone $pendingReceptions)->where('is_liquidation', true)->exists()) {
                throw ValidationException::withMessages([
                    'liquidate' => 'Ya existe una recepción de liquidación pendiente de confirmación para esta orden.',
                ]);
            }
        }

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $photoPath = $request->file('photo')->store('payment-receptions/photos', 'public');
        }

        try {
            $reception = DB::transaction(function () use ($validated, $order, $user, $branchId, $photoPath, $installment, $liquidate) {
                $reception = PaymentReception::create([
                    'branch_id' => $branchId,
                    'client_id' => $order->client_id,
                    'service_order_id' => $order->id,
                    'payment_installment_id' => $installment?->id,
                    'amount' => $validated['amount'],
                    'method' => 'Efectivo',
                    'is_liquidation' => $liquidate,
                    'payment_date' => now()->toDateString(),
                    'status' => PaymentReception::STATUS_RECEIVED,
                    'received_by' => $user->id,
                    'received_position' => $user->jobPositionLabel(),
                    'photo_path' => $photoPath,
                    'notes' => filled($validated['notes'] ?? null) ? trim($validated['notes']) : null,
                ]);

                $this->createSignature(
                    $reception,
                    $user,
                    PaymentReceptionSignature::ACTION_RECEPTION,
                    $validated['signature']
                );

                return $reception;
            });
        } catch (Throwable $e) {
            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
            }

            throw $e;
        }

        return response()->json([
            'success' => true,
            'message' => 'Abono registrado como "Pendiente por confirmar". No se verá reflejado en el saldo del cliente hasta que se confirme en el flujo de pagos (Gerencia / Dirección General).',
            'payment_reception' => $reception->fresh()->presentFor($user),
        ], 201);
    }

    /**
     * Detalle actualizado de una recepción (usado por el modal de confirmación).
     */
    public function show(Request $request, PaymentReception $paymentReception)
    {
        $this->ensureAccess($paymentReception);

        return response()->json([
            'success' => true,
            'payment_reception' => $paymentReception->presentFor($request->user()),
        ]);
    }

    /**
     * Cancela un abono pendiente por confirmar. Solo puede hacerlo el usuario
     * que lo registró y únicamente si nadie más lo ha confirmado todavía.
     */
    public function cancel(Request $request, PaymentReception $paymentReception)
    {
        $user = $request->user();
        abort_unless($user, 403);
        $this->ensureAccess($paymentReception);

        if ((int) $paymentReception->received_by !== (int) $user->id) {
            return $this->cancelError($request, 'Solo el usuario que registró el abono puede cancelarlo.', 403);
        }

        $paymentReception->loadMissing('signatures');

        if ($paymentReception->payment_id || ! $paymentReception->isPendingManagement() || $paymentReception->hasSignaturesFromOthers()) {
            return $this->cancelError($request, 'El abono ya fue confirmado por otro usuario y no puede cancelarse.', 422);
        }

        DB::transaction(function () use ($paymentReception) {
            foreach ($paymentReception->signatures as $signature) {
                if ($signature->signature_path) {
                    Storage::disk('public')->delete($signature->signature_path);
                }
            }

            if ($paymentReception->photo_path) {
                Storage::disk('public')->delete($paymentReception->photo_path);
            }

            $paymentReception->delete();
        });

        $message = 'Abono cancelado correctamente junto con sus firmas y foto.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    private function cancelError(Request $request, string $message, int $status)
    {
        if ($request->expectsJson()) {
            return response()->json([
                'success' => false,
                'message' => $message,
                'error' => $message,
            ], $status);
        }

        return back()
            ->with('error', $message)
            ->withErrors(['cancel' => $message]);
    }

    /**
     * Elimina una recepción pendiente (sin pago registrado) y revierte sus firmas y foto.
     * Cuando Gerencia ya confirmó y existe un Payment, debe eliminarse desde el historial de pagos.
     */
    public function destroy(Request $request, PaymentReception $paymentReception)
    {
        $user = $request->user();

        abort_unless(
            $user && (
                $user->checkPermissionTo('payments.delete')
                || $user->checkPermissionTo('payments.edit')
                || $user->checkPermissionTo('collection.create')
            ),
            403,
            'No tienes permiso para eliminar pagos.'
        );

        $this->ensureAccess($paymentReception);

        if ($paymentReception->payment_id) {
            return redirect()->back()->with(
                'error',
                'El pago ya fue confirmado por Gerencia. Elimínalo desde el historial de pagos.'
            );
        }

        $paymentReception->loadMissing('signatures');
        if (
            $paymentReception->isPendingManagement()
            && ! $paymentReception->hasSignaturesFromOthers()
            && (int) $paymentReception->received_by !== (int) $user->id
        ) {
            return redirect()->back()->with(
                'error',
                'Solo el usuario que registró el abono puede cancelarlo mientras nadie más lo haya confirmado.'
            );
        }

        DB::transaction(function () use ($paymentReception) {
            $paymentReception->load('signatures');

            foreach ($paymentReception->signatures as $signature) {
                if ($signature->signature_path) {
                    Storage::disk('public')->delete($signature->signature_path);
                }
            }

            if ($paymentReception->photo_path) {
                Storage::disk('public')->delete($paymentReception->photo_path);
            }

            $paymentReception->delete();
        });

        return redirect()->back()->with(
            'success',
            'Recepción eliminada correctamente junto con sus firmas y foto. Ya puedes registrar un pago nuevo.'
        );
    }

    /**
     * Paso 2: Confirmación de Gerencia.
     * Basta la firma de un usuario con rol Gerente Comercial o Gerente de Operaciones;
     * al firmar indica si el monto coincide y el pago continúa con Director General.
     */
    public function confirmManagement(Request $request, PaymentReception $paymentReception)
    {
        $this->ensureAccess($paymentReception);
        $user = $request->user();

        if (! $paymentReception->isPendingManagement()) {
            return $this->fail('El pago ya no está pendiente de confirmación por Gerencia.');
        }

        $availableRoles = $paymentReception->managementRolesForUser($user);

        if (empty($availableRoles)) {
            if (! $user->checkPermissionTo('collection.confirm_receptions')) {
                return $this->fail('Solo usuarios con permiso para confirmar recepciones pueden confirmar y firmar este paso.', 403);
            }

            if ($paymentReception->hasManagementSignature()) {
                return $this->fail('La confirmación de Gerencia ya fue registrada. El pago pasa a Director General.');
            }

            $alreadySigned = $paymentReception->signatures
                ->whereIn('action', array_values(PaymentReceptionSignature::MANAGEMENT_ACTION_BY_ROLE))
                ->contains(fn (PaymentReceptionSignature $signature) => (int) $signature->user_id === (int) $user->id);

            if ($alreadySigned) {
                return $this->fail('Ya firmaste una confirmación de Gerencia en este pago.');
            }

            return $this->fail('El rol que te corresponde ya firmó su confirmación para este pago.');
        }

        $validated = $request->validate([
            'management_role' => ['nullable', 'string', 'in:comercial,operaciones'],
            'amount_matches' => ['required', 'boolean'],
            'signature' => ['required', 'string'],
            'notes' => ['nullable', 'string', 'max:1500'],
        ], [
            'amount_matches.required' => 'Indica si el monto coincide.',
            'signature.required' => 'La firma es obligatoria para confirmar el pago.',
        ]);

        $roleKey = $validated['management_role'] ?? null;

        if (! $roleKey) {
            if (count($availableRoles) === 1) {
                $roleKey = $availableRoles[0];
            } else {
                throw ValidationException::withMessages([
                    'management_role' => 'Indica el rol con el que firmas (Gerente Comercial o Gerente de Operaciones).',
                ]);
            }
        }

        if (! in_array($roleKey, $availableRoles, true)) {
            return $this->fail('No puedes firmar como '.$this->managementRoleLabel($roleKey).': el rol no te corresponde o ya firmó su confirmación.', 403);
        }

        $matches = (bool) $validated['amount_matches'];
        $notes = filled($validated['notes'] ?? null) ? trim($validated['notes']) : null;

        if (! $matches && ! $notes) {
            throw ValidationException::withMessages([
                'notes' => 'Describe el motivo por el que el monto no coincide.',
            ]);
        }

        $roleLabel = $this->managementRoleLabel($roleKey);
        $action = PaymentReceptionSignature::MANAGEMENT_ACTION_BY_ROLE[$roleKey];

        DB::transaction(function () use ($paymentReception, $user, $validated, $matches, $notes, $roleKey, $roleLabel, $action) {
            $fresh = PaymentReception::query()->whereKey($paymentReception->id)->lockForUpdate()->firstOrFail();
            $fresh->load('signatures.user');

            $availableRoles = $fresh->managementRolesForUser($user);
            if (! in_array($roleKey, $availableRoles, true)) {
                throw ValidationException::withMessages([
                    'management_role' => 'El rol '.$roleLabel.' ya firmó su confirmación o no puede firmar en este momento.',
                ]);
            }

            $order = ServiceOrder::query()
                ->where('branch_id', $fresh->branch_id)
                ->whereKey($fresh->service_order_id)
                ->first();

            if (! $order) {
                throw ValidationException::withMessages([
                    'service_order_id' => 'La orden de servicio ya no está disponible para registrar el pago.',
                ]);
            }

            $this->createSignature(
                $fresh,
                $user,
                $action,
                $validated['signature'],
                $notes,
                ['amount_matches' => $matches],
                $roleLabel
            );

            $fresh->load('signatures.user');

            $managementSignatures = $fresh->signatures->filter(
                fn (PaymentReceptionSignature $signature) => in_array($signature->action, array_values(PaymentReceptionSignature::MANAGEMENT_ACTION_BY_ROLE), true)
            );

            $mismatchSignatures = $managementSignatures->filter(
                fn (PaymentReceptionSignature $signature) => ($signature->meta['amount_matches'] ?? true) === false
            );

            if ($mismatchSignatures->isEmpty()) {
                $fresh->update([
                    'amount_matches' => true,
                    'verified_by' => $user->id,
                    'verified_at' => now(),
                    'status' => PaymentReception::STATUS_PENDING_CONFIRMATION,
                ]);

                // Al confirmar Gerencia el pago se registra y surte efecto en saldos/estado de cuenta.
                $this->ensurePaymentForReception($fresh, $order);
            } else {
                $reasons = $mismatchSignatures
                    ->map(fn (PaymentReceptionSignature $signature) => $signature->notes
                        ? $signature->position.': '.$signature->notes
                        : $signature->position)
                    ->filter()
                    ->implode(' | ');

                $fresh->update([
                    'amount_matches' => false,
                    'verified_by' => $user->id,
                    'verified_at' => now(),
                    'irregularity_note' => $reasons ?: 'El monto no coincide según la confirmación de Gerencia.',
                    'irregularity_registered_at' => now(),
                    'status' => PaymentReception::STATUS_IRREGULARITY,
                ]);
            }
        });

        $updated = $paymentReception->fresh()->presentFor($user);

        $message = match ($updated['status']) {
            PaymentReception::STATUS_PENDING_CONFIRMATION => 'Gerencia confirmó que el monto coincide. El pago quedó registrado y pendiente de confirmación de recibido por Director General.',
            PaymentReception::STATUS_IRREGULARITY => 'Irregularidad registrada con fecha y hora. Director General debe resolverla.',
            default => 'Confirmación de '.$roleLabel.' registrada. Falta: '.$updated['next_step'].'.',
        };

        return response()->json([
            'success' => true,
            'message' => $message,
            'payment_reception' => $updated,
        ]);
    }

    /**
     * Paso 3: Director General resuelve la irregularidad.
     */
    public function resolve(Request $request, PaymentReception $paymentReception)
    {
        $this->ensureAccess($paymentReception);
        $user = $request->user();

        abort_unless(
            $user->isDirectorGeneral(),
            403,
            'Solo usuarios con rol Director General pueden resolver la irregularidad.'
        );

        if ($paymentReception->status !== PaymentReception::STATUS_IRREGULARITY) {
            return $this->fail('El pago no tiene una irregularidad pendiente de resolver.');
        }

        $validated = $request->validate([
            'signature' => ['required', 'string'],
            'notes' => ['required', 'string', 'max:1500'],
        ], [
            'signature.required' => 'La firma es obligatoria para resolver la irregularidad.',
            'notes.required' => 'Describe cómo se resolvió la irregularidad.',
        ]);

        DB::transaction(function () use ($paymentReception, $user, $validated) {
            $notes = trim($validated['notes']);

            $this->createSignature(
                $paymentReception,
                $user,
                PaymentReceptionSignature::ACTION_RESOLUTION,
                $validated['signature'],
                $notes,
                [],
                'Director General'
            );

            $paymentReception->update([
                'irregularity_resolved_by' => $user->id,
                'irregularity_resolved_at' => now(),
                'resolution_note' => $notes,
                'status' => PaymentReception::STATUS_PENDING_CONFIRMATION,
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Irregularidad resuelta. El pago quedó pendiente de confirmación de recibido por Director General.',
            'payment_reception' => $paymentReception->fresh()->presentFor($user),
        ]);
    }

    /**
     * Paso 4: Director General confirma el recibido.
     * El Payment ya quedó registrado al crear la recepción; aquí solo se confirma.
     */
    public function confirm(Request $request, PaymentReception $paymentReception)
    {
        $this->ensureAccess($paymentReception);
        $user = $request->user();

        abort_unless(
            $user->isDirectorGeneral(),
            403,
            'Solo usuarios con rol Director General pueden confirmar el recibido.'
        );

        if ($paymentReception->status !== PaymentReception::STATUS_PENDING_CONFIRMATION) {
            return $this->fail('El pago no está pendiente de confirmación de recibido.');
        }

        $validated = $request->validate([
            'signature' => ['required', 'string'],
        ], [
            'signature.required' => 'La firma digital es obligatoria para confirmar el recibido.',
        ]);

        DB::transaction(function () use ($paymentReception, $user, $validated) {
            $fresh = PaymentReception::query()->whereKey($paymentReception->id)->lockForUpdate()->firstOrFail();

            if ($fresh->status !== PaymentReception::STATUS_PENDING_CONFIRMATION) {
                throw ValidationException::withMessages([
                    'status' => 'El pago ya no está pendiente de confirmación.',
                ]);
            }

            $order = ServiceOrder::query()
                ->where('branch_id', $fresh->branch_id)
                ->whereKey($fresh->service_order_id)
                ->first();

            if (! $order) {
                throw ValidationException::withMessages([
                    'service_order_id' => 'La orden de servicio ya no está disponible para registrar el pago.',
                ]);
            }

            $this->createSignature(
                $fresh,
                $user,
                PaymentReceptionSignature::ACTION_CONFIRMATION,
                $validated['signature'],
                null,
                [],
                'Director General'
            );

            $payment = $this->ensurePaymentForReception($fresh, $order);

            $fresh->update([
                'payment_id' => $payment->id,
                'status' => PaymentReception::STATUS_CONFIRMED,
                'confirmed_by' => $user->id,
                'confirmed_at' => now(),
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Efectivo confirmado. El pago quedó registrado en el cliente y la orden.',
            'payment_reception' => $paymentReception->fresh()->presentFor($user),
        ]);
    }

    /**
     * Garantiza que la recepción tenga su Payment registrado.
     * Se crea cuando Gerencia confirma el monto (o Director General en el caso especial BBVA a BBVA).
     */
    private function ensurePaymentForReception(PaymentReception $reception, ServiceOrder $order): Payment
    {
        if ($reception->payment_id) {
            $existing = Payment::query()->whereKey($reception->payment_id)->first();

            if ($existing) {
                return $existing;
            }
        }

        $payment = $this->createPaymentForReception($reception, $order);
        $this->attachPaymentReceipt($payment, $reception);

        return $payment;
    }

    /**
     * Crea el Payment real de una recepción y lo aplica a las cuotas proyectadas.
     */
    private function createPaymentForReception(PaymentReception $reception, ServiceOrder $order): Payment
    {
        $liquidate = (bool) $reception->is_liquidation;
        $amount = round((float) $reception->amount, 2);
        $interestAmount = 0.0;
        $installmentNumber = null;
        $singleInstallment = null;
        $installmentsToPay = collect();

        if ($reception->payment_installment_id) {
            $linked = PaymentInstallment::query()
                ->where('service_order_id', $order->id)
                ->whereKey($reception->payment_installment_id)
                ->first();

            if ($linked && ! $linked->payment_id) {
                $singleInstallment = $linked;
                $installmentNumber = $linked->installment_number;
                $interestAmount = max(0, round($amount - (float) $linked->amount, 2));
            }
        } elseif ($liquidate) {
            $installmentsToPay = $order->paymentInstallments()
                ->whereNull('payment_id')
                ->whereNotIn('status', ['paid', 'on_time'])
                ->orderBy('installment_number')
                ->get();

            if ($installmentsToPay->isNotEmpty()) {
                $totalPending = round((float) $installmentsToPay->sum('amount'), 2);
                $pendingInterest = 0.0;

                foreach ($installmentsToPay as $inst) {
                    $inst->recalculateStatus();
                    if ($inst->apply_interest !== false) {
                        $pendingInterest += $inst->calculateInterest();
                    }
                }

                $excess = max(0, round($amount - $totalPending, 2));
                $interestAmount = min($excess, round($pendingInterest, 2));
            }
        } else {
            $matched = $this->resolveProjectedInstallment($order, $amount);

            if ($matched && ! $matched->payment_id) {
                $singleInstallment = $matched;
                $installmentNumber = $matched->installment_number;
                $interestAmount = max(0, round($amount - (float) $matched->amount, 2));
            }
        }

        $payment = Payment::create([
            'branch_id' => $reception->branch_id,
            'client_id' => $reception->client_id,
            'service_order_id' => $reception->service_order_id,
            'installment_number' => $installmentNumber,
            'amount' => $amount,
            'interest_amount' => $interestAmount,
            'payment_date' => $reception->payment_date ? $reception->payment_date->toDateString() : now()->toDateString(),
            'method' => $reception->method ?: 'Efectivo',
            'reference' => 'Recepción #'.$reception->id,
            'notes' => $reception->notes,
        ]);

        if ($singleInstallment) {
            $singleInstallment->markAsPaid($payment);
            $singleInstallment->recalculateStatus();
        } elseif ($installmentsToPay->isNotEmpty()) {
            // Liquidación: distribuir el principal entre todas las cuotas pendientes.
            $remaining = round($amount - $interestAmount, 2);

            foreach ($installmentsToPay as $inst) {
                if ($remaining <= 0) {
                    break;
                }

                $allocated = min((float) $inst->amount, $remaining);
                $inst->update([
                    'status' => 'paid',
                    'paid_amount' => $allocated,
                    'paid_date' => $payment->payment_date,
                    'payment_id' => $payment->id,
                ]);
                $remaining = round($remaining - $allocated, 2);
            }

            if ($remaining > 0) {
                $installmentsToPay->last()->increment('paid_amount', $remaining);
            }
        }

        $reception->update(['payment_id' => $payment->id]);

        return $payment;
    }

    private function attachPaymentReceipt(Payment $payment, PaymentReception $reception): void
    {
        if (! $reception->photo_path || ! Storage::disk('public')->exists($reception->photo_path)) {
            return;
        }

        try {
            $extension = pathinfo($reception->photo_path, PATHINFO_EXTENSION) ?: 'jpg';

            $payment
                ->addMedia(Storage::disk('public')->path($reception->photo_path))
                ->preservingOriginal()
                ->usingFileName('comprobante-efectivo-'.$reception->id.'.'.$extension)
                ->toMediaCollection('receipts');
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Aplica el pago a la cuota proyectada que corresponda (misma lógica del portal de clientes).
     */
    private function resolveProjectedInstallment(ServiceOrder $order, float $amount): ?PaymentInstallment
    {
        $pending = $order->paymentInstallments()
            ->whereNull('payment_id')
            ->whereNotIn('status', ['paid', 'on_time'])
            ->orderBy('installment_number')
            ->get();

        if ($pending->isEmpty()) {
            return null;
        }

        $match = $pending->first(fn (PaymentInstallment $installment) => abs(round((float) $installment->amount, 2) - $amount) < 0.01
            || abs(round((float) $installment->total_with_interest, 2) - $amount) < 0.01);

        if ($match) {
            return $match;
        }

        if (in_array($order->payment_method, ['3 MSI', '6 MSI', '9 MSI', '12 MSI'], true)) {
            return $pending->first();
        }

        return null;
    }

    private function createSignature(
        PaymentReception $reception,
        $user,
        string $action,
        string $dataUrl,
        ?string $notes = null,
        array $meta = [],
        ?string $position = null
    ): PaymentReceptionSignature {
        $decoded = $this->decodeSignature($dataUrl);

        $path = 'payment-receptions/signatures/'
            .$action.'-'.$reception->id.'-'.Str::random(16).'.'.$decoded['ext'];

        Storage::disk('public')->put($path, $decoded['binary']);

        return $reception->signatures()->create([
            'user_id' => $user?->id,
            'action' => $action,
            'position' => $position ?: $user?->jobPositionLabel(),
            'signature_path' => $path,
            'signed_at' => now(),
            'notes' => $notes,
            'meta' => $meta ?: null,
        ]);
    }

    private function managementRoleLabel(string $roleKey): string
    {
        return PaymentReceptionSignature::MANAGEMENT_LABELS[$roleKey] ?? $roleKey;
    }

    /**
     * @return array{binary: string, ext: string}
     */
    private function decodeSignature(string $dataUrl): array
    {
        if (! preg_match('/^data:(image\/(?:png|jpeg|jpg));base64,(.+)$/s', $dataUrl, $matches)) {
            throw ValidationException::withMessages([
                'signature' => 'La firma debe enviarse como imagen PNG o JPG válida.',
            ]);
        }

        $mime = strtolower($matches[1]);
        $binary = base64_decode($matches[2], true);

        if ($binary === false || $binary === '' || strlen($binary) > 2 * 1024 * 1024) {
            throw ValidationException::withMessages([
                'signature' => 'La firma no es válida o es demasiado pesada.',
            ]);
        }

        if (function_exists('getimagesizefromstring') && @getimagesizefromstring($binary) === false) {
            throw ValidationException::withMessages([
                'signature' => 'La firma no contiene una imagen válida.',
            ]);
        }

        return [
            'binary' => $binary,
            'ext' => $mime === 'image/png' ? 'png' : 'jpg',
        ];
    }
}
