<?php

namespace Tests\Feature\Api\V1;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_returns_success_envelope(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJson(['success' => true, 'message' => 'Success', 'data' => ['status' => 'ok']]);
    }

    public function test_unknown_route_returns_error_envelope(): void
    {
        $this->getJson('/api/v1/nope')
            ->assertNotFound()
            ->assertJson(['success' => false, 'message' => 'Resource not found.']);
    }
}
