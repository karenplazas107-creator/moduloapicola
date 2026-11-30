<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Labores realizadas en cada inspección (limpieza, cambio de cuadros, etc.). Antes se mostraban en
 * el formulario pero no se guardaban; ahora quedan ligadas a la inspección.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('apicola_inspeccion_labores')) {
            return;
        }

        Schema::create('apicola_inspeccion_labores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_registro')->index();   // registro_inspeccion.id_registro
            $table->string('nombre', 100);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('apicola_inspeccion_labores');
    }
};
