<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Las existencias pasan de números enteros a decimales para poder llevar insumos por peso o
 * volumen (por ejemplo 2 kg de azúcar y gastar 0,5 kg). Los datos que ya existen no cambian:
 * 5 sigue siendo 5.
 */
return new class extends Migration
{
    private array $columnas = [
        'apicola_inventarios' => ['cantidad', 'stock_minimo'],
        'apicola_inventario_movimientos' => ['cantidad', 'stock_anterior', 'stock_nuevo'],
        'apicola_movimiento_detalles' => ['cantidad', 'stock_anterior', 'stock_nuevo'],
        'apicola_movimientos' => ['total_unidades'],
    ];

    public function up(): void
    {
        foreach ($this->columnas as $tabla => $columnas) {
            if (!Schema::hasTable($tabla)) {
                continue;
            }
            Schema::table($tabla, function (Blueprint $table) use ($tabla, $columnas) {
                foreach ($columnas as $col) {
                    if (Schema::hasColumn($tabla, $col)) {
                        $table->decimal($col, 12, 3)->default(0)->change();
                    }
                }
            });
        }
    }

    public function down(): void
    {
        foreach ($this->columnas as $tabla => $columnas) {
            if (!Schema::hasTable($tabla)) {
                continue;
            }
            Schema::table($tabla, function (Blueprint $table) use ($tabla, $columnas) {
                foreach ($columnas as $col) {
                    if (Schema::hasColumn($tabla, $col)) {
                        $table->integer($col)->default(0)->change();
                    }
                }
            });
        }
    }
};
