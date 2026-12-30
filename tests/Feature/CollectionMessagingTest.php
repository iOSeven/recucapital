<?php

namespace Tests\Feature;

use App\Jobs\SendSmsMessage;
use App\Models\Company;
use App\Models\OutboundMessage;
use App\Models\SavedMessage;
use App\Services\Integrations\TwilioSms;
use App\Services\SmsTemplateMessageBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;
use Twilio\Security\RequestValidator;

class CollectionMessagingTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = $this->makeCompany();
    }

    public function test_collection_pages_render_with_channel_separation(): void
    {
        $this->actingAs($this->makeAdmin())
            ->get(route('collections.messages.index'))
            ->assertOk()
            ->assertSee('Mensajes SMS')
            ->assertSee('Biblioteca de mensajes')
            ->assertSee('pago único se toma del campo pago_unico')
            ->assertSee('data-sms-parameter-format', false)
            ->assertSee('Pago único (whatsapp_contacts.pago_unico)')
            ->assertSee('data-crm-form', false)
            ->assertSee('data-crm-table', false);

        $this->get(route('collections.sms.create'))
            ->assertOk()
            ->assertSee('Enviar SMS de cobranza');
    }

    public function test_saved_messages_are_channel_specific_and_collection_labels_are_editable(): void
    {
        $user = $this->makeAdmin();

        $this->actingAs($user)
            ->post(route('collections.messages.store'), [
                'name' => 'Aviso con resumen',
                'channel' => 'sms',
                'body' => 'Hola, revisa tu cuenta.',
                'append_financial_summary' => '1',
            ])
            ->assertRedirect(route('collections.messages.index', ['company_id' => $this->company->id]));

        $this->assertDatabaseHas('saved_messages', [
            'name' => 'Aviso con resumen',
            'channel' => 'sms',
            'append_financial_summary' => true,
        ]);
        $this->get(route('collections.messages.index'))
            ->assertOk()
            ->assertSee('Aviso con resumen')
            ->assertSee('data-crm-record', false);

        $this->put(route('collections.messages.settings'), [
            'balance_label' => 'Principal:',
            'discount_label' => 'Beneficio:',
            'settlement_label' => 'Total:',
        ])->assertRedirect(route('collections.messages.index', ['company_id' => $this->company->id]));

        $this->assertDatabaseHas('collection_message_settings', [
            'company_id' => $this->company->id,
            'balance_label' => 'Principal:',
            'discount_label' => 'Beneficio:',
            'settlement_label' => 'Total:',
        ]);
    }

    public function test_whatsapp_cooldown_reset_preserves_history_and_does_not_affect_sms_or_pending_contacts(): void
    {
        $contact = $this->makeContact([
            'phone' => '+523337833328',
            'is_opted_in' => true,
            'last_message_sent_at' => now(),
            'sms_is_opted_in' => true,
            'last_sms_sent_at' => now(),
        ]);
        $pendingContact = $this->makeContact([
            'phone' => '+523337833329',
            'is_opted_in' => true,
            'last_message_sent_at' => now(),
        ]);
        OutboundMessage::create([
            'whatsapp_contact_id' => $contact->id,
            'recipient' => $contact->phone,
            'body' => 'Mensaje WhatsApp anterior.',
            'channel' => 'whatsapp',
            'status' => 'sent',
        ]);
        OutboundMessage::create([
            'whatsapp_contact_id' => $contact->id,
            'recipient' => $contact->phone,
            'body' => 'SMS anterior.',
            'channel' => 'sms',
            'status' => 'sent',
        ]);
        OutboundMessage::create([
            'whatsapp_contact_id' => $pendingContact->id,
            'recipient' => $pendingContact->phone,
            'body' => 'WhatsApp en cola.',
            'channel' => 'whatsapp',
            'status' => 'queued',
        ]);

        $this->actingAs($this->makeAdmin())
            ->post(route('whatsapp.messages.reset-cooldown'))
            ->assertRedirect(route('whatsapp.messages.create', ['company_id' => $this->company->id]))
            ->assertSessionHas('success');

        $this->assertNull($contact->fresh()->last_message_sent_at);
        $this->assertNotNull($contact->fresh()->last_sms_sent_at);
        $this->assertNotNull($pendingContact->fresh()->last_message_sent_at);
        $this->assertDatabaseCount('whatsapp_messages', 3);
    }

    public function test_sms_cooldown_reset_preserves_history_and_does_not_affect_whatsapp_or_pending_contacts(): void
    {
        $contact = $this->makeContact([
            'phone' => '+523337833328',
            'is_opted_in' => true,
            'last_message_sent_at' => now(),
            'sms_is_opted_in' => true,
            'last_sms_sent_at' => now(),
        ]);
        $pendingContact = $this->makeContact([
            'phone' => '+523337833329',
            'sms_is_opted_in' => true,
            'last_sms_sent_at' => now(),
        ]);
        OutboundMessage::create([
            'whatsapp_contact_id' => $contact->id,
            'recipient' => $contact->phone,
            'body' => 'Mensaje WhatsApp anterior.',
            'channel' => 'whatsapp',
            'status' => 'sent',
        ]);
        OutboundMessage::create([
            'whatsapp_contact_id' => $contact->id,
            'recipient' => $contact->phone,
            'body' => 'SMS anterior.',
            'channel' => 'sms',
            'status' => 'sent',
        ]);
        OutboundMessage::create([
            'whatsapp_contact_id' => $pendingContact->id,
            'recipient' => $pendingContact->phone,
            'body' => 'SMS en cola.',
            'channel' => 'sms',
            'status' => 'queued',
        ]);

        $this->actingAs($this->makeAdmin())
            ->post(route('collections.sms.reset-cooldown'))
            ->assertRedirect(route('collections.sms.create', ['company_id' => $this->company->id]))
            ->assertSessionHas('success');

        $this->assertNull($contact->fresh()->last_sms_sent_at);
        $this->assertNotNull($contact->fresh()->last_message_sent_at);
        $this->assertNotNull($pendingContact->fresh()->last_sms_sent_at);
        $this->assertDatabaseCount('whatsapp_messages', 3);
    }

    public function test_sms_queues_financial_summary_using_the_saved_payment_amount(): void
    {
        Queue::fake();
        config([
            'services.twilio.account_sid' => 'ACtest',
            'services.twilio.auth_token' => 'test-auth',
            'services.twilio.from' => '+15005550006',
            'services.twilio.messaging_service_sid' => null,
            'services.twilio.repeat_cooldown_days' => 7,
        ]);
        $contact = $this->makeContact([
            'name' => 'Ana',
            'phone' => '+523337833328',
            'monto' => '3379.37',
            'descuento' => '60%',
            'pago_unico' => '1351.75',
            'sms_is_opted_in' => true,
            'sms_opted_in_at' => now(),
            'sms_consent_source' => 'Formulario SMS',
        ]);
        $template = SavedMessage::create([
            'name' => 'Aviso',
            'channel' => 'sms',
            'body' => 'Hola Ana.',
            'append_financial_summary' => true,
        ]);
        $user = $this->makeAdmin();

        $this->actingAs($user)
            ->post(route('collections.sms.store'), [
                'contact_ids' => [$contact->id],
                'saved_message_id' => $template->id,
                'consent_confirmation' => '1',
            ])
            ->assertRedirect(route('collections.sms.create', ['company_id' => $this->company->id]));

        $this->assertDatabaseHas('whatsapp_messages', [
            'whatsapp_contact_id' => $contact->id,
            'channel' => 'sms',
            'body' => "Hola Ana.\n\nSaldo pendiente: $ 3,379.37\nDescuento: 60%\nSaldo a liquidar: $ 1,351.75",
            'status' => 'queued',
        ]);
        $this->assertFalse($contact->fresh()->is_opted_in);
        $this->assertNull($contact->fresh()->last_message_sent_at);
        Queue::assertPushed(SendSmsMessage::class);
    }

    public function test_sms_maps_template_variables_and_refreshes_contact_values_before_delivery(): void
    {
        Queue::fake();
        config([
            'services.twilio.account_sid' => 'ACtest',
            'services.twilio.auth_token' => 'test-auth',
            'services.twilio.from' => '+15005550006',
            'services.twilio.messaging_service_sid' => null,
            'services.twilio.repeat_cooldown_days' => 7,
        ]);
        $contact = $this->makeContact([
            'name' => 'Ana',
            'phone' => '+523337833328',
            'monto' => '1000.00',
            'descuento' => '88%',
            'pago_unico' => '120.00',
            'sms_is_opted_in' => true,
            'sms_opted_in_at' => now(),
            'sms_consent_source' => 'Formulario SMS',
        ]);
        $user = $this->makeAdmin();

        $this->actingAs($user)
            ->post(route('collections.messages.store'), [
                'name' => 'Aviso personalizado',
                'channel' => 'sms',
                'body' => 'Hola {{nombre}}, el pago acordado es ${{pago}}.',
                'parameter_format' => 'named',
                'parameters' => [
                    ['name' => 'nombre', 'source' => 'contact_name'],
                    ['name' => 'pago', 'source' => 'contact_payment'],
                ],
            ])
            ->assertRedirect(route('collections.messages.index', ['company_id' => $this->company->id]));

        $template = SavedMessage::query()->where('name', 'Aviso personalizado')->firstOrFail();
        $this->post(route('collections.sms.store'), [
            'contact_ids' => [$contact->id],
            'saved_message_id' => $template->id,
            'consent_confirmation' => '1',
        ])->assertRedirect(route('collections.sms.create', ['company_id' => $this->company->id]));

        $message = OutboundMessage::query()->where('channel', 'sms')->firstOrFail();
        $this->assertStringStartsWith('Hola Ana, el pago acordado es $120.00.', $message->body);
        $contact->update([
            'name' => 'Bea',
            'monto' => '2000.00',
            'descuento' => '90%',
            'pago_unico' => '987.65',
        ]);

        $expectedBody = "Hola Bea, el pago acordado es $987.65.\n\nSaldo pendiente: $ 2,000.00\nDescuento: 90%\nSaldo a liquidar: $ 987.65";
        $twilio = $this->createMock(TwilioSms::class);
        $twilio->expects($this->once())
            ->method('send')
            ->with($contact->phone, $expectedBody, null)
            ->willReturn('SM456');

        (new SendSmsMessage($message->id))->handle($twilio, app(SmsTemplateMessageBuilder::class));

        $this->assertDatabaseHas('whatsapp_messages', [
            'id' => $message->id,
            'body' => $expectedBody,
            'status' => 'sent',
            'provider_message_id' => 'SM456',
        ]);
    }

    public function test_sms_template_cannot_be_sent_through_whatsapp(): void
    {
        Queue::fake();
        config([
            'services.whatsapp.access_token' => 'test-token',
            'services.whatsapp.phone_number_id' => '123456',
            'services.whatsapp.graph_api_version' => 'v25.0',
        ]);
        $contact = $this->makeContact([
            'phone' => '+523337833328',
            'is_opted_in' => true,
        ]);
        $smsTemplate = SavedMessage::create([
            'name' => 'Cobranza',
            'channel' => 'sms',
            'body' => 'Saldo vencido',
            'append_financial_summary' => true,
        ]);

        $this->actingAs($this->makeAdmin())
            ->from(route('whatsapp.messages.create'))
            ->post(route('whatsapp.messages.store'), [
                'contact_ids' => [$contact->id],
                'saved_message_id' => $smsTemplate->id,
                'body' => 'Saldo vencido',
                'consent_confirmation' => '1',
            ])
            ->assertRedirect(route('whatsapp.messages.create'))
            ->assertSessionHasErrors('saved_message_id');

        $this->assertDatabaseCount('whatsapp_messages', 0);
        Queue::assertNothingPushed();
    }

    public function test_sms_rejects_contacts_without_sms_consent_and_invalid_financial_data(): void
    {
        Queue::fake();
        config([
            'services.twilio.account_sid' => 'ACtest',
            'services.twilio.auth_token' => 'test-auth',
            'services.twilio.from' => '+15005550006',
            'services.twilio.repeat_cooldown_days' => 7,
        ]);
        $contact = $this->makeContact([
            'phone' => '+523337833328',
            'monto' => '3,379.37',
            'descuento' => '60%',
            'is_opted_in' => true,
            'sms_is_opted_in' => false,
        ]);
        $template = SavedMessage::create([
            'name' => 'Aviso',
            'channel' => 'sms',
            'body' => 'Aviso.',
            'append_financial_summary' => true,
        ]);

        $this->actingAs($this->makeAdmin())
            ->from(route('collections.sms.create'))
            ->post(route('collections.sms.store'), [
                'contact_ids' => [$contact->id],
                'saved_message_id' => $template->id,
                'consent_confirmation' => '1',
            ])
            ->assertRedirect(route('collections.sms.create'))
            ->assertSessionHasErrors('contact_ids');

        $this->assertDatabaseCount('whatsapp_messages', 0);
        Queue::assertNothingPushed();
    }

    public function test_sms_does_not_queue_when_financial_data_cannot_be_parsed(): void
    {
        Queue::fake();
        config([
            'services.twilio.account_sid' => 'ACtest',
            'services.twilio.auth_token' => 'test-auth',
            'services.twilio.from' => '+15005550006',
            'services.twilio.repeat_cooldown_days' => 7,
        ]);
        $contact = $this->makeContact([
            'phone' => '+523337833328',
            'monto' => '$3,379.37',
            'descuento' => '60%',
            'sms_is_opted_in' => true,
            'sms_consent_source' => 'Formulario SMS',
        ]);
        $template = SavedMessage::create([
            'name' => 'Aviso',
            'channel' => 'sms',
            'body' => 'Aviso.',
            'append_financial_summary' => true,
        ]);

        $this->actingAs($this->makeAdmin())
            ->from(route('collections.sms.create'))
            ->post(route('collections.sms.store'), [
                'contact_ids' => [$contact->id],
                'saved_message_id' => $template->id,
                'consent_confirmation' => '1',
            ])
            ->assertRedirect(route('collections.sms.create'))
            ->assertSessionHasErrors('contact_ids');

        $this->assertDatabaseCount('whatsapp_messages', 0);
        Queue::assertNothingPushed();
    }

    public function test_sms_job_uses_twilio_adapter_and_saves_provider_sid(): void
    {
        $contact = $this->makeContact([
            'phone' => '+523337833328',
            'sms_is_opted_in' => true,
        ]);
        $message = OutboundMessage::create([
            'whatsapp_contact_id' => $contact->id,
            'recipient' => $contact->phone,
            'body' => 'Mensaje SMS.',
            'channel' => 'sms',
            'status' => 'queued',
        ]);
        $twilio = $this->createMock(TwilioSms::class);
        $twilio->expects($this->once())
            ->method('send')
            ->with($contact->phone, 'Mensaje SMS.', null)
            ->willReturn('SM123');

        (new SendSmsMessage($message->id))->handle($twilio, app(SmsTemplateMessageBuilder::class));

        $this->assertDatabaseHas('whatsapp_messages', [
            'id' => $message->id,
            'status' => 'sent',
            'provider_message_id' => 'SM123',
        ]);
        $this->assertNotNull($contact->fresh()->last_sms_sent_at);
    }

    public function test_signed_twilio_stop_webhook_revokes_sms_consent_only(): void
    {
        config(['services.twilio.auth_token' => 'test-auth']);
        $contact = $this->makeContact([
            'phone' => '+523337833328',
            'is_opted_in' => true,
            'sms_is_opted_in' => true,
            'sms_opted_in_at' => now(),
        ]);
        $url = route('webhooks.twilio.inbound');
        $parameters = ['From' => $contact->phone, 'Body' => 'STOP'];
        $signature = (new RequestValidator('test-auth'))->computeSignature($url, $parameters);

        $this->post($url, $parameters, ['X-Twilio-Signature' => $signature])->assertOk();

        $this->assertFalse($contact->fresh()->sms_is_opted_in);
        $this->assertTrue($contact->fresh()->is_opted_in);
        $this->assertNotNull($contact->fresh()->sms_opted_out_at);
    }

    public function test_twilio_status_webhook_updates_delivery_state_only_for_matching_sms_sid(): void
    {
        config(['services.twilio.auth_token' => 'test-auth']);
        $message = OutboundMessage::create([
            'recipient' => '+523337833328',
            'body' => 'Mensaje SMS.',
            'channel' => 'sms',
            'status' => 'sent',
            'provider_message_id' => 'SM123',
        ]);
        $url = route('webhooks.twilio.status').'?message_id='.$message->id;
        $parameters = [
            'MessageSid' => 'SM123',
            'MessageStatus' => 'delivered',
        ];
        $signature = (new RequestValidator('test-auth'))->computeSignature($url, $parameters);

        $this->post($url, $parameters, ['X-Twilio-Signature' => $signature])->assertNoContent();

        $this->assertDatabaseHas('whatsapp_messages', [
            'id' => $message->id,
            'channel' => 'sms',
            'status' => 'delivered',
        ]);
    }
}
