<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El sistema se llama "Unidad Apícola": también en la ficha de la aplicación, que es la que muestra
 * la página principal de SENA Empresa.
 */
return new class extends Migration
{
    private const ANTERIORES = ['Apicola', 'Apícola', 'SENA Apicola', 'SENA Apícola'];

    public function up(): void
    {
        $this->renombrar(self::ANTERIORES, 'Unidad Apícola');
    }

    public function down(): void
    {
        $this->renombrar(['Unidad Apícola'], 'Apicola');
    }

    private function renombrar(array $de, string $a): void
    {
        if (!Schema::hasTable('apps')) {
            return;
        }

        DB::table('apps')->whereNull('deleted_at')->where('url', 'like', '%apicola%')->whereIn('name', $de)
            ->update(['name' => $a, 'updated_at' => now()]);
    }
};
