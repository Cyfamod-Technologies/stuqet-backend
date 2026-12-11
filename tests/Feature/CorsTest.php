<?php

namespace Tests\Feature;

use Tests\TestCase;

class CorsTest extends TestCase
{
    public function test_each_frontend_can_preflight_api_requests_without_authentication(): void
    {
        foreach ([
            'https://stuqet-customer.pages.dev',
            'https://stuqet-school.pages.dev',
            'https://stuqet-dashboard.pages.dev',
        ] as $origin) {
            $response = $this->withHeaders([
                'Origin' => $origin,
                'Access-Control-Request-Method' => 'POST',
                'Access-Control-Request-Headers' => 'authorization,content-type,system-key,app-language',
            ])->options('/api/v2/auth/login');

            $response->assertNoContent()->assertHeader('Access-Control-Allow-Origin', $origin);
            $headers = strtolower($response->headers->get('Access-Control-Allow-Headers'));
            foreach (['authorization', 'content-type', 'system-key', 'app-language'] as $header) {
                $this->assertStringContainsString($header, $headers);
            }
            $this->assertStringContainsString('POST', $response->headers->get('Access-Control-Allow-Methods'));
            $response->assertHeaderMissing('Access-Control-Allow-Credentials');
        }
    }

    public function test_unlisted_origins_are_not_granted_browser_access(): void
    {
        foreach (['https://untrusted.example', 'https://stuqet-customer.pages.dev.evil.example', 'https://preview.stuqet-customer.pages.dev'] as $origin) {
            $this->withHeaders([
                'Origin' => $origin,
                'Access-Control-Request-Method' => 'POST',
            ])->options('/api/v2/auth/login')->assertHeaderMissing('Access-Control-Allow-Origin');
        }
    }

    public function test_authentication_failures_include_cors_headers_without_bypassing_auth(): void
    {
        config(['app.system_key' => 'cors-test-key']);
        $this->withHeaders([
            'Origin' => 'https://stuqet-customer.pages.dev',
            'System-Key' => 'cors-test-key',
        ])->getJson('/api/v2/auth/user')->assertUnauthorized()
            ->assertHeader('Access-Control-Allow-Origin', 'https://stuqet-customer.pages.dev');
    }
}
