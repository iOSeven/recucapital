<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TestUserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_test_user_seeder_creates_and_updates_the_configured_account(): void
    {
        config([
            'testing.user_email' => 'pruebas@pruebas.com',
            'testing.user_password' => 'Local-Test-Password-123!',
        ]);

        $this->seed(UserSeeder::class);
        $this->seed(UserSeeder::class);

        $this->assertDatabaseCount('users', 1);
        $user = User::where('email', 'pruebas@pruebas.com')->firstOrFail();
        $this->assertSame('Usuario de pruebas', $user->name);
        $this->assertSame('admin', $user->role);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('Local-Test-Password-123!', $user->password));
    }
}
