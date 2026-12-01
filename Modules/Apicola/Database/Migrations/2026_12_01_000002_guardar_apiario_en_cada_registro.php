<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cada inspección, producción y alimentación guarda el apiario en el que estaba la colmena ese día.
 * Así, al trasladar una colmena, sus registros anteriores no se atribuyen al apiario nuevo. A los
 * registros que ya existen se les calcula con el historial de traslados.
 */
return new class extends Migration
{
    private const TABLAS = ['registro_inspeccion', 'apicola_producciones', 'apicola_alimentacion_colmenas'];

    public function up(): void
    {
        foreach (self::TABLAS as $tabla) {
            if (Schema::hasTable($tabla) && !Schema::hasColumn($tabla, 'apiario_id')) {
                Schema::table($tabla, function (Blueprint $table) {
                    $table->unsignedBigInteger('apiario_id')->nullable()->index();
                });
            }
        }

        $colmenas = DB::table('apicola_colmenas')->get(['id', 'code', 'apiario_id'])->keyBy('id');
        $traslados = Schema::hasTable('apicola_colmena_traslados')
            ? DB::table('apicola_colmena_traslados')->orderBy('fecha')->orderBy('id')->get()->groupBy('colmena_id')
            : collect();

        $apiarioEnFecha = function ($colmena, $fecha) use ($traslados) {
            $historial = $traslados->get($colmena->id);
            if (!$historial) {
                return $colmena->apiario_id;
            }
            $dia = substr((string) $fecha, 0, 10);
            $ultimo = $historial->filter(fn ($t) => substr((string) $t->fecha, 0, 10) <= $dia)->last();

            return $ultimo ? $ultimo->apiario_destino_id : ($historial->first()->apiario_origen_id ?: $colmena->apiario_id);
        };

        if (Schema::hasTable('registro_inspeccion')) {
            $codigos = DB::table('colmenas')->pluck('codigo', 'id_colmenas');
            $porCodigo = $colmenas->keyBy('code');
            foreach (DB::table('registro_inspeccion')->whereNull('apiario_id')->get(['id_registro', 'id_colmena', 'fecha']) as $r) {
                if ($colmena = $porCodigo->get($codigos[$r->id_colmena] ?? null)) {
                    DB::table('registro_inspeccion')->where('id_registro', $r->id_registro)->update(['apiario_id' => $apiarioEnFecha($colmena, $r->fecha)]);
                }
            }
        }

        if (Schema::hasTable('apicola_producciones')) {
            foreach (DB::table('apicola_producciones')->whereNull('apiario_id')->get(['id', 'colmena_id', 'fecha']) as $r) {
                if ($colmena = $colmenas->get($r->colmena_id)) {
                    DB::table('apicola_producciones')->where('id', $r->id)->update(['apiario_id' => $apiarioEnFecha($colmena, $r->fecha)]);
                }
            }
        }

        if (Schema::hasTable('apicola_alimentacion_colmenas')) {
            $filas = DB::table('apicola_alimentacion_colmenas as r')->join('apicola_alimentaciones as a', 'a.id', '=', 'r.alimentacion_id')
                ->whereNull('r.apiario_id')->get(['r.id', 'r.colmena_id', 'a.fecha']);
            foreach ($filas as $r) {
                if ($colmena = $colmenas->get($r->colmena_id)) {
                    DB::table('apicola_alimentacion_colmenas')->where('id', $r->id)->update(['apiario_id' => $apiarioEnFecha($colmena, $r->fecha)]);
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLAS as $tabla) {
            if (Schema::hasTable($tabla) && Schema::hasColumn($tabla, 'apiario_id')) {
                Schema::table($tabla, function (Blueprint $table) {
                    $table->dropColumn('apiario_id');
                });
            }
        }
    }
};
