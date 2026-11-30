<?php

namespace Modules\Apicola\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Lógica común para registrar inspecciones (panel del administrador y del aprendiz):
 * validación, comprobación de la colmena (existe, activa y en apiario activo) y guardado de enfermedades.
 */
trait GuardaInspecciones
{
    /**
     * Responsable de la inspección: la cuenta que la registra. Al editar se conserva el original
     * (el controlador lo deja en 'responsable_original').
     */
    protected function responsableTexto(Request $request): string
    {
        return (string) ($request->attributes->get('responsable_original') ?: \Modules\Apicola\Entities\Responsable::delUsuario());
    }

    /**
     * Nombre guardado en una inspección existente ("Responsable: Nombre | notas").
     */
    protected function responsableDe($registro): ?string
    {
        if (!empty($registro->observaciones) && preg_match('/Responsable:\s*([^|]+)/', $registro->observaciones, $m)) {
            return trim($m[1]);
        }

        return null;
    }

    /**
     * Reglas de validación compartidas por crear y editar una inspección.
     */
    protected function validarInspeccion(Request $request): array
    {
        return $request->validate([
            'registration_number' => 'required|string|max:50',
            'colmena_code' => 'required|string|max:50',
            'date' => 'required|date',
            'general_state' => 'required|in:Bueno,Regular,Malo',
            'honey_presence' => 'required|in:Bueno,Regular,Malo',
            'queen_seen' => 'nullable|boolean',
            'queen_marked' => 'nullable|boolean',
            'queen_color' => 'nullable|string|max:50',
            'diseases' => 'nullable|array',
            'tasks' => 'nullable|array',
            'tasks.*' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
        ], [
        ]);
    }

    /**
     * Busca la colmena por código y verifica que se pueda inspeccionar (activa y en un apiario activo).
     * Devuelve [colmena, idLegacy] o una respuesta de error.
     */
    protected function resolverColmena(string $code)
    {
        $colmena = \Modules\Apicola\Entities\Colmena::with('apiario')->where('code', $code)->first();
        if (!$colmena) {
            return response()->json(['success' => false, 'message' => "La colmena \"{$code}\" no existe. Escribe un código registrado."], 422);
        }

        if ($motivo = $colmena->motivoNoRegistrable()) {
            return response()->json(['success' => false, 'message' => $motivo], 422);
        }

        $legacy = DB::table('colmenas')->where('codigo', $colmena->code)->first();
        if (!$legacy) {
            return response()->json(['success' => false, 'message' => "La colmena {$colmena->code} no está sincronizada. Edítala y guárdala de nuevo."], 422);
        }

        return [$colmena, $legacy->id_colmenas];
    }

    protected function guardarEnfermedades(int $idRegistro, array $enfermedades): void
    {
        DB::table('enfermedades_registro')->where('id_registro', $idRegistro)->delete();

        foreach ($enfermedades as $enf) {
            if (!empty($enf)) {
                DB::table('enfermedades_registro')->insert([
                    'id_registro' => $idRegistro,
                    'nombre_enfermedad' => $enf,
                    'estado' => 'Detectada',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    /**
     * Guarda las labores realizadas en la inspección (reemplaza las anteriores de ese registro).
     */
    protected function guardarLabores(int $idRegistro, array $labores): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('apicola_inspeccion_labores')) {
            return;
        }

        DB::table('apicola_inspeccion_labores')->where('id_registro', $idRegistro)->delete();

        $vistas = [];
        foreach ($labores as $lab) {
            $nombre = trim((string) $lab);
            $clave = mb_strtolower($nombre);
            if ($nombre === '' || mb_strlen($nombre) > 100 || isset($vistas[$clave])) {
                continue;
            }
            $vistas[$clave] = true;
            DB::table('apicola_inspeccion_labores')->insert([
                'id_registro' => $idRegistro,
                'nombre' => $nombre,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Labores de cada inspección: id_registro => [nombres].
     */
    protected function laboresPorRegistro(): array
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('apicola_inspeccion_labores')) {
            return [];
        }

        return DB::table('apicola_inspeccion_labores')->orderBy('id')->get()->groupBy('id_registro')
            ->map(fn ($g) => $g->pluck('nombre')->all())->all();
    }

    /**
     * Labores que ya se registraron alguna vez y no son de las predeterminadas: se ofrecen como opción
     * en las siguientes inspecciones.
     */
    protected function laboresPersonalizadas(): array
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('apicola_inspeccion_labores')) {
            return [];
        }

        $base = array_map('mb_strtolower', ['Aplicación de cera', 'Cambio de cuadros', 'Tratamiento sanitario', 'Limpieza']);
        $lista = [];
        foreach (DB::table('apicola_inspeccion_labores')->distinct()->orderBy('nombre')->pluck('nombre') as $nombre) {
            $clave = mb_strtolower($nombre);
            if (!in_array($clave, $base, true) && !isset($lista[$clave])) {
                $lista[$clave] = $nombre;
            }
        }

        return array_values($lista);
    }

    protected function datosInspeccion(Request $request, $idColmena): array
    {
        $notas = $request->input('notes');
        $responsableText = $this->responsableTexto($request);
        $observacionesFinal = $responsableText ? "Responsable: {$responsableText}" . ($notas ? " | {$notas}" : "") : $notas;

        return [
            'id_colmena' => $idColmena,
            'numero_registro' => $request->input('registration_number'),
            'fecha' => $request->input('date'),
            'estado_colmena' => $request->input('general_state') ?? 'Bueno',
            'presencia_miel' => ($request->input('honey_presence') === 'Bueno' || $request->input('honey_presence') == 1) ? 1 : 0,
            'reina_vista' => $request->boolean('queen_seen') ? 1 : 0,
            'reina_marcada' => $request->boolean('queen_marked') ? 1 : 0,
            'color_reina' => $request->input('queen_color') ?? 'Sin marcar',
            'observaciones' => $observacionesFinal,
        ];
    }
}
