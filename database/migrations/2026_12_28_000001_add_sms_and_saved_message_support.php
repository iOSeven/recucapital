<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_contacts', function (Blueprint $table) {
            $table->boolean('sms_is_opted_in')->default(false)->index();
            $table->timestamp('sms_opted_in_at')->nullable();
            $table->timestamp('sms_opted_out_at')->nullable();
            $table->string('sms_consent_source')->nullable();
            $table->timestamp('last_sms_sent_at')->nullable();
        });

        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->string('channel', 16)->default('whatsapp')->index();
        });

        Schema::create('saved_messages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('channel', 16)->index();
            $table->text('body');
            $table->boolean('append_financial_summary')->default(false);
            $table->timestamps();
        });

        Schema::create('collection_message_settings', function (Blueprint $table) {
            $table->id();
            $table->string('balance_label', 100)->default('Saldo pendiente:');
            $table->string('discount_label', 100)->default('Descuento:');
            $table->string('settlement_label', 100)->default('Saldo a liquidar:');
            $table->timestamps();
        });

        DB::table('collection_message_settings')->insert([
            'id' => 1,
            'balance_label' => 'Saldo pendiente:',
            'discount_label' => 'Descuento:',
            'settlement_label' => 'Saldo a liquidar:',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (DB::table('whatsapp_messages')->where('channel', 'sms')->exists()) {
            throw new RuntimeException('No se puede revertir la migración mientras existan registros de mensajes SMS.');
        }

        Schema::dropIfExists('collection_message_settings');
        Schema::dropIfExists('saved_messages');

        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->dropColumn('channel');
        });

        Schema::table('whatsapp_contacts', function (Blueprint $table) {
            $table->dropColumn([
                'sms_is_opted_in',
                'sms_opted_in_at',
                'sms_opted_out_at',
                'sms_consent_source',
                'last_sms_sent_at',
            ]);
        });
    }
};
