<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Module;
use App\Models\User;
use App\Models\WhatsAppContact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_update_and_delete_users_with_company_and_module_access(): void
    {
        $company = $this->makeCompany();
        $admin = $this->makeAdmin();
        $whatsapp = Module::where('slug', 'whatsapp')->firstOrFail();
        $sms = Module::where('slug', 'sms')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.users.create'))
            ->assertOk()
            ->assertSee('Módulos autorizados para este usuario');

        $this->post(route('admin.users.store'), [
            'name' => 'Operador Uno',
            'email' => 'operador@example.test',
            'password' => 'Strong-Test-Password-123!',
            'password_confirmation' => 'Strong-Test-Password-123!',
            'role' => 'user',
            'company_ids' => [$company->id],
            'module_ids' => [$whatsapp->id, $sms->id],
        ])
            ->assertRedirect(route('admin.users.index'));

        $user = User::where('email', 'operador@example.test')->firstOrFail();
        $this->assertSame('user', $user->role);
        $this->assertTrue(Hash::check('Strong-Test-Password-123!', $user->password));
        $this->assertTrue($user->companies->contains('id', $company->id));
        $this->assertTrue($user->modules->contains('id', $whatsapp->id));
        $this->assertTrue($user->modules->contains('id', $sms->id));

        $this->actingAs($admin)
            ->get(route('admin.users.edit', $user))
            ->assertOk()
            ->assertSee('Operador Uno');

        $this->put(route('admin.users.update', $user), [
            'name' => 'Operador Actualizado',
            'email' => 'operador@example.test',
            'role' => 'user',
            'company_ids' => [$company->id],
            'module_ids' => [$sms->id],
        ])->assertRedirect(route('admin.users.index'));

        $user->refresh();
        $this->assertSame('Operador Actualizado', $user->name);
        $this->assertTrue(Hash::check('Strong-Test-Password-123!', $user->password));
        $this->assertSame([$sms->id], $user->modules->modelKeys());

        $this->delete(route('admin.users.destroy', $user))
            ->assertRedirect(route('admin.users.index'));
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_user_module_grant_and_company_license_are_both_required(): void
    {
        $company = $this->makeCompany();
        $user = User::factory()->create();
        $user->companies()->attach($company);
        $whatsapp = Module::where('slug', 'whatsapp')->firstOrFail();

        $company->modules()->attach($whatsapp->id, [
            'enabled' => true,
            'normal_users_can_manage' => true,
        ]);

        $this->actingAs($user)
            ->get(route('whatsapp.messages.create', ['company_id' => $company->id]))
            ->assertForbidden();
        $this->get(route('dashboard', ['company_id' => $company->id]))
            ->assertOk()
            ->assertDontSee('WhatsApp informativo');

        $user->modules()->attach($whatsapp->id, ['enabled' => true]);
        $this->get(route('whatsapp.messages.create', ['company_id' => $company->id]))->assertOk();
        $this->get(route('dashboard', ['company_id' => $company->id]))
            ->assertOk()
            ->assertSee('WhatsApp informativo');

        $user->modules()->sync([]);
        $this->get(route('whatsapp.messages.create', ['company_id' => $company->id]))->assertForbidden();
        $this->get(route('dashboard', ['company_id' => $company->id]))
            ->assertOk()
            ->assertDontSee('WhatsApp informativo');
    }

    public function test_admin_crud_routes_are_hidden_from_normal_users_and_admin_bypasses_all_access_flags(): void
    {
        $company = $this->makeCompany(['active' => false]);
        $user = User::factory()->create();
        $admin = $this->makeAdmin();

        $this->actingAs($user)
            ->get(route('admin.users.index'))
            ->assertForbidden();
        $this->get(route('admin.companies.index'))->assertForbidden();
        $this->get(route('admin.modules.index'))->assertForbidden();

        $this->actingAs($admin)
            ->get(route('whatsapp.messages.create', ['company_id' => $company->id]))
            ->assertOk();
        $this->get(route('admin.companies.index'))
            ->assertOk()
            ->assertSee('Directorio de empresas')
            ->assertSee('data-crm-form', false)
            ->assertSee('data-crm-table', false);
        $this->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Directorio de usuarios')
            ->assertSee('data-crm-form', false)
            ->assertSee('data-crm-table', false);
    }

    public function test_admin_can_create_and_update_company_without_exposing_secrets(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->get(route('admin.companies.create'))
            ->assertOk()
            ->assertSee('Contraseña de API');

        $this->post(route('admin.companies.store'), [
            'name' => 'Empresa Nueva',
            'api_user' => 'api-user',
            'api_password' => 'secret-password',
            'office_id' => 'office-22',
            'auth_url' => 'https://api.example.test/auth',
            'personnel_url' => 'https://api.example.test/personnel',
            'active' => '1',
        ])
            ->assertRedirect(route('admin.companies.index'));

        $company = Company::where('name', 'Empresa Nueva')->firstOrFail();
        $company->update([
            'token' => 'cached-api-token',
            'token_expires_at' => now()->addHour(),
        ]);

        $this->get(route('admin.companies.index'))
            ->assertOk()
            ->assertSee('Empresa Nueva')
            ->assertDontSee('secret-password')
            ->assertDontSee('cached-api-token');

        $this->get(route('admin.companies.edit', $company))
            ->assertOk()
            ->assertDontSee('secret-password')
            ->assertDontSee('cached-api-token');

        $this->put(route('admin.companies.update', $company), [
            'name' => 'Empresa Renombrada',
            'api_user' => 'api-user-updated',
            'api_password' => '',
            'office_id' => 'office-22',
            'auth_url' => 'https://api.example.test/new-auth',
            'personnel_url' => 'https://api.example.test/personnel',
            'active' => '0',
        ])->assertRedirect(route('admin.companies.index'));

        $company->refresh();
        $this->assertSame('Empresa Renombrada', $company->name);
        $this->assertSame('secret-password', $company->api_password);
        $this->assertFalse($company->active);
        $this->assertNull($company->token);
        $this->assertNull($company->token_expires_at);
    }

    public function test_company_deletion_is_allowed_only_when_no_operational_data_exists(): void
    {
        $companyWithData = $this->makeCompany();
        $contact = WhatsAppContact::create([
            'company_id' => $companyWithData->id,
            'phone' => '+5215512345601',
        ]);
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->from(route('admin.companies.index'))
            ->delete(route('admin.companies.destroy', $companyWithData))
            ->assertRedirect(route('admin.companies.index'))
            ->assertSessionHasErrors('company');

        $this->assertDatabaseHas('companies', ['id' => $companyWithData->id]);
        $this->assertDatabaseHas('whatsapp_contacts', ['id' => $contact->id]);

        $emptyCompany = $this->makeCompany();
        $this->delete(route('admin.companies.destroy', $emptyCompany))
            ->assertRedirect(route('admin.companies.index'));
        $this->assertDatabaseMissing('companies', ['id' => $emptyCompany->id]);
    }

    public function test_last_admin_cannot_be_demoted_or_deleted(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->put(route('admin.users.update', $admin), [
                'name' => $admin->name,
                'email' => $admin->email,
                'role' => 'user',
            ])
            ->assertSessionHasErrors('role');

        $this->delete(route('admin.users.destroy', $admin))
            ->assertSessionHasErrors('user');

        $this->assertTrue($admin->fresh()->isAdmin());
    }

    public function test_inactive_company_is_unavailable_to_normal_user_but_not_to_admin(): void
    {
        $company = $this->makeCompany(['active' => false]);
        $user = User::factory()->create();
        $user->companies()->attach($company);
        $module = Module::where('slug', 'whatsapp')->firstOrFail();
        $user->modules()->attach($module->id, ['enabled' => true]);
        $company->modules()->attach($module->id, [
            'enabled' => true,
            'normal_users_can_manage' => true,
        ]);

        $this->actingAs($user)
            ->get(route('whatsapp.messages.create', ['company_id' => $company->id]))
            ->assertForbidden();

        $this->actingAs($this->makeAdmin())
            ->get(route('whatsapp.messages.create', ['company_id' => $company->id]))
            ->assertOk();
    }
}
