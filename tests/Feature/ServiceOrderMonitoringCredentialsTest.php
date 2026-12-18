<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Client;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceOrderMonitoringCredentialsTest extends TestCase
{
    use RefreshDatabase;

    private function makeOrder(): array
    {
        $branch = Branch::firstOrCreate(['name' => 'Matriz Test'], ['is_active' => true]);
        $user = User::factory()->create(['branch_id' => $branch->id]);
        $client = Client::create([
            'branch_id' => $branch->id,
            'name' => 'Cliente Demo',
        ]);

        $order = ServiceOrder::create([
            'branch_id' => $branch->id,
            'client_id' => $client->id,
            'sales_rep_id' => $user->id,
        ]);

        return [$user, $order];
    }

    public function test_it_saves_multiple_monitoring_sites_and_normalizes_optional_urls(): void
    {
        [$user, $order] = $this->makeOrder();

        $response = $this->actingAs($user)->patchJson(
            route('api.service-orders.update-monitoring-credentials', $order),
            [
                'credentials' => [
                    [
                        'page_name' => 'Growatt',
                        'username' => 'cliente@growatt.com',
                        'password' => 'secreto123',
                        'url' => 'growatt.com/login',
                    ],
                    [
                        'page_name' => 'SolisCloud',
                        'username' => 'cliente@solis.com',
                        'password' => 'otro456',
                        'url' => '',
                    ],
                ],
            ]
        );

        $response->assertOk()->assertJsonPath('success', true);
        $response->assertJsonCount(2, 'monitoring_credentials');
        $response->assertJsonPath('monitoring_credentials.0.page_name', 'Growatt');
        $response->assertJsonPath('monitoring_credentials.0.url', 'https://growatt.com/login');
        $response->assertJsonPath('monitoring_credentials.1.page_name', 'SolisCloud');
        $response->assertJsonPath('monitoring_credentials.1.url', null);

        $order->refresh();

        $this->assertSame([
            [
                'page_name' => 'Growatt',
                'username' => 'cliente@growatt.com',
                'password' => 'secreto123',
                'url' => 'https://growatt.com/login',
            ],
            [
                'page_name' => 'SolisCloud',
                'username' => 'cliente@solis.com',
                'password' => 'otro456',
                'url' => null,
            ],
        ], $order->monitoring_credentials);
    }

    public function test_each_site_requires_page_name_username_and_password(): void
    {
        [$user, $order] = $this->makeOrder();

        $response = $this->actingAs($user)->patchJson(
            route('api.service-orders.update-monitoring-credentials', $order),
            [
                'credentials' => [
                    [
                        'page_name' => 'Growatt',
                        'username' => 'usuario',
                        'password' => 'secreto123',
                    ],
                    [
                        'page_name' => 'SolisCloud',
                        'username' => '',
                        'password' => '',
                    ],
                ],
            ]
        );

        $response->assertStatus(422)->assertJsonValidationErrors([
            'credentials.1.username',
            'credentials.1.password',
        ]);
        $this->assertSame([], $order->fresh()->monitoring_credentials);
    }

    public function test_at_least_one_site_is_required(): void
    {
        [$user, $order] = $this->makeOrder();

        $response = $this->actingAs($user)->patchJson(
            route('api.service-orders.update-monitoring-credentials', $order),
            ['credentials' => []]
        );

        $response->assertStatus(422)->assertJsonValidationErrors(['credentials']);
    }

    public function test_legacy_single_site_object_is_exposed_as_a_list(): void
    {
        [, $order] = $this->makeOrder();

        \Illuminate\Support\Facades\DB::table('service_orders')
            ->where('id', $order->id)
            ->update([
                'monitoring_credentials' => json_encode([
                    'page_name' => 'Growatt',
                    'username' => 'usuario',
                    'password' => 'secreto123',
                    'url' => 'https://growatt.com',
                ]),
            ]);

        $this->assertSame([[
            'page_name' => 'Growatt',
            'username' => 'usuario',
            'password' => 'secreto123',
            'url' => 'https://growatt.com',
        ]], $order->fresh()->monitoring_credentials);
    }
}
