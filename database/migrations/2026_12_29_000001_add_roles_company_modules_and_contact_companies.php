<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('user')->index();
        });

        Schema::create('company_user', function (Blueprint $table) {
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['company_id', 'user_id']);
            $table->timestamps();
        });

        Schema::create('modules', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 64)->unique();
            $table->string('name', 120);
            $table->string('description', 255);
            $table->timestamps();
        });

        Schema::create('company_module', function (Blueprint $table) {
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('module_id')->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(false);
            $table->boolean('normal_users_can_manage')->default(false);
            $table->primary(['company_id', 'module_id']);
            $table->timestamps();
        });

        DB::table('modules')->insert([
            [
                'slug' => 'portfolio',
                'name' => 'Cartera / Personas',
                'description' => 'Consulta y sincronización de carteras de clientes.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'slug' => 'whatsapp',
                'name' => 'WhatsApp informativo',
                'description' => 'Administración de contactos y avisos por WhatsApp.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'slug' => 'sms',
                'name' => 'Cobranza SMS',
                'description' => 'Plantillas y envíos de cobranza por SMS.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        Schema::table('whatsapp_templates', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->dropUnique('whatsapp_templates_name_language_unique');
            $table->unique(['company_id', 'name', 'language']);
        });

        Schema::table('saved_messages', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });

        Schema::table('collection_message_settings', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->unique('company_id');
        });

        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->index(['company_id', 'channel', 'status']);
        });

        Schema::table('whatsapp_contacts', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->dropUnique('whatsapp_contacts_phone_unique');
            $table->unique(['company_id', 'phone']);
            $table->index(['company_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->dropIndex('whatsapp_messages_company_id_channel_status_index');
            $table->dropConstrainedForeignId('company_id');
        });

        Schema::table('collection_message_settings', function (Blueprint $table) {
            $table->dropUnique('collection_message_settings_company_id_unique');
            $table->dropConstrainedForeignId('company_id');
        });

        Schema::table('saved_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('company_id');
        });

        Schema::table('whatsapp_templates', function (Blueprint $table) {
            $table->dropUnique('whatsapp_templates_company_id_name_language_unique');
            $table->dropConstrainedForeignId('company_id');
            $table->unique(['name', 'language']);
        });

        Schema::table('whatsapp_contacts', function (Blueprint $table) {
            $table->dropUnique('whatsapp_contacts_company_id_phone_unique');
            $table->dropIndex('whatsapp_contacts_company_id_name_index');
            $table->dropConstrainedForeignId('company_id');
            $table->unique('phone');
        });

        Schema::dropIfExists('company_module');
        Schema::dropIfExists('modules');
        Schema::dropIfExists('company_user');

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_role_index');
            $table->dropColumn('role');
        });
    }
};
