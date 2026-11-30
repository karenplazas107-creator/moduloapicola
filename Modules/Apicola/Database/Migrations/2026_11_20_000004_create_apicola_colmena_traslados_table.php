<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de traslados de colmenas entre apiarios. Cada fila es una colmena trasladada; las que
 * se mueven en la misma operación comparten el número de registro (TRA-0001...). Se guardan los
 * nombres de los apiarios para que el historial siga teniendo sentido si luego se renombran.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('apicola_colmena_traslados')) {
            return;
        }

        Schema::create('apicola_colmena_traslados', function (Blueprint $table) {
            $table->id();
            $table->string('numero_registro', 20)->index();
            $table->unsignedBigInteger('colmena_id')->index();          // apicola_colmenas.id
            $table->string('colmena_code', 30);
            $table->unsignedBigInteger('apiario_origen_id')->nullable();
            $table->string('apiario_origen', 150)->nullable();
            $table->unsignedBigInteger('apiario_destino_id');
            $table->string('apiario_destino', 150);
            $table->date('fecha');
            $table->string('motivo', 255);
            $table->string('responsable', 150);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('apicola_colmena_traslados');
    }
};
