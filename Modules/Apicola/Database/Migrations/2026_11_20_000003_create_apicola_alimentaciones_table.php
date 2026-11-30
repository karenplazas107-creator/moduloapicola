<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Submódulo Alimentación: cada registro es una alimentación (qué insumo, cuánto y a qué colmenas).
 * Si el insumo viene del inventario, el registro descuenta ese stock y deja guardado el comprobante.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('apicola_alimentaciones')) {
            Schema::create('apicola_alimentaciones', function (Blueprint $table) {
                $table->id();
                $table->string('numero_registro', 20)->nullable()->unique();
                $table->date('fecha');
                $table->unsignedBigInteger('inventario_id')->nullable()->index();   // apicola_inventarios.id (null = alimento fuera de inventario)
                $table->string('insumo_nombre', 150);
                $table->string('unidad', 50)->default('kg');
                $table->decimal('cantidad', 12, 3);                                  // total entregado
                $table->boolean('descuenta_inventario')->default(false);
                $table->unsignedBigInteger('movimiento_id')->nullable();             // comprobante de la salida por consumo
                $table->string('responsable', 150);
                $table->text('observaciones')->nullable();
                $table->string('estado', 20)->default('Activa');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('apicola_alimentacion_colmenas')) {
            Schema::create('apicola_alimentacion_colmenas', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('alimentacion_id');
                $table->unsignedBigInteger('colmena_id')->index();                   // apicola_colmenas.id
                $table->decimal('cantidad', 12, 3);                                  // parte que le tocó a la colmena
                $table->timestamps();

                $table->foreign('alimentacion_id')->references('id')->on('apicola_alimentaciones')->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('apicola_alimentacion_colmenas');
        Schema::dropIfExists('apicola_alimentaciones');
    }
};
