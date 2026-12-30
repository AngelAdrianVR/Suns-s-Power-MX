<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Client;
use App\Models\Product;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderBreakdown;
use App\Models\ServiceOrderBreakdownSignature;
use App\Models\ServiceOrderMaterialLog;
use App\Models\Subcategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ServiceOrderBreakdownTest extends TestCase
{
    use RefreshDatabase;

    private const PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    private function signature(): string
    {
        return 'data:image/png;base64,' . self::PNG_BASE64;
    }

    private function makeRole(string $name): Role
    {
        $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $role;
    }

    private function makePermission(string $name)
    {
        $permission = \Spatie\Permission\Models\Permission::firstOrCreate(
            ['name' => $name, 'guard_name' => 'web'],
            ['description' => $name, 'module' => 'Órdenes de servicio']
        );
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $permission;
    }

    private function makeScenario(): array
    {
        $branch = Branch::firstOrCreate(['name' => 'Matriz Test'], ['is_active' => true]);

        $create = $this->makePermission('service_orders.breakdowns.create');
        $sign = $this->makePermission('service_orders.breakdowns.sign');
        $approve = $this->makePermission('service_orders.breakdowns.approve');
        $viewPending = $this->makePermission('service_orders.breakdowns.view_pending');
        $correct = $this->makePermission('service_orders.breakdowns.correct');
        $viewCosts = $this->makePermission('products.view_costs');

        $technicianRole = $this->makeRole('Técnico Instalador');
        $technicianRole->givePermissionTo([$create, $sign]);

        $operationsRole = $this->makeRole('Gerente de Operaciones');
        $operationsRole->givePermissionTo([$create, $sign, $approve, $viewPending, $correct]);

        $commercialRole = $this->makeRole('Gerente Comercial');
        $commercialRole->givePermissionTo([$create, $sign, $viewPending, $viewCosts]);

        $directorRole = $this->makeRole('Director General');
        $directorRole->givePermissionTo([$create, $sign, $approve, $viewPending, $correct, $viewCosts]);

        $technician = User::factory()->create(['branch_id' => $branch->id, 'name' => 'Técnico Campo']);
        $technician->assignRole($technicianRole);

        $operations = User::factory()->create(['branch_id' => $branch->id, 'name' => 'Gerente Operaciones']);
        $operations->assignRole($operationsRole);

        $commercial = User::factory()->create(['branch_id' => $branch->id, 'name' => 'Gerente Comercial']);
        $commercial->assignRole($commercialRole);

        $director = User::factory()->create(['branch_id' => $branch->id, 'name' => 'Director General']);
        $director->assignRole($directorRole);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $client = Client::create([
            'branch_id' => $branch->id,
            'name' => 'Cliente Prueba Despiece',
            'tax_id' => 'XAXX010101000',
        ]);

        $order = ServiceOrder::create([
            'branch_id' => $branch->id,
            'client_id' => $client->id,
            'technician_id' => $technician->id,
            'status' => 'En Proceso',
            'total_amount' => 10000,
        ]);

        $category = Category::create(['name' => 'Instalación eléctrica']);
        $subcategory = Subcategory::create(['category_id' => $category->id, 'name' => 'Conductor DC']);
        $product = Product::create([
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'sku' => 'CABLE-DC-10',
            'name' => 'Cable DC 10 AWG',
            'purchase_price' => 25.50,
            'sale_price' => 40,
        ]);

        return [$branch, $technician, $operations, $commercial, $director, $order, $product];
    }

    public function test_technician_breakdown_requires_management_confirmation_and_respects_cost_visibility(): void
    {
        Storage::fake('public');
        [$branch, $technician, $operations, $commercial, $director, $order, $product] = $this->makeScenario();

        $submit = $this->actingAs($technician)->post(route('service-orders.breakdown.submit', $order), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 12.5, 'unit' => 'metro'],
            ],
            'signature' => $this->signature(),
        ]);

        $submit->assertRedirect();

        $breakdown = ServiceOrderBreakdown::firstOrFail();
        $this->assertSame(ServiceOrderBreakdown::STATUS_PENDING_CONFIRMATION, $breakdown->status);
        $this->assertSame($technician->id, $breakdown->created_by);
        $this->assertDatabaseHas('service_order_breakdown_items', [
            'service_order_breakdown_id' => $breakdown->id,
            'product_id' => $product->id,
            'unit' => 'metro',
        ]);
        $this->assertDatabaseHas('service_order_breakdown_signatures', [
            'service_order_breakdown_id' => $breakdown->id,
            'action' => ServiceOrderBreakdownSignature::ACTION_ELABORATION,
        ]);

        // Solo Gerencia puede consultar la lista de pendientes.
        $this->actingAs($technician)->get(route('service-orders.breakdowns.pending'))->assertForbidden();
        $this->actingAs($operations)
            ->get(route('service-orders.breakdowns.pending'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('ServiceOrders/Breakdowns/Pending')
                ->has('breakdowns.data', 1)
                ->where('can_approve', false)
            );
        $this->actingAs($commercial)
            ->get(route('service-orders.breakdowns.pending'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('ServiceOrders/Breakdowns/Pending')
                ->where('can_approve', false)
            );
        $this->actingAs($director)
            ->get(route('service-orders.breakdowns.pending'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('ServiceOrders/Breakdowns/Pending')
                ->has('breakdowns.data', 1)
                ->where('can_approve', true)
            );

        $breakdown->load(['items.product.category', 'items.product.subcategory', 'items.product.media', 'signatures.user', 'createdBy', 'confirmedBy']);

        // Operaciones no ve costos.
        $operationsPresentation = $breakdown->presentFor($operations);
        $this->assertNull($operationsPresentation['total_cost']);
        $this->assertArrayNotHasKey('purchase_price', $operationsPresentation['items'][0]);

        // Gerente Comercial y Director General sí ven costos.
        $this->assertNotNull($breakdown->presentFor($commercial)['total_cost']);
        $this->assertNotNull($breakdown->presentFor($director)['total_cost']);

        // Gerencia puede corregir la lista del técnico y su corrección queda firmada por él, no por el técnico.
        $correct = $this->actingAs($operations)->post(route('service-orders.breakdown.correct', $order), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 10, 'unit' => 'metro'],
            ],
            'signature' => $this->signature(),
            'notes' => 'Cantidad corregida en sitio',
        ]);
        $correct->assertRedirect();

        $breakdown->refresh();
        $this->assertSame(ServiceOrderBreakdown::STATUS_PENDING_CONFIRMATION, $breakdown->status);
        $this->assertDatabaseHas('service_order_breakdown_signatures', [
            'service_order_breakdown_id' => $breakdown->id,
            'action' => ServiceOrderBreakdownSignature::ACTION_CORRECTION,
            'user_id' => $operations->id,
        ]);
        $this->assertEquals(10, (float) $breakdown->items()->first()->quantity);

        // Gerente Comercial puede consultar, pero no aprobar.
        $this->actingAs($commercial)->post(route('service-orders.breakdown.confirm', $order), [
            'signature' => $this->signature(),
        ])->assertForbidden();

        // Gerente de Operaciones tampoco puede aprobar: solo el Director General firma la aprobación.
        $this->actingAs($operations)->post(route('service-orders.breakdown.confirm', $order), [
            'signature' => $this->signature(),
        ])->assertForbidden();

        // Director General aprueba con firma.
        $confirm = $this->actingAs($director)->post(route('service-orders.breakdown.confirm', $order), [
            'signature' => $this->signature(),
            'notes' => 'Revisado sin observaciones',
        ]);
        $confirm->assertRedirect();

        $breakdown->refresh();
        $this->assertSame(ServiceOrderBreakdown::STATUS_CONFIRMED, $breakdown->status);
        $this->assertSame($director->id, $breakdown->confirmed_by);
        $this->assertDatabaseHas('service_order_breakdown_signatures', [
            'service_order_breakdown_id' => $breakdown->id,
            'action' => ServiceOrderBreakdownSignature::ACTION_CONFIRMATION,
            'user_id' => $director->id,
        ]);

        // Un despiece terminado solo puede ser modificado por el Director General.
        $this->actingAs($operations)->post(route('service-orders.breakdown.correct', $order), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 9, 'unit' => 'metro'],
            ],
            'signature' => $this->signature(),
        ])->assertForbidden();

        $this->actingAs($director)->post(route('service-orders.breakdown.correct', $order), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 9, 'unit' => 'metro'],
            ],
            'signature' => $this->signature(),
        ])->assertRedirect();

        $this->assertDatabaseHas('service_order_breakdown_signatures', [
            'service_order_breakdown_id' => $breakdown->id,
            'action' => ServiceOrderBreakdownSignature::ACTION_CORRECTION,
            'user_id' => $director->id,
        ]);

        // La vista interna (con login) es para firma interna; el cliente firma con el enlace público con token.
        $this->actingAs($technician)
            ->get(route('service-orders.breakdown.client-format', $order))
            ->assertInertia(fn (Assert $page) => $page
                ->component('ServiceOrders/BreakdownClientFormat')
                ->where('can_sign_internal', true)
                ->where('can_sign_client', false)
                ->where('breakdown.is_confirmed', true)
            );

        auth()->logout();
        $clientSign = $this->post(route('public.service-orders.breakdown.client-sign', [$order->id, $breakdown->public_token]), [
            'client_signer_name' => 'Nombre Cliente',
            'signature' => $this->signature(),
        ]);
        $clientSign->assertRedirect();

        $this->assertDatabaseHas('service_order_breakdown_signatures', [
            'service_order_breakdown_id' => $breakdown->id,
            'action' => ServiceOrderBreakdownSignature::ACTION_CLIENT,
            'signer_name' => 'Nombre Cliente',
        ]);
    }

    public function test_management_role_submission_requires_director_approval_and_notifies_directors(): void
    {
        Storage::fake('public');
        [$branch, $technician, $operations, $commercial, $director, $order, $product] = $this->makeScenario();

        $submit = $this->actingAs($operations)->post(route('service-orders.breakdown.submit', $order), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 3, 'unit' => 'pieza'],
            ],
            'signature' => $this->signature(),
        ]);

        $submit->assertRedirect();

        $breakdown = ServiceOrderBreakdown::firstOrFail();
        $this->assertSame(ServiceOrderBreakdown::STATUS_PENDING_CONFIRMATION, $breakdown->status);
        $this->assertNull($breakdown->confirmed_by);
        $this->assertNull($breakdown->confirmed_at);

        // El Director General recibe la notificación para firmar el despiece.
        $this->assertCount(1, $director->fresh()->unreadNotifications);
        $notification = $director->fresh()->unreadNotifications->first();
        $this->assertSame('breakdown_approval', $notification->data['type']);
        $this->assertSame($breakdown->id, $notification->data['breakdown_id']);
        $this->assertStringContainsString('tab=items', $notification->data['url']);

        // El formato del cliente no puede generarse antes de la firma del Director General.
        $this->actingAs($operations)
            ->get(route('service-orders.breakdown.client-format', $order))
            ->assertRedirect();

        // El Director General aprueba y firma el despiece.
        $this->actingAs($director)->post(route('service-orders.breakdown.confirm', $order), [
            'signature' => $this->signature(),
        ])->assertRedirect();

        $breakdown->refresh();
        $this->assertSame(ServiceOrderBreakdown::STATUS_CONFIRMED, $breakdown->status);
        $this->assertSame($director->id, $breakdown->confirmed_by);
        $this->assertNotNull($breakdown->confirmed_at);
    }

    public function test_client_conformity_format_records_observations_and_generates_pdf(): void
    {
        Storage::fake('public');
        [$branch, $technician, $operations, $commercial, $director, $order, $product] = $this->makeScenario();

        $this->actingAs($operations)->post(route('service-orders.breakdown.submit', $order), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 15, 'unit' => 'metro'],
            ],
            'signature' => $this->signature(),
        ])->assertRedirect();

        $breakdown = ServiceOrderBreakdown::firstOrFail();
        $this->actingAs($director)->post(route('service-orders.breakdown.confirm', $order), [
            'signature' => $this->signature(),
        ])->assertRedirect();
        auth()->logout();

        $this->post(route('public.service-orders.breakdown.client-sign', [$order->id, $breakdown->public_token]), [
            'client_signer_name' => 'Cliente Con Observaciones',
            'client_notes' => 'Revisar inclinación de paneles',
            'no_observations' => false,
            'signature' => $this->signature(),
        ])->assertRedirect();

        $signature = ServiceOrderBreakdownSignature::where('action', ServiceOrderBreakdownSignature::ACTION_CLIENT)->firstOrFail();
        $this->assertSame('Revisar inclinación de paneles', $signature->notes);
        $this->assertFalse((bool) ($signature->meta['no_observations'] ?? false));

        $this->actingAs($operations)
            ->get(route('service-orders.breakdown.client-format', $order))
            ->assertInertia(fn (Assert $page) => $page
                ->where('can_sign_client', false)
                ->where('breakdown.client_signature.notes', 'Revisar inclinación de paneles')
                ->where('breakdown.client_signature.no_observations', false)
            );

        $pdf = $this->actingAs($operations)->get(route('service-orders.breakdown.client-pdf', $order));
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('content-type'));
    }

    public function test_client_conformity_format_marks_no_observations(): void
    {
        Storage::fake('public');
        [$branch, $technician, $operations, $commercial, $director, $order, $product] = $this->makeScenario();

        $this->actingAs($operations)->post(route('service-orders.breakdown.submit', $order), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2, 'unit' => 'pieza'],
            ],
            'signature' => $this->signature(),
        ])->assertRedirect();

        $breakdown = ServiceOrderBreakdown::firstOrFail();
        $this->actingAs($director)->post(route('service-orders.breakdown.confirm', $order), [
            'signature' => $this->signature(),
        ])->assertRedirect();
        auth()->logout();

        $this->post(route('public.service-orders.breakdown.client-sign', [$order->id, $breakdown->public_token]), [
            'client_signer_name' => 'Cliente Sin Observaciones',
            'client_notes' => 'No debe guardarse',
            'no_observations' => true,
            'signature' => $this->signature(),
        ])->assertRedirect();

        $signature = ServiceOrderBreakdownSignature::where('action', ServiceOrderBreakdownSignature::ACTION_CLIENT)->firstOrFail();
        $this->assertNull($signature->notes);
        $this->assertTrue((bool) ($signature->meta['no_observations'] ?? false));

        $this->actingAs($operations)
            ->get(route('service-orders.breakdown.client-format', $order))
            ->assertInertia(fn (Assert $page) => $page
                ->where('breakdown.client_signature.no_observations', true)
                ->where('breakdown.client_signature.notes', null)
            );
    }

    public function test_client_conformity_format_is_public_with_token_and_hides_evidences(): void
    {
        Storage::fake('public');
        [$branch, $technician, $operations, $commercial, $director, $order, $product] = $this->makeScenario();

        $this->actingAs($operations)->post(route('service-orders.breakdown.submit', $order), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 4, 'unit' => 'pieza'],
            ],
            'signature' => $this->signature(),
        ])->assertRedirect();

        $breakdown = ServiceOrderBreakdown::firstOrFail();
        $this->actingAs($director)->post(route('service-orders.breakdown.confirm', $order), [
            'signature' => $this->signature(),
        ])->assertRedirect();
        $this->assertNotEmpty($breakdown->public_token);

        $publicUrl = route('public.service-orders.breakdown.client-format', [$order->id, $breakdown->public_token]);
        $publicPdfUrl = route('public.service-orders.breakdown.client-pdf', [$order->id, $breakdown->public_token]);
        $publicSignUrl = route('public.service-orders.breakdown.client-sign', [$order->id, $breakdown->public_token]);

        $this->actingAs($operations)
            ->get(route('service-orders.breakdown.client-format', $order))
            ->assertInertia(fn (Assert $page) => $page
                ->where('share_url', $publicUrl)
                ->where('pdf_url', route('service-orders.breakdown.client-pdf', $order))
                ->where('can_sign_client', false)
                ->where('can_sign_internal', true)
                ->missing('evidences')
                ->missing('order_media')
            );

        auth()->logout();

        $this->get($publicUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('ServiceOrders/BreakdownClientFormat')
                ->where('is_public', true)
                ->where('can_sign_client', true)
                ->where('can_sign_internal', false)
                ->where('sign_url', $publicSignUrl)
                ->where('share_url', $publicUrl)
                ->where('pdf_url', $publicPdfUrl)
                ->missing('evidences')
            );

        $this->get(route('public.service-orders.breakdown.client-format', [$order->id, 'token-incorrecto']))
            ->assertNotFound();
        $this->get(route('public.service-orders.breakdown.client-pdf', [$order->id, 'token-incorrecto']))
            ->assertNotFound();
        $this->post(route('public.service-orders.breakdown.client-sign', [$order->id, 'token-incorrecto']), [
            'client_signer_name' => 'Cliente',
            'signature' => $this->signature(),
        ])->assertNotFound();
        $this->get($publicPdfUrl)->assertOk();
    }

    public function test_internal_format_view_requires_login_and_records_internal_signature(): void
    {
        Storage::fake('public');
        [$branch, $technician, $operations, $commercial, $director, $order, $product] = $this->makeScenario();

        $this->actingAs($operations)->post(route('service-orders.breakdown.submit', $order), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'unit' => 'pieza'],
            ],
            'signature' => $this->signature(),
        ])->assertRedirect();

        $breakdown = ServiceOrderBreakdown::firstOrFail();
        $this->actingAs($director)->post(route('service-orders.breakdown.confirm', $order), [
            'signature' => $this->signature(),
        ])->assertRedirect();

        $this->actingAs($operations)
            ->get(route('service-orders.breakdown.client-format', $order))
            ->assertInertia(fn (Assert $page) => $page
                ->component('ServiceOrders/BreakdownClientFormat')
                ->where('is_public', false)
                ->where('can_sign_client', false)
                ->where('can_sign_internal', true)
                ->where('internal_signer.name', $operations->name)
            );

        $this->actingAs($operations)->post(route('service-orders.breakdown.internal-sign', $order), [
            'signature' => $this->signature(),
        ])->assertRedirect();

        $this->assertDatabaseHas('service_order_breakdown_signatures', [
            'service_order_breakdown_id' => $breakdown->id,
            'action' => ServiceOrderBreakdownSignature::ACTION_INTERNAL,
            'user_id' => $operations->id,
        ]);

        $this->actingAs($operations)
            ->get(route('service-orders.breakdown.client-format', $order))
            ->assertInertia(fn (Assert $page) => $page
                ->where('can_sign_internal', false)
                ->where('breakdown.internal_signature.user_name', $operations->name)
            );
    }

    public function test_management_and_operations_can_edit_breakdown_items_and_changes_are_logged(): void
    {
        Storage::fake('public');
        [$branch, $technician, $operations, $commercial, $director, $order, $product] = $this->makeScenario();

        $secondProduct = Product::create([
            'category_id' => $product->category_id,
            'subcategory_id' => $product->subcategory_id,
            'sku' => 'TABLERO-DC-1',
            'name' => 'Tablero DC',
            'purchase_price' => 150,
            'sale_price' => 200,
        ]);

        $this->actingAs($operations)->post(route('service-orders.breakdown.submit', $order), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 5, 'unit' => 'metro'],
            ],
            'signature' => $this->signature(),
        ])->assertRedirect();

        $breakdown = ServiceOrderBreakdown::firstOrFail();
        $this->assertSame(ServiceOrderBreakdown::STATUS_PENDING_CONFIRMATION, $breakdown->status);

        $this->actingAs($director)->post(route('service-orders.breakdown.confirm', $order), [
            'signature' => $this->signature(),
        ])->assertRedirect();

        $breakdown->refresh();
        $this->assertSame(ServiceOrderBreakdown::STATUS_CONFIRMED, $breakdown->status);

        $this->assertTrue($breakdown->presentFor($commercial)['can']['manage_items']);
        $this->assertTrue($breakdown->presentFor($operations)['can']['manage_items']);
        $this->assertTrue($breakdown->presentFor($director)['can']['manage_items']);
        $this->assertFalse($breakdown->presentFor($technician)['can']['manage_items']);

        // Gerente Comercial edita cantidad y agrega un material después de confirmado.
        $this->actingAs($commercial)->put(route('service-orders.breakdown.save', $order), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 7.5, 'unit' => 'metro'],
                ['product_id' => $secondProduct->id, 'quantity' => 2, 'unit' => 'pieza'],
            ],
        ])->assertRedirect();

        $breakdown->refresh();
        $this->assertSame(ServiceOrderBreakdown::STATUS_CONFIRMED, $breakdown->status);
        $this->assertDatabaseHas('service_order_breakdown_items', [
            'service_order_breakdown_id' => $breakdown->id,
            'product_id' => $product->id,
            'quantity' => 7.50,
        ]);
        $this->assertDatabaseHas('service_order_material_logs', [
            'service_order_breakdown_id' => $breakdown->id,
            'product_id' => $product->id,
            'action' => ServiceOrderMaterialLog::ACTION_UPDATED,
            'previous_quantity' => 5.00,
            'new_quantity' => 7.50,
            'user_id' => $commercial->id,
        ]);
        $this->assertDatabaseHas('service_order_material_logs', [
            'service_order_breakdown_id' => $breakdown->id,
            'product_id' => $secondProduct->id,
            'action' => ServiceOrderMaterialLog::ACTION_ADDED,
            'new_quantity' => 2.00,
            'user_id' => $commercial->id,
        ]);

        // Gerente de Operaciones elimina un material.
        $this->actingAs($operations)->put(route('service-orders.breakdown.save', $order), [
            'items' => [
                ['product_id' => $secondProduct->id, 'quantity' => 2, 'unit' => 'pieza'],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('service_order_material_logs', [
            'service_order_breakdown_id' => $breakdown->id,
            'product_id' => $product->id,
            'action' => ServiceOrderMaterialLog::ACTION_REMOVED,
            'previous_quantity' => 7.50,
            'user_id' => $operations->id,
        ]);

        // Director General también puede editar la cantidad.
        $this->actingAs($director)->put(route('service-orders.breakdown.save', $order), [
            'items' => [
                ['product_id' => $secondProduct->id, 'quantity' => 3, 'unit' => 'pieza'],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('service_order_material_logs', [
            'service_order_breakdown_id' => $breakdown->id,
            'product_id' => $secondProduct->id,
            'action' => ServiceOrderMaterialLog::ACTION_UPDATED,
            'previous_quantity' => 2.00,
            'new_quantity' => 3.00,
            'user_id' => $director->id,
        ]);

        $this->actingAs($director)
            ->get(route('service-orders.show', $order))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('ServiceOrders/Show')
                ->where('material_history.0.user_name', $director->name)
                ->where('material_history.0.action', ServiceOrderMaterialLog::ACTION_UPDATED)
                ->where('material_history.0.product_name', $secondProduct->name)
            );
    }

    public function test_products_can_be_organized_into_category_and_subcategory(): void
    {
        [$branch, $technician, $operations, $commercial, $director, $order, $product] = $this->makeScenario();

        $productsEditPermission = \Spatie\Permission\Models\Permission::firstOrCreate(
            ['name' => 'products.edit', 'guard_name' => 'web'],
            ['description' => 'Editar productos', 'module' => 'Productos']
        );
        $commercial->givePermissionTo($productsEditPermission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $category = Category::create(['name' => 'Baterías']);
        $subcategory = Subcategory::create(['category_id' => $category->id, 'name' => 'Litio']);

        $response = $this->actingAs($commercial)->postJson(route('products.organize_assign'), [
            'product_ids' => [$product->id],
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
        ]);

        $response->assertOk()->assertJsonPath('success', true);
        $product->refresh();
        $this->assertSame($category->id, $product->category_id);
        $this->assertSame($subcategory->id, $product->subcategory_id);

        // También se puede organizar un producto solo en la categoría, sin subcategoría.
        $categoryOnly = $this->actingAs($commercial)->postJson(route('products.organize_assign'), [
            'product_ids' => [$product->id],
            'category_id' => $category->id,
            'subcategory_id' => null,
        ]);

        $categoryOnly->assertOk()->assertJsonPath('success', true);
        $product->refresh();
        $this->assertSame($category->id, $product->category_id);
        $this->assertNull($product->subcategory_id);

        $this->actingAs($technician)->postJson(route('products.organize_assign'), [
            'product_ids' => [$product->id],
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
        ])->assertForbidden();
    }
}
