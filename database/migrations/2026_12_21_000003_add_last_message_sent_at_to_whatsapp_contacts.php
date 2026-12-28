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
            $table->timestamp('last_message_sent_at')->nullable()->index();
        });

        DB::table('whatsapp_contacts')
            ->whereIn('id', DB::table('whatsapp_messages')
                ->select('whatsapp_contact_id')
                ->whereNotNull('whatsapp_contact_id')
                ->where('status', 'sent'))
            ->update([
                'last_message_sent_at' => DB::raw(
                    "(SELECT MAX(updated_at) FROM whatsapp_messages WHERE whatsapp_messages.whatsapp_contact_id = whatsapp_contacts.id AND whatsapp_messages.status = 'sent')"
                ),
            ]);
    }

    public function down(): void
    {
        Schema::table('whatsapp_contacts', function (Blueprint $table) {
            $table->dropIndex(['last_message_sent_at']);
            $table->dropColumn('last_message_sent_at');
        });
    }
};
