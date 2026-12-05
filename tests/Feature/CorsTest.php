<?php

namespace Tests\Feature;

use Tests\TestCase;

class CorsTest extends TestCase
{
    public function testAllowedOriginGetsCorsHeader(): void
    {
        config(['cors.allowed_origins' => ['https://allowed.example', 'https://backup.example']]);

        $response = $this->call('OPTIONS', '/api/users/login', [], [], [], [
            'HTTP_ORIGIN' => 'https://allowed.example',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ]);

        $response->assertStatus(204);
        $response->assertHeader('Access-Control-Allow-Origin', 'https://allowed.example');
    }

    public function testForeignOriginDoesNotGetCorsHeader(): void
    {
        config(['cors.allowed_origins' => ['https://allowed.example', 'https://backup.example']]);

        $response = $this->call('OPTIONS', '/api/users/login', [], [], [], [
            'HTTP_ORIGIN' => 'https://evil.example',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ]);

        $response->assertStatus(204);
        $this->assertNull($response->headers->get('Access-Control-Allow-Origin'));
    }
}
