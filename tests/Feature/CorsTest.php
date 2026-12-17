<?php

namespace Tests\Feature;

use Database\Seeders\UserSeeder;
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

    public function testRateLimitedResponseExposesRetryAfterHeader(): void
    {
        config(['cors.allowed_origins' => ['https://allowed.example']]);
        $this->seed([UserSeeder::class]);

        $headers = ['Origin' => 'https://allowed.example'];
        $payload = ['email' => 'limit-cors@example.com', 'password' => 'salah'];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/users/login', $payload, $headers)->assertStatus(401);
        }

        $response = $this->postJson('/api/users/login', $payload, $headers)
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        $this->assertStringContainsString(
            'Retry-After',
            (string) $response->headers->get('Access-Control-Expose-Headers'),
        );
    }
}
