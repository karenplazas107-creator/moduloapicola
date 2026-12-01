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
     * Reglas de validación compartidas por crear y editar una inspección.
     */
    protected function validarInspeccion(Request $request): array
    {
        return $request->validate([
            'registration_number' => 'nullable|string|max:50',   // el número lo asigna el sistema
            'colmena_code' => 'required|string|max:50',
            'date' => 'required|date|before_or_equal:today',
            'general_state' => 'required|in:Bueno,Regular,Malo',
            'honey_presence' => 'required|in:Bueno,Regular,Malo',
            'queen_seen' => 'nullable|boolean',
            'queen_marked' => 'nullable|boolean',
            'queen_color' => ['nullable', 'string', 'max:50', 'not_regex:/\d/'],
            'diseases' => 'nullable|array',
            'diseases.*' => ['nullable', 'string', 'max:150', 'not_regex:/\d/'],
            'tasks' => 'nullable|array',
            'tasks.*' => ['nullable', 'string', 'max:100', 'not_regex:/\d/'],
            'notes' => 'nullable|string',
        ], [
            'date.before_or_equal' => 'La fecha de la inspección no puede ser futura.',
            'queen_color.not_regex' => 'El color de la reina no puede contener números.',
            'diseases.*.not_regex' => 'Las enfermedades no pueden contener números.',
            'tasks.*.not_regex' => 'Las labores no pueden contener números.',
        ]);
    }

    /**
     * Busca la colmena por código y verifica que se pueda inspeccionar (activa y en un apiario activo,
     * salvo que sea una corrección de un registro suyo).
     * Devuelve [colmena, idLegacy] o una respuesta de error.
     */
    protected function resolverColmena(string $code, ?string $fecha = null, $registro = null)
    {
        $colmena = \Modules\Apicola\Entities\Colmena::with('apiario')->where('code', $code)->first();
        if (!$colmena) {
            return response()->json(['success' => false, 'message' => "La colmena \"{$code}\" no existe. Escribe un código registrado."], 422);
        }

        $legacy = DB::table('colmenas')->where('codigo', $colmena->code)->first();
        if (!$legacy) {
            return response()->json(['success' => false, 'message' => "La colmena {$colmena->code} no está sincronizada. Edítala y guárdala de nuevo."], 422);
        }

        // Corregir un registro que ya era de esta colmena se permite aunque hoy esté inactiva
        $mismaColmena = $registro && (int) $registro->id_colmena === (int) $legacy->id_colmenas;
        if (!$mismaColmena && ($motivo = $colmena->motivoNoRegistrable())) {
            return response()->json(['success' => false, 'message' => $motivo], 422);
        }

        // La fecha no puede ser anterior a la instalación (al editar solo se revisa si cambió la fecha o la colmena)
        $sinCambios = $mismaColmena && substr((string) $registro->fecha, 0, 10) === substr((string) $fecha, 0, 10);
        if (!$sinCambios && ($motivo = $colmena->motivoFechaAnterior($fecha))) {
            return response()->json(['success' => false, 'message' => $motivo], 422);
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

    /**
     * Número consecutivo de la inspección (REG-0001, REG-0002...). Lo asigna el sistema para que
     * dos personas nunca obtengan el mismo; se cuentan también las inspecciones desactivadas.
     */
    protected function siguienteNumeroInspeccion(): string
    {
        $mayor = 0;
        foreach (DB::table('registro_inspeccion')->whereNotNull('numero_registro')->pluck('numero_registro') as $numero) {
            if (preg_match('/^REG-(\d+)$/', (string) $numero, $m)) {
                $mayor = max($mayor, (int) $m[1]);
            }
        }

        return sprintf('REG-%04d', $mayor + 1);
    }

    protected function datosInspeccion(Request $request, \Modules\Apicola\Entities\Colmena $colmena, $idColmena): array
    {
        return [
            'id_colmena' => $idColmena,
            'apiario_id' => $colmena->apiarioIdEnFecha($request->input('date')),
            'numero_registro' => $request->attributes->get('numero_original') ?: $this->siguienteNumeroInspeccion(),
            'fecha' => $request->input('date'),
            'estado_colmena' => $request->input('general_state') ?? 'Bueno',
            'presencia_miel' => $request->input('honey_presence'),
            'reina_vista' => $request->boolean('queen_seen') ? 1 : 0,
            'reina_marcada' => $request->boolean('queen_marked') ? 1 : 0,
            'color_reina' => $request->input('queen_color') ?? 'Sin marcar',
            'responsable' => $this->responsableTexto($request),
            'observaciones' => trim((string) $request->input('notes')) ?: null,
        ];
    }
}
