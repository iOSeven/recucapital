<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_contacts', function (Blueprint $table) {
            $table->string('pago_unico', 255)->nullable()->after('descuento');
        });

        Schema::table('saved_messages', function (Blueprint $table) {
            $table->string('parameter_format', 16)->default('none')->after('body');
            $table->json('parameters')->nullable()->after('parameter_format');
        });
    }

    public function down(): void
    {
        Schema::table('saved_messages', function (Blueprint $table) {
            $table->dropColumn(['parameter_format', 'parameters']);
        });

        Schema::table('whatsapp_contacts', function (Blueprint $table) {
            $table->dropColumn('pago_unico');
        });
    }
};
