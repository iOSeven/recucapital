<?php

namespace Tests\Feature;

use App\Exports\WhatsAppContactsTemplateExport;
use App\Jobs\SendWhatsAppMessage;
use App\Models\Company;
use App\Models\Module;
use App\Models\User;
use App\Models\WhatsAppContact;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppTemplate;
use App\Services\Integrations\WhatsAppCloudApi;
use App\Services\WhatsAppTemplatePayloadBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class WhatsAppMessagingTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = $this->makeCompany();
    }

    public function test_contact_and_message_screens_render_for_authenticated_users(): void
    {
        $this->actingAs($this->makeAdmin());

        $this->get(route('whatsapp.contacts.index'))
            ->assertOk()
            ->assertSee(route('whatsapp.contacts.import'))
            ->assertSee('nombre, telefono, monto, pago_unico, descuento')
            ->assertSee('Directorio de contactos')
            ->assertSee('data-crm-table', false);
        $this->get(route('whatsapp.contacts.create'))
            ->assertOk()
            ->assertSee('name="is_opted_in" value="1" checked', false)
            ->assertSee('name="sms_is_opted_in" value="1" checked', false)
            ->assertSee('value="Sucursal"', false);
        $this->get(route('whatsapp.messages.create'))
            ->assertOk()
            ->assertSee('whatsapp-contact-table')
            ->assertSee('select-eligible-page')
            ->assertSee('contact-status-filter')
            ->assertSee('template_id')
            ->assertSee('Plantilla aprobada en Meta')
            ->assertDontSee('name="body"');
        $this->get(route('whatsapp.templates.index'))
            ->assertOk()
            ->assertSee('Registrar plantilla')
            ->assertSee('Catálogo de plantillas')
            ->assertSee('data-crm-form', false)
            ->assertSee('data-crm-table', false)
            ->assertSee('Origen de <span data-param-reference></span>', false)
            ->assertSee('UTILITY (fija)');
        $this->get(route('whatsapp.messages.create'))
            ->assertSee('Entregado')
            ->assertSee('Leído')
            ->assertSee('webhook de Meta');
    }

    public function test_contact_management_table_paginates_and_returns_selected_record_data(): void
    {
        $this->makeContact([
            'company_id' => $this->company->id,
            'name' => 'Ana Contacto',
            'phone' => '+5215512345601',
        ]);
        $this->makeContact([
            'company_id' => $this->company->id,
            'name' => 'Luis Contacto',
            'phone' => '+5215512345602',
        ]);

        $response = $this->actingAs($this->makeAdmin())
            ->getJson(route('whatsapp.contacts.manage-table', [
                'company_id' => $this->company->id,
                'draw' => 1,
                'start' => 0,
                'length' => 1,
            ]))
            ->assertOk()
            ->assertJsonPath('recordsTotal', 2)
            ->assertJsonPath('recordsFiltered', 2);

        $this->assertCount(1, $response->json('data'));
        $this->assertNotEmpty($response->json('data.0.crm_record.updateUrl'));
        $this->assertNotEmpty($response->json('data.0.crm_record.deleteUrl'));
    }

    public function test_contact_management_table_does_not_expose_edit_data_to_read_only_users(): void
    {
        $contact = $this->makeContact([
            'company_id' => $this->company->id,
            'name' => 'Contacto de solo lectura',
            'phone' => '+5215512345603',
        ]);
        $user = User::factory()->create();
        $user->companies()->attach($this->company->id);
        $module = Module::query()->where('slug', 'whatsapp')->firstOrFail();
        $user->modules()->attach($module->id, ['enabled' => true]);
        $this->company->modules()->attach($module->id, [
            'enabled' => true,
            'normal_users_can_manage' => false,
        ]);

        $this->actingAs($user)
            ->getJson(route('whatsapp.contacts.manage-table', [
                'company_id' => $this->company->id,
            ]))
            ->assertOk()
            ->assertJsonPath('data.0.id', $contact->id)
            ->assertJsonPath('data.0.crm_record', null);
    }

    public function test_template_registry_saves_approved_named_parameters_and_static_url_button(): void
    {
        $this->actingAs($this->makeAdmin())
            ->post(route('whatsapp.templates.store'), [
                'name' => 'account_notice',
                'language' => 'es_MX',
                'status' => 'APPROVED',
                'body_preview' => 'Hola {{nombre}}, revisa tu aviso.',
                'parameter_format' => 'named',
                'parameters' => [
                    ['name' => 'nombre', 'source' => 'contact_name'],
                ],
                'has_url_button' => '1',
                'button_label' => 'Ver aviso',
                'button_url' => 'https://example.com/aviso',
            ])
            ->assertRedirect(route('whatsapp.templates.index', ['company_id' => $this->company->id]));

        $this->assertDatabaseHas('whatsapp_templates', [
            'name' => 'account_notice',
            'language' => 'es_MX',
            'category' => 'UTILITY',
            'status' => 'APPROVED',
            'parameter_format' => 'named',
            'url_button_label' => 'Ver aviso',
            'url_button_url' => 'https://example.com/aviso',
        ]);
        $this->assertSame(
            [['name' => 'nombre', 'source' => 'contact_name', 'value' => null]],
            WhatsAppTemplate::query()->firstOrFail()->parameters
        );
    }

    public function test_template_registry_can_update_and_delete_entries(): void
    {
        $template = $this->approvedTemplate();
        $user = $this->makeAdmin();

        $this->actingAs($user)
            ->put(route('whatsapp.templates.update', $template), [
                'name' => 'updated_notice',
                'language' => 'es_MX',
                'status' => 'PENDING',
                'body_preview' => 'Nuevo aviso.',
                'parameter_format' => 'none',
            ])
            ->assertRedirect(route('whatsapp.templates.index', ['company_id' => $this->company->id]));

        $this->assertDatabaseHas('whatsapp_templates', [
            'id' => $template->id,
            'name' => 'updated_notice',
            'status' => 'PENDING',
            'body_preview' => 'Nuevo aviso.',
        ]);

        $this->delete(route('whatsapp.templates.destroy', $template->fresh()))
            ->assertRedirect(route('whatsapp.templates.index', ['company_id' => $this->company->id]));

        $this->assertDatabaseMissing('whatsapp_templates', ['id' => $template->id]);
    }

    public function test_template_registry_rejects_mismatched_variables_and_unavailable_contact_fields(): void
    {
        $this->actingAs($this->makeAdmin())
            ->from(route('whatsapp.templates.index'))
            ->post(route('whatsapp.templates.store'), [
                'name' => 'account_notice',
                'language' => 'es_MX',
                'status' => 'APPROVED',
                'body_preview' => 'Hola {{nombre}}.',
                'parameter_format' => 'named',
                'parameters' => [
                    ['name' => 'nombre', 'source' => 'monto'],
                ],
            ])
            ->assertRedirect(route('whatsapp.templates.index'))
            ->assertSessionHasErrors(['parameters.0.source']);

        $this->assertDatabaseCount('whatsapp_templates', 0);
    }

    public function test_contact_can_be_created_with_recorded_consent(): void
    {
        $this->actingAs($this->makeAdmin())
            ->post(route('whatsapp.contacts.store'), [
                'name' => 'Ana Pérez',
                'phone' => '+5215512345678',
                'is_opted_in' => '1',
                'consent_source' => 'Formulario web',
            ])
            ->assertRedirect(route('whatsapp.contacts.index'));

        $this->assertDatabaseHas('whatsapp_contacts', [
            'phone' => '+5215512345678',
            'is_opted_in' => true,
            'consent_source' => 'Formulario web',
        ]);
        $this->assertNotNull(WhatsAppContact::first()->opted_in_at);
    }

    public function test_excel_upload_defaults_new_contacts_to_branch_consent_and_preserves_existing_preferences(): void
    {
        $lastMessageSentAt = now()->subDays(10);
        $existing = $this->makeContact([
            'name' => 'Nombre anterior',
            'phone' => '+5215512345678',
            'monto' => '100 MXN',
            'pago_unico' => '90.00',
            'descuento' => '10%',
            'is_opted_in' => true,
            'opted_in_at' => now()->subMonth(),
            'consent_source' => 'Formulario web',
            'sms_is_opted_in' => false,
            'last_message_sent_at' => $lastMessageSentAt,
        ]);
        $optedOut = $this->makeContact([
            'name' => 'Baja existente',
            'phone' => '+5215512345677',
            'is_opted_in' => false,
            'opted_out_at' => now()->subDay(),
            'consent_source' => 'Baja solicitada',
            'sms_is_opted_in' => false,
            'sms_opted_out_at' => now()->subDay(),
            'sms_consent_source' => 'Baja solicitada',
        ]);
        $csv = UploadedFile::fake()->createWithContent(
            'contactos.csv',
            "nombre,telefono,monto,pago_unico,descuento\nAna Pérez,+5215512345678,\"$2,500.50 MXN\",120.00,20%\nBaja existente,+5215512345677,200,10.00,10%\nLuis López,+5215512345679,1800,230.00,15%\n"
        );

        $this->actingAs($this->makeAdmin())
            ->post(route('whatsapp.contacts.import'), ['file' => $csv])
            ->assertRedirect(route('whatsapp.contacts.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('whatsapp_contacts', 3);
        $this->assertDatabaseHas('whatsapp_contacts', [
            'id' => $existing->id,
            'name' => 'Ana Pérez',
            'monto' => '$2,500.50 MXN',
            'pago_unico' => '120.00',
            'descuento' => '20%',
            'is_opted_in' => true,
            'consent_source' => 'Formulario web',
            'sms_is_opted_in' => false,
        ]);
        $this->assertSame($lastMessageSentAt->timestamp, $existing->fresh()->last_message_sent_at->timestamp);
        $this->assertDatabaseHas('whatsapp_contacts', [
            'phone' => '+5215512345679',
            'name' => 'Luis López',
            'monto' => '1800',
            'pago_unico' => '230.00',
            'descuento' => '15%',
            'is_opted_in' => true,
            'consent_source' => 'Sucursal',
            'sms_is_opted_in' => true,
            'sms_consent_source' => 'Sucursal',
        ]);
        $this->assertNotNull(WhatsAppContact::query()->where('phone', '+5215512345679')->value('opted_in_at'));
        $this->assertNotNull(WhatsAppContact::query()->where('phone', '+5215512345679')->value('sms_opted_in_at'));
        $this->assertSame($optedOut->opted_out_at->timestamp, $optedOut->fresh()->opted_out_at->timestamp);
        $this->assertFalse($optedOut->fresh()->is_opted_in);
        $this->assertFalse($optedOut->fresh()->sms_is_opted_in);
    }

    public function test_import_without_payment_column_preserves_existing_payment_amount(): void
    {
        $contact = $this->makeContact([
            'phone' => '+5215512345678',
            'pago_unico' => '85.50',
        ]);
        $csv = UploadedFile::fake()->createWithContent(
            'contactos.csv',
            "nombre,telefono,monto,descuento\nAna Pérez,+5215512345678,1000.00,10%\n"
        );

        $this->actingAs($this->makeAdmin())
            ->post(route('whatsapp.contacts.import'), ['file' => $csv])
            ->assertRedirect(route('whatsapp.contacts.index'))
            ->assertSessionHas('success');

        $this->assertSame('85.50', $contact->fresh()->pago_unico);
    }

    public function test_excel_upload_rejects_invalid_rows_without_partial_import(): void
    {
        $csv = UploadedFile::fake()->createWithContent(
            'contactos.csv',
            "nombre,telefono,monto,descuento\nAna Pérez,no-es-telefono,100,10\n"
        );

        $this->actingAs($this->makeAdmin())
            ->from(route('whatsapp.contacts.index'))
            ->post(route('whatsapp.contacts.import'), ['file' => $csv])
            ->assertRedirect(route('whatsapp.contacts.index'))
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('whatsapp_contacts', 0);
    }

    public function test_excel_upload_rejects_discount_without_percentage_format(): void
    {
        $csv = UploadedFile::fake()->createWithContent(
            'contactos.csv',
            "nombre,telefono,monto,descuento\nAna Pérez,+5215512345678,100,60\n"
        );

        $this->actingAs($this->makeAdmin())
            ->from(route('whatsapp.contacts.index'))
            ->post(route('whatsapp.contacts.import'), ['file' => $csv])
            ->assertRedirect(route('whatsapp.contacts.index'))
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('whatsapp_contacts', 0);
    }

    public function test_downloaded_excel_template_imports_all_values_as_text(): void
    {
        $content = Excel::raw(new WhatsAppContactsTemplateExport, ExcelWriter::XLSX);
        $file = UploadedFile::fake()->createWithContent('plantilla.xlsx', $content);

        $this->actingAs($this->makeAdmin())
            ->post(route('whatsapp.contacts.import'), ['file' => $file])
            ->assertRedirect(route('whatsapp.contacts.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('whatsapp_contacts', [
            'phone' => '+5215512345678',
            'monto' => '1500.00',
            'descuento' => '60%',
            'is_opted_in' => true,
            'consent_source' => 'Sucursal',
            'sms_is_opted_in' => true,
            'sms_consent_source' => 'Sucursal',
        ]);
    }

    public function test_opted_in_contact_requires_valid_phone_and_consent_source(): void
    {
        $this->actingAs($this->makeAdmin())
            ->from(route('whatsapp.contacts.create'))
            ->post(route('whatsapp.contacts.store'), [
                'phone' => '5551234567',
                'is_opted_in' => '1',
            ])
            ->assertRedirect(route('whatsapp.contacts.create'))
            ->assertSessionHasErrors(['phone', 'consent_source']);
    }

    public function test_contact_can_opt_out_and_be_deleted_without_losing_message_history(): void
    {
        $user = $this->makeAdmin();
        $contact = $this->makeContact([
            'phone' => '+5215512345678',
            'is_opted_in' => true,
            'opted_in_at' => now(),
            'consent_source' => 'Formulario web',
        ]);
        $message = WhatsAppMessage::create([
            'whatsapp_contact_id' => $contact->id,
            'recipient' => $contact->phone,
            'body' => 'Mensaje informativo',
            'status' => 'sent',
        ]);

        $this->actingAs($user)
            ->put(route('whatsapp.contacts.update', $contact), [
                'phone' => $contact->phone,
            ])
            ->assertRedirect(route('whatsapp.contacts.index'));

        $this->assertDatabaseHas('whatsapp_contacts', [
            'id' => $contact->id,
            'is_opted_in' => false,
        ]);
        $this->assertNotNull($contact->fresh()->opted_out_at);

        $this->delete(route('whatsapp.contacts.destroy', $contact))
            ->assertRedirect(route('whatsapp.contacts.index'));

        $this->assertDatabaseHas('whatsapp_messages', [
            'id' => $message->id,
            'whatsapp_contact_id' => null,
        ]);
    }

    public function test_bulk_submission_queues_messages_only_for_opted_in_contacts(): void
    {
        Queue::fake();
        $this->configureWhatsApp();
        $template = $this->approvedTemplate([
            'body_preview' => 'Hola {{nombre}}, revisa tu aviso.',
            'parameter_format' => 'named',
            'parameters' => [
                ['name' => 'nombre', 'source' => 'contact_name', 'value' => null],
            ],
        ]);
        $user = $this->makeAdmin();
        $contact = $this->makeContact([
            'name' => 'Ana',
            'phone' => '+5215512345678',
            'is_opted_in' => true,
            'opted_in_at' => now(),
            'consent_source' => 'Formulario web',
        ]);

        $this->actingAs($user)
            ->post(route('whatsapp.messages.store'), [
                'contact_ids' => [$contact->id],
                'template_id' => $template->id,
                'consent_confirmation' => '1',
            ])
            ->assertRedirect(route('whatsapp.messages.create', ['company_id' => $this->company->id]));

        $this->assertDatabaseHas('whatsapp_messages', [
            'whatsapp_contact_id' => $contact->id,
            'recipient' => $contact->phone,
            'body' => 'Hola Ana, revisa tu aviso.',
            'status' => 'queued',
            'template_name' => $template->name,
            'template_language' => $template->language,
            'user_id' => $user->id,
        ]);
        $this->assertSame([[
            'type' => 'body',
            'parameters' => [[
                'type' => 'text',
                'text' => 'Ana',
                'parameter_name' => 'nombre',
            ]],
        ]], WhatsAppMessage::query()->firstOrFail()->template_components);
        Queue::assertPushed(SendWhatsAppMessage::class);
    }

    public function test_bulk_submission_renders_positional_template_parameters_in_order(): void
    {
        Queue::fake();
        $this->configureWhatsApp();
        $template = $this->approvedTemplate([
            'body_preview' => 'Hola {{1}}, tu número registrado es {{2}}.',
            'parameter_format' => 'positional',
            'parameters' => [
                ['name' => null, 'source' => 'contact_name', 'value' => null],
                ['name' => null, 'source' => 'contact_phone', 'value' => null],
            ],
        ]);
        $contact = $this->makeContact([
            'name' => 'Ana',
            'phone' => '+5215512345678',
            'is_opted_in' => true,
            'opted_in_at' => now(),
            'consent_source' => 'Formulario web',
        ]);

        $this->actingAs($this->makeAdmin())
            ->post(route('whatsapp.messages.store'), [
                'contact_ids' => [$contact->id],
                'template_id' => $template->id,
                'consent_confirmation' => '1',
            ])
            ->assertRedirect(route('whatsapp.messages.create', ['company_id' => $this->company->id]));

        $message = WhatsAppMessage::query()->firstOrFail();
        $this->assertSame('Hola Ana, tu número registrado es +5215512345678.', $message->body);
        $this->assertSame([
            [
                'type' => 'body',
                'parameters' => [
                    ['type' => 'text', 'text' => 'Ana'],
                    ['type' => 'text', 'text' => '+5215512345678'],
                ],
            ],
        ], $message->template_components);
        Queue::assertPushed(SendWhatsAppMessage::class);
    }

    public function test_info_cta_template_renders_credit_variables_and_sends_meta_body_parameters(): void
    {
        Queue::fake();
        $this->configureWhatsApp();
        $this->company->update(['name' => 'Banco Azteca']);
        $bodyPreview = 'Hola {{1}}, te informamos que tu línea de crédito con {{2}} por ${{3}} pesos presenta un saldo pendiente. Puedes liquidarla y cerrar la cuenta con un pago único de ${{4}} pesos en sucursal o a través de los canales oficiales.';
        $contact = $this->makeContact([
            'company_id' => $this->company->id,
            'name' => 'Isamar Lopez Flores',
            'phone' => '+5215512345678',
            'monto' => '1,000.00',
            'descuento' => '88%',
            'pago_unico' => '120.00',
            'is_opted_in' => true,
            'opted_in_at' => now(),
            'consent_source' => 'Formulario web',
        ]);

        $this->actingAs($this->makeAdmin())
            ->post(route('whatsapp.templates.store'), [
                'name' => 'info_cta_v1',
                'language' => 'es_MX',
                'status' => 'APPROVED',
                'body_preview' => $bodyPreview,
                'parameter_format' => 'positional',
                'parameters' => [
                    ['source' => 'contact_name'],
                    ['source' => 'contact_company'],
                    ['source' => 'contact_amount'],
                    ['source' => 'contact_payment'],
                ],
            ])
            ->assertRedirect(route('whatsapp.templates.index', ['company_id' => $this->company->id]));

        $template = WhatsAppTemplate::query()->where('name', 'info_cta_v1')->firstOrFail();
        $this->post(route('whatsapp.messages.store'), [
            'contact_ids' => [$contact->id],
            'template_id' => $template->id,
            'consent_confirmation' => '1',
        ])->assertRedirect(route('whatsapp.messages.create', ['company_id' => $this->company->id]));

        $message = WhatsAppMessage::query()->firstOrFail();
        $this->assertSame(
            'Hola Isamar Lopez Flores, te informamos que tu línea de crédito con Banco Azteca por $1,000.00 pesos presenta un saldo pendiente. Puedes liquidarla y cerrar la cuenta con un pago único de $120.00 pesos en sucursal o a través de los canales oficiales.',
            $message->body
        );
        $expectedParameters = [
            ['type' => 'text', 'text' => 'Isamar Lopez Flores'],
            ['type' => 'text', 'text' => 'Banco Azteca'],
            ['type' => 'text', 'text' => '1,000.00'],
            ['type' => 'text', 'text' => '120.00'],
        ];
        $this->assertSame([[
            'type' => 'body',
            'parameters' => $expectedParameters,
        ]], $message->template_components);
        $this->assertSame([
            ['name' => null, 'source' => 'contact_name', 'value' => null],
            ['name' => null, 'source' => 'contact_company', 'value' => null],
            ['name' => null, 'source' => 'contact_amount', 'value' => null],
            ['name' => null, 'source' => 'contact_payment', 'value' => null],
        ], $message->template_definition['parameters']);

        Http::fake([
            'https://graph.facebook.com/v*/123456/messages' => Http::response([
                'messages' => [['id' => 'wamid.info-cta']],
            ], 200),
        ]);
        $contact->update([
            'name' => 'Isamar Lopez Flores Actualizada',
            'monto' => '2,000.00',
            'descuento' => '90%',
            'pago_unico' => '987.65',
        ]);
        $this->company->update(['name' => 'Banco Azteca Actualizado']);
        $this->runWhatsAppJob($message);

        $expectedParameters = [
            ['type' => 'text', 'text' => 'Isamar Lopez Flores Actualizada'],
            ['type' => 'text', 'text' => 'Banco Azteca Actualizado'],
            ['type' => 'text', 'text' => '2,000.00'],
            ['type' => 'text', 'text' => '987.65'],
        ];

        Http::assertSent(fn ($request) => $request->url() === 'https://graph.facebook.com/v25.0/123456/messages'
            && $request['to'] === '+5215512345678'
            && $request['type'] === 'template'
            && $request['template']['name'] === 'info_cta_v1'
            && $request['template']['language']['code'] === 'es_MX'
            && $request['template']['components'] === [[
                'type' => 'body',
                'parameters' => $expectedParameters,
            ]]);
        $this->assertSame(
            'Hola Isamar Lopez Flores Actualizada, te informamos que tu línea de crédito con Banco Azteca Actualizado por $2,000.00 pesos presenta un saldo pendiente. Puedes liquidarla y cerrar la cuenta con un pago único de $987.65 pesos en sucursal o a través de los canales oficiales.',
            $message->fresh()->body
        );
        $this->assertDatabaseHas('whatsapp_messages', [
            'id' => $message->id,
            'status' => 'sent',
            'provider_message_id' => 'wamid.info-cta',
        ]);
    }

    public function test_job_fails_without_sending_when_a_mapped_contact_value_becomes_invalid(): void
    {
        Queue::fake();
        $this->configureWhatsApp();
        $template = $this->approvedTemplate([
            'body_preview' => 'Tu pago único es ${{1}}.',
            'parameter_format' => 'positional',
            'parameters' => [
                ['name' => null, 'source' => 'contact_payment', 'value' => null],
            ],
        ]);
        $contact = $this->makeContact([
            'phone' => '+5215512345678',
            'monto' => '1000.00',
            'descuento' => '80%',
            'pago_unico' => '120.00',
            'is_opted_in' => true,
            'opted_in_at' => now(),
            'consent_source' => 'Formulario web',
        ]);

        $this->actingAs($this->makeAdmin())
            ->post(route('whatsapp.messages.store'), [
                'contact_ids' => [$contact->id],
                'template_id' => $template->id,
                'consent_confirmation' => '1',
            ])
            ->assertRedirect(route('whatsapp.messages.create', ['company_id' => $this->company->id]));

        $message = WhatsAppMessage::query()->firstOrFail();
        $contact->update(['pago_unico' => null]);
        Http::fake();

        $this->runWhatsAppJob($message);

        $this->assertDatabaseHas('whatsapp_messages', [
            'id' => $message->id,
            'status' => 'failed',
            'error' => 'Cada contacto debe tener un pago único decimal válido, por ejemplo 120.00.',
        ]);
        Http::assertNothingSent();
    }

    public function test_job_cancels_if_the_recipient_phone_changes_after_queueing(): void
    {
        Queue::fake();
        $this->configureWhatsApp();
        $contact = $this->makeContact([
            'phone' => '+5215512345678',
            'is_opted_in' => true,
            'opted_in_at' => now(),
            'consent_source' => 'Formulario web',
        ]);
        $template = $this->approvedTemplate();

        $this->actingAs($this->makeAdmin())
            ->post(route('whatsapp.messages.store'), [
                'contact_ids' => [$contact->id],
                'template_id' => $template->id,
                'consent_confirmation' => '1',
            ])
            ->assertRedirect(route('whatsapp.messages.create', ['company_id' => $this->company->id]));

        $message = WhatsAppMessage::query()->firstOrFail();
        $contact->update(['phone' => '+5215512345679']);
        Http::fake();

        $this->runWhatsAppJob($message);

        $this->assertDatabaseHas('whatsapp_messages', [
            'id' => $message->id,
            'status' => 'cancelled',
            'error' => 'El teléfono o la empresa del contacto cambió después de preparar el envío. Vuelve a generarlo.',
        ]);
        Http::assertNothingSent();
    }

    public function test_bulk_submission_rejects_contacts_without_current_consent(): void
    {
        Queue::fake();
        $this->configureWhatsApp();
        $template = $this->approvedTemplate();
        $user = $this->makeAdmin();
        $contact = $this->makeContact([
            'phone' => '+5215512345678',
            'is_opted_in' => false,
            'opted_out_at' => now(),
        ]);

        $this->actingAs($user)
            ->from(route('whatsapp.messages.create'))
            ->post(route('whatsapp.messages.store'), [
                'contact_ids' => [$contact->id],
                'template_id' => $template->id,
                'consent_confirmation' => '1',
            ])
            ->assertRedirect(route('whatsapp.messages.create'))
            ->assertSessionHasErrors('contact_ids');

        $this->assertDatabaseCount('whatsapp_messages', 0);
        Queue::assertNothingPushed();
    }

    public function test_bulk_submission_rejects_unapproved_templates(): void
    {
        Queue::fake();
        $this->configureWhatsApp();
        $template = $this->approvedTemplate(['status' => 'PENDING']);
        $contact = $this->makeContact([
            'name' => 'Ana',
            'phone' => '+5215512345678',
            'is_opted_in' => true,
            'opted_in_at' => now(),
            'consent_source' => 'Formulario web',
        ]);

        $this->actingAs($this->makeAdmin())
            ->from(route('whatsapp.messages.create'))
            ->post(route('whatsapp.messages.store'), [
                'contact_ids' => [$contact->id],
                'template_id' => $template->id,
                'consent_confirmation' => '1',
            ])
            ->assertRedirect(route('whatsapp.messages.create'))
            ->assertSessionHasErrors('template_id');

        $this->assertDatabaseCount('whatsapp_messages', 0);
        Queue::assertNothingPushed();
    }

    public function test_contact_datatable_filters_eligible_contacts_and_includes_sent_status(): void
    {
        $user = $this->makeAdmin();
        $eligible = $this->makeContact([
            'name' => 'Ana Pérez',
            'phone' => '+5215512345678',
            'is_opted_in' => true,
            'opted_in_at' => now(),
            'consent_source' => 'Formulario web',
        ]);
        $olderSend = $this->makeContact([
            'name' => 'Ana Rodríguez',
            'phone' => '+5215512345680',
            'is_opted_in' => true,
            'opted_in_at' => now(),
            'consent_source' => 'Formulario web',
            'last_message_sent_at' => now()->subDays(8),
        ]);
        $recentSend = $this->makeContact([
            'name' => 'Ana Torres',
            'phone' => '+5215512345681',
            'is_opted_in' => true,
            'opted_in_at' => now(),
            'consent_source' => 'Formulario web',
            'last_message_sent_at' => now()->subDays(3),
        ]);
        $queued = $this->makeContact([
            'name' => 'Ana Vega',
            'phone' => '+5215512345682',
            'is_opted_in' => true,
            'opted_in_at' => now(),
            'consent_source' => 'Formulario web',
        ]);
        WhatsAppMessage::create([
            'whatsapp_contact_id' => $queued->id,
            'recipient' => $queued->phone,
            'body' => 'Mensaje en cola',
            'status' => 'queued',
        ]);
        $this->makeContact([
            'name' => 'Ana López',
            'phone' => '+5215512345679',
            'is_opted_in' => false,
            'opted_out_at' => now(),
        ]);

        $this->actingAs($user)
            ->getJson(route('whatsapp.contacts.table', [
                'draw' => 1,
                'start' => 0,
                'length' => 100,
                'status' => 'eligible',
                'search' => ['value' => 'Ana'],
            ]))
            ->assertOk()
            ->assertJsonPath('draw', 1)
            ->assertJsonPath('recordsTotal', 5)
            ->assertJsonPath('recordsFiltered', 2)
            ->assertJsonFragment(['id' => $eligible->id, 'status' => 'Nunca enviado', 'is_eligible' => true])
            ->assertJsonFragment(['id' => $olderSend->id, 'status' => 'Periodo cumplido', 'is_eligible' => true])
            ->assertJsonMissing(['id' => $recentSend->id])
            ->assertJsonMissing(['id' => $queued->id])
            ->assertJsonMissingPath('data.0.monto')
            ->assertJsonMissingPath('data.0.descuento');

        $this->getJson(route('whatsapp.contacts.table', ['status' => 'recently_sent']))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonFragment(['id' => $recentSend->id, 'status' => 'Enviado recientemente']);
    }

    public function test_repeat_cooldown_is_configurable(): void
    {
        config(['services.whatsapp.repeat_cooldown_days' => 14]);
        $contact = $this->makeContact([
            'name' => 'Ana Pérez',
            'phone' => '+5215512345678',
            'is_opted_in' => true,
            'opted_in_at' => now(),
            'consent_source' => 'Formulario web',
            'last_message_sent_at' => now()->subDays(8),
        ]);

        $this->actingAs($this->makeAdmin())
            ->getJson(route('whatsapp.contacts.table', [
                'search' => ['value' => 'Ana'],
                'status' => 'eligible',
            ]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 0)
            ->assertJsonMissing(['id' => $contact->id]);
    }

    public function test_bulk_submission_rejects_recent_or_already_queued_contacts(): void
    {
        Queue::fake();
        $this->configureWhatsApp();
        $template = $this->approvedTemplate();
        $recent = $this->makeContact([
            'phone' => '+5215512345678',
            'is_opted_in' => true,
            'opted_in_at' => now(),
            'consent_source' => 'Formulario web',
            'last_message_sent_at' => now()->subDays(3),
        ]);
        $queued = $this->makeContact([
            'phone' => '+5215512345679',
            'is_opted_in' => true,
            'opted_in_at' => now(),
            'consent_source' => 'Formulario web',
        ]);
        WhatsAppMessage::create([
            'whatsapp_contact_id' => $queued->id,
            'recipient' => $queued->phone,
            'body' => 'Mensaje en cola',
            'status' => 'queued',
        ]);

        $this->actingAs($this->makeAdmin())
            ->from(route('whatsapp.messages.create'))
            ->post(route('whatsapp.messages.store'), [
                'contact_ids' => [$recent->id, $queued->id],
                'template_id' => $template->id,
                'consent_confirmation' => '1',
            ])
            ->assertRedirect(route('whatsapp.messages.create'))
            ->assertSessionHasErrors('contact_ids');

        $this->assertDatabaseCount('whatsapp_messages', 1);
        Queue::assertNothingPushed();
    }

    public function test_queued_message_is_cancelled_if_contact_opts_out_before_delivery(): void
    {
        $contact = $this->makeContact([
            'phone' => '+5215512345678',
            'is_opted_in' => false,
            'opted_out_at' => now(),
        ]);
        $message = WhatsAppMessage::create([
            'whatsapp_contact_id' => $contact->id,
            'recipient' => $contact->phone,
            'body' => 'Mensaje informativo',
            'status' => 'queued',
        ]);
        Http::fake();

        $this->runWhatsAppJob($message);

        $this->assertDatabaseHas('whatsapp_messages', [
            'id' => $message->id,
            'status' => 'cancelled',
        ]);
        Http::assertNothingSent();
    }

    public function test_job_sends_selected_meta_template_with_body_parameters_using_the_cloud_api(): void
    {
        $this->configureWhatsApp();
        $template = $this->approvedTemplate([
            'name' => 'account_notice',
            'language' => 'es_MX',
            'body_preview' => 'Hola {{nombre}}, revisa tu aviso.',
            'parameter_format' => 'named',
            'parameters' => [
                ['name' => 'nombre', 'source' => 'contact_name', 'value' => null],
            ],
            'url_button_label' => 'Ver aviso',
            'url_button_url' => 'https://example.com/aviso',
        ]);
        $contact = $this->makeContact([
            'name' => 'Ana',
            'phone' => '+5215512345678',
            'is_opted_in' => true,
            'opted_in_at' => now(),
            'consent_source' => 'Formulario web',
        ]);
        $message = WhatsAppMessage::create([
            'whatsapp_contact_id' => $contact->id,
            'recipient' => $contact->phone,
            'body' => 'Hola Ana, revisa tu aviso.',
            'template_name' => $template->name,
            'template_language' => $template->language,
            'template_components' => [[
                'type' => 'body',
                'parameters' => [[
                    'type' => 'text',
                    'text' => 'Ana',
                    'parameter_name' => 'nombre',
                ]],
            ]],
            'status' => 'queued',
        ]);
        Http::fake([
            'https://graph.facebook.com/v*/123456/messages' => Http::response([
                'messages' => [['id' => 'wamid.example']],
            ], 200),
        ]);

        $this->runWhatsAppJob($message);

        $this->assertDatabaseHas('whatsapp_messages', [
            'id' => $message->id,
            'status' => 'sent',
            'provider_message_id' => 'wamid.example',
        ]);
        $this->assertTrue($contact->fresh()->last_message_sent_at->greaterThanOrEqualTo(now()->subMinute()));
        Http::assertSent(fn ($request) => $request->url() === 'https://graph.facebook.com/v25.0/123456/messages'
            && $request->hasHeader('Authorization', 'Bearer test-token')
            && $request['to'] === '+5215512345678'
            && $request['messaging_product'] === 'whatsapp'
            && $request['recipient_type'] === 'individual'
            && $request['type'] === 'template'
            && $request['template']['name'] === 'account_notice'
            && $request['template']['language']['code'] === 'es_MX'
            && $request['template']['components'][0]['type'] === 'body'
            && $request['template']['components'][0]['parameters'][0]['parameter_name'] === 'nombre'
            && $request['template']['components'][0]['parameters'][0]['text'] === 'Ana'
            && ! isset($request['template']['components'][1])
            && ! isset($request['text']));
    }

    public function test_job_does_not_send_queued_messages_without_saved_template_metadata(): void
    {
        $contact = $this->makeContact([
            'phone' => '+5215512345678',
            'is_opted_in' => true,
            'opted_in_at' => now(),
            'consent_source' => 'Formulario web',
        ]);
        $message = WhatsAppMessage::create([
            'whatsapp_contact_id' => $contact->id,
            'recipient' => $contact->phone,
            'body' => 'Texto libre antiguo',
            'status' => 'queued',
        ]);
        Http::fake();

        $this->runWhatsAppJob($message);

        $this->assertDatabaseHas('whatsapp_messages', [
            'id' => $message->id,
            'status' => 'failed',
            'error' => 'El mensaje no tiene una plantilla Meta asignada. Vuelve a crear el envío.',
        ]);
        Http::assertNothingSent();
    }

    public function test_meta_webhook_tracks_delivery_and_read_without_regressing_status(): void
    {
        config([
            'services.whatsapp.app_secret' => 'meta-app-secret',
            'services.whatsapp.phone_number_id' => '123456',
        ]);
        $message = WhatsAppMessage::create([
            'recipient' => '+5215512345678',
            'body' => 'Aviso',
            'channel' => 'whatsapp',
            'status' => 'sent',
            'provider_message_id' => 'wamid.test-status',
        ]);

        $this->postSignedWhatsAppWebhook([
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => '123456'],
                        'statuses' => [[
                            'id' => 'wamid.test-status',
                            'status' => 'read',
                            'timestamp' => '1798657300',
                        ]],
                    ],
                ]],
            ]],
        ])->assertOk();

        $this->postSignedWhatsAppWebhook([
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => '123456'],
                        'statuses' => [[
                            'id' => 'wamid.test-status',
                            'status' => 'delivered',
                            'timestamp' => '1798657281',
                        ]],
                    ],
                ]],
            ]],
        ])->assertOk();

        $message->refresh();
        $this->assertSame('read', $message->status);
        $this->assertSame(1798657300, $message->read_at->timestamp);
        $this->assertSame(1798657281, $message->delivered_at->timestamp);
    }

    public function test_meta_webhook_rejects_an_invalid_signature(): void
    {
        config(['services.whatsapp.app_secret' => 'meta-app-secret']);
        $message = WhatsAppMessage::create([
            'recipient' => '+5215512345678',
            'body' => 'Aviso',
            'channel' => 'whatsapp',
            'status' => 'sent',
            'provider_message_id' => 'wamid.invalid-signature',
        ]);
        $body = json_encode([
            'object' => 'whatsapp_business_account',
            'entry' => [],
        ], JSON_THROW_ON_ERROR);

        $this->call(
            'POST',
            route('webhooks.whatsapp.statuses'),
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256=invalid'],
            $body
        )->assertForbidden();

        $this->assertSame('sent', $message->fresh()->status);
    }

    public function test_meta_webhook_verifies_subscription_challenge(): void
    {
        config(['services.whatsapp.webhook_verify_token' => 'subscription-secret']);

        $this->get(route('webhooks.whatsapp.verify', [
            'hub.mode' => 'subscribe',
            'hub.verify_token' => 'subscription-secret',
            'hub.challenge' => 'meta-challenge',
        ]))
            ->assertOk()
            ->assertSeeText('meta-challenge');

        $this->get(route('webhooks.whatsapp.verify', [
            'hub.mode' => 'subscribe',
            'hub.verify_token' => 'wrong-secret',
            'hub.challenge' => 'meta-challenge',
        ]))->assertForbidden();
    }

    private function postSignedWhatsAppWebhook(array $payload)
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);

        return $this->call(
            'POST',
            route('webhooks.whatsapp.statuses'),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'meta-app-secret'),
            ],
            $body
        );
    }

    private function configureWhatsApp(): void
    {
        config([
            'services.whatsapp.access_token' => 'test-token',
            'services.whatsapp.phone_number_id' => '123456',
            'services.whatsapp.graph_api_version' => 'v25.0',
        ]);
    }

    private function runWhatsAppJob(WhatsAppMessage $message): void
    {
        (new SendWhatsAppMessage($message->id))->handle(
            app(WhatsAppCloudApi::class),
            app(WhatsAppTemplatePayloadBuilder::class)
        );
    }

    private function approvedTemplate(array $overrides = []): WhatsAppTemplate
    {
        return WhatsAppTemplate::create(array_merge([
            'name' => 'approved_info_template',
            'language' => 'es_MX',
            'category' => 'UTILITY',
            'status' => 'APPROVED',
            'body_preview' => 'Aviso informativo.',
            'parameter_format' => 'none',
            'parameters' => [],
        ], $overrides));
    }
}
