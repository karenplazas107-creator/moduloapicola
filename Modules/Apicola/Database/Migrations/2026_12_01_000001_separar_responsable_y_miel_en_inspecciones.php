<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inspecciones: el responsable pasa a su propia columna (antes iba escrito dentro de las
 * observaciones) y la presencia de miel guarda Bueno, Regular o Malo (antes era sí/no y "Malo" se
 * perdía).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('registro_inspeccion')) {
            return;
        }

        if (!Schema::hasColumn('registro_inspeccion', 'responsable')) {
            Schema::table('registro_inspeccion', function (Blueprint $table) {
                $table->string('responsable', 150)->nullable()->after('color_reina');
            });
        }

        if (!str_contains(Schema::getColumnType('registro_inspeccion', 'presencia_miel'), 'char')) {
            Schema::table('registro_inspeccion', function (Blueprint $table) {
                $table->string('presencia_miel', 20)->default('Bueno')->change();
            });
            DB::table('registro_inspeccion')->where('presencia_miel', '1')->update(['presencia_miel' => 'Bueno']);
            DB::table('registro_inspeccion')->where('presencia_miel', '0')->update(['presencia_miel' => 'Regular']);
        }

        // "Responsable: Nombre | nota" (a veces repetido varias veces) se separa en nombre y nota
        $filas = DB::table('registro_inspeccion')->where('observaciones', 'like', 'Responsable:%')->get(['id_registro', 'observaciones', 'responsable']);
        foreach ($filas as $fila) {
            $nota = (string) $fila->observaciones;
            $responsable = null;
            while (preg_match('/^\s*Responsable:\s*([^|]*)(\||$)/u', $nota, $m)) {
                $responsable ??= trim($m[1]);
                $nota = substr($nota, strlen($m[0]));
            }

            DB::table('registro_inspeccion')->where('id_registro', $fila->id_registro)->update([
                'responsable' => $fila->responsable ?: ($responsable ?: null),
                'observaciones' => trim($nota) !== '' ? trim($nota) : null,
            ]);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('registro_inspeccion') || !Schema::hasColumn('registro_inspeccion', 'responsable')) {
            return;
        }

        foreach (DB::table('registro_inspeccion')->whereNotNull('responsable')->get(['id_registro', 'observaciones', 'responsable']) as $fila) {
            DB::table('registro_inspeccion')->where('id_registro', $fila->id_registro)->update([
                'observaciones' => "Responsable: {$fila->responsable}" . ($fila->observaciones ? " | {$fila->observaciones}" : ''),
            ]);
        }

        DB::table('registro_inspeccion')->where('presencia_miel', 'Bueno')->update(['presencia_miel' => '1']);
        DB::table('registro_inspeccion')->where('presencia_miel', '!=', '1')->update(['presencia_miel' => '0']);

        Schema::table('registro_inspeccion', function (Blueprint $table) {
            $table->boolean('presencia_miel')->default(false)->change();
            $table->dropColumn('responsable');
        });
    }
};
