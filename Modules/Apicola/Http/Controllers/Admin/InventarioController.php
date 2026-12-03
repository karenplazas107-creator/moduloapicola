<?php

namespace Modules\Apicola\Http\Controllers\Admin;

use Modules\Apicola\Entities\Bodega;
use Modules\Apicola\Entities\Responsable;
use Modules\Apicola\Entities\MotivoBaja;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Apicola\Entities\Inventario;
use Modules\Apicola\Entities\InventarioMovimiento;
use Modules\Apicola\Entities\Movimiento;
use Modules\Apicola\Entities\MovimientoDetalle;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InventarioController extends Controller
{
    /**
     * Muestra la vista principal del módulo de inventario.
     */
    public function index(Request $request)
    {
        $query = Inventario::with(['movimientos']);

        // Filtro de búsqueda por texto (nombre o código)
        if ($request->filled('search')) {
            $search = trim($request->get('search'));
            $query->where(function ($q) use ($search) {
                $q->where('nombre', 'like', "%{$search}%")
                  ->orWhere('codigo', 'like', "%{$search}%");
            });
        }

        // Filtro por bodega
        if ($request->filled('bodega') && !in_array($request->bodega, ['todas', 'all'])) {
            $query->where('bodega', $request->bodega);
        }

        // Filtro por categoría
        if ($request->filled('categoria') && !in_array($request->categoria, ['todas', 'all'])) {
            $query->where('categoria', $request->categoria);
        }

        // Filtro por estado
        if ($request->filled('estado') && !in_array($request->estado, ['todos', 'all'])) {
            $query->where('estado', $request->estado);
        }

        $items = $query->orderBy('codigo', 'asc')->orderBy('id', 'asc')->get();

        // Métricas dinámicas exactas según diseño de las 4 tarjetas
        $totalElementos = Inventario::count();
        $bodegas = Bodega::nombres();
        $activosCount = Inventario::where('estado', 'Activo')->count();
        $alertaStockCount = Inventario::activos()->bajoStock()->count();

        $metrics = [
            'elementos_registrados' => $totalElementos,
            'bodegas' => count($bodegas),
            'activos' => $activosCount,
            'alerta_stock' => $alertaStockCount,
        ];

        // Lista de elementos únicos para el selector en el modal
        $elementosUnicos = Inventario::select('nombre', 'unidad_medida', 'categoria')
            ->distinct()
            ->get()
            ->unique('nombre')
            ->values();

        // Catálogo de elementos separado por tipo (Herramienta / Insumo)
        $elementosPorTipo = Inventario::catalogoPorTipo();

        // Categorías únicas
        $categorias = Inventario::select('categoria')
            ->distinct()
            ->pluck('categoria');

        // Bodegas registradas (la del apiario siempre existe; se pueden agregar más)
        $bodegasUnicas = collect($bodegas);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'data' => $items,
                'metrics' => $metrics,
                'categorias' => $categorias,
                'elementos' => $elementosUnicos,
                'bodegas' => $bodegasUnicas,
            ]);
        }

        return view('apicola::Admin.Inventario.index', compact('items', 'metrics', 'categorias', 'elementosUnicos', 'bodegasUnicas', 'bodegas', 'elementosPorTipo'));
    }

    /**
     * Guarda un nuevo elemento en el inventario.
     */
    public function store(Request $request)
    {
        $request->validate([
            'tipo' => 'nullable|in:' . implode(',', Inventario::TIPOS),
            'unidad_medida' => 'nullable|in:' . implode(',', Inventario::UNIDADES),
        ], [
            'tipo.in' => 'El tipo debe ser Herramienta, Insumo o Alimento.',
            'unidad_medida.in' => 'La unidad de medida no es válida.',
        ]);
        $tipo = $request->input('tipo', 'Herramienta');

        // Determinar nombre de bodega (soporte para seleccionar existente o registrar una nueva)
        $bodegaRaw = trim($request->input('bodega', Bodega::PRINCIPAL));
        $esBodegaNueva = $bodegaRaw === '__nueva__' || $request->filled('nombre_nueva_bodega');
        $bodega = trim((string) ($esBodegaNueva ? $request->input('nombre_nueva_bodega', '') : $bodegaRaw)) ?: Bodega::PRINCIPAL;

        if ($esBodegaNueva && preg_match('/\d/', $bodega)) {
            return response()->json(['success' => false, 'message' => 'Bodega inválida: no se permiten números, solo letras.'], 422);
        }

        // Determinar nombre y unidad de medida
        $isNuevo = $request->input('elemento') === '__nuevo__' || $request->filled('nombre_nuevo');
        $nombre = trim((string) $request->input($isNuevo ? 'nombre_nuevo' : 'elemento'));
        if ($nombre === '') {
            return response()->json(['success' => false, 'message' => 'El nombre del elemento es requerido.'], 422);
        }
        if (preg_match('/\d/', $nombre) || mb_strlen($nombre) > 150) {
            return response()->json(['success' => false, 'message' => 'Nombre inválido: no se permiten números, solo letras.'], 422);
        }
        $existente = $isNuevo ? null : Inventario::where('nombre', $nombre)->first();
        $unidadMedida = $request->input('unidad_medida') ?: ($existente->unidad_medida ?? 'unidad');

        // Un mismo elemento no se repite en la misma bodega: para sumar cantidad está Movimientos
        $repetido = Inventario::where('nombre', $nombre)->where('bodega', $bodega)->first();
        if ($repetido) {
            return response()->json([
                'success' => false,
                'message' => "'{$repetido->nombre}' ya está en {$bodega} ({$repetido->codigo})" . ($repetido->estado === 'Inactivo' ? ', desactivado: actívalo.' : '. Para sumar cantidad registra una Entrada en Movimientos.'),
            ], 422);
        }

        $cantidad = round((float) $request->input('cantidad_inicial', $request->input('cantidad', 0)), 3);
        if ($cantidad <= 0) {
            return response()->json(['success' => false, 'message' => 'La cantidad inicial debe ser mayor a 0.'], 422);
        }
        if (!Inventario::permiteDecimales($unidadMedida) && floor($cantidad) != $cantidad) {
            return response()->json([
                'success' => false,
                'message' => "'{$nombre}' se cuenta en piezas enteras ({$unidadMedida}); para usar decimales elige kg, g, litro o ml.",
            ], 422);
        }
        $stockMinimo = max(0, round((float) $request->input('stock_minimo', 5), 3));
        $responsable = Responsable::delUsuario();

        $item = DB::transaction(function () use ($request, $nombre, $tipo, $bodega, $unidadMedida, $cantidad, $stockMinimo, $responsable) {
            $bodega = Bodega::registrar($bodega);
            $item = Inventario::create([
                'nombre' => $nombre,
                'codigo' => Inventario::siguienteCodigo(),
                'categoria' => $tipo,
                'bodega' => $bodega,
                'unidad_medida' => $unidadMedida,
                'cantidad' => 0,
                'stock_minimo' => $stockMinimo,
                'estado' => 'Activo',
                'responsable' => $responsable,
                'notas' => $request->input('notas', "Elemento registrado en {$bodega}."),
            ]);

            // La cantidad inicial entra con su comprobante, igual que cualquier otra entrada
            Movimiento::deUnElemento($item, 'Entrada', $cantidad, 'Registro inicial', "Registro inicial en {$bodega}", now()->toDateString(), $responsable);

            return $item;
        });

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Elemento '{$item->nombre}' agregado al inventario con éxito.",
                'data' => $item->load('movimientos'),
            ], 201);
        }

        return redirect()->back()->with('success', "Elemento '{$item->nombre}' registrado.");
    }

    /**
     * Productos que llegaron a su stock mínimo (para actualizar la campana sin recargar la página).
     */
    public function stockBajo()
    {
        return response()->json(['success' => true, 'data' => Inventario::porAcabarse()]);
    }

    /**
     * Obtiene el detalle de un elemento con su historial de movimientos.
     */
    public function show($id)
    {
        $item = Inventario::with('movimientos')->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $item,
        ]);
    }

    /**
     * Actualiza un elemento de inventario existente.
     */
    public function update(Request $request, $id)
    {
        $item = Inventario::findOrFail($id);

        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:150', 'regex:/^[^\d]+$/'],
            'categoria' => 'required|in:' . implode(',', Inventario::TIPOS),
            'bodega' => 'nullable|string|max:150',
            'nombre_nueva_bodega' => ['nullable', 'string', 'max:150', 'regex:/^[^\d]*$/'],
            'unidad_medida' => 'nullable|in:' . implode(',', Inventario::UNIDADES),
            'stock_minimo' => 'required|numeric|min:0',
            'estado' => 'nullable|in:Activo,Inactivo',
            'notas' => 'nullable|string',
        ], [
            'nombre.regex' => 'Nombre inválido: no se permiten números, solo letras.',
            'nombre_nueva_bodega.regex' => 'Bodega inválida: no se permiten números, solo letras.',
            'categoria.in' => 'El tipo debe ser Herramienta, Insumo o Alimento.',
            'unidad_medida.in' => 'La unidad de medida no es válida.',
        ]);

        $bodegaPedida = $request->filled('nombre_nueva_bodega')
            ? trim($request->input('nombre_nueva_bodega'))
            : trim((string) ($validated['bodega'] ?? ''));
        $bodegaFinal = $bodegaPedida !== '' && $bodegaPedida !== '__nueva__' ? $bodegaPedida : $item->bodega;
        $unidadFinal = $validated['unidad_medida'] ?? $item->unidad_medida;
        $nombreFinal = trim($validated['nombre']);

        // Con movimientos registrados, cambiar bodega o unidad alteraría las existencias sin dejar rastro.
        // Entre Insumo y Alimento sí se puede (ambos se gastan; define si se puede dar a las colmenas).
        if ($item->movimientos()->exists()) {
            if (mb_strtolower($bodegaFinal) !== mb_strtolower($item->bodega)) {
                return response()->json(['success' => false, 'message' => 'La bodega no se cambia aquí: este elemento ya tiene movimientos. Registra un traslado entre inventarios en Movimientos.'], 422);
            }
            if (mb_strtolower($unidadFinal) !== mb_strtolower($item->unidad_medida)) {
                return response()->json(['success' => false, 'message' => 'La unidad de medida no se puede cambiar: este elemento ya tiene movimientos en ' . $item->unidad_medida . '.'], 422);
            }
            $consumibles = ['Insumo', Inventario::TIPO_ALIMENTO];
            if ($validated['categoria'] !== $item->categoria && !(in_array($validated['categoria'], $consumibles, true) && in_array($item->categoria, $consumibles, true))) {
                return response()->json(['success' => false, 'message' => 'El tipo no se puede cambiar: este elemento ya tiene movimientos (solo se puede pasar de Insumo a Alimento y al revés).'], 422);
            }
        }

        // Las piezas enteras (unidad, par, caja...) no admiten decimales; kg, g, litro y ml sí.
        // La cantidad disponible no se edita aquí: solo cambia con un movimiento (queda el rastro)
        $minimo = (float) $validated['stock_minimo'];
        if (!Inventario::permiteDecimales($unidadFinal) && floor($minimo) != $minimo) {
            return response()->json([
                'success' => false,
                'message' => "El stock mínimo debe ser un número entero para la unidad '{$unidadFinal}'.",
            ], 422);
        }

        // Al cambiar el nombre o la bodega tampoco se puede repetir un elemento
        if (($nombreFinal !== $item->nombre || $bodegaFinal !== $item->bodega)
            && ($otro = Inventario::where('nombre', $nombreFinal)->where('bodega', $bodegaFinal)->where('id', '!=', $item->id)->first())) {
            return response()->json([
                'success' => false,
                'message' => "'{$otro->nombre}' ya está en {$bodegaFinal} ({$otro->codigo}).",
            ], 422);
        }

        unset($validated['nombre_nueva_bodega']);
        $validated['unidad_medida'] = $unidadFinal;

        // Si el elemento pasa de Activo a Inactivo, el motivo es obligatorio
        $motivo = (($validated['estado'] ?? $item->estado) === 'Inactivo' && $item->estado !== 'Inactivo')
            ? MotivoBaja::exigir($request)
            : null;

        DB::transaction(function () use ($item, $validated, $bodegaFinal, $motivo) {
            $validated['bodega'] = $bodegaFinal === $item->bodega ? $item->bodega : Bodega::registrar($bodegaFinal);
            $item->update($validated);
            if ($motivo) {
                MotivoBaja::registrar('inventario', $item->id, $item->nombre, 'desactivar', $motivo);
            }
        });

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Elemento '{$item->nombre}' actualizado con éxito.",
                'data' => $item->load('movimientos'),
            ]);
        }

        return redirect()->back()->with('success', "Elemento '{$item->nombre}' actualizado.");
    }

    /**
     * Alterna el estado (Activo / Inactivo) de un elemento sin eliminarlo.
     */
    public function toggleStatus(Request $request, $id)
    {
        $item = Inventario::findOrFail($id);
        // Para desactivar es obligatorio indicar el motivo
        $motivo = $item->estado !== 'Inactivo' ? MotivoBaja::exigir($request) : null;
        $item->estado = ($item->estado === 'Inactivo') ? 'Activo' : 'Inactivo';
        $item->save();
        if ($motivo) {
            MotivoBaja::registrar('inventario', $item->id, $item->nombre, 'desactivar', $motivo);
        }

        return response()->json([
            'success' => true,
            'message' => "Estado de '{$item->nombre}' cambiado a {$item->estado}.",
            'data' => $item,
        ]);
    }

    /**
     * Desactiva un elemento del inventario (marca su estado como Inactivo sin eliminarlo ni borrar sus movimientos).
     */
    public function destroy(Request $request, $id)
    {
        $item = Inventario::findOrFail($id);
        $motivo = MotivoBaja::exigir($request);
        $nombre = $item->nombre;
        $codigo = $item->codigo;
        $item->estado = 'Inactivo';
        $item->save();
        MotivoBaja::registrar('inventario', $item->id, $nombre, 'desactivar', $motivo);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'nuevo_estado' => 'Inactivo',
                'message' => "Elemento {$codigo} ({$nombre}) desactivado con éxito del inventario.",
                'data' => $item->load('movimientos'),
            ]);
        }

        return redirect()->back()->with('success', "Elemento {$codigo} desactivado con éxito.");
    }

    /**
     * Vista principal de Movimientos de Inventario (Entradas / Salidas multiproducto con comprobante).
     */
    public function movimientosIndex(Request $request)
    {
        // 1. Bodegas disponibles (una sola por defecto; se pueden registrar más)
        $bodegas = collect(Bodega::nombres());
        $variasBodegas = $bodegas->count() > 1;

        // 2. Obtener productos activos organizados con su bodega y stock
        $productos = Inventario::where('estado', 'Activo')
            ->orderBy('nombre', 'asc')
            ->get(['id', 'nombre', 'codigo', 'categoria', 'bodega', 'unidad_medida', 'cantidad', 'stock_minimo']);

        // 3. Comprobante a mostrar (el último registrado o el solicitado por id)
        $comprobanteId = $request->get('comprobante_id');
        $comprobanteActual = null;
        if ($comprobanteId) {
            $comprobanteActual = Movimiento::with('detalles.inventario')->find($comprobanteId);
        }
        if (!$comprobanteActual) {
            $comprobanteActual = Movimiento::with('detalles.inventario')->orderBy('id', 'desc')->first();
        }

        // 4. Listado histórico de comprobantes con soporte de filtrado
        $query = Movimiento::with('detalles.inventario')->orderBy('id', 'desc');

        if ($request->filled('tipo') && in_array($request->tipo, ['Entrada', 'Salida'])) {
            $query->where('tipo', $request->tipo);
        }

        if ($request->filled('bodega') && $request->bodega !== 'all') {
            $query->where('bodega', $request->bodega);
        }

        $historialComprobantes = $query->get();

        // 5. Responsable por defecto
        $responsable = Responsable::delUsuario();

        // 6. Siguiente número de comprobante sugerido
        $siguienteNumero = Movimiento::generarSiguienteNumero();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'comprobante' => $comprobanteActual,
                'historial' => $historialComprobantes,
                'productos' => $productos,
                'siguiente_numero' => $siguienteNumero,
            ]);
        }

        return view('apicola::Admin.Inventario.movimientos', compact(
            'bodegas',
            'productos',
            'comprobanteActual',
            'historialComprobantes',
            'responsable',
            'siguienteNumero',
            'variasBodegas'
        ));
    }

    /**
     * Registra un nuevo comprobante con múltiples productos (Entrada o Salida)
     */
    public function movimientosStore(Request $request)
    {
        $validated = $request->validate([
            'fecha' => 'required|date|before_or_equal:today',
            'bodega' => 'required|string|max:150',
            'tipo' => 'required|in:Entrada,Salida',
            'productos' => 'required|array|min:1',
            'productos.*.nombre' => 'required|string|max:150',
            'productos.*.cantidad' => 'required|numeric|min:0.001',
            'productos.*.inventario_id' => 'nullable|integer',
            'productos.*.observaciones' => 'nullable|string|max:255',
            'productos.*.categoria' => 'nullable|in:' . implode(',', Inventario::TIPOS),
            'productos.*.unidad_medida' => 'nullable|in:' . implode(',', Inventario::UNIDADES),
            'productos.*.stock_minimo' => 'nullable|numeric|min:0',
            'observaciones' => 'nullable|string|max:500',
            'motivo' => 'required|string|max:100',
        ], [
            'motivo.required' => 'Selecciona el motivo del movimiento.',
            'fecha.before_or_equal' => 'La fecha del movimiento no puede ser futura.',
        ]);

        $tipo = $validated['tipo'];

        // El motivo debe corresponder al tipo de movimiento
        $motivosPermitidos = [
            'Entrada' => ['Compra', 'Corrección'],
            'Salida' => ['Consumo', 'Dañado', 'Fecha de caducidad', 'Devolución', 'Corrección'],
        ];
        // El traslado entre bodegas solo existe cuando hay más de una bodega
        if (Bodega::hayVarias()) {
            $motivosPermitidos['Entrada'][] = 'Traslado entre inventarios';
            $motivosPermitidos['Salida'][] = 'Traslado entre inventarios';
        }
        if (!in_array($validated['motivo'], $motivosPermitidos[$tipo], true)) {
            return response()->json([
                'success' => false,
                'message' => "El motivo '{$validated['motivo']}' no es válido para una {$tipo}.",
            ], 422);
        }
        $motivo = $validated['motivo'];
        $bodega = Bodega::canonico($validated['bodega']);
        $fecha = Carbon::parse($validated['fecha']);
        $responsable = Responsable::delUsuario();

        if (preg_match('/\d/', $bodega)) {
            return response()->json([
                'success' => false,
                'message' => 'Bodega inválida: no se permiten números, solo letras.',
            ], 422);
        }

        foreach ($validated['productos'] as $prod) {
            if (empty($prod['inventario_id']) && preg_match('/\d/', $prod['nombre'])) {
                return response()->json([
                    'success' => false,
                    'message' => "Nombre inválido para el nuevo producto '{$prod['nombre']}': no se permiten números, solo letras.",
                ], 422);
            }
        }

        // Las cantidades con decimales solo valen para insumos medidos en kg, g, litro o ml
        foreach ($validated['productos'] as $prod) {
            $existente = !empty($prod['inventario_id']) ? Inventario::find($prod['inventario_id']) : null;
            if (!$existente) {
                $existente = Inventario::where('nombre', trim($prod['nombre']))->where('bodega', $bodega)->first();
            }
            if ($existente && $existente->estado === 'Inactivo') {
                return response()->json([
                    'success' => false,
                    'message' => "'{$existente->nombre}' está desactivado: actívalo para registrar movimientos.",
                ], 422);
            }
            if ($existente && mb_strtolower($existente->bodega) !== mb_strtolower($bodega)) {
                return response()->json([
                    'success' => false,
                    'message' => "'{$existente->nombre}' pertenece a {$existente->bodega}, no a {$bodega}.",
                ], 422);
            }
            $unidadProd = $existente ? $existente->unidad_medida : ($prod['unidad_medida'] ?? 'unidad');
            $cantProd = (float) $prod['cantidad'];
            $minimoProd = (float) ($prod['stock_minimo'] ?? 0);
            if (!$existente && !Inventario::permiteDecimales($unidadProd) && floor($minimoProd) != $minimoProd) {
                return response()->json(['success' => false, 'message' => "El stock mínimo de '" . trim($prod['nombre']) . "' debe ser un número entero ({$unidadProd})."], 422);
            }
            if (!Inventario::permiteDecimales($unidadProd) && floor($cantProd) != $cantProd) {
                return response()->json([
                    'success' => false,
                    'message' => "'" . trim($prod['nombre']) . "' se cuenta en piezas enteras ({$unidadProd}); no admite decimales.",
                ], 422);
            }
        }

        // Validar existencias si es Salida
        if ($tipo === 'Salida') {
            $pedido = [];
            foreach ($validated['productos'] as $prod) {
                $nombre = trim($prod['nombre']);
                $cant = round((float) $prod['cantidad'], 3);
                
                $item = null;
                if (!empty($prod['inventario_id'])) {
                    $item = Inventario::find($prod['inventario_id']);
                }
                if (!$item) {
                    $item = Inventario::where('nombre', $nombre)->where('bodega', $bodega)->first();
                }

                if (!$item) {
                    return response()->json([
                        'success' => false,
                        'message' => "El producto '{$nombre}' no existe en {$bodega}.",
                    ], 422);
                }

                $cant = $pedido[$item->id] = round(($pedido[$item->id] ?? 0) + $cant, 3);
                if ($item->cantidad < $cant) {
                    return response()->json([
                        'success' => false,
                        'message' => "Stock insuficiente para '{$nombre}' en {$bodega}. Stock disponible: " . Inventario::formatoCantidad($item->cantidad, $item->unidad_medida) . ', solicitados: ' . Inventario::formatoCantidad($cant, $item->unidad_medida) . '.',
                    ], 422);
                }
            }
        }

        DB::beginTransaction();
        try {
            $bodega = Bodega::registrar($bodega);
            $numeroComprobante = Movimiento::generarSiguienteNumero($fecha->year);
            $totalUnidades = round(array_sum(array_map('floatval', array_column($validated['productos'], 'cantidad'))), 3);

            $movimiento = Movimiento::create([
                'numero_comprobante' => $numeroComprobante,
                'tipo' => $tipo,
                'motivo' => $motivo,
                'bodega' => $bodega,
                'fecha' => $fecha,
                'total_productos' => count($validated['productos']),
                'total_unidades' => $totalUnidades,
                'responsable' => $responsable,
                'user_id' => Auth::id(),
                'observaciones' => 'Motivo: ' . $motivo . (!empty($validated['observaciones']) ? ' — ' . $validated['observaciones'] : ''),
            ]);

            foreach ($validated['productos'] as $prod) {
                $nombre = trim($prod['nombre']);
                $cantidad = round((float) $prod['cantidad'], 3);
                $obsLibre = !empty($prod['observaciones']) && trim($prod['observaciones']) !== ($tipo . ' de bodega') ? trim($prod['observaciones']) : '';
                $obs = $motivo . ($obsLibre !== '' ? ' — ' . $obsLibre : '');

                $item = null;
                if (!empty($prod['inventario_id'])) {
                    $item = Inventario::find($prod['inventario_id']);
                }
                if (!$item) {
                    $item = Inventario::where('nombre', $nombre)->where('bodega', $bodega)->first();
                }

                if (!$item) {
                    $item = Inventario::create([
                        'nombre' => $nombre,
                        'codigo' => Inventario::siguienteCodigo(),
                        'categoria' => $prod['categoria'] ?? 'Herramienta',
                        'bodega' => $bodega,
                        'unidad_medida' => $prod['unidad_medida'] ?? 'unidad',
                        'cantidad' => 0,
                        'stock_minimo' => round((float) ($prod['stock_minimo'] ?? 5), 3),
                        'estado' => 'Activo',
                        'responsable' => $responsable,
                        'notas' => "Creado automáticamente desde movimiento {$numeroComprobante}",
                    ]);
                }

                $stockAnterior = $item->cantidad;
                $stockNuevo = round(($tipo === 'Entrada') ? ($stockAnterior + $cantidad) : max(0, $stockAnterior - $cantidad), 3);

                $item->cantidad = $stockNuevo;
                $item->save();

                MovimientoDetalle::create([
                    'movimiento_id' => $movimiento->id,
                    'inventario_id' => $item->id,
                    'producto_nombre' => $item->nombre,
                    'producto_codigo' => $item->codigo,
                    'cantidad' => $cantidad,
                    'stock_anterior' => $stockAnterior,
                    'stock_nuevo' => $stockNuevo,
                    'observaciones' => $obs,
                ]);

                // Registrar en apicola_inventario_movimientos para trazabilidad individual
                InventarioMovimiento::create([
                    'inventario_id' => $item->id,
                    'movimiento_id' => $movimiento->id,
                    'tipo' => $tipo,
                    'cantidad' => $cantidad,
                    'stock_anterior' => $stockAnterior,
                    'stock_nuevo' => $stockNuevo,
                    'motivo' => "Comprobante {$numeroComprobante} - " . $obs,
                    'responsable' => $responsable,
                    'fecha' => $fecha,
                ]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Movimiento {$movimiento->numero_comprobante} registrado con éxito.",
                'movimiento' => $movimiento->load('detalles.inventario'),
                'avisos' => $tipo === 'Salida' ? Inventario::avisosDeStock($movimiento->detalles->pluck('inventario_id')->all()) : [],
                'siguiente_numero' => Movimiento::generarSiguienteNumero(),
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al registrar el movimiento: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Consulta los datos de un comprobante específico vía AJAX.
     */
    public function movimientosShow($id)
    {
        $movimiento = Movimiento::with('detalles.inventario')->findOrFail($id);

        return response()->json([
            'success' => true,
            'comprobante' => $movimiento,
        ]);
    }

}
