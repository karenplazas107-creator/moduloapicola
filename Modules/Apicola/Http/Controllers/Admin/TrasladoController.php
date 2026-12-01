<?php

namespace Modules\Apicola\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Apicola\Entities\Apiario;
use Modules\Apicola\Entities\Colmena;
use Modules\Apicola\Entities\Responsable;
use Modules\Apicola\Entities\Traslado;

/**
 * Traslados de colmenas entre apiarios (se hacen desde el módulo Colmenas). Cada traslado queda en
 * un historial con el apiario de origen y destino, la fecha, el motivo y quién lo hizo.
 */
class TrasladoController extends Controller
{
    /**
     * Historial de traslados (más recientes primero).
     */
    public function index()
    {
        return response()->json([
            'success' => true,
            'data' => Traslado::orderByDesc('fecha')->orderByDesc('id')->get()->map->paraVista()->values(),
        ]);
    }

    /**
     * Traslada una o varias colmenas a otro apiario y deja el rastro en el historial.
     */
    public function store(Request $request)
    {
        $v = $request->validate([
            'colmenas' => ['required', 'array', 'min:1'],
            'colmenas.*' => ['required', 'string', 'exists:apicola_colmenas,code'],
            'destino_id' => ['required', 'integer', 'exists:apiario,id_apiarios'],
            'fecha' => ['required', 'date', 'before_or_equal:today'],
            'motivo' => ['required', 'string', 'min:5', 'max:255'],
        ], [
            'colmenas.required' => 'Selecciona al menos una colmena para trasladar.',
            'colmenas.min' => 'Selecciona al menos una colmena para trasladar.',
            'destino_id.required' => 'Selecciona el apiario de destino.',
            'destino_id.exists' => 'El apiario de destino no existe.',
            'fecha.before_or_equal' => 'La fecha del traslado no puede ser futura.',
            'motivo.required' => 'Indica el motivo del traslado.',
            'motivo.min' => 'El motivo debe tener al menos 5 caracteres.',
        ]);

        $destino = Apiario::find($v['destino_id']);
        if (!$destino) {
            return response()->json(['success' => false, 'message' => 'El apiario de destino no existe.'], 422);
        }
        if ($destino->estado === 'Inactivo') {
            return response()->json(['success' => false, 'message' => "El apiario \"{$destino->nombre_apiario}\" está desactivado: no se puede trasladar colmenas allí."], 422);
        }

        $colmenas = Colmena::whereIn('code', $v['colmenas'])->get();
        foreach ($colmenas as $colmena) {
            if ($motivoFecha = $colmena->motivoFechaAnterior($v['fecha'])) {
                return response()->json(['success' => false, 'message' => $motivoFecha], 422);
            }
            $ultima = $colmena->ultimaFechaRegistrada();
            if ($ultima && substr($v['fecha'], 0, 10) < $ultima->format('Y-m-d')) {
                return response()->json(['success' => false, 'message' => "La colmena {$colmena->code} tiene registros hasta el {$ultima->format('d/m/Y')}: el traslado no puede ser anterior a esa fecha."], 422);
            }
            if ($colmena->status === 'Inactiva') {
                return response()->json(['success' => false, 'message' => "La colmena {$colmena->code} está inactiva: no se puede trasladar."], 422);
            }
            if ((int) $colmena->apiario_id === (int) $destino->id_apiarios) {
                return response()->json(['success' => false, 'message' => "La colmena {$colmena->code} ya está en el apiario \"{$destino->nombre_apiario}\"."], 422);
            }
        }

        $responsable = Responsable::delUsuario();
        $motivo = trim($v['motivo']);

        $creados = DB::transaction(function () use ($colmenas, $destino, $v, $responsable, $motivo) {
            $numero = Traslado::siguienteNumero();
            $filas = [];

            foreach ($colmenas as $colmena) {
                $origenId = $colmena->apiario_id;
                $origenNombre = $colmena->apiario_name;

                $colmena->update([
                    'apiario_id' => $destino->id_apiarios,
                    'apiario_name' => $destino->nombre_apiario,
                ]);

                // Mantener sincronizada la tabla física 'colmenas'
                try {
                    DB::table('colmenas')
                        ->where('codigo', $colmena->code)
                        ->update(['id_apiario' => $destino->id_apiarios, 'updated_at' => now()]);
                } catch (\Throwable $e) {
                    Log::warning("No se pudo sincronizar la colmena {$colmena->code}: " . $e->getMessage());
                }

                $filas[] = Traslado::create([
                    'numero_registro' => $numero,
                    'colmena_id' => $colmena->id,
                    'colmena_code' => $colmena->code,
                    'apiario_origen_id' => $origenId,
                    'apiario_origen' => $origenNombre,
                    'apiario_destino_id' => $destino->id_apiarios,
                    'apiario_destino' => $destino->nombre_apiario,
                    'fecha' => $v['fecha'],
                    'motivo' => $motivo,
                    'responsable' => $responsable,
                    'user_id' => auth()->id(),
                ]);
            }

            return $filas;
        });

        $n = count($creados);

        return response()->json([
            'success' => true,
            'message' => ($n === 1 ? '1 colmena trasladada' : "{$n} colmenas trasladadas") . " a \"{$destino->nombre_apiario}\" (" . $creados[0]->numero_registro . ').',
            'data' => collect($creados)->map->paraVista()->values(),
            'apiario_destino' => $destino->nombre_apiario,
            'motivos' => Traslado::motivos(),
        ], 201);
    }
}
