<?php

namespace Tests\Feature;

use App\Exports\WhatsAppContactsTemplateExport;
use App\Jobs\SendWhatsAppMessage;
use App\Models\User;
use App\Models\WhatsAppContact;
use App\Models\WhatsAppMessage;
use App\Services\Integrations\WhatsAppCloudApi;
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

    public function test_contact_and_message_screens_render_for_authenticated_users(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('whatsapp.contacts.index'))
            ->assertOk()
            ->assertSee(route('whatsapp.contacts.import'))
            ->assertSee('nombre, telefono, monto, descuento');
        $this->get(route('whatsapp.contacts.create'))->assertOk();
        $this->get(route('whatsapp.messages.create'))
            ->assertOk()
            ->assertSee('whatsapp-contact-table')
            ->assertSee('select-eligible-page')
            ->assertSee('contact-status-filter')
            ->assertSee('jaspers_market_plain_text_v1')
            ->assertSee('en_US')
            ->assertSee('no se envía texto libre ni parámetros');
    }

    public function test_contact_can_be_created_with_recorded_consent(): void
    {
        $this->actingAs(User::factory()->create())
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

    public function test_excel_upload_creates_contacts_without_consent_and_updates_existing_metadata_only(): void
    {
        $lastMessageSentAt = now()->subDays(10);
        $existing = WhatsAppContact::create([
            'name' => 'Nombre anterior',
            'phone' => '+5215512345678',
            'monto' => '100 MXN',
            'descuento' => '10%',
            'is_opted_in' => true,
            'opted_in_at' => now()->subMonth(),
            'consent_source' => 'Formulario web',
            'last_message_sent_at' => $lastMessageSentAt,
        ]);
        $csv = UploadedFile::fake()->createWithContent(
            'contactos.csv',
            "nombre,telefono,monto,descuento\nAna Pérez,+5215512345678,\"$2,500.50 MXN\",20%\nLuis López,+5215512345679,1800,15%\n"
        );

        $this->actingAs(User::factory()->create())
            ->post(route('whatsapp.contacts.import'), ['file' => $csv])
            ->assertRedirect(route('whatsapp.contacts.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('whatsapp_contacts', 2);
        $this->assertDatabaseHas('whatsapp_contacts', [
            'id' => $existing->id,
            'name' => 'Ana Pérez',
            'monto' => '$2,500.50 MXN',
            'descuento' => '20%',
            'is_opted_in' => true,
            'consent_source' => 'Formulario web',
        ]);
        $this->assertSame($lastMessageSentAt->timestamp, $existing->fresh()->last_message_sent_at->timestamp);
        $this->assertDatabaseHas('whatsapp_contacts', [
            'phone' => '+5215512345679',
            'name' => 'Luis López',
            'monto' => '1800',
            'descuento' => '15%',
            'is_opted_in' => false,
            'opted_in_at' => null,
        ]);
    }

    public function test_excel_upload_rejects_invalid_rows_without_partial_import(): void
    {
        $csv = UploadedFile::fake()->createWithContent(
            'contactos.csv',
            "nombre,telefono,monto,descuento\nAna Pérez,no-es-telefono,100,10\n"
        );

        $this->actingAs(User::factory()->create())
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

        $this->actingAs(User::factory()->create())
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

        $this->actingAs(User::factory()->create())
            ->post(route('whatsapp.contacts.import'), ['file' => $file])
            ->assertRedirect(route('whatsapp.contacts.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('whatsapp_contacts', [
            'phone' => '+5215512345678',
            'monto' => '1500.00',
            'descuento' => '60%',
            'is_opted_in' => false,
        ]);
    }

    public function test_opted_in_contact_requires_valid_phone_and_consent_source(): void
    {
        $this->actingAs(User::factory()->create())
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
        $user = User::factory()->create();
        $contact = WhatsAppContact::create([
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
        $user = User::factory()->create();
        $contact = WhatsAppContact::create([
            'phone' => '+5215512345678',
            'is_opted_in' => true,
            'opted_in_at' => now(),
            'consent_source' => 'Formulario web',
        ]);

        $this->actingAs($user)
            ->post(route('whatsapp.messages.store'), [
                'contact_ids' => [$contact->id],
                'consent_confirmation' => '1',
            ])
            ->assertRedirect(route('whatsapp.messages.create'));

        $this->assertDatabaseHas('whatsapp_messages', [
            'whatsapp_contact_id' => $contact->id,
            'recipient' => $contact->phone,
            'body' => '',
            'status' => 'queued',
            'template_name' => 'jaspers_market_plain_text_v1',
            'template_language' => 'en_US',
            'user_id' => $user->id,
        ]);
        Queue::assertPushed(SendWhatsAppMessage::class);
    }

    public function test_bulk_submission_rejects_contacts_without_current_consent(): void
    {
        Queue::fake();
        $this->configureWhatsApp();
        $user = User::factory()->create();
        $contact = WhatsAppContact::create([
            'phone' => '+5215512345678',
            'is_opted_in' => false,
            'opted_out_at' => now(),
        ]);

        $this->actingAs($user)
            ->from(route('whatsapp.messages.create'))
            ->post(route('whatsapp.messages.store'), [
                'contact_ids' => [$contact->id],
                'consent_confirmation' => '1',
            ])
            ->assertRedirect(route('whatsapp.messages.create'))
            ->assertSessionHasErrors('contact_ids');

        $this->assertDatabaseCount('whatsapp_messages', 0);
        Queue::assertNothingPushed();
    }

    public function test_contact_datatable_filters_eligible_contacts_and_includes_sent_status(): void
    {
        $user = User::factory()->create();
        $eligible = WhatsAppContact::create([
            'name' => 'Ana Pérez',
            'phone' => '+5215512345678',
            'is_opted_in' => true,
            'opted_in_at' => now(),
            'consent_source' => 'Formulario web',
        ]);
        $olderSend = WhatsAppContact::create([
            'name' => 'Ana Rodríguez',
            'phone' => '+5215512345680',
            'is_opted_in' => true,
            'opted_in_at' => now(),
            'consent_source' => 'Formulario web',
            'last_message_sent_at' => now()->subDays(8),
        ]);
        $recentSend = WhatsAppContact::create([
            'name' => 'Ana Torres',
            'phone' => '+5215512345681',
            'is_opted_in' => true,
            'opted_in_at' => now(),
            'consent_source' => 'Formulario web',
            'last_message_sent_at' => now()->subDays(3),
        ]);
        $queued = WhatsAppContact::create([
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
        WhatsAppContact::create([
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
            ->assertJsonMissing(['id' => $queued->id]);

        $this->getJson(route('whatsapp.contacts.table', ['status' => 'recently_sent']))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonFragment(['id' => $recentSend->id, 'status' => 'Enviado recientemente']);
    }

    public function test_repeat_cooldown_is_configurable(): void
    {
        config(['services.whatsapp.repeat_cooldown_days' => 14]);
        $contact = WhatsAppContact::create([
            'name' => 'Ana Pérez',
            'phone' => '+5215512345678',
            'is_opted_in' => true,
            'opted_in_at' => now(),
            'consent_source' => 'Formulario web',
            'last_message_sent_at' => now()->subDays(8),
        ]);

        $this->actingAs(User::factory()->create())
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
        $recent = WhatsAppContact::create([
            'phone' => '+5215512345678',
            'is_opted_in' => true,
            'opted_in_at' => now(),
            'consent_source' => 'Formulario web',
            'last_message_sent_at' => now()->subDays(3),
        ]);
        $queued = WhatsAppContact::create([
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

        $this->actingAs(User::factory()->create())
            ->from(route('whatsapp.messages.create'))
            ->post(route('whatsapp.messages.store'), [
                'contact_ids' => [$recent->id, $queued->id],
                'consent_confirmation' => '1',
            ])
            ->assertRedirect(route('whatsapp.messages.create'))
            ->assertSessionHasErrors('contact_ids');

        $this->assertDatabaseCount('whatsapp_messages', 1);
        Queue::assertNothingPushed();
    }

    public function test_queued_message_is_cancelled_if_contact_opts_out_before_delivery(): void
    {
        $contact = WhatsAppContact::create([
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

        (new SendWhatsAppMessage($message->id))->handle(app(WhatsAppCloudApi::class));

        $this->assertDatabaseHas('whatsapp_messages', [
            'id' => $message->id,
            'status' => 'cancelled',
        ]);
        Http::assertNothingSent();
    }

    public function test_job_sends_meta_plain_text_template_using_the_configured_cloud_api(): void
    {
        $this->configureWhatsApp();
        $contact = WhatsAppContact::create([
            'phone' => '+5215512345678',
            'is_opted_in' => true,
            'opted_in_at' => now(),
            'consent_source' => 'Formulario web',
        ]);
        $message = WhatsAppMessage::create([
            'whatsapp_contact_id' => $contact->id,
            'recipient' => $contact->phone,
            'body' => 'Mensaje informativo',
            'template_name' => 'jaspers_market_plain_text_v1',
            'template_language' => 'en_US',
            'status' => 'queued',
        ]);
        Http::fake([
            'https://graph.facebook.com/v*/123456/messages' => Http::response([
                'messages' => [['id' => 'wamid.example']],
            ], 200),
        ]);

        (new SendWhatsAppMessage($message->id))->handle(app(WhatsAppCloudApi::class));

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
            && $request['type'] === 'template'
            && $request['template']['name'] === 'jaspers_market_plain_text_v1'
            && $request['template']['language']['code'] === 'en_US'
            && ! isset($request['template']['components'])
            && ! isset($request['text']));
    }

    public function test_job_does_not_send_queued_messages_without_saved_template_metadata(): void
    {
        $contact = WhatsAppContact::create([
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

        (new SendWhatsAppMessage($message->id))->handle(app(WhatsAppCloudApi::class));

        $this->assertDatabaseHas('whatsapp_messages', [
            'id' => $message->id,
            'status' => 'failed',
            'error' => 'El mensaje no tiene una plantilla Meta asignada. Vuelve a crear el envío.',
        ]);
        Http::assertNothingSent();
    }

    private function configureWhatsApp(): void
    {
        config([
            'services.whatsapp.access_token' => 'test-token',
            'services.whatsapp.phone_number_id' => '123456',
            'services.whatsapp.graph_api_version' => 'v25.0',
            'services.whatsapp.template_name' => 'jaspers_market_plain_text_v1',
            'services.whatsapp.template_language' => 'en_US',
        ]);
    }
}
