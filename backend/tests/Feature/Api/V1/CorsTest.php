<?php

namespace Tests\Feature\Api\V1;

use Tests\TestCase;

/** The Flutter Web build calls the API from another origin (TASK-037). */
class CorsTest extends TestCase
{
    private const ORIGIN = 'http://localhost:8090';

    public function test_the_browser_preflight_for_a_checkout_is_answered(): void
    {
        $res = $this->call('OPTIONS', '/api/v1/stores/1/orders', server: [
            'HTTP_ORIGIN' => self::ORIGIN,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization,content-type,idempotency-key,x-company-id',
        ]);

        $this->assertSame(204, $res->getStatusCode());
        $this->assertSame('*', $res->headers->get('Access-Control-Allow-Origin'));
        $allowed = strtolower((string) $res->headers->get('Access-Control-Allow-Headers'));
        foreach (['authorization', 'content-type', 'idempotency-key', 'x-company-id'] as $header) {
            $this->assertStringContainsString($header, $allowed);
        }
        $this->assertSame('600', $res->headers->get('Access-Control-Max-Age'));
    }

    public function test_responses_expose_the_headers_the_web_app_reads(): void
    {
        $res = $this->getJson('/api/v1/health', ['Origin' => self::ORIGIN]);

        $res->assertOk();
        $exposed = strtolower((string) $res->headers->get('Access-Control-Expose-Headers'));
        $this->assertStringContainsString('idempotent-replayed', $exposed);
        $this->assertStringContainsString('content-disposition', $exposed);
    }

    public function test_production_can_restrict_the_allowed_origins(): void
    {
        config(['cors.allowed_origins' => ['https://pos.example.com', 'https://admin.example.com']]);

        $allowed = $this->getJson('/api/v1/health', ['Origin' => 'https://pos.example.com']);
        $this->assertSame('https://pos.example.com', $allowed->headers->get('Access-Control-Allow-Origin'));

        $other = $this->getJson('/api/v1/health', ['Origin' => 'https://evil.example.com']);
        $this->assertNull($other->headers->get('Access-Control-Allow-Origin')); // the browser blocks the page
    }

    public function test_with_a_single_allowed_origin_only_that_origin_is_ever_echoed(): void
    {
        config(['cors.allowed_origins' => ['https://pos.example.com']]);

        $other = $this->getJson('/api/v1/health', ['Origin' => 'https://evil.example.com']);

        // Never the evil origin itself: the browser compares and refuses.
        $this->assertNotSame('https://evil.example.com', $other->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('*', $other->headers->get('Access-Control-Allow-Origin'));
    }
}
