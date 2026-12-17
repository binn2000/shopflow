<?php

namespace Tests\Feature\Api\V1;

use Illuminate\Support\Facades\Redis;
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

    public function test_readiness_reports_up_when_dependencies_answer(): void
    {
        Redis::shouldReceive('connection->ping')->once()->andReturn(true);

        $this->getJson('/api/v1/health/ready')->assertOk()
            ->assertJsonPath('data.checks', ['database' => true, 'redis' => true]);
    }

    public function test_readiness_answers_503_without_leaking_the_error_when_a_dependency_is_down(): void
    {
        Redis::shouldReceive('connection->ping')->once()->andThrow(new \RuntimeException('connect to 10.0.0.5:6379 password=hunter2 failed'));

        $res = $this->getJson('/api/v1/health/ready')->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('errors.checks', ['database' => true, 'redis' => false]);
        $this->assertStringNotContainsString('hunter2', $res->getContent());
        $this->assertStringNotContainsString('10.0.0.5', $res->getContent());
    }
}
