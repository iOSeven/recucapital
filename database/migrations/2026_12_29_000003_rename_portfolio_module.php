<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('modules')
            ->where('slug', 'portfolio')
            ->update([
                'name' => 'Gestión de cartera',
                'description' => 'Consulta, descarga y exportación de carteras desde el servicio externo.',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        DB::table('modules')
            ->where('slug', 'portfolio')
            ->update([
                'name' => 'Cartera / Personas',
                'description' => 'Consulta y sincronización de carteras de clientes.',
                'updated_at' => now(),
            ]);
    }
};
