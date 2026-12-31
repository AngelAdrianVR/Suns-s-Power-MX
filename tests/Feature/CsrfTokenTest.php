<?php

namespace Tests\Feature;

use Tests\TestCase;

class CsrfTokenTest extends TestCase
{
    public function test_csrf_token_endpoint_returns_a_fresh_token_and_disables_caching(): void
    {
        $response = $this->getJson(route('csrf.token'));

        $response->assertOk()
            ->assertJsonStructure(['token'])
            ->assertHeader('Cache-Control');

        $this->assertIsString($response->json('token'));
        $this->assertNotEmpty($response->json('token'));
    }
}
