<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    public function testCommandCreatesAdmin(): void
    {
        $this->artisan('app:create-admin', [
            'name' => 'adminbaru',
            'email' => 'adminbaru@example.com',
            'password' => 'rahasia123',
        ])->assertSuccessful();

        $user = User::where('email', 'adminbaru@example.com')->first();

        $this->assertNotNull($user);
        $this->assertSame('admin', $user->role);
        $this->assertTrue(Hash::check('rahasia123', $user->password));
    }

    public function testCommandPromotesExistingUser(): void
    {
        $user = User::create([
            'username' => 'operatorlama',
            'email' => 'operatorlama@example.com',
            'password' => Hash::make('lama'),
            'role' => 'operator',
        ]);

        $this->artisan('app:create-admin', [
            'name' => 'operatorlama',
            'email' => 'operatorlama@example.com',
            'password' => 'baru123',
        ])->assertSuccessful();

        $user->refresh();

        $this->assertSame('admin', $user->role);
        $this->assertTrue(Hash::check('baru123', $user->password));
    }
}
