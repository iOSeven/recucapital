<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Module;
use App\Models\OutboundMessage;
use App\Models\User;
use App\Models\WhatsAppContact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_always_has_module_and_administration_access(): void
    {
        $company = $this->makeCompany();

        $this->actingAs($this->makeAdmin())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Gestión de cartera')
            ->assertSee('Módulos y permisos')
            ->assertSee('Administración')
            ->assertSee('Plantillas Meta')
            ->assertSee('Plantillas SMS');
        $this->get(route('whatsapp.messages.create', ['company_id' => $company->id]))
            ->assertOk();

        $this->get(route('admin.modules.index'))->assertOk();
        $this->get(route('admin.users.index'))->assertOk();
        $this->get(route('whatsapp.templates.index', ['company_id' => $company->id]))->assertOk();
    }

    public function test_normal_user_without_a_company_can_open_the_dashboard(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Sin empresa asignada');
    }

    public function test_normal_user_requires_a_company_module_and_manage_permission_for_crud(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUserForCompanies([$company], ['whatsapp', 'portfolio']);

        $this->actingAs($user)
            ->get(route('dashboard', ['company_id' => $company->id]))
            ->assertOk()
            ->assertSee('Cartera activa')
            ->assertSee('Recuperación mensual')
            ->assertSee('Actividad reciente')
            ->assertSee('Sin módulos disponibles');
        $this->get(route('whatsapp.messages.create', ['company_id' => $company->id]))
            ->assertForbidden();
        $this->get(route('personnel.index', ['company' => $company->id]))
            ->assertForbidden();

        $this->enableModule($company, 'whatsapp');
        $this->enableModule($company, 'portfolio');

        $this->get(route('whatsapp.messages.create', ['company_id' => $company->id]))->assertOk();
        $this->get(route('dashboard', ['company_id' => $company->id]))
            ->assertOk()
            ->assertSee('Gestión de cartera')
            ->assertSee('WhatsApp')
            ->assertDontSee('Contactos')
            ->assertDontSee('Plantillas Meta');
        $this->get(route('personnel.index', ['company' => $company->id]))
            ->assertOk()
            ->assertDontSee('Sincronizar');
        $this->post(route('personnel.sync', ['company_id' => $company->id]))
            ->assertForbidden();
        $this->get(route('whatsapp.contacts.index', ['company_id' => $company->id]))->assertOk();
        $this->get(route('whatsapp.contacts.create', ['company_id' => $company->id]))->assertForbidden();
        $this->get(route('whatsapp.templates.index', ['company_id' => $company->id]))->assertForbidden();
        $this->get(route('collections.sms.create', ['company_id' => $company->id]))->assertForbidden();

        $this->actingAs($this->makeAdmin())
            ->put(route('admin.modules.update', $company), [
                'modules' => [
                    'whatsapp' => [
                        'enabled' => '1',
                        'normal_users_can_manage' => '1',
                    ],
                    'portfolio' => [
                        'enabled' => '1',
                        'normal_users_can_manage' => '1',
                    ],
                ],
            ])
            ->assertRedirect(route('admin.modules.index', ['company_id' => $company->id]));

        $this->actingAs($user)
            ->get(route('dashboard', ['company_id' => $company->id]))
            ->assertOk()
            ->assertSee('Contactos')
            ->assertSee('Plantillas Meta')
            ->assertDontSee('Plantillas SMS');
        $this->get(route('whatsapp.contacts.create', ['company_id' => $company->id]))
            ->assertOk();

        $this->get(route('whatsapp.templates.index', ['company_id' => $company->id]))->assertOk();
        $this->get(route('personnel.index', ['company' => $company->id]))
            ->assertOk()
            ->assertSee('Sincronizar');
        $this->post(route('personnel.sync', ['company_id' => $company->id]))
            ->assertSessionHas('success');
    }

    public function test_normal_users_can_access_only_assigned_company_contact_lists(): void
    {
        $firstCompany = $this->makeCompany();
        $secondCompany = $this->makeCompany();
        $unassignedCompany = $this->makeCompany();
        $user = $this->makeUserForCompanies([$firstCompany, $secondCompany], ['whatsapp']);
        $this->enableModule($firstCompany, 'whatsapp', true);
        $this->enableModule($secondCompany, 'whatsapp');

        $firstContact = WhatsAppContact::create([
            'company_id' => $firstCompany->id,
            'phone' => '+5215512345601',
        ]);
        $secondContact = WhatsAppContact::create([
            'company_id' => $secondCompany->id,
            'phone' => '+5215512345601',
        ]);
        $foreignContact = WhatsAppContact::create([
            'company_id' => $unassignedCompany->id,
            'phone' => '+5215512345603',
        ]);

        $this->actingAs($user)
            ->getJson(route('whatsapp.contacts.table', ['company_id' => $firstCompany->id]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonFragment(['id' => $firstContact->id])
            ->assertJsonMissing(['id' => $secondContact->id]);

        $this->getJson(route('whatsapp.contacts.table', ['company_id' => $secondCompany->id]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonFragment(['id' => $secondContact->id])
            ->assertJsonMissing(['id' => $firstContact->id]);

        $this->get(route('whatsapp.contacts.index', ['company_id' => $unassignedCompany->id]))
            ->assertForbidden();

        $this->get(route('whatsapp.contacts.edit', [
            'contact' => $foreignContact->id,
            'company_id' => $firstCompany->id,
        ]))->assertNotFound();
    }

    public function test_message_history_does_not_follow_a_contact_moved_to_another_company(): void
    {
        $oldCompany = $this->makeCompany();
        $currentCompany = $this->makeCompany();
        $user = $this->makeUserForCompanies([$currentCompany], ['whatsapp', 'sms']);
        $this->enableModule($currentCompany, 'whatsapp');
        $this->enableModule($currentCompany, 'sms');

        $contact = WhatsAppContact::create([
            'company_id' => $currentCompany->id,
            'phone' => '+5215512345603',
        ]);
        OutboundMessage::create([
            'company_id' => $oldCompany->id,
            'whatsapp_contact_id' => $contact->id,
            'user_id' => $user->id,
            'recipient' => $contact->phone,
            'body' => 'Historial confidencial de la empresa anterior.',
            'channel' => 'sms',
            'status' => 'sent',
        ]);

        $this->actingAs($user)
            ->get(route('whatsapp.messages.create', ['company_id' => $currentCompany->id]))
            ->assertOk()
            ->assertDontSee('Historial confidencial de la empresa anterior.');

        $this->get(route('collections.sms.create', ['company_id' => $currentCompany->id]))
            ->assertOk()
            ->assertDontSee('Historial confidencial de la empresa anterior.');
    }

    public function test_module_controls_are_saved_per_company_and_user_company_assignments_are_admin_only(): void
    {
        $company = $this->makeCompany();
        $user = User::factory()->create();
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->put(route('admin.modules.update', $company), [
                'modules' => [
                    'sms' => [
                        'enabled' => '1',
                        'normal_users_can_manage' => '1',
                    ],
                ],
            ])
            ->assertRedirect(route('admin.modules.index', ['company_id' => $company->id]));

        $this->assertDatabaseHas('company_module', [
            'company_id' => $company->id,
            'module_id' => Module::where('slug', 'sms')->value('id'),
            'enabled' => true,
            'normal_users_can_manage' => true,
        ]);

        $this->put(route('admin.users.update', $user), [
            'name' => $user->name,
            'email' => $user->email,
            'role' => 'user',
            'company_ids' => [$company->id],
            'module_ids' => [Module::where('slug', 'sms')->value('id')],
        ])->assertRedirect(route('admin.users.index'));

        $this->assertTrue($user->fresh()->companies->contains('id', $company->id));

        $this->actingAs($user)
            ->get(route('admin.modules.index'))
            ->assertForbidden();
    }

    public function test_module_expiration_is_inclusive_and_only_restricts_normal_users(): void
    {
        $company = $this->makeCompany();
        $secondCompany = $this->makeCompany();
        $user = $this->makeUserForCompanies([$company, $secondCompany], ['whatsapp']);
        $module = Module::query()->where('slug', 'whatsapp')->firstOrFail();

        $this->actingAs($this->makeAdmin())
            ->put(route('admin.modules.update', $company), [
                'modules' => [
                    'whatsapp' => [
                        'enabled' => '1',
                        'valid_until' => '2026-12-31',
                    ],
                ],
            ])
            ->assertRedirect(route('admin.modules.index', ['company_id' => $company->id]));
        $this->put(route('admin.modules.update', $secondCompany), [
            'modules' => [
                'whatsapp' => [
                    'enabled' => '1',
                    'valid_until' => '2027-01-05',
                ],
            ],
        ])->assertRedirect(route('admin.modules.index', ['company_id' => $secondCompany->id]));

        $this->assertDatabaseHas('company_module', [
            'company_id' => $company->id,
            'module_id' => $module->id,
            'enabled' => true,
            'valid_until' => '2026-12-31',
        ]);
        $this->assertDatabaseHas('company_module', [
            'company_id' => $secondCompany->id,
            'module_id' => $module->id,
            'enabled' => true,
            'valid_until' => '2027-01-05',
        ]);
        $this->get(route('admin.modules.index', ['company_id' => $company->id]))
            ->assertOk()
            ->assertSee('module-valid-until-'.$module->id, false);

        $this->travelTo(Carbon::parse('2026-12-31 23:59:00'));
        $this->actingAs($user)
            ->get(route('whatsapp.messages.create', ['company_id' => $company->id]))
            ->assertOk();

        $this->travelTo(Carbon::parse('2027-01-01 00:00:00'));
        $this->get(route('whatsapp.messages.create', ['company_id' => $company->id]))
            ->assertForbidden();
        $this->get(route('whatsapp.messages.create', ['company_id' => $secondCompany->id]))
            ->assertOk();

        $this->travelTo(Carbon::parse('2027-01-06 00:00:00'));
        $this->get(route('whatsapp.messages.create', ['company_id' => $secondCompany->id]))
            ->assertForbidden();
        $this->actingAs($this->makeAdmin())
            ->get(route('whatsapp.messages.create', ['company_id' => $secondCompany->id]))
            ->assertOk();
    }

    public function test_admin_promotion_command_requires_an_existing_account(): void
    {
        $user = User::factory()->create();

        $this->assertSame(0, Artisan::call('users:make-admin', ['email' => $user->email]));
        $this->assertTrue($user->fresh()->isAdmin());

        $this->assertSame(1, Artisan::call('users:make-admin', ['email' => 'missing@example.test']));
    }

    public function test_new_users_cannot_assign_themselves_the_admin_role(): void
    {
        $user = User::factory()->create();

        $this->assertFalse($user->isAdmin());
        $this->assertSame('user', $user->fresh()->role);
    }

    private function makeUserForCompanies(array $companies, array $modules = []): User
    {
        $user = User::factory()->create();
        $user->companies()->sync(collect($companies)->pluck('id')->all());
        $moduleAccess = Module::query()
            ->whereIn('slug', $modules)
            ->get()
            ->mapWithKeys(fn (Module $module) => [$module->id => ['enabled' => true]])
            ->all();
        $user->modules()->sync($moduleAccess);

        return $user;
    }

    private function enableModule(Company $company, string $slug, bool $canManage = false): void
    {
        $module = Module::query()->where('slug', $slug)->firstOrFail();
        $company->modules()->syncWithoutDetaching([
            $module->id => [
                'enabled' => true,
                'normal_users_can_manage' => $canManage,
            ],
        ]);
    }
}
