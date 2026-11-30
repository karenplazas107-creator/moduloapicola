<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La miel cosechada se registra solo en Producción. Las inspecciones que ya traían miel se
 * pasan a Producción (una por inspección, con su fecha, colmena y responsable) y su columna
 * queda en 0, así el total de miel de cada colmena no cambia ni se cuenta dos veces.
 * La columna miel_cosechada se conserva en la base por si hay que consultar datos antiguos.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('registro_inspeccion') || !Schema::hasTable('apicola_producciones')) {
            return;
        }

        $inspecciones = DB::table('registro_inspeccion')
            ->whereNull('deleted_at')
            ->where('miel_cosechada', '>', 0)
            ->orderBy('fecha')
            ->orderBy('id_registro')
            ->get();

        foreach ($inspecciones as $r) {
            $codigo = DB::table('colmenas')->where('id_colmenas', $r->id_colmena)->value('codigo');
            $colmenaId = $codigo ? DB::table('apicola_colmenas')->where('code', $codigo)->value('id') : null;
            if (!$colmenaId) {
                continue; // sin colmena equivalente no se puede pasar; se deja tal cual
            }

            $responsable = null;
            if (!empty($r->observaciones) && preg_match('/Responsable:\s*([^|]+)/', $r->observaciones, $m)) {
                $responsable = trim($m[1]);
            } elseif (!empty($r->user_id)) {
                $u = DB::table('users')
                    ->leftJoin('people', 'users.person_id', '=', 'people.id')
                    ->where('users.id', $r->user_id)
                    ->select('users.nickname', 'people.first_name', 'people.first_last_name')
                    ->first();
                if ($u) {
                    $responsable = trim(($u->first_name ?? '') . ' ' . ($u->first_last_name ?? '')) ?: $u->nickname;
                }
            }

            $idProduccion = DB::table('apicola_producciones')->insertGetId([
                'colmena_id' => $colmenaId,
                'fecha' => $r->fecha,
                'miel_kg' => $r->miel_cosechada,
                'responsable' => $responsable ?: 'Sin responsable',
                'observaciones' => 'Miel registrada antes en la inspección ' . ($r->numero_registro ?: 'REG-' . str_pad($r->id_registro, 4, '0', STR_PAD_LEFT)) . '.',
                'estado' => in_array($r->estado, ['Activa', 'Inactiva'], true) ? $r->estado : 'Activa',
                'user_id' => $r->user_id,
                'created_at' => $r->created_at ?? now(),
                'updated_at' => now(),
            ]);
            DB::table('apicola_producciones')->where('id', $idProduccion)->update(['numero_registro' => sprintf('PRO-%04d', $idProduccion)]);
            DB::table('registro_inspeccion')->where('id_registro', $r->id_registro)->update(['miel_cosechada' => 0]);
        }
    }

    public function down(): void
    {
        // No se revierte: devolver la miel a las inspecciones podría duplicar datos.
    }
};
