<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('location_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('filename');
            $table->string('storage_path', 1024)->nullable();
            $table->char('file_hash', 64)->nullable();
            $table->unsignedInteger('total_records')->default(0);
            $table->unsignedInteger('valid_records')->default(0);
            $table->unsignedInteger('invalid_records')->default(0);
            $table->unsignedInteger('duplicate_records')->default(0);
            $table->unsignedInteger('imported_records')->default(0);
            $table->string('status', 24)->default('previewed')->index();
            $table->json('error_report')->nullable();
            $table->json('selected_rows')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('import_id')->nullable()->constrained('location_imports')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->text('address')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('priority', 16)->default('medium');
            $table->text('observations')->nullable();
            $table->string('status', 16)->default('active');
            $table->char('deduplication_key', 64);
            $table->timestamps();

            $table->unique(['company_id', 'deduplication_key']);
            $table->index(['company_id', 'name']);
            $table->index(['company_id', 'priority', 'status']);
            $table->index(['company_id', 'import_id']);
        });

        Schema::create('routes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('origin_latitude', 10, 7);
            $table->decimal('origin_longitude', 10, 7);
            $table->decimal('destination_latitude', 10, 7)->nullable();
            $table->decimal('destination_longitude', 10, 7)->nullable();
            $table->boolean('return_to_origin')->default(false);
            $table->string('travel_mode', 24)->default('DRIVE');
            $table->string('optimization_type', 24)->default('duration');
            $table->unsignedBigInteger('total_distance')->nullable();
            $table->unsignedBigInteger('estimated_duration')->nullable();
            $table->json('route_geometry')->nullable();
            $table->text('planning_instructions')->nullable();
            $table->json('planning_preferences')->nullable();
            $table->string('status', 24)->default('draft')->index();
            $table->timestamp('optimized_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'created_at']);
        });

        Schema::create('route_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('route_id')->constrained('routes')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
            $table->unsignedInteger('visit_order');
            $table->unsignedInteger('segment_order')->default(1);
            $table->timestamp('estimated_arrival')->nullable();
            $table->string('status', 16)->default('pending');
            $table->timestamps();

            $table->unique(['route_id', 'location_id']);
            $table->unique(['route_id', 'visit_order']);
            $table->index(['route_id', 'segment_order', 'visit_order']);
        });

        DB::table('modules')->insertOrIgnore([
            'slug' => 'smart-route',
            'name' => 'Smart Route AI',
            'description' => 'Importación de ubicaciones y optimización inteligente de rutas.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('route_locations');
        Schema::dropIfExists('routes');
        Schema::dropIfExists('locations');
        Schema::dropIfExists('location_imports');

        DB::table('modules')->where('slug', 'smart-route')->delete();
    }
};
