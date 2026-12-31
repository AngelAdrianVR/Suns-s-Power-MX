<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderBreakdown;
use App\Models\ServiceOrderBreakdownItem;
use App\Models\ServiceOrderBreakdownSignature;
use App\Models\ServiceOrderMaterialLog;
use App\Models\User;
use App\Notifications\BreakdownApprovalNotification;
use App\Services\SignatureSvgService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ServiceOrderBreakdownController extends Controller
{
    public function saveItems(Request $request, ServiceOrder $serviceOrder)
    {
        $this->guardBranch($serviceOrder);

        $user = Auth::user();
        $isManager = $user && $user->canManageMaterialBreakdownItems();
        abort_unless($user && ($isManager || $user->canCreateMaterialBreakdown()), 403, 'No tienes permisos para crear o editar el despiece.');

        $breakdown = $serviceOrder->breakdown;
        if ($breakdown && $breakdown->status !== ServiceOrderBreakdown::STATUS_DRAFT && ! $isManager) {
            return back()->with('error', 'Este despiece ya fue enviado. Usa la opción de corrección para modificarlo.');
        }

        $isDirectEdit = $breakdown && $breakdown->status !== ServiceOrderBreakdown::STATUS_DRAFT && $isManager;

        $validated = $request->validate($this->itemsRules());

        DB::transaction(function () use ($serviceOrder, $user, $validated, $isDirectEdit) {
            $breakdown = ServiceOrderBreakdown::firstOrCreate(
                ['service_order_id' => $serviceOrder->id],
                ['status' => ServiceOrderBreakdown::STATUS_DRAFT, 'created_by' => $user->id]
            );

            $this->replaceItems(
                $breakdown,
                $validated['items'] ?? [],
                $user,
                $isDirectEdit ? 'Edición de materiales (gerencia/operaciones)' : 'Borrador de despiece'
            );

            if ($isDirectEdit) {
                $breakdown->touch();
                return;
            }

            $breakdown->update([
                'status' => ServiceOrderBreakdown::STATUS_DRAFT,
                'created_by' => $breakdown->created_by ?? $user->id,
                'confirmed_by' => null,
                'confirmed_at' => null,
            ]);
        });

        return back()->with(
            'success',
            $isDirectEdit ? 'Cambios en el despiece guardados correctamente.' : 'Borrador del despiece guardado correctamente.'
        );
    }

    public function submit(Request $request, ServiceOrder $serviceOrder)
    {
        $this->guardBranch($serviceOrder);

        $user = Auth::user();
        abort_unless($user && $user->canCreateMaterialBreakdown(), 403, 'No tienes permisos para elaborar el despiece.');
        abort_unless($user->canSignMaterialBreakdownModifications(), 403, 'No tienes permisos para firmar el despiece.');

        $breakdown = $serviceOrder->breakdown;
        if ($breakdown && $breakdown->status !== ServiceOrderBreakdown::STATUS_DRAFT) {
            return back()->with('error', 'Este despiece ya fue enviado. Usa la opción de corrección para modificarlo.');
        }

        $validated = $request->validate(array_merge($this->itemsRules(), [
            'signature' => ['required', 'string'],
        ]), [
            'signature.required' => 'La firma de quien elabora el despiece es obligatoria.',
        ]);

        $decodedSignature = $this->decodeSignature($validated['signature']);
        $itemCount = count($validated['items'] ?? []);

        if ($itemCount === 0) {
            throw ValidationException::withMessages([
                'items' => 'Agrega al menos un material al despiece antes de firmarlo.',
            ]);
        }

        $breakdown = DB::transaction(function () use ($serviceOrder, $user, $validated, $decodedSignature) {
            $breakdown = ServiceOrderBreakdown::firstOrCreate(
                ['service_order_id' => $serviceOrder->id],
                ['status' => ServiceOrderBreakdown::STATUS_DRAFT, 'created_by' => $user->id]
            );

            $this->replaceItems($breakdown, $validated['items'] ?? [], $user, 'Firma de despiece');

            foreach ($breakdown->signatures()->where('action', ServiceOrderBreakdownSignature::ACTION_ELABORATION)->get() as $oldSignature) {
                $this->deleteSignatureFile($oldSignature);
                $oldSignature->delete();
            }

            $this->createSignature(
                $breakdown,
                $user,
                ServiceOrderBreakdownSignature::ACTION_ELABORATION,
                $decodedSignature
            );

            $breakdown->update([
                'status' => ServiceOrderBreakdown::STATUS_PENDING_CONFIRMATION,
                'created_by' => $user->id,
                'confirmed_by' => null,
                'confirmed_at' => null,
            ]);

            return $breakdown;
        });

        $this->notifyDirectorsForApproval($breakdown, $user);

        return back()->with(
            'success',
            'Despiece firmado y enviado a aprobación y firma del Director General.'
        );
    }

    private function notifyDirectorsForApproval(ServiceOrderBreakdown $breakdown, ?User $excludeUser = null): void
    {
        $branchId = $breakdown->serviceOrder?->branch_id;

        $directors = User::query()
            ->where('is_active', true)
            ->where(function ($query) use ($branchId) {
                $query->where('branch_id', $branchId)->orWhereNull('branch_id');
            })
            ->with('roles')
            ->get()
            ->filter(fn (User $candidate) => $candidate->isDirectorGeneral())
            ->reject(fn (User $candidate) => $excludeUser && $candidate->id === $excludeUser->id)
            ->values();

        if ($directors->isNotEmpty()) {
            Notification::send($directors, new BreakdownApprovalNotification($breakdown));
        }
    }

    public function confirm(Request $request, ServiceOrder $serviceOrder)
    {
        $this->guardBranch($serviceOrder);

        $user = Auth::user();
        abort_unless(
            $user && $user->isDirectorGeneral(),
            403,
            'Solo el Director General puede aprobar y firmar despieces.'
        );

        $breakdown = $serviceOrder->breakdown;
        if (! $breakdown) {
            return back()->with('error', 'No existe un despiece registrado para esta orden.');
        }

        if ($breakdown->status !== ServiceOrderBreakdown::STATUS_PENDING_CONFIRMATION) {
            return back()->with('error', 'El despiece no está pendiente de aprobación.');
        }

        $validated = $request->validate([
            'signature' => ['required', 'string'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'signature.required' => 'La firma de aprobación es obligatoria.',
        ]);

        $decodedSignature = $this->decodeSignature($validated['signature']);

        DB::transaction(function () use ($breakdown, $user, $validated, $decodedSignature) {
            $this->createSignature(
                $breakdown,
                $user,
                ServiceOrderBreakdownSignature::ACTION_CONFIRMATION,
                $decodedSignature,
                $validated['notes'] ?? null
            );

            $breakdown->update([
                'status' => ServiceOrderBreakdown::STATUS_CONFIRMED,
                'confirmed_by' => $user->id,
                'confirmed_at' => now(),
            ]);
        });

        return back()->with('success', 'Despiece aprobado y firmado correctamente.');
    }

    public function correct(Request $request, ServiceOrder $serviceOrder)
    {
        $this->guardBranch($serviceOrder);

        $user = Auth::user();
        $breakdown = $serviceOrder->breakdown;

        if (! $breakdown) {
            return back()->with('error', 'No existe un despiece registrado para esta orden.');
        }

        $isPending = $breakdown->status === ServiceOrderBreakdown::STATUS_PENDING_CONFIRMATION;
        $isConfirmed = $breakdown->isConfirmed();

        $canCorrectPending = $isPending && $user && $user->canCorrectMaterialBreakdown();
        $canCorrectConfirmed = $isConfirmed && $user && $user->isDirectorGeneral();

        abort_unless(
            $user && $user->canSignMaterialBreakdownModifications() && ($canCorrectPending || $canCorrectConfirmed),
            403,
            'No tienes permisos para corregir este despiece.'
        );

        $validated = $request->validate(array_merge($this->itemsRules(), [
            'signature' => ['required', 'string'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]), [
            'signature.required' => 'La firma de la corrección es obligatoria.',
        ]);

        if (count($validated['items'] ?? []) === 0) {
            throw ValidationException::withMessages([
                'items' => 'El despiece debe tener al menos un material.',
            ]);
        }

        $decodedSignature = $this->decodeSignature($validated['signature']);

        DB::transaction(function () use ($breakdown, $user, $validated, $decodedSignature) {
            $this->replaceItems($breakdown, $validated['items'] ?? [], $user, 'Corrección de lista de despiece');

            $this->createSignature(
                $breakdown,
                $user,
                ServiceOrderBreakdownSignature::ACTION_CORRECTION,
                $decodedSignature,
                $validated['notes'] ?? null
            );
        });

        return back()->with('success', 'Corrección registrada y firmada correctamente.');
    }

    public function signClient(Request $request, ServiceOrder $serviceOrder)
    {
        $this->guardBranch($serviceOrder);

        $user = Auth::user();
        abort_unless(
            $user && (
                $user->canCreateMaterialBreakdown()
                || $user->canCorrectMaterialBreakdown()
                || $user->canApproveMaterialBreakdown()
            ),
            403,
            'No tienes permisos para registrar la firma del cliente.'
        );

        return $this->storeClientSignature($request, $serviceOrder, $user);
    }

    public function publicSignClient(Request $request, ServiceOrder $serviceOrder, string $token)
    {
        $this->guardPublicClientFormatToken($serviceOrder, $token);

        return $this->storeClientSignature($request, $serviceOrder, null);
    }

    private function storeClientSignature(Request $request, ServiceOrder $serviceOrder, $user)
    {
        $breakdown = $serviceOrder->breakdown;
        if (! $breakdown) {
            return back()->with('error', 'No existe un despiece registrado para esta orden.');
        }

        if (! $breakdown->isConfirmed()) {
            return back()->with('error', 'El despiece debe estar aprobado y firmado por el Director General antes de firmar de conformidad con el cliente.');
        }

        if ($breakdown->signatures()->where('action', ServiceOrderBreakdownSignature::ACTION_CLIENT)->exists()) {
            return back()->with('error', 'La conformidad del cliente ya fue registrada.');
        }

        $validated = $request->validate([
            'client_signer_name' => ['required', 'string', 'max:255'],
            'client_notes' => ['nullable', 'string', 'max:1000'],
            'no_observations' => ['nullable', 'boolean'],
            'signature' => ['required', 'string'],
        ], [
            'client_signer_name.required' => 'Escribe el nombre de la persona que firma de conformidad.',
            'signature.required' => 'La firma del cliente es obligatoria.',
        ]);

        $decodedSignature = $this->decodeSignature($validated['signature']);
        $noObservations = (bool) ($validated['no_observations'] ?? false);
        $notes = $noObservations ? null : ($validated['client_notes'] ?? null);

        $this->createSignature(
            $breakdown,
            $user,
            ServiceOrderBreakdownSignature::ACTION_CLIENT,
            $decodedSignature,
            $notes,
            $validated['client_signer_name'],
            'Cliente',
            [
                'no_observations' => $noObservations,
                'source' => $user ? 'internal_capture' : 'public_token',
            ]
        );

        return back()->with('success', 'Firma de conformidad del cliente registrada correctamente.');
    }

    public function signInternal(Request $request, ServiceOrder $serviceOrder)
    {
        $this->guardClientFormatAccess($serviceOrder);

        $user = Auth::user();
        $breakdown = $serviceOrder->breakdown;
        if (! $breakdown) {
            return back()->with('error', 'No existe un despiece registrado para esta orden.');
        }

        if (! $breakdown->isConfirmed()) {
            return back()->with('error', 'El despiece debe estar aprobado y firmado por el Director General antes de firmar el formato.');
        }

        if ($breakdown->signatures()->where('action', ServiceOrderBreakdownSignature::ACTION_INTERNAL)->exists()) {
            return back()->with('error', 'La firma interna del formato ya fue registrada.');
        }

        $validated = $request->validate([
            'signature' => ['required', 'string'],
        ], [
            'signature.required' => 'La firma del usuario interno es obligatoria.',
        ]);

        $decodedSignature = $this->decodeSignature($validated['signature']);

        $this->createSignature(
            $breakdown,
            $user,
            ServiceOrderBreakdownSignature::ACTION_INTERNAL,
            $decodedSignature,
            null,
            $user?->name,
            $user?->jobPositionLabel(),
            ['source' => 'internal_erp']
        );

        return back()->with('success', 'Firma interna del formato registrada correctamente.');
    }

    public function clientFormat(Request $request, ServiceOrder $serviceOrder)
    {
        $this->guardClientFormatAccess($serviceOrder);

        if (! $serviceOrder->breakdown?->isConfirmed()) {
            return redirect()
                ->route('service-orders.show', ['serviceOrder' => $serviceOrder->id, 'tab' => 'items'])
                ->with('error', 'El formato del cliente solo puede generarse cuando el Director General ha aprobado y firmado el despiece.');
        }

        $user = Auth::user();
        $data = $this->clientFormatPayload($serviceOrder, $user, false, false);

        return Inertia::render('ServiceOrders/BreakdownClientFormat', $data);
    }

    public function clientFormatPdf(Request $request, ServiceOrder $serviceOrder)
    {
        $this->guardClientFormatAccess($serviceOrder);

        if (! $serviceOrder->breakdown?->isConfirmed()) {
            return redirect()
                ->route('service-orders.show', ['serviceOrder' => $serviceOrder->id, 'tab' => 'items'])
                ->with('error', 'El formato del cliente solo puede generarse cuando el Director General ha aprobado y firmado el despiece.');
        }

        $user = Auth::user();
        $data = $this->clientFormatPayload($serviceOrder, $user, true, false);

        return $this->downloadClientFormatPdf($serviceOrder, $data);
    }

    public function publicClientFormat(Request $request, ServiceOrder $serviceOrder, string $token)
    {
        $this->guardPublicClientFormatToken($serviceOrder, $token);
        abort_unless(
            $serviceOrder->breakdown?->isConfirmed(),
            403,
            'El formato del cliente solo está disponible cuando el Director General ha aprobado y firmado el despiece.'
        );

        $data = $this->clientFormatPayload($serviceOrder, null, false, true);

        return Inertia::render('ServiceOrders/BreakdownClientFormat', $data);
    }

    public function publicClientFormatPdf(Request $request, ServiceOrder $serviceOrder, string $token)
    {
        $this->guardPublicClientFormatToken($serviceOrder, $token);
        abort_unless(
            $serviceOrder->breakdown?->isConfirmed(),
            403,
            'El formato del cliente solo está disponible cuando el Director General ha aprobado y firmado el despiece.'
        );

        $data = $this->clientFormatPayload($serviceOrder, null, true, true);

        return $this->downloadClientFormatPdf($serviceOrder, $data);
    }

    private function downloadClientFormatPdf(ServiceOrder $serviceOrder, array $data)
    {
        $pdf = Pdf::loadView('pdf.service-order-breakdown-client', array_merge($data, [
            'logo' => extension_loaded('gd') ? public_path('images/isologo-suns-power-mx.png') : null,
        ]))->setPaper('letter');

        $suffix = $serviceOrder->service_number ?: ('OS-'.$serviceOrder->id);
        return $pdf->download('formato-conformidad-'.$suffix.'.pdf');
    }

    private function guardClientFormatAccess(ServiceOrder $serviceOrder): void
    {
        $this->guardBranch($serviceOrder);
        $user = Auth::user();

        abort_unless(
            $user && (
                $user->checkPermissionTo('service_orders.index')
                || $user->canEditMaterialBreakdown()
                || $user->canConfirmMaterialBreakdown()
            ),
            403,
            'No tienes permisos para ver el formato del cliente.'
        );
    }

    private function guardPublicClientFormatToken(ServiceOrder $serviceOrder, string $token): void
    {
        $breakdown = $serviceOrder->breakdown;
        $valid = $breakdown
            && ! empty($breakdown->public_token)
            && hash_equals((string) $breakdown->public_token, (string) $token);

        abort_unless($valid, 404);
    }

    private function clientFormatPayload(ServiceOrder $serviceOrder, $user, bool $forPdf = false, bool $public = false): array
    {
        $serviceOrder->load([
            'client.contacts',
            'technician:id,name',
            'breakdown.items.product.category',
            'breakdown.items.product.subcategory',
            'breakdown.signatures.user',
            'breakdown.createdBy',
            'breakdown.confirmedBy',
        ]);

        $token = $serviceOrder->breakdown?->ensurePublicToken();

        // El formato del cliente nunca debe incluir costos internos.
        $presentation = $serviceOrder->breakdown?->presentFor(null);

        $contact = $serviceOrder->client?->contacts?->firstWhere('is_primary', true)
            ?? $serviceOrder->client?->contacts?->first();

        $canSignClient = $public
            && $presentation !== null
            && $presentation['is_confirmed']
            && $presentation['client_signature'] === null;

        $canSignInternal = ! $public
            && $user !== null
            && $presentation !== null
            && $presentation['is_confirmed']
            && $presentation['internal_signature'] === null;

        $locationLabel = implode(', ', array_filter([
            $serviceOrder->installation_neighborhood,
            $serviceOrder->installation_municipality,
            $serviceOrder->installation_state,
        ]));

        $canEmbedImages = extension_loaded('gd');
        $signaturePaths = [];
        $signatureDataUris = [];
        if ($forPdf && $serviceOrder->breakdown) {
            $signaturePaths = [
                'cliente' => $this->signatureLocalPath($serviceOrder->breakdown, ServiceOrderBreakdownSignature::ACTION_CLIENT),
                'interno' => $this->signatureLocalPath($serviceOrder->breakdown, ServiceOrderBreakdownSignature::ACTION_INTERNAL),
            ];

            // Las firmas se dibujan como SVG vectorial para que el PDF las incluya
            // incluso cuando el servidor no tiene la extensión GD instalada.
            foreach ($signaturePaths as $key => $path) {
                if (! $path) {
                    continue;
                }
                $svg = SignatureSvgService::fromPng($path);
                if ($svg) {
                    $signatureDataUris[$key] = 'data:image/svg+xml;base64,'.base64_encode($svg);
                }
            }
        }

        $shareUrl = $token
            ? route('public.service-orders.breakdown.client-format', [$serviceOrder->id, $token])
            : null;
        $publicPdfUrl = $token
            ? route('public.service-orders.breakdown.client-pdf', [$serviceOrder->id, $token])
            : null;
        $publicSignUrl = $token
            ? route('public.service-orders.breakdown.client-sign', [$serviceOrder->id, $token])
            : null;

        return [
            'signature_paths' => $signaturePaths,
            'signature_data_uris' => $signatureDataUris,
            'can_embed_images' => $canEmbedImages,
            'is_public' => $public,
            'company_name' => "Sun's Power MX",
            'share_url' => $shareUrl,
            'pdf_url' => $public ? $publicPdfUrl : route('service-orders.breakdown.client-pdf', $serviceOrder->id),
            'sign_url' => $public ? $publicSignUrl : route('service-orders.breakdown.client-sign', $serviceOrder->id),
            'internal_sign_url' => $public ? null : route('service-orders.breakdown.internal-sign', $serviceOrder->id),
            'internal_signer' => ! $public && $user ? [
                'name' => $user->name,
                'position' => $user->jobPositionLabel(),
            ] : null,
            'order' => [
                'id' => $serviceOrder->id,
                'service_number' => $serviceOrder->service_number,
                'status' => $serviceOrder->status,
                'completion_date' => $serviceOrder->completion_date?->format('d/m/Y H:i'),
                'created_at' => $serviceOrder->created_at?->format('d/m/Y H:i'),
                'client' => $serviceOrder->client ? [
                    'id' => $serviceOrder->client->id,
                    'name' => $serviceOrder->client->name,
                    'contact_name' => $contact?->name,
                    'phone' => $contact?->phone,
                    'tax_id' => $serviceOrder->client->tax_id ?? null,
                    'full_address' => $serviceOrder->client->full_address,
                ] : null,
                'installation_address' => $serviceOrder->full_installation_address,
                'installation_location' => $locationLabel,
                'technician' => $serviceOrder->technician?->name,
                'system_type' => $serviceOrder->system_type,
                'total_capacity' => $serviceOrder->total_capacity,
                'generated_at' => now()->format('d/m/Y H:i'),
            ],
            'breakdown' => $presentation,
            'can_sign_client' => $canSignClient,
            'can_sign_internal' => $canSignInternal,
        ];
    }

    private function signatureLocalPath(ServiceOrderBreakdown $breakdown, string $action): ?string
    {
        try {
            $signature = $breakdown->signature($action);
            if (! $signature || ! $signature->signature_path) {
                return null;
            }

            $path = \Illuminate\Support\Facades\Storage::disk('public')->path($signature->signature_path);
            return $path && file_exists($path) ? $path : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function pending(Request $request)
    {
        $user = Auth::user();
        abort_unless($user && $user->canViewPendingMaterialBreakdowns(), 403, 'No tienes permisos para consultar despieces pendientes.');

        $branchId = session('current_branch_id') ?? $user->branch_id;

        $breakdowns = ServiceOrderBreakdown::query()
            ->where('status', ServiceOrderBreakdown::STATUS_PENDING_CONFIRMATION)
            ->whereHas('serviceOrder', fn ($query) => $query->where('branch_id', $branchId))
            ->with([
                'serviceOrder.client:id,name',
                'serviceOrder.technician:id,name',
                'serviceOrder:id,branch_id,client_id,technician_id,service_number,installation_street,installation_exterior_number,installation_neighborhood,installation_municipality,installation_state',
                'items.product.category',
                'items.product.subcategory',
                'items.product.media',
                'signatures.user',
                'createdBy',
                'confirmedBy',
            ])
            ->orderBy('updated_at', 'desc')
            ->paginate(15)
            ->withQueryString()
            ->through(function (ServiceOrderBreakdown $breakdown) use ($user) {
                return [
                    'id' => $breakdown->id,
                    'service_order_id' => $breakdown->service_order_id,
                    'service_number' => $breakdown->serviceOrder?->service_number,
                    'client_name' => $breakdown->serviceOrder?->client?->name ?? 'Sin cliente',
                    'technician_name' => $breakdown->serviceOrder?->technician?->name,
                    'created_at' => $breakdown->updated_at?->format('d/m/Y H:i'),
                    'presentation' => $breakdown->presentFor($user),
                ];
            });

        return Inertia::render('ServiceOrders/Breakdowns/Pending', [
            'breakdowns' => $breakdowns,
            'can_approve' => $user->isDirectorGeneral(),
        ]);
    }

    private function itemsRules(): array
    {
        return [
            'items' => ['present', 'array'],
            'items.*.product_id' => ['nullable', 'exists:products,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit' => ['required', 'string', 'in:' . ServiceOrderBreakdownItem::UNIT_PIECE . ',' . ServiceOrderBreakdownItem::UNIT_METER],
        ];
    }

    private function replaceItems(ServiceOrderBreakdown $breakdown, array $items, $user = null, string $context = 'Edición de despiece'): void
    {
        $existing = $breakdown->items()
            ->with('product')
            ->whereNotNull('product_id')
            ->get()
            ->keyBy('product_id');

        $preservedUnlinkedItems = $breakdown->items()
            ->whereNull('product_id')
            ->get(['product_id', 'quantity', 'unit'])
            ->map(fn ($item) => [
                'product_id' => null,
                'quantity' => (float) $item->quantity,
                'unit' => $item->unit,
            ])
            ->all();

        $incoming = [];
        foreach ($items as $item) {
            if (empty($item['product_id'])) {
                continue;
            }
            if (isset($incoming[$item['product_id']])) {
                continue;
            }
            $incoming[$item['product_id']] = [
                'quantity' => (float) $item['quantity'],
                'unit' => $item['unit'],
            ];
        }

        $productIds = array_values(array_unique(array_merge(
            $existing->keys()->map(fn ($id) => (int) $id)->all(),
            array_map('intval', array_keys($incoming))
        )));

        $products = Product::withTrashed()->whereIn('id', $productIds)->get()->keyBy('id');
        $userId = $user?->id ?? Auth::id();

        foreach ($existing->keys()->map(fn ($id) => (int) $id) as $productId) {
            $oldItem = $existing->get($productId);
            $product = $products->get($productId) ?? $oldItem->product;
            if (! isset($incoming[$productId])) {
                ServiceOrderMaterialLog::create([
                    'service_order_id' => $breakdown->service_order_id,
                    'service_order_breakdown_id' => $breakdown->id,
                    'product_id' => $productId,
                    'product_name' => $product?->name ?? 'Producto eliminado',
                    'product_sku' => $product?->sku ?? null,
                    'action' => ServiceOrderMaterialLog::ACTION_REMOVED,
                    'previous_quantity' => $oldItem->quantity,
                    'previous_unit' => $oldItem->unit,
                    'user_id' => $userId,
                    'context' => $context,
                ]);
            }
        }

        foreach ($incoming as $productId => $newItem) {
            $product = $products->get($productId);
            if (! $existing->has($productId)) {
                ServiceOrderMaterialLog::create([
                    'service_order_id' => $breakdown->service_order_id,
                    'service_order_breakdown_id' => $breakdown->id,
                    'product_id' => $productId,
                    'product_name' => $product?->name ?? 'Producto',
                    'product_sku' => $product?->sku ?? null,
                    'action' => ServiceOrderMaterialLog::ACTION_ADDED,
                    'new_quantity' => $newItem['quantity'],
                    'new_unit' => $newItem['unit'],
                    'user_id' => $userId,
                    'context' => $context,
                ]);
                continue;
            }

            $oldItem = $existing->get($productId);
            if ((float) $oldItem->quantity !== (float) $newItem['quantity'] || $oldItem->unit !== $newItem['unit']) {
                ServiceOrderMaterialLog::create([
                    'service_order_id' => $breakdown->service_order_id,
                    'service_order_breakdown_id' => $breakdown->id,
                    'product_id' => $productId,
                    'product_name' => $product?->name ?? $oldItem->product?->name ?? 'Producto',
                    'product_sku' => $product?->sku ?? $oldItem->product?->sku ?? null,
                    'action' => ServiceOrderMaterialLog::ACTION_UPDATED,
                    'previous_quantity' => $oldItem->quantity,
                    'new_quantity' => $newItem['quantity'],
                    'previous_unit' => $oldItem->unit,
                    'new_unit' => $newItem['unit'],
                    'user_id' => $userId,
                    'context' => $context,
                ]);
            }
        }

        $breakdown->items()->delete();

        foreach ($incoming as $productId => $newItem) {
            $breakdown->items()->create([
                'product_id' => $productId,
                'quantity' => $newItem['quantity'],
                'unit' => $newItem['unit'],
            ]);
        }

        foreach ($preservedUnlinkedItems as $item) {
            $breakdown->items()->create($item);
        }
    }

    private function guardBranch(ServiceOrder $serviceOrder): void
    {
        $branchId = session('current_branch_id') ?? Auth::user()->branch_id;
        abort_if((int) $serviceOrder->branch_id !== (int) $branchId, 403, 'No tienes permiso en esta sucursal.');
    }

    private function createSignature(
        ServiceOrderBreakdown $breakdown,
        $user,
        string $action,
        array $decoded,
        ?string $notes = null,
        ?string $signerName = null,
        ?string $position = null,
        ?array $meta = null
    ): ServiceOrderBreakdownSignature {
        $path = 'service-order-breakdowns/signatures/'
            . $action . '-' . $breakdown->id . '-' . Str::random(16) . '.' . $decoded['ext'];

        Storage::disk('public')->put($path, $decoded['binary']);

        return $breakdown->signatures()->create([
            'user_id' => $user?->id,
            'action' => $action,
            'signer_name' => $signerName,
            'position' => $position ?: $user?->jobPositionLabel(),
            'signature_path' => $path,
            'signed_at' => now(),
            'notes' => $notes,
            'meta' => $meta ?: null,
        ]);
    }

    private function deleteSignatureFile(ServiceOrderBreakdownSignature $signature): void
    {
        if ($signature->signature_path) {
            Storage::disk('public')->delete($signature->signature_path);
        }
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
