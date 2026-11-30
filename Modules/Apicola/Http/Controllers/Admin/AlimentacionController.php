<?php

namespace Modules\Apicola\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Apicola\Entities\Alimentacion;
use Modules\Apicola\Entities\Colmena;
use Modules\Apicola\Entities\Inventario;
use Modules\Apicola\Entities\MotivoBaja;
use Modules\Apicola\Entities\Responsable;

/**
 * Submódulo "Alimentación" de Colmenas: registro de la comida que reciben las colmenas.
 * No depende de una inspección. Si el alimento está en el inventario, lo descuenta solo.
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
        if ($selected === null) {
            $selected = '';
        }

        $alimentacionesInit = $this->listado();
        $esAprendiz = $aprendiz;

        // Alimentos que se pueden elegir: insumos del inventario con existencias + alimentos ya usados fuera de inventario
        $insumos = Inventario::where('categoria', 'Insumo')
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
            ])->values();

        $otrosAlimentos = Alimentacion::whereNull('inventario_id')
            ->select('insumo_nombre', 'unidad')
            ->distinct()
            ->orderBy('insumo_nombre')
            ->get()
            ->map(fn ($a) => ['nombre' => $a->insumo_nombre, 'unidad' => $a->unidad])
            ->values();

        return view('apicola::Admin.Alimentacion.index', compact(
            'selected',
            'colmenas',
            'alimentacionesInit',
            'insumos',
            'otrosAlimentos',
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
            'observaciones' => ['nullable', 'string', 'max:500'],
        ], [
            'colmenas.required' => 'Selecciona al menos una colmena.',
            'colmenas.min' => 'Selecciona al menos una colmena.',
            'colmenas.*.exists' => 'Una de las colmenas seleccionadas no existe.',
            'fecha.before_or_equal' => 'La fecha de la alimentación no puede ser futura.',
            'insumo_nuevo.regex' => 'El nombre del alimento no puede contener números, solo letras.',
            'cantidad.gt' => 'La cantidad debe ser mayor a 0.',
            'cantidad.numeric' => 'La cantidad debe ser un número.',
        ]);
    }

    public function store(Request $request)
    {
        $v = $this->reglas($request);

        // Hay que elegir un alimento del inventario o escribir uno nuevo
        $item = null;
        if (!empty($v['inventario_id'])) {
            $item = Inventario::find($v['inventario_id']);
            if (!$item || $item->categoria !== 'Insumo' || $item->estado !== 'Activo') {
                return response()->json(['success' => false, 'message' => 'El alimento seleccionado no está disponible en el inventario.'], 422);
            }
        } elseif (empty(trim((string) ($v['insumo_nuevo'] ?? '')))) {
            return response()->json(['success' => false, 'message' => 'Selecciona el alimento o registra uno nuevo.'], 422);
        } elseif (empty($v['unidad'])) {
            return response()->json(['success' => false, 'message' => 'Elige la unidad del alimento nuevo (kg, g, litro, ml o unidad).'], 422);
        }

        $colmenas = Colmena::with('apiario')->whereIn('code', $v['colmenas'])->get();
        foreach ($colmenas as $colmena) {
            if ($motivoBloqueo = $colmena->motivoNoRegistrable()) {
                return response()->json(['success' => false, 'message' => $motivoBloqueo], 422);
            }
        }

        try {
            $al = Alimentacion::registrar([
                'fecha' => $v['fecha'],
                'cantidad' => $v['cantidad'],
                'insumo_nombre' => trim((string) ($v['insumo_nuevo'] ?? '')),
                'unidad' => $v['unidad'] ?? 'unidad',
                'responsable' => Responsable::delUsuario(),
                'observaciones' => $v['observaciones'] ?? null,
            ], $colmenas, $item);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        $nota = $al->descuenta_inventario ? ' Se descontó del inventario.' : ' No se descontó del inventario (alimento fuera de inventario).';

        return response()->json([
            'success' => true,
            'message' => "Alimentación {$al->numero_registro} registrada.{$nota}",
            'data' => $this->formatear($al),
            'insumos' => $this->insumosDisponibles(),
        ], 201);
    }

    /**
     * Insumos con existencias, para refrescar la lista después de descontar.
     */
    protected function insumosDisponibles(): array
    {
        return Inventario::where('categoria', 'Insumo')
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
