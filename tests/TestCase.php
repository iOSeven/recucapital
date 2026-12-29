<?php

namespace Tests;

use App\Models\Company;
use App\Models\User;
use App\Models\WhatsAppContact;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function makeCompany(array $attributes = []): Company
    {
        return Company::create([
            'name' => fake()->unique()->company(),
            'api_user' => 'test-user',
            'api_password' => 'test-password',
            'office_id' => 'test-office',
            'auth_url' => 'https://example.test/auth',
            'personnel_url' => 'https://example.test/personnel',
            ...$attributes,
        ]);
    }

    protected function makeAdmin(array $attributes = []): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'admin', ...$attributes])->save();

        return $user;
    }

    protected function makeContact(array $attributes = []): WhatsAppContact
    {
        return WhatsAppContact::create([
            'company_id' => Company::query()->firstOrFail()->id,
            ...$attributes,
        ]);
    }
}
