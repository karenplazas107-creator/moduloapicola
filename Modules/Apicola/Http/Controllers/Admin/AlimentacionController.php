<?php

namespace Modules\Apicola\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Apicola\Entities\Alimentacion;
use Modules\Apicola\Entities\Bodega;
use Modules\Apicola\Entities\Colmena;
use Modules\Apicola\Entities\Inventario;
use Modules\Apicola\Entities\MotivoBaja;
use Modules\Apicola\Entities\Movimiento;
use Modules\Apicola\Entities\Responsable;

/**
 * Submódulo "Alimentación" de Colmenas: registro de la comida que reciben las colmenas.
 * No depende de una inspección. El alimento siempre sale del inventario; si es nuevo, se agrega allí
 * con la cantidad disponible y de esa cantidad se descuenta lo usado.
 */
class AlimentacionController extends Controller
{
    public function index(Request $request)
    {
        return $this->render($request->get('colmena'));
    }

    public function byColmena($code)
    {
        return $this->render($code);
    }

    /**
     * Vista de Alimentación. El aprendiz usa la misma pantalla pero solo puede consultar y registrar.
     */
    protected function render(?string $selected, bool $aprendiz = false)
    {
        $colmenas = Colmena::with('apiario')->orderBy('code', 'asc')->get();
        $selected = (string) $selected;   // vacío = todas las colmenas
        if ($selected !== '' && !$colmenas->contains('code', $selected)) {
            abort(404, "La colmena {$selected} no existe.");
        }

        $alimentacionesInit = $this->listado();
        $esAprendiz = $aprendiz;

        // Alimentos que se pueden elegir: los del inventario de tipo Alimento con existencias
        $insumos = $this->insumosDisponibles();

        return view('apicola::Admin.Alimentacion.index', compact(
            'selected',
            'colmenas',
            'alimentacionesInit',
            'insumos',
            'esAprendiz'
        ));
    }

    /**
     * Todas las alimentaciones con el formato que usa la interfaz.
     */
    protected function listado()
    {
        return Alimentacion::with('reparto.colmena')
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Alimentacion $a) => $this->formatear($a))
            ->values();
    }

    protected function formatear(Alimentacion $a): array
    {
        $porColmena = [];
        foreach ($a->reparto as $r) {
            if ($r->colmena) {
                $porColmena[$r->colmena->code] = (float) $r->cantidad;
            }
        }

        return [
            'id' => $a->id,
            'regNumber' => $a->numero_registro ?: sprintf('ALI-%04d', $a->id),
            'fecha' => $a->fecha->format('d/m/Y'),
            'fechaRaw' => $a->fecha->format('Y-m-d'),
            'insumo' => $a->insumo_nombre,
            'unidad' => $a->unidad,
            'cantidad' => (float) $a->cantidad,
            'colmenas' => array_keys($porColmena),
            'porColmena' => $porColmena,
            'descuenta' => (bool) $a->descuenta_inventario,
            'responsable' => $a->responsable,
            'notas' => $a->observaciones ?? '',
            'estado' => $a->estado,
        ];
    }

    protected function reglas(Request $request): array
    {
        return $request->validate([
            'colmenas' => ['required', 'array', 'min:1'],
            'colmenas.*' => ['required', 'string', 'exists:apicola_colmenas,code'],
            'fecha' => ['required', 'date', 'before_or_equal:today'],
            'inventario_id' => ['nullable', 'integer', 'exists:apicola_inventarios,id'],
            'insumo_nuevo' => ['nullable', 'string', 'max:150', 'regex:/^[^\d]+$/'],
            'unidad' => ['nullable', 'string', 'in:' . implode(',', Alimentacion::UNIDADES)],
            'cantidad' => ['required', 'numeric', 'gt:0', 'max:99999'],
            'disponible' => ['nullable', 'numeric', 'gt:0', 'max:99999'],
            'stock_minimo' => ['nullable', 'numeric', 'gt:0', 'max:99999'],
            'observaciones' => ['nullable', 'string', 'max:500'],
        ], [
            'colmenas.required' => 'Selecciona al menos una colmena.',
            'colmenas.min' => 'Selecciona al menos una colmena.',
            'colmenas.*.exists' => 'Una de las colmenas seleccionadas no existe.',
            'fecha.before_or_equal' => 'La fecha de la alimentación no puede ser futura.',
            'insumo_nuevo.regex' => 'El nombre del alimento no puede contener números, solo letras.',
            'cantidad.gt' => 'La cantidad debe ser mayor a 0.',
            'cantidad.numeric' => 'La cantidad debe ser un número.',
            'disponible.gt' => 'La cantidad disponible debe ser mayor a 0.',
            'disponible.numeric' => 'La cantidad disponible debe ser un número.',
            'stock_minimo.gt' => 'El stock mínimo debe ser mayor a 0.',
            'stock_minimo.numeric' => 'El stock mínimo debe ser un número.',
        ]);
    }

    public function store(Request $request)
    {
        $v = $this->reglas($request);

        // Hay que elegir un alimento del inventario o registrar uno nuevo con lo que hay disponible
        $item = null;
        $nombreNuevo = trim((string) ($v['insumo_nuevo'] ?? ''));
        if (!empty($v['inventario_id'])) {
            $item = Inventario::find($v['inventario_id']);
            if (!$item || $item->categoria !== Inventario::TIPO_ALIMENTO || $item->estado !== 'Activo') {
                return response()->json(['success' => false, 'message' => 'El alimento seleccionado no está disponible en el inventario.'], 422);
            }
        } elseif ($nombreNuevo === '') {
            return response()->json(['success' => false, 'message' => 'Selecciona el alimento o registra uno nuevo.'], 422);
        } elseif (empty($v['unidad'])) {
            return response()->json(['success' => false, 'message' => 'Elige la unidad del alimento nuevo (kg, g, litro, ml o unidad).'], 422);
        } elseif (empty($v['disponible'])) {
            return response()->json(['success' => false, 'message' => 'Indica cuánto hay disponible del alimento nuevo.'], 422);
        } elseif (empty($v['stock_minimo'])) {
            return response()->json(['success' => false, 'message' => 'Indica el stock mínimo del alimento nuevo (para avisarte cuando se esté acabando).'], 422);
        }

        $colmenas = Colmena::with('apiario')->whereIn('code', $v['colmenas'])->get();
        foreach ($colmenas as $colmena) {
            if ($motivoBloqueo = $colmena->motivoNoRegistrable() ?? $colmena->motivoFechaAnterior($v['fecha'])) {
                return response()->json(['success' => false, 'message' => $motivoBloqueo], 422);
            }
        }

        $responsable = Responsable::delUsuario();

        try {
            // Si el alimento es nuevo y algo falla, tampoco queda agregado al inventario
            [$al, $agregado] = DB::transaction(function () use ($v, $colmenas, $item, $nombreNuevo, $responsable) {
                $agregado = null;
                if (!$item) {
                    $item = $this->ingresarAlimentoNuevo($nombreNuevo, $v['unidad'], (float) $v['disponible'], (float) $v['stock_minimo'], $v['fecha'], $responsable);
                    $agregado = $item->nombre;
                }

                $al = Alimentacion::registrar([
                    'fecha' => $v['fecha'],
                    'cantidad' => $v['cantidad'],
                    'responsable' => $responsable,
                    'observaciones' => $v['observaciones'] ?? null,
                ], $colmenas, $item);

                return [$al, $agregado];
            });
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        $nota = ($agregado ? " '{$agregado}' quedó agregado al inventario." : '') . ' Se descontó del inventario.';

        return response()->json([
            'success' => true,
            'message' => "Alimentación {$al->numero_registro} registrada.{$nota}",
            'data' => $this->formatear($al),
            'insumos' => $this->insumosDisponibles(),
            'avisos' => Inventario::avisosDeStock([$al->inventario_id]),
        ], 201);
    }

    /**
     * Agrega al inventario un alimento que no estaba (o que estaba en cero) con su comprobante de
     * entrada por la cantidad disponible.
     *
     * @throws \RuntimeException si el nombre ya se usa de otra forma o la cantidad no es válida.
     */
    private function ingresarAlimentoNuevo(string $nombre, string $unidad, float $disponible, float $minimo, string $fecha, string $responsable): Inventario
    {
        $disponible = round($disponible, 3);
        $minimo = round($minimo, 3);
        if (!Inventario::permiteDecimales($unidad) && floor($minimo) != $minimo) {
            throw new \RuntimeException("El stock mínimo debe ser un número entero para la unidad '{$unidad}'.");
        }
        $iguales = Inventario::where('nombre', $nombre)->lockForUpdate()->get();

        if ($conStock = $iguales->first(fn ($i) => $i->categoria === Inventario::TIPO_ALIMENTO && $i->estado === 'Activo' && $i->cantidad > 0)) {
            throw new \RuntimeException("'{$conStock->nombre}' ya está en el inventario: selecciónalo en la lista de alimentos.");
        }

        $item = $iguales->firstWhere('bodega', Bodega::PRINCIPAL) ?? $iguales->first();
        if ($item) {
            if ($item->categoria !== Inventario::TIPO_ALIMENTO) {
                $comoQue = mb_strtolower($item->categoria);
                throw new \RuntimeException("'{$item->nombre}' está en el inventario como {$comoQue}, no como alimento: cámbiale el tipo en Inventario.");
            }
            if ($item->estado !== 'Activo') {
                throw new \RuntimeException("'{$item->nombre}' está desactivado en el inventario: hay que activarlo.");
            }
            if (mb_strtolower($item->unidad_medida) !== $unidad) {
                throw new \RuntimeException("'{$item->nombre}' ya está en el inventario medido en {$item->unidad_medida}: elige esa unidad.");
            }
            $item->update(['stock_minimo' => $minimo]);
        } else {
            if (!Inventario::permiteDecimales($unidad) && floor($disponible) != $disponible) {
                throw new \RuntimeException("'{$nombre}' se cuenta en piezas enteras ({$unidad}); no admite decimales.");
            }
            $item = Inventario::create([
                'nombre' => $nombre,
                'codigo' => Inventario::siguienteCodigo(),
                'categoria' => Inventario::TIPO_ALIMENTO,
                'bodega' => Bodega::registrar(Bodega::PRINCIPAL),
                'unidad_medida' => $unidad,
                'cantidad' => 0,
                'stock_minimo' => $minimo,
                'estado' => 'Activo',
                'responsable' => $responsable,
                'notas' => 'Alimento agregado desde Alimentación.',
            ]);
        }

        Movimiento::deUnElemento($item, 'Entrada', $disponible, 'Registro desde Alimentación', 'Registro de alimento desde Alimentación', $fecha, $responsable);

        return $item;
    }

    /**
     * Alimentos con existencias, para refrescar la lista después de descontar.
     */
    protected function insumosDisponibles(): array
    {
        return Inventario::where('categoria', Inventario::TIPO_ALIMENTO)
            ->where('estado', 'Activo')
            ->where('cantidad', '>', 0)
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'unidad_medida', 'cantidad', 'bodega'])
            ->map(fn ($i) => [
                'id' => $i->id,
                'nombre' => $i->nombre,
                'unidad' => $i->unidad_medida,
                'stock' => (float) $i->cantidad,
                'bodega' => $i->bodega,
            ])->values()->all();
    }

    /**
     * Activa o desactiva un registro. Para desactivar es obligatorio indicar el motivo; al desactivar
     * se devuelve el insumo al inventario y al activar de nuevo se vuelve a descontar.
     */
    public function toggleStatus(Request $request, $id)
    {
        $al = Alimentacion::findOrFail($id);
        $desactiva = $al->estado !== 'Inactiva';
        $motivo = $desactiva ? MotivoBaja::exigir($request) : null;

        try {
            $desactiva ? $al->anular() : $al->reactivar();
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        if ($motivo) {
            MotivoBaja::registrar('alimentacion', $al->id, $al->numero_registro, 'desactivar', $motivo);
        }

        return response()->json([
            'success' => true,
            'nuevo_estado' => $al->estado,
            'message' => "Alimentación {$al->numero_registro} marcada como {$al->estado}." . ($al->descuenta_inventario ? ($desactiva ? ' El insumo volvió al inventario.' : ' Se descontó de nuevo del inventario.') : ''),
            'insumos' => $this->insumosDisponibles(),
            'avisos' => $desactiva ? [] : Inventario::avisosDeStock([$al->inventario_id]),
        ]);
    }

    /**
     * "Eliminar" desactiva el registro (no se borra), devuelve el insumo al inventario y exige el motivo.
     */
    public function destroy(Request $request, $id)
    {
        $al = Alimentacion::findOrFail($id);
        $motivo = MotivoBaja::exigir($request);

        if ($al->estado !== 'Inactiva') {
            $al->anular();
        }
        MotivoBaja::registrar('alimentacion', $al->id, $al->numero_registro, 'desactivar', $motivo);

        return response()->json([
            'success' => true,
            'nuevo_estado' => 'Inactiva',
            'message' => "Alimentación {$al->numero_registro} desactivada con éxito." . ($al->descuenta_inventario ? ' El insumo volvió al inventario.' : ''),
            'insumos' => $this->insumosDisponibles(),
        ]);
    }
}
