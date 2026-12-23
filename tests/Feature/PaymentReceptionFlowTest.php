<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Client;
use App\Models\Payment;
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
        ], $overrides));
    }

    private function managementSign(User $user, PaymentReception $reception, bool $matches, array $extra = [])
    {
        return $this->actingAs($user)->postJson(route('payment-receptions.gerencia-confirm', $reception), array_merge([
            'amount_matches' => $matches,
            'signature' => $this->signature(),
        ], $extra));
    }

    public function test_cash_reception_confirms_in_role_order_when_amount_matches(): void
    {
        Storage::fake('public');
        [$branch, $receiver, $commercial, $operations, $director, $client, $order] = $this->makeScenario();

        $response = $this->actingAs($receiver)->postJson(route('payment-receptions.store'), [
            'service_order_id' => $order->id,
            'amount' => 500,
            'signature' => $this->signature(),
            'photo' => UploadedFile::fake()->createWithContent('pago.png', base64_decode(self::PNG_BASE64)),
        ]);

        $response->assertCreated()
            ->assertJsonPath('payment_reception.status', PaymentReception::STATUS_RECEIVED)
            ->assertJsonPath('payment_reception.received_by.position', 'Técnico instalador')
            ->assertJsonPath('payment_reception.next_step', 'Confirmación de Gerente Comercial y Gerente de Operaciones');

        $reception = PaymentReception::firstOrFail();

        $this->assertSame($branch->id, $reception->branch_id);
        $this->assertSame($client->id, $reception->client_id);
        $this->assertSame($receiver->id, $reception->received_by);
        $this->assertNotNull($reception->photo_path);
        Storage::disk('public')->assertExists($reception->photo_path);
        $this->assertDatabaseCount('payments', 0);

        // Alertas por rol: Gerencia (Comercial y Operaciones) sí; Director General todavía no.
        $this->assertSame(1, PaymentReception::countPendingForUser($commercial));
        $this->assertSame(1, PaymentReception::countPendingForUser($operations));
        $this->assertSame(0, PaymentReception::countPendingForUser($director));
        $this->assertSame(0, PaymentReception::countPendingForUser($receiver));

        // El receptor y el Director General no pueden firmar la confirmación de Gerencia.
        $this->managementSign($receiver, $reception, true)->assertForbidden();
        $this->managementSign($director, $reception, true)->assertForbidden();

        // Gerente Comercial firma primero.
        $this->managementSign($commercial, $reception, true, ['notes' => 'Monto verificado en caja.'])
            ->assertOk()
            ->assertJsonPath('payment_reception.status', PaymentReception::STATUS_RECEIVED)
            ->assertJsonPath('payment_reception.next_step', 'Confirmación de Gerente de Operaciones');

        $this->assertSame(0, PaymentReception::countPendingForUser($commercial));
        $this->assertSame(1, PaymentReception::countPendingForUser($operations));
        $this->assertSame(0, PaymentReception::countPendingForUser($director));

        // El mismo usuario de Gerencia Comercial no puede firmar la otra confirmación.
        $this->managementSign($commercial, $reception, true)->assertStatus(422);

        // Gerente de Operaciones firma y confirma que el monto coincide.
        $this->managementSign($operations, $reception, true)
            ->assertOk()
            ->assertJsonPath('payment_reception.status', PaymentReception::STATUS_PENDING_CONFIRMATION)
            ->assertJsonPath('payment_reception.next_step', 'Confirmar recibido · Director General');

        $this->assertSame(0, PaymentReception::countPendingForUser($operations));
        $this->assertSame(1, PaymentReception::countPendingForUser($director));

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
        $this->assertNotNull($reception->payment_id);
        $this->assertSame($director->id, $reception->confirmed_by);
        $this->assertNotNull($reception->confirmed_at);
        $this->assertSame(0, PaymentReception::countPendingForUser($director));

        $payment = Payment::firstOrFail();
        $this->assertSame($client->id, $payment->client_id);
        $this->assertSame($order->id, $payment->service_order_id);
        $this->assertEquals(500, (float) $payment->amount);
        $this->assertSame('Efectivo', $payment->method);
        $this->assertTrue($payment->hasMedia('receipts'));

        $this->assertSame(
            [
                PaymentReceptionSignature::ACTION_RECEPTION,
                PaymentReceptionSignature::ACTION_GERENCIA_COMERCIAL,
                PaymentReceptionSignature::ACTION_GERENCIA_OPERACIONES,
                PaymentReceptionSignature::ACTION_CONFIRMATION,
            ],
            $reception->signatures()->pluck('action')->all()
        );

        $this->assertSame(
            ['Técnico instalador', 'Gerente Comercial', 'Gerente de Operaciones', 'Director General'],
            $reception->signatures()->orderBy('id')->pluck('position')->all()
        );
    }

    public function test_mismatched_amount_creates_irregularity_and_director_general_resolves_and_confirms(): void
    {
        Storage::fake('public');
        [$branch, $receiver, $commercial, $operations, $director, $client, $order] = $this->makeScenario();

        $this->registerReception($receiver, $order)->assertCreated();
        $reception = PaymentReception::firstOrFail();

        $this->managementSign($commercial, $reception, true)->assertOk();

        Carbon::setTestNow(Carbon::parse('2026-12-21 10:30:00'));

        $this->managementSign($operations, $reception, false, [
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

        $this->actingAs($director)
            ->postJson(route('payment-receptions.confirm', $reception), ['signature' => $this->signature()])
            ->assertOk()
            ->assertJsonPath('payment_reception.status', PaymentReception::STATUS_CONFIRMED);

        $this->assertDatabaseCount('payments', 1);
        $this->assertSame(
            [
                PaymentReceptionSignature::ACTION_RECEPTION,
                PaymentReceptionSignature::ACTION_GERENCIA_COMERCIAL,
                PaymentReceptionSignature::ACTION_GERENCIA_OPERACIONES,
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

        $this->assertDatabaseCount('payment_receptions', 0);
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
        $this->managementSign($operations, $confirmedReception, true)->assertOk();
        $this->actingAs($director)
            ->postJson(route('payment-receptions.confirm', $confirmedReception), ['signature' => $this->signature()])
            ->assertOk();

        // Un usuario sin rol de confirmación ni permisos de cobranza no puede ver el índice.
        $this->actingAs($receiver)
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
        $this->managementSign($operations, $confirmed, true)->assertOk();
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

        // La recepción pendiente sigue sin generar Payment; la confirmada ya lo generó.
        $this->assertDatabaseCount('payments', 1);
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
}
