<?php

namespace Tests\Feature;

use App\Models\MasterItem;
use App\Models\User;
use Database\Seeders\CategoryItemSeeder;
use Database\Seeders\MasterItemSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SecurityAuthTest extends TestCase
{
    private function createOperator(string $token = 'operator-token'): User
    {
        return User::create([
            'username' => 'operator',
            'password' => Hash::make('rahasia'),
            'email' => 'operator@example.com',
            'token' => $token,
            'role' => 'operator',
            'expiresIn' => 1,
            'token_expires_at' => now()->addDay(),
        ]);
    }

    public function testExpiredTokenRejected(): void
    {
        $this->seed([UserSeeder::class]);
        User::where('username', 'test0')->update(['token_expires_at' => now()->subMinute()]);

        $this->getJson('/api/users/current', ['Authorization' => 'test'])
            ->assertStatus(401)
            ->assertJson([
                'errors' => ['message' => ['unauthorized']],
            ]);
    }

    public function testNullTokenExpiryRejected(): void
    {
        $this->seed([UserSeeder::class]);
        User::where('username', 'test0')->update(['token_expires_at' => null]);

        $this->getJson('/api/users/current', ['Authorization' => 'test'])
            ->assertStatus(401);
    }

    public function testLoginRotatesTokenAndInvalidatesOldToken(): void
    {
        $this->seed([UserSeeder::class]);

        $response = $this->postJson('/api/users/login', [
            'email' => 'test@pzn.com',
            'password' => 'test',
        ])->assertOk();

        $newToken = $response->json('data.token');
        $this->assertNotSame('test', $newToken);

        $this->getJson('/api/users/current', ['Authorization' => 'test'])
            ->assertStatus(401);

        $this->getJson('/api/users/current', ['Authorization' => $newToken])
            ->assertStatus(200);
    }

    public function testLogoutInvalidatesToken(): void
    {
        $this->seed([UserSeeder::class]);

        $this->deleteJson('/api/users/logout', [], ['Authorization' => 'test'])
            ->assertOk();

        $this->getJson('/api/users/current', ['Authorization' => 'test'])
            ->assertStatus(401);
    }

    public function testRegistrationRequiresAdmin(): void
    {
        $this->seed([UserSeeder::class]);
        $operator = $this->createOperator();
        $payload = [
            'username' => 'kasir',
            'password' => 'rahasia',
            'email' => 'kasir@example.com',
        ];

        $this->postJson('/api/users', $payload)->assertStatus(401);

        $this->postJson('/api/users', $payload, ['Authorization' => $operator->token])
            ->assertStatus(403)
            ->assertJson(['errors' => ['message' => ['forbidden']]]);

        $this->postJson('/api/users', $payload, ['Authorization' => 'test'])
            ->assertStatus(201);
    }

    public function testOperatorCannotAdjustStockButAdminCan(): void
    {
        $this->seed([UserSeeder::class, CategoryItemSeeder::class, MasterItemSeeder::class]);
        $operator = $this->createOperator();
        $masterItem = MasterItem::query()->firstOrFail();
        $payload = ['quantity' => 1, 'reason' => 'Koreksi test'];

        $this->postJson('/api/stockitems/'.$masterItem->id.'/adjustments', $payload, [
            'Authorization' => $operator->token,
        ])->assertStatus(403);

        $this->postJson('/api/stockitems/'.$masterItem->id.'/adjustments', $payload, [
            'Authorization' => 'test',
        ])->assertStatus(201);
    }

    public function testLoginRateLimitReturns429(): void
    {
        $this->seed([UserSeeder::class]);
        $payload = ['email' => 'limit@example.com', 'password' => 'salah'];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/users/login', $payload)->assertStatus(401);
        }

        $response = $this->postJson('/api/users/login', $payload)
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertHeader('X-RateLimit-Limit')
            ->assertJsonStructure(['message', 'retry_after']);

        $this->assertIsInt($response->json('retry_after'));
        $this->assertGreaterThan(0, $response->json('retry_after'));
        $this->assertStringContainsString('Terlalu banyak permintaan', $response->json('message'));
    }

    public function testApiRateLimitReturns429(): void
    {
        $this->seed([UserSeeder::class]);

        for ($attempt = 0; $attempt < 60; $attempt++) {
            $this->getJson('/api/users/current', ['Authorization' => 'test'])
                ->assertOk();
        }

        $response = $this->getJson('/api/users/current', ['Authorization' => 'test'])
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertHeader('X-RateLimit-Limit')
            ->assertJsonStructure(['message', 'retry_after']);

        $this->assertIsInt($response->json('retry_after'));
        $this->assertGreaterThan(0, $response->json('retry_after'));
        $this->assertStringContainsString('Terlalu banyak permintaan', $response->json('message'));
    }

    public function testUserCannotPromoteThemselvesThroughProfileUpdate(): void
    {
        $this->seed([UserSeeder::class]);
        $operator = $this->createOperator();

        $this->patchJson('/api/users/current', [
            'username' => 'operator',
            'password' => 'rahasia',
            'email' => 'operator@example.com',
            'role' => 'admin',
        ], ['Authorization' => $operator->token])->assertOk();

        $this->assertSame('operator', $operator->fresh()->role);
    }
}
