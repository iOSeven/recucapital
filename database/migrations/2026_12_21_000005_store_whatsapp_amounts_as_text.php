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
            $table->string('monto', 255)->nullable()->change();
            $table->string('descuento', 50)->nullable()->change();
        });

        DB::table('whatsapp_contacts')
            ->whereNotNull('descuento')
            ->orderBy('id')
            ->chunkById(500, function ($contacts) {
                foreach ($contacts as $contact) {
                    $percentage = rtrim(rtrim((string) $contact->descuento, '0'), '.');

                    DB::table('whatsapp_contacts')
                        ->where('id', $contact->id)
                        ->update(['descuento' => $percentage.'%']);
                }
            });
    }

    public function down(): void
    {
        $canRestoreNumericColumns = true;

        DB::table('whatsapp_contacts')
            ->select(['id', 'monto', 'descuento'])
            ->orderBy('id')
            ->chunkById(500, function ($contacts) use (&$canRestoreNumericColumns) {
                foreach ($contacts as $contact) {
                    $discount = $contact->descuento;
                    if (($contact->monto !== null && ! is_numeric($contact->monto))
                        || ($discount !== null && ! preg_match('/^(?:100(?:\.0{1,2})?|(?:\d{1,2})(?:\.\d{1,2})?)%$/', (string) $discount))) {
                        $canRestoreNumericColumns = false;

                        return false;
                    }
                }
            });

        if (! $canRestoreNumericColumns) {
            throw new RuntimeException('No se puede revertir la migración: hay montos o descuentos de texto que no caben en columnas numéricas.');
        }

        DB::table('whatsapp_contacts')
            ->whereNotNull('descuento')
            ->orderBy('id')
            ->chunkById(500, function ($contacts) {
                foreach ($contacts as $contact) {
                    DB::table('whatsapp_contacts')
                        ->where('id', $contact->id)
                        ->update(['descuento' => substr((string) $contact->descuento, 0, -1)]);
                }
            });

        Schema::table('whatsapp_contacts', function (Blueprint $table) {
            $table->decimal('monto', 14, 2)->nullable()->change();
            $table->decimal('descuento', 14, 2)->nullable()->change();
        });
    }
};
