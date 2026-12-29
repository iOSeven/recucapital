<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('La cuenta de pruebas solo se crea en entornos local o testing.');

            return;
        }

        $email = config('testing.user_email');
        $password = config('testing.user_password');

        if (blank($email) || blank($password)) {
            throw new RuntimeException('Configura TEST_USER_EMAIL y TEST_USER_PASSWORD en .env antes de crear la cuenta de pruebas.');
        }

        $user = User::updateOrCreate(
            ['email' => $email],
            [
                'name' => 'Usuario de pruebas',
                'email_verified_at' => now(),
                'password' => Hash::make($password),
            ]
        );
        $user->forceFill(['role' => 'admin'])->save();

        $this->command?->info("Cuenta de pruebas lista: {$email}");
    }
}
