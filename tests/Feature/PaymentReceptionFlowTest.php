<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Client;
use App\Models\Payment;
use App\Models\PaymentInstallment;
use App\Models\PaymentReception;
use App\Models\PaymentReceptionSignature;
use App\Models\ServiceOrder;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PaymentReceptionFlowTest extends TestCase
{
    use RefreshDatabase;

    // PNG de 1x1 válido para la firma y la foto de prueba.
    private const PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();

        // La tabla portal_payments vive en la base del portal; en pruebas SQLite
        // se crea una versión mínima para satisfacer la llave foránea de payments.
        if (! Schema::hasTable('portal_payments')) {
            Schema::create('portal_payments', function (Blueprint $table) {
                $table->id();
            });
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function signature(): string
    {
        return 'data:image/png;base64,'.self::PNG_BASE64;
    }

    private function makeRole(string $name): Role
    {
        $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $role;
    }

    private function makeScenario(): array
    {
        $branch = Branch::firstOrCreate(['name' => 'Matriz Test'], ['is_active' => true]);

        $receiver = User::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Técnico Campo',
        ]);
        $receiver->assignRole($this->makeRole('Técnico instalador'));

        $commercial = User::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Gerente Comercial Uno',
        ]);
        $commercial->assignRole($this->makeRole('Gerente Comercial'));

        $operations = User::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Gerente Operaciones Uno',
        ]);
        $operations->assignRole($this->makeRole('Gerente de Operaciones'));

        $director = User::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Director General Uno',
        ]);
        $director->assignRole($this->makeRole('Director General'));

        $confirmPermission = Permission::firstOrCreate(
            ['name' => 'collection.confirm_receptions', 'guard_name' => 'web'],
            ['description' => 'Confirmar recepciones de pago', 'module' => 'Cobranza']
        );
        $viewPermission = Permission::firstOrCreate(
            ['name' => 'collection.view_payment_confirmations', 'guard_name' => 'web'],
            ['description' => 'Ver todas las confirmaciones de pago', 'module' => 'Cobranza']
        );

        $commercial->givePermissionTo([$confirmPermission, $viewPermission]);
        $operations->givePermissionTo([$confirmPermission, $viewPermission]);
        $director->givePermissionTo($viewPermission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $client = Client::create([
            'branch_id' => $branch->id,
            'name' => 'Cliente Efectivo',
            'tax_id' => 'XAXX010101000',
        ]);

        $client->contacts()->create([
            'branch_id' => $branch->id,
            'name' => 'Contacto Principal',
            'phone' => '3312345678',
            'email' => 'cliente@example.com',
            'is_primary' => true,
        ]);

        $order = ServiceOrder::create([
            'branch_id' => $branch->id,
            'client_id' => $client->id,
            'sales_rep_id' => $receiver->id,
            'status' => 'Aceptado',
            'total_amount' => 1500,
            'payment_method' => 'Contado',
        ]);

        return [$branch, $receiver, $commercial, $operations, $director, $client, $order];
    }

    private function registerReception(User $receiver, ServiceOrder $order, array $overrides = [])
    {
        return $this->actingAs($receiver)->postJson(route('payment-receptions.store'), array_merge([
            'service_order_id' => $order->id,
            'amount' => 500,
            'signature' => $this->signature(),
            'photo' => UploadedFile::fake()->createWithContent('efectivo.png', base64_decode(self::PNG_BASE64)),
        ], $overrides));
    }

    private function managementSign(User $user, PaymentReception $reception, bool $matches, array $extra = [])
    {
        return $this->actingAs($user)->postJson(route('payment-receptions.gerencia-confirm', $reception), array_merge([
            'amount_matches' => $matches,
            'signature' => $this->signature(),
        ], $extra));
    }

    public function test_cash_reception_confirms_with_one_manager_signature_then_director(): void
    {
        Storage::fake('public');
        [$branch, $receiver, $commercial, $operations, $director, $client, $order] = $this->makeScenario();

        $response = $this->actingAs($receiver)->postJson(route('payment-receptions.store'), [
            'service_order_id' => $order->id,
            'amount' => 500,
            'notes' => 'Pago de prueba',
            'signature' => $this->signature(),
            'photo' => UploadedFile::fake()->createWithContent('pago.png', base64_decode(self::PNG_BASE64)),
        ]);

        $response->assertCreated()
            ->assertJsonPath('payment_reception.status', PaymentReception::STATUS_RECEIVED)
            ->assertJsonPath('payment_reception.service_order_id', $order->id)
            ->assertJsonPath('payment_reception.confirmation_status', 'pending')
            ->assertJsonPath('payment_reception.confirmation_status_label', 'Pendiente por confirmar')
            ->assertJsonPath('payment_reception.can.cancel', true)
            ->assertJsonPath('payment_reception.received_by.position', 'Técnico instalador')
            ->assertJsonPath('payment_reception.next_step', 'Confirmación de Gerencia (Gerente Comercial o Gerente de Operaciones)');

        $reception = PaymentReception::firstOrFail();

        $this->assertSame($branch->id, $reception->branch_id);
        $this->assertSame($client->id, $reception->client_id);
        $this->assertSame($receiver->id, $reception->received_by);
        $this->assertNotNull($reception->photo_path);
        Storage::disk('public')->assertExists($reception->photo_path);

        // El pago aún no se registra: no se refleja en saldo/estado de cuenta hasta que Gerencia confirme.
        $this->assertDatabaseCount('payments', 0);
        $this->assertNull($reception->payment_id);

        // Alertas por rol: Gerencia (Comercial u Operaciones) sí; Director General todavía no.
        $this->assertSame(1, PaymentReception::countPendingForUser($commercial));
        $this->assertSame(1, PaymentReception::countPendingForUser($operations));
        $this->assertSame(0, PaymentReception::countPendingForUser($director));
        $this->assertSame(0, PaymentReception::countPendingForUser($receiver));

        // El receptor y el Director General no pueden firmar la confirmación de Gerencia.
        $this->managementSign($receiver, $reception, true)->assertForbidden();
        $this->managementSign($director, $reception, true)->assertForbidden();

        // Basta una firma de Gerencia (Gerente Comercial) para pasar a Dirección.
        $this->managementSign($commercial, $reception, true, ['notes' => 'Monto verificado en caja.'])
            ->assertOk()
            ->assertJsonPath('payment_reception.status', PaymentReception::STATUS_PENDING_CONFIRMATION)
            ->assertJsonPath('payment_reception.next_step', 'Confirmar recibido · Director General');

        $reception->refresh();

        // Al confirmar Gerencia el pago se registra y surte efecto.
        $this->assertDatabaseCount('payments', 1);
        $this->assertNotNull($reception->payment_id);
        $payment = Payment::firstOrFail();
        $this->assertSame($reception->payment_id, $payment->id);
        $this->assertSame($client->id, $payment->client_id);
        $this->assertSame($order->id, $payment->service_order_id);
        $this->assertEquals(500, (float) $payment->amount);
        $this->assertSame('Efectivo', $payment->method);
        // Las notas no contienen estatus de confirmación (solo las notas del usuario).
        $this->assertSame('Pago de prueba', $payment->notes);
        $this->assertTrue($payment->hasMedia('receipts'));

        $this->assertSame(0, PaymentReception::countPendingForUser($commercial));
        $this->assertSame(0, PaymentReception::countPendingForUser($operations));
        $this->assertSame(1, PaymentReception::countPendingForUser($director));

        // Ya no se requiere la firma del otro gerente.
        $this->managementSign($operations, $reception, true)->assertStatus(422);
        $this->managementSign($commercial, $reception, true)->assertStatus(422);

        // Gerencia no puede confirmar el recibido final.
        $this->actingAs($commercial)
            ->postJson(route('payment-receptions.confirm', $reception), ['signature' => $this->signature()])
            ->assertForbidden();

        $this->actingAs($director)
            ->postJson(route('payment-receptions.confirm', $reception), ['signature' => $this->signature()])
            ->assertOk()
            ->assertJsonPath('payment_reception.status', PaymentReception::STATUS_CONFIRMED);

        $reception->refresh();

        $this->assertSame(PaymentReception::STATUS_CONFIRMED, $reception->status);
        $this->assertSame($director->id, $reception->confirmed_by);
        $this->assertNotNull($reception->confirmed_at);
        $this->assertSame(0, PaymentReception::countPendingForUser($director));

        // Sigue siendo el mismo pago y sus notas no cambian.
        $this->assertDatabaseCount('payments', 1);
        $this->assertSame('Pago de prueba', $payment->fresh()->notes);

        $this->assertSame(
            [
                PaymentReceptionSignature::ACTION_RECEPTION,
                PaymentReceptionSignature::ACTION_GERENCIA_COMERCIAL,
                PaymentReceptionSignature::ACTION_CONFIRMATION,
            ],
            $reception->signatures()->pluck('action')->all()
        );

        $this->assertSame(
            ['Técnico instalador', 'Gerente Comercial', 'Director General'],
            $reception->signatures()->orderBy('id')->pluck('position')->all()
        );
    }

    public function test_mismatched_amount_creates_irregularity_and_director_general_resolves_and_confirms(): void
    {
        Storage::fake('public');
        [$branch, $receiver, $commercial, $operations, $director, $client, $order] = $this->makeScenario();

        $this->registerReception($receiver, $order)->assertCreated();
        $reception = PaymentReception::firstOrFail();

        Carbon::setTestNow(Carbon::parse('2026-12-21 10:30:00'));

        $this->managementSign($commercial, $reception, false, [
            'notes' => 'Faltaron $100 respecto al monto registrado.',
        ])
            ->assertOk()
            ->assertJsonPath('payment_reception.status', PaymentReception::STATUS_IRREGULARITY)
            ->assertJsonPath('payment_reception.amount_matches', false);

        $reception->refresh();
        $this->assertSame(PaymentReception::STATUS_IRREGULARITY, $reception->status);
        $this->assertNotNull($reception->irregularity_registered_at);
        $this->assertSame('2026-12-21 10:30:00', $reception->irregularity_registered_at->format('Y-m-d H:i:s'));
        $this->assertStringContainsString('Faltaron $100', $reception->irregularity_note);

        // Gerencia reportó que el monto no coincide: el pago todavía no se registra.
        $this->assertDatabaseCount('payments', 0);

        // Solo Director General tiene la alerta en este punto.
        $this->assertSame(0, PaymentReception::countPendingForUser($commercial));
        $this->assertSame(0, PaymentReception::countPendingForUser($operations));
        $this->assertSame(1, PaymentReception::countPendingForUser($director));

        // Gerencia no puede resolver la irregularidad ni confirmar el recibido.
        $this->actingAs($commercial)
            ->postJson(route('payment-receptions.resolve', $reception), [
                'notes' => 'Intento sin facultades',
                'signature' => $this->signature(),
            ])
            ->assertForbidden();

        $this->actingAs($operations)
            ->postJson(route('payment-receptions.confirm', $reception), ['signature' => $this->signature()])
            ->assertForbidden();

        // Tampoco se puede confirmar mientras la irregularidad siga sin resolver.
        $this->actingAs($director)
            ->postJson(route('payment-receptions.confirm', $reception), ['signature' => $this->signature()])
            ->assertStatus(422);

        Carbon::setTestNow(Carbon::parse('2026-12-21 11:15:00'));

        $this->actingAs($director)
            ->postJson(route('payment-receptions.resolve', $reception), [
                'notes' => 'Se aclaró con el cliente y se ajustó el monto recibido.',
                'signature' => $this->signature(),
            ])
            ->assertOk()
            ->assertJsonPath('payment_reception.status', PaymentReception::STATUS_PENDING_CONFIRMATION);

        $reception->refresh();
        $this->assertSame($director->id, $reception->irregularity_resolved_by);
        $this->assertNotNull($reception->irregularity_resolved_at);
        $this->assertSame('Se aclaró con el cliente y se ajustó el monto recibido.', $reception->resolution_note);
        $this->assertSame(1, PaymentReception::countPendingForUser($director));

        // Hasta que Director General confirma no se registra el pago.
        $this->assertDatabaseCount('payments', 0);

        $this->actingAs($director)
            ->postJson(route('payment-receptions.confirm', $reception), ['signature' => $this->signature()])
            ->assertOk()
            ->assertJsonPath('payment_reception.status', PaymentReception::STATUS_CONFIRMED);

        $this->assertDatabaseCount('payments', 1);
        $this->assertSame(
            [
                PaymentReceptionSignature::ACTION_RECEPTION,
                PaymentReceptionSignature::ACTION_GERENCIA_COMERCIAL,
                PaymentReceptionSignature::ACTION_RESOLUTION,
                PaymentReceptionSignature::ACTION_CONFIRMATION,
            ],
            $reception->signatures()->pluck('action')->all()
        );
    }

    public function test_reception_requires_a_valid_signature_and_amount(): void
    {
        Storage::fake('public');
        [, $receiver, , , , , $order] = $this->makeScenario();

        $this->registerReception($receiver, $order, ['signature' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['signature']);

        $this->registerReception($receiver, $order, ['amount' => 0])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['amount']);

        $this->registerReception($receiver, $order, ['signature' => 'data:image/png;base64,no-es-imagen'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['signature']);

        // La foto del efectivo o comprobante es obligatoria.
        $this->actingAs($receiver)->postJson(route('payment-receptions.store'), [
            'service_order_id' => $order->id,
            'amount' => 100,
            'signature' => $this->signature(),
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['photo']);

        $this->assertDatabaseCount('payment_receptions', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_payment_confirmations_index_filters_and_permissions(): void
    {
        Storage::fake('public');
        [$branch, $receiver, $commercial, $operations, $director, $client, $order] = $this->makeScenario();

        // Recepción 1: pendiente de Gerencia, registrada el 20/12/2026.
        Carbon::setTestNow(Carbon::parse('2026-12-20 09:00:00'));
        $this->registerReception($receiver, $order, ['amount' => 400])->assertCreated();
        $pendingReception = PaymentReception::latest('id')->firstOrFail();

        // Recepción 2: confirmada, registrada el 21/12/2026.
        Carbon::setTestNow(Carbon::parse('2026-12-21 09:00:00'));
        $this->registerReception($receiver, $order, ['amount' => 600])->assertCreated();
        $confirmedReception = PaymentReception::latest('id')->firstOrFail();
        $this->managementSign($commercial, $confirmedReception, true)->assertOk();
        $this->actingAs($director)
            ->postJson(route('payment-receptions.confirm', $confirmedReception), ['signature' => $this->signature()])
            ->assertOk();

        // Un usuario sin el permiso "Ver todas las confirmaciones de pago" no puede ver el índice.
        $this->actingAs($receiver)
            ->get(route('payment-receptions.index'))
            ->assertForbidden();

        // Tener rol de Gerencia no basta: se requiere el permiso explícito.
        $managerWithoutPermission = User::factory()->create(['branch_id' => $branch->id]);
        $managerWithoutPermission->assignRole('Gerente Comercial');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($managerWithoutPermission)
            ->get(route('payment-receptions.index'))
            ->assertForbidden();

        $this->actingAs($director)
            ->get(route('payment-receptions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PaymentReceptions/Index')
                ->where('receptions.total', 2)
            );

        // Filtro por estatus confirmado.
        $this->actingAs($director)
            ->get(route('payment-receptions.index', ['status' => PaymentReception::STATUS_CONFIRMED]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('receptions.total', 1)
                ->where('receptions.data.0.id', $confirmedReception->id)
            );

        // Filtro por estatus pendiente de Gerencia.
        $this->actingAs($director)
            ->get(route('payment-receptions.index', ['status' => PaymentReception::STATUS_RECEIVED]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('receptions.total', 1)
                ->where('receptions.data.0.id', $pendingReception->id)
            );

        // Filtro por rango de fechas personalizado.
        $this->actingAs($director)
            ->get(route('payment-receptions.index', ['date_from' => '2026-12-20', 'date_to' => '2026-12-20']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('receptions.total', 1)
                ->where('receptions.data.0.id', $pendingReception->id)
            );

        // Filtro por usuario que registró el pago.
        $this->actingAs($director)
            ->get(route('payment-receptions.index', ['received_by' => $receiver->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('receptions.total', 2));

        $otherUser = User::factory()->create(['branch_id' => $branch->id]);
        $this->actingAs($director)
            ->get(route('payment-receptions.index', ['received_by' => $otherUser->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('receptions.total', 0));

        // Filtro por cliente.
        $this->actingAs($director)
            ->get(route('payment-receptions.index', ['client_id' => $client->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('receptions.total', 2));
    }

    public function test_shared_nav_alerts_only_count_receptions_that_require_the_logged_in_role(): void
    {
        Storage::fake('public');
        [$branch, $receiver, $commercial, $operations, $director, $client, $order] = $this->makeScenario();

        $this->registerReception($receiver, $order, ['amount' => 100])->assertCreated();
        $pending = PaymentReception::latest('id')->firstOrFail();

        $this->registerReception($receiver, $order, ['amount' => 200])->assertCreated();
        $confirmed = PaymentReception::latest('id')->firstOrFail();
        $this->managementSign($commercial, $confirmed, true)->assertOk();
        $this->actingAs($director)
            ->postJson(route('payment-receptions.confirm', $confirmed), ['signature' => $this->signature()])
            ->assertOk();

        // El Gerente Comercial tiene 1 pago pendiente de su firma (la otra recepción ya fue confirmada).
        $this->actingAs($commercial)
            ->get(route('clients.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('payment_reception_alerts.pending_for_me', 1)
                ->where('payment_reception_alerts.can_view', true)
            );

        // El Director General no tiene pagos pendientes que le correspondan en este momento.
        $this->actingAs($director)
            ->get(route('clients.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('payment_reception_alerts.pending_for_me', 0)
            );

        // Solo la recepción confirmada tiene Payment; la pendiente aún espera confirmación de Gerencia.
        $this->assertDatabaseCount('payments', 1);
        $this->assertNull($pending->fresh()->payment_id);
        $this->assertNotNull($confirmed->fresh()->payment_id);
        $this->assertSame(
            PaymentReception::STATUS_RECEIVED,
            $pending->fresh()->status
        );
    }

    public function test_debt_portfolio_page_requires_permission_and_renders_new_view(): void
    {
        [, $receiver] = $this->makeScenario();

        $this->actingAs($receiver)
            ->get(route('clients.debt.index'))
            ->assertForbidden();

        Permission::firstOrCreate(
            ['name' => 'collection.clients_debt', 'guard_name' => 'web'],
            ['description' => 'Ver cartera de deuda', 'module' => 'Cobranza']
        );
        $receiver->givePermissionTo('collection.clients_debt');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($receiver)
            ->get(route('clients.debt.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Clients/DebtIndex'));
    }

    public function test_client_search_matches_by_name_rfc_or_phone(): void
    {
        Storage::fake('public');
        [, $user, , , , $client] = $this->makeScenario();

        $this->actingAs($user)
            ->getJson(route('api.payment-receptions.clients', ['q' => 'XAXX010101000']))
            ->assertOk()
            ->assertJsonFragment(['id' => $client->id, 'name' => 'Cliente Efectivo']);

        $this->actingAs($user)
            ->getJson(route('api.payment-receptions.clients', ['q' => '3312345678']))
            ->assertOk()
            ->assertJsonFragment(['id' => $client->id, 'phone' => '3312345678']);

        $this->actingAs($user)
            ->getJson(route('api.payment-receptions.clients', ['q' => 'Cliente Ef']))
            ->assertOk()
            ->assertJsonFragment(['id' => $client->id]);

        $this->actingAs($user)
            ->getJson(route('api.payment-receptions.clients', ['q' => 'x']))
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_reception_for_projected_installment_applies_payment_to_that_installment(): void
    {
        Storage::fake('public');
        [$branch, $receiver, $commercial, $operations, $director, $client, $order] = $this->makeScenario();

        $otherOrder = ServiceOrder::create([
            'branch_id' => $branch->id,
            'client_id' => $client->id,
            'sales_rep_id' => $receiver->id,
            'status' => 'Aceptado',
            'total_amount' => 900,
            'payment_method' => 'Contado',
        ]);

        $otherInstallment = PaymentInstallment::create([
            'service_order_id' => $otherOrder->id,
            'installment_number' => 1,
            'label' => 'Mensualidad 1',
            'projected_date' => now()->toDateString(),
            'amount' => 500,
            'status' => 'pending',
        ]);

        // La cuota debe pertenecer a la orden seleccionada.
        $this->registerReception($receiver, $order, [
            'amount' => 500,
            'payment_installment_id' => $otherInstallment->id,
        ])->assertStatus(422)->assertJsonValidationErrors(['payment_installment_id']);

        $installment = PaymentInstallment::create([
            'service_order_id' => $order->id,
            'installment_number' => 1,
            'label' => 'Mensualidad 1',
            'projected_date' => now()->toDateString(),
            'amount' => 500,
            'status' => 'pending',
        ]);

        $this->registerReception($receiver, $order, [
            'amount' => 500,
            'payment_installment_id' => $installment->id,
        ])
            ->assertCreated()
            ->assertJsonPath('payment_reception.payment_installment.id', $installment->id);

        $reception = PaymentReception::firstOrFail();
        $this->assertSame($installment->id, $reception->payment_installment_id);

        // Todavía no hay Payment ni la cuota se marca pagada hasta que Gerencia confirme.
        $this->assertDatabaseCount('payments', 0);
        $this->assertNull($installment->fresh()->payment_id);

        // No se permite otra recepción pendiente para la misma cuota.
        $this->registerReception($receiver, $order, [
            'amount' => 500,
            'payment_installment_id' => $installment->id,
        ])->assertStatus(422)->assertJsonValidationErrors(['payment_installment_id']);

        // Gerencia confirma el monto: se crea el pago y se marca la cuota.
        $this->managementSign($commercial, $reception, true)->assertOk();

        $payment = Payment::firstOrFail();
        $this->assertSame($payment->id, $installment->fresh()->payment_id);
        $this->assertSame($payment->id, $reception->fresh()->payment_id);
        $this->assertSame(1, (int) $payment->installment_number);

        $this->actingAs($director)
            ->postJson(route('payment-receptions.confirm', $reception), ['signature' => $this->signature()])
            ->assertOk();

        $this->assertDatabaseCount('payments', 1);
        $this->assertSame($payment->id, $installment->fresh()->payment_id);
        $this->assertSame($payment->id, $reception->fresh()->payment_id);
        // No se toca la cuota de la otra orden aunque el monto coincida.
        $this->assertNull($otherInstallment->fresh()->payment_id);
    }

    public function test_client_show_includes_confirmation_for_reception_payments_and_marks_legacy_payments(): void
    {
        Storage::fake('public');
        [$branch, $receiver, $commercial, $operations, $director, $client, $order] = $this->makeScenario();

        $legacyPayment = Payment::create([
            'branch_id' => $branch->id,
            'client_id' => $client->id,
            'service_order_id' => $order->id,
            'amount' => 300,
            'payment_date' => '2026-12-01',
            'method' => 'Transferencia',
            'reference' => 'SPEI-1',
            'notes' => 'Anticipo',
        ]);

        $this->registerReception($receiver, $order, ['amount' => 700])->assertCreated();
        $reception = PaymentReception::firstOrFail();
        $this->managementSign($commercial, $reception, true)->assertOk();
        $this->actingAs($director)
            ->postJson(route('payment-receptions.confirm', $reception), ['signature' => $this->signature()])
            ->assertOk();

        $confirmedPayment = Payment::whereKeyNot($legacyPayment->id)->firstOrFail();

        $this->actingAs($director)
            ->get(route('clients.show', $client))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Clients/Show')
                ->has('client.payments', 2)
                ->where('client.payments', function ($payments) use ($legacyPayment, $confirmedPayment, $reception) {
                    $payments = collect($payments)->keyBy('id');

                    $legacy = $payments->get($legacyPayment->id);
                    $confirmed = $payments->get($confirmedPayment->id);

                    return $legacy !== null
                        && $legacy['payment_reception'] === null
                        && $confirmed !== null
                        && $confirmed['payment_reception']['id'] === $reception->id
                        && $confirmed['payment_reception']['status'] === PaymentReception::STATUS_CONFIRMED
                        && $confirmed['payment_reception']['has_confirmation_info'] === true
                        && count($confirmed['payment_reception']['signatures']) === 3;
                })
            );
    }

    public function test_liquidate_reception_applies_to_all_pending_installments(): void
    {
        Storage::fake('public');
        [$branch, $receiver, $commercial, , , $client, $order] = $this->makeScenario();

        $installments = collect([1, 2, 3])->map(fn ($i) => PaymentInstallment::create([
            'service_order_id' => $order->id,
            'installment_number' => $i,
            'label' => "Mensualidad {$i} de 3",
            'projected_date' => now()->addMonths($i - 1)->toDateString(),
            'amount' => 500,
            'status' => 'pending',
        ]));

        $this->registerReception($receiver, $order, [
            'amount' => 1500,
            'liquidate' => true,
        ])->assertCreated();

        $reception = PaymentReception::firstOrFail();
        $this->assertTrue($reception->is_liquidation);
        $this->assertDatabaseCount('payments', 0);

        // No se permite otra liquidación pendiente para la misma orden.
        $this->registerReception($receiver, $order, [
            'amount' => 1500,
            'liquidate' => true,
        ])->assertStatus(422)->assertJsonValidationErrors(['liquidate']);

        // Gerencia confirma: el pago se crea y se aplica a todas las cuotas pendientes.
        $this->managementSign($commercial, $reception, true)->assertOk();

        $payment = Payment::firstOrFail();
        $this->assertEquals(1500, (float) $payment->amount);
        $this->assertEquals(0, (float) $payment->interest_amount);
        $this->assertSame($payment->id, $reception->fresh()->payment_id);

        foreach ($installments as $installment) {
            $this->assertSame($payment->id, $installment->fresh()->payment_id);
            $this->assertSame('paid', $installment->fresh()->status);
        }

        // Sin cuotas pendientes ya no se permite liquidar.
        $this->registerReception($receiver, $order, [
            'amount' => 1500,
            'liquidate' => true,
        ])->assertStatus(422)->assertJsonValidationErrors(['liquidate']);
    }

    public function test_confirming_legacy_pending_reception_creates_payment(): void
    {
        Storage::fake('public');
        [$branch, $receiver, , , $director, $client, $order] = $this->makeScenario();

        $reception = PaymentReception::create([
            'branch_id' => $branch->id,
            'client_id' => $client->id,
            'service_order_id' => $order->id,
            'amount' => 500,
            'method' => 'Efectivo',
            'payment_date' => now()->toDateString(),
            'status' => PaymentReception::STATUS_PENDING_CONFIRMATION,
            'received_by' => $receiver->id,
            'received_position' => 'Técnico instalador',
            'notes' => 'Abono legacy',
        ]);

        $this->assertDatabaseCount('payments', 0);

        $this->actingAs($director)
            ->postJson(route('payment-receptions.confirm', $reception), ['signature' => $this->signature()])
            ->assertOk();

        $payment = Payment::firstOrFail();
        $this->assertSame($payment->id, $reception->fresh()->payment_id);
        // Las notas del pago son solo las del usuario (sin estatus de confirmación).
        $this->assertSame('Abono legacy', $payment->notes);
    }

    public function test_pending_reception_is_shown_in_history_without_affecting_balance_until_manager_confirms(): void
    {
        Storage::fake('public');
        [$branch, $receiver, $commercial, , $director, $client, $order] = $this->makeScenario();

        $this->registerReception($receiver, $order, [
            'amount' => 500,
            'notes' => 'Pago parcial',
        ])->assertCreated();

        // Antes de la firma de Gerencia: aparece como recepción pendiente, sin Payment ni saldo aplicado.
        $this->actingAs($director)
            ->get(route('clients.show', $client))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Clients/Show')
                ->has('client.payments', 0)
                ->has('client.pending_payment_receptions', 1)
                ->where('client.pending_payment_receptions.0.service_order_id', $order->id)
                ->where('client.pending_payment_receptions.0.status', PaymentReception::STATUS_RECEIVED)
                ->where('client.pending_payment_receptions.0.confirmation_status_label', 'Pendiente por confirmar')
                ->where('client.pending_payment_receptions.0.can.cancel', false)
                ->where('client.pending_payment_receptions.0.status_label', 'Pendiente de Gerencia')
                ->where('client.pending_payment_receptions.0.notes', 'Pago parcial')
                ->where('stats.total_paid', fn ($value) => (float) $value === 0.0)
                ->where('stats.balance', fn ($value) => (float) $value === 1500.0)
            );

        $reception = PaymentReception::firstOrFail();
        $this->managementSign($commercial, $reception, true)->assertOk();

        // Al confirmar Gerencia: ya hay Payment, desaparece de pendientes y se refleja en el saldo.
        $this->actingAs($director)
            ->get(route('clients.show', $client))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Clients/Show')
                ->has('client.payments', 1)
                ->has('client.pending_payment_receptions', 0)
                ->where('client.payments.0.notes', 'Pago parcial')
                ->where('client.payments.0.payment_reception.status', PaymentReception::STATUS_PENDING_CONFIRMATION)
                ->where('stats.total_paid', fn ($value) => (float) $value === 500.0)
                ->where('stats.balance', fn ($value) => (float) $value === 1000.0)
            );
    }

    public function test_deleting_payment_reverts_reception_signatures_photo_and_installment(): void
    {
        Storage::fake('public');
        [$branch, $receiver, $commercial, , , $client, $order] = $this->makeScenario();

        $installment = PaymentInstallment::create([
            'service_order_id' => $order->id,
            'installment_number' => 1,
            'label' => 'Mensualidad 1',
            'projected_date' => now()->toDateString(),
            'amount' => 500,
            'status' => 'pending',
        ]);

        $this->registerReception($receiver, $order, [
            'amount' => 500,
            'payment_installment_id' => $installment->id,
        ])->assertCreated();

        $reception = PaymentReception::firstOrFail();
        $this->managementSign($commercial, $reception, true)->assertOk();

        $payment = Payment::firstOrFail();
        $signatures = $reception->signatures()->get();
        $this->assertCount(2, $signatures);
        $signaturePaths = $signatures->pluck('signature_path')->all();

        Storage::disk('public')->assertExists($reception->photo_path);
        foreach ($signaturePaths as $path) {
            Storage::disk('public')->assertExists($path);
        }
        $this->assertSame($payment->id, $installment->fresh()->payment_id);

        $permission = Permission::firstOrCreate(
            ['name' => 'payments.delete', 'guard_name' => 'web'],
            ['description' => 'Eliminar abonos', 'module' => 'Pagos']
        );
        $receiver->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($receiver)
            ->delete(route('payments.destroy', $payment))
            ->assertRedirect();

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('payment_receptions', 0);
        $this->assertDatabaseCount('payment_reception_signatures', 0);
        $this->assertNull($installment->fresh()->payment_id);
        $this->assertSame('pending', $installment->fresh()->status);
        Storage::disk('public')->assertMissing($reception->photo_path);
        foreach ($signaturePaths as $path) {
            Storage::disk('public')->assertMissing($path);
        }
    }

    public function test_only_creator_can_cancel_unconfirmed_reception(): void
    {
        Storage::fake('public');
        [$branch, $receiver, $commercial, , , , $order] = $this->makeScenario();

        $this->registerReception($receiver, $order)->assertCreated();
        $reception = PaymentReception::firstOrFail();
        $photoPath = $reception->photo_path;
        $signature = $reception->signatures()->firstOrFail();

        $permission = Permission::firstOrCreate(
            ['name' => 'payments.delete', 'guard_name' => 'web'],
            ['description' => 'Eliminar abonos', 'module' => 'Pagos']
        );
        $commercial->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($commercial)
            ->deleteJson(route('payment-receptions.cancel', $reception))
            ->assertForbidden();
        $this->assertDatabaseHas('payment_receptions', ['id' => $reception->id]);

        $this->actingAs($receiver)
            ->deleteJson(route('payment-receptions.cancel', $reception))
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseCount('payment_receptions', 0);
        $this->assertDatabaseCount('payments', 0);
        Storage::disk('public')->assertMissing($photoPath);
        Storage::disk('public')->assertMissing($signature->signature_path);
    }

    public function test_creator_cannot_cancel_reception_after_another_user_confirms(): void
    {
        Storage::fake('public');
        [, $receiver, $commercial, , , , $order] = $this->makeScenario();

        $this->registerReception($receiver, $order)->assertCreated();
        $reception = PaymentReception::firstOrFail();
        $this->managementSign($commercial, $reception, true)->assertOk();

        $this->actingAs($receiver)
            ->deleteJson(route('payment-receptions.cancel', $reception))
            ->assertStatus(422);

        $this->assertDatabaseCount('payment_receptions', 1);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_pending_reception_can_be_deleted_with_collection_create_permission(): void
    {
        Storage::fake('public');
        [, $receiver, , , , , $order] = $this->makeScenario();

        $this->registerReception($receiver, $order)->assertCreated();
        $reception = PaymentReception::firstOrFail();

        $permission = Permission::firstOrCreate(
            ['name' => 'collection.create', 'guard_name' => 'web'],
            ['description' => 'Registrar abonos', 'module' => 'Cobranza']
        );
        $receiver->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($receiver)
            ->delete(route('payment-receptions.destroy', $reception))
            ->assertRedirect();

        $this->assertDatabaseCount('payment_receptions', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_deleting_pending_reception_reverts_signatures_and_photo(): void
    {
        Storage::fake('public');
        [$branch, $receiver, $commercial, , , , $order] = $this->makeScenario();

        $this->registerReception($receiver, $order)->assertCreated();
        $reception = PaymentReception::firstOrFail();
        $signature = $reception->signatures()->firstOrFail();

        $permission = Permission::firstOrCreate(
            ['name' => 'payments.delete', 'guard_name' => 'web'],
            ['description' => 'Eliminar abonos', 'module' => 'Pagos']
        );
        $receiver->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($receiver)
            ->delete(route('payment-receptions.destroy', $reception))
            ->assertRedirect();

        $this->assertDatabaseCount('payment_receptions', 0);
        $this->assertDatabaseCount('payment_reception_signatures', 0);
        $this->assertDatabaseCount('payments', 0);
        Storage::disk('public')->assertMissing($reception->photo_path);
        Storage::disk('public')->assertMissing($signature->signature_path);

        // Si Gerencia ya confirmó (existe Payment), no se elimina la recepción por esta vía.
        $this->registerReception($receiver, $order)->assertCreated();
        $confirmedReception = PaymentReception::firstOrFail();
        $this->managementSign($commercial, $confirmedReception, true)->assertOk();

        $this->actingAs($receiver)
            ->delete(route('payment-receptions.destroy', $confirmedReception))
            ->assertRedirect();

        $this->assertDatabaseCount('payment_receptions', 1);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_recent_orders_endpoint_returns_latest_fifteen_with_pending_balance(): void
    {
        Storage::fake('public');
        Carbon::setTestNow(Carbon::parse('2026-12-20 09:00:00'));
        [$branch, $receiver, , , , $client] = $this->makeScenario();

        // 17 órdenes creadas una por minuto (ids 2..18).
        for ($i = 1; $i <= 17; $i++) {
            Carbon::setTestNow(Carbon::parse('2026-12-20 09:00:00')->addMinutes($i));

            ServiceOrder::create([
                'branch_id' => $branch->id,
                'client_id' => $client->id,
                'sales_rep_id' => $receiver->id,
                'status' => 'Aceptado',
                'total_amount' => 1000,
                'payment_method' => 'Contado',
            ]);
        }

        // La orden más reciente ya está pagada: no debe aparecer.
        Carbon::setTestNow(Carbon::parse('2026-12-20 11:00:00'));
        $paidOrder = ServiceOrder::create([
            'branch_id' => $branch->id,
            'client_id' => $client->id,
            'sales_rep_id' => $receiver->id,
            'status' => 'Aceptado',
            'total_amount' => 500,
            'payment_method' => 'Contado',
        ]);
        Payment::create([
            'branch_id' => $branch->id,
            'client_id' => $client->id,
            'service_order_id' => $paidOrder->id,
            'amount' => 500,
            'payment_date' => now()->toDateString(),
            'method' => 'Transferencia',
        ]);

        $data = $this->actingAs($receiver)
            ->getJson(route('api.payment-receptions.recent-orders'))
            ->assertOk()
            ->json();

        $this->assertCount(15, $data);
        $this->assertSame(18, $data[0]['order_id']);
        $this->assertSame('OS #18', $data[0]['identifier']);
        $this->assertSame($client->id, $data[0]['client']['id']);
        $this->assertEquals(1000, (float) $data[0]['pending_balance']);
        $this->assertNotContains($paidOrder->id, array_column($data, 'order_id'));
    }

    public function test_service_order_create_lists_technicians_by_permission_without_role_name(): void
    {
        Storage::fake('public');
        [$branch, $receiver] = $this->makeScenario();

        $permission = Permission::firstOrCreate(
            ['name' => 'service_orders.change_status', 'guard_name' => 'web'],
            ['description' => 'Cambiar estatus', 'module' => 'Ordenes de servicio']
        );

        $technician = User::factory()->create([
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
        $technician->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // No existe ningún rol llamado "Técnico" ni "Admin": la pantalla debe cargar sin errores.
        $this->actingAs($receiver)
            ->get(route('service-orders.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('ServiceOrders/Create')
                ->where('technicians', function ($technicians) use ($technician, $receiver) {
                    $ids = collect($technicians)->pluck('id')->all();

                    return in_array($technician->id, $ids, true) && ! in_array($receiver->id, $ids, true);
                })
            );
    }

    public function test_technical_visit_create_lists_sales_reps_by_permission_without_role_name(): void
    {
        Storage::fake('public');
        [$branch, $receiver, $commercial] = $this->makeScenario();

        $permission = Permission::firstOrCreate(
            ['name' => 'sales.view_sales_amount', 'guard_name' => 'web'],
            ['description' => 'Ver totales de ventas', 'module' => 'Ventas']
        );
        $commercial->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // No existe ningún rol llamado "Ventas": la pantalla debe cargar sin errores.
        $this->actingAs($receiver)
            ->get(route('technical-visits.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TechnicalVisits/Create')
                ->where('sales_reps', function ($salesReps) use ($commercial, $receiver) {
                    $ids = collect($salesReps)->pluck('id')->all();

                    return in_array($commercial->id, $ids, true) && ! in_array($receiver->id, $ids, true);
                })
            );
    }

    public function test_process_flow_and_branch_switch_require_settings_general_permission(): void
    {
        [$branch, $receiver] = $this->makeScenario();

        $this->actingAs($receiver)->get(route('process-flow.index'))->assertForbidden();
        $this->actingAs($receiver)->post(route('branch.switch'), ['branch_id' => $branch->id])->assertForbidden();

        $permission = Permission::firstOrCreate(
            ['name' => 'settings.general', 'guard_name' => 'web'],
            ['description' => 'Configuraciones generales', 'module' => 'Configuraciones']
        );
        $receiver->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($receiver)->get(route('process-flow.index'))->assertOk();
        $this->actingAs($receiver)->post(route('branch.switch'), ['branch_id' => $branch->id])->assertRedirect();
    }

    public function test_payment_update_requires_payments_edit_permission(): void
    {
        Storage::fake('public');
        [$branch, $receiver, , , , $client, $order] = $this->makeScenario();

        $payment = Payment::create([
            'branch_id' => $branch->id,
            'client_id' => $client->id,
            'service_order_id' => $order->id,
            'amount' => 100,
            'payment_date' => now()->toDateString(),
            'method' => 'Efectivo',
        ]);

        $this->actingAs($receiver)->patchJson(route('payments.update', $payment), [
            'payment_date' => now()->toDateString(),
            'amount' => 100,
        ])->assertForbidden();

        $permission = Permission::firstOrCreate(
            ['name' => 'payments.edit', 'guard_name' => 'web'],
            ['description' => 'Editar pagos', 'module' => 'Cobranza']
        );
        $receiver->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($receiver)->patchJson(route('payments.update', $payment), [
            'payment_date' => now()->toDateString(),
            'amount' => 120,
        ])->assertOk();
    }

    public function test_password_reset_notification_does_not_depend_on_admin_role_name(): void
    {
        [, $receiver] = $this->makeScenario();

        // No existe el rol "Admin": el endpoint no debe fallar.
        $this->post(route('password.request.notification'), ['email' => $receiver->email])
            ->assertRedirect()
            ->assertSessionHas('status');
    }
}
