<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 512);
            $table->string('language', 16);
            $table->string('category', 20)->default('UTILITY');
            $table->string('status', 20)->default('PENDING');
            $table->text('body_preview');
            $table->string('parameter_format', 16)->default('none');
            $table->json('parameters')->nullable();
            $table->string('url_button_label', 40)->nullable();
            $table->string('url_button_url', 2048)->nullable();
            $table->timestamps();

            $table->unique(['name', 'language']);
            $table->index(['category', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_templates');
    }
};
