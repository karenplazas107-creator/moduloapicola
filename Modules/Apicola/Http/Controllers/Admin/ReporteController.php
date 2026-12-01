<?php

namespace Modules\Apicola\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Modules\Apicola\Entities\Apiario;
use Modules\Apicola\Entities\Bodega;
use Modules\Apicola\Entities\MotivoBaja;
use Modules\Apicola\Entities\Colmena;
use Modules\Apicola\Entities\Inspeccion;
use Modules\Apicola\Entities\Inventario;
use Modules\Apicola\Entities\Produccion;

class ReporteController extends Controller
{
    /**
     * Muestra la vista principal del Generador de Reportes con datos 100% reales de la base de datos.
     */
    public function index(Request $request)
    {
        // 1. Apiarios reales registrados
        $apiarios = Apiario::orderBy('nombre_apiario', 'asc')->get();

        // 2. Rango de fechas por defecto (desde inicio del año en curso hasta fin de mes)
        $desde = $request->get('desde', Carbon::now()->startOfYear()->format('Y-m-d'));
        $hasta = $request->get('hasta', Carbon::now()->format('Y-m-d'));
        $tipoReporte = $request->get('tipo', 'miel'); // miel, colmenas, inventario
        $apiarioFiltro = $request->get('apiario', 'all');
        $estadoFiltro = $request->get('estado', 'all');

        // 3. Métricas reales calculadas desde la base de datos
        $metrics = $this->calculateMetrics($desde, $hasta);

        // 4. Descargas rápidas
        $ultimosReportes = $this->getUltimosReportes();

        // 5. Cargar datos reales según tipo y filtros
        $previewData = $this->getReportData($tipoReporte, $apiarioFiltro, $desde, $hasta, $estadoFiltro);

        // Listas para los filtros que cambian según el tipo de reporte
        $bodegas = Bodega::nombres();
        $alimentos = DB::table('apicola_alimentaciones')->where('estado', 'Activa')->distinct()->orderBy('insumo_nombre')->pluck('insumo_nombre');

        return view('apicola::Admin.Reportes.index', compact(
            'bodegas',
            'alimentos',
            'apiarios',
            'desde',
            'hasta',
            'tipoReporte',
            'apiarioFiltro',
            'estadoFiltro',
            'metrics',
            'ultimosReportes',
            'previewData'
        ));
    }

    /**
     * Endpoint AJAX para consultar datos reales en tiempo real sin recargar página.
     */
    public function previewData(Request $request)
    {
        $tipo = $request->get('tipo', 'miel');
        $apiario = $request->get('apiario', 'all');
        $desde = $request->get('desde', Carbon::now()->startOfYear()->format('Y-m-d'));
        $hasta = $request->get('hasta', Carbon::now()->format('Y-m-d'));
        $estado = $request->get('estado', 'all');

        $data = $this->getReportData($tipo, $apiario, $desde, $hasta, $estado);

        return response()->json([
            'success' => true,
            'tipo' => $tipo,
            'count' => count($data),
            'data' => $data,
            'metrics' => $this->calculateMetrics($desde, $hasta)
        ]);
    }

    /**
     * Exportar reporte a formato Excel (.xls con formato oficial institucional SENA, colores, bordes y resumen).
     */
    public function exportExcel(Request $request)
    {
        $tipo = $request->get('tipo', 'miel');
        $apiario = $request->get('apiario', 'all');
        $desde = $request->get('desde', Carbon::now()->startOfYear()->format('Y-m-d'));
        $hasta = $request->get('hasta', Carbon::now()->format('Y-m-d'));
        $estado = $request->get('estado', 'all');

        $data = $this->getReportData($tipo, $apiario, $desde, $hasta, $estado);
        $fileName = 'Reporte_' . ucfirst($tipo) . '_' . date('Ymd_His') . '.xls';

        // Métricas para totales y resumen oficial
        $totalVisitas = array_sum(array_column($data, 'visitas'));
        $totalMiel = (float)array_sum(array_column($data, 'miel_kg'));
        $totalColmenas = count(array_unique(array_column($data, $tipo === 'colmenas' ? 'codigo' : 'colmena')));
        $porColmena = array_column($data, null, $tipo === 'colmenas' ? 'codigo' : 'colmena');
        $colmenasActivas = count(array_filter($porColmena, fn($r) => strcasecmp($r['estado'] ?? '', 'Activa') === 0));
        $colmenasInactivas = count(array_filter($porColmena, fn($r) => strcasecmp($r['estado'] ?? '', 'Inactiva') === 0));
        $promedioMiel = $totalColmenas > 0 ? ($totalMiel / $totalColmenas) : 0;

        $autor = Auth::user()?->full_name ?? (Auth::user()?->nickname ?? 'Usuario');
        $fechaEmision = Carbon::now()->format('d/m/Y H:i:s');

        $html = view('apicola::Admin.Reportes.excel', compact(
            'tipo',
            'apiario',
            'desde',
            'hasta',
            'estado',
            'data',
            'totalVisitas',
            'totalMiel',
            'totalColmenas',
            'colmenasActivas',
            'colmenasInactivas',
            'promedioMiel',
            'autor',
            'fechaEmision'
        ))->render();

        $content = "\xEF\xBB\xBF" . $html;

        return response($content, 200, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ]);
    }

    /**
     * Calcular métricas reales directamente desde las tablas.
     */
    private function calculateMetrics($desde, $hasta)
    {
        $mielTotal = 0;
        $visitasTotal = 0;
        $apiariosTotal = 0;
        $cosechasTotal = 0;

        try {
            // La miel sale únicamente del submódulo Producción
            $mielTotal = Produccion::mielTotal($desde, $hasta);
            $cosechas = DB::table('apicola_producciones')->where('estado', 'Activa');
            if ($desde && $hasta) {
                $cosechas->whereBetween('fecha', [$desde, $hasta]);
            }
            $cosechasTotal = (int) $cosechas->count();

            if (\Illuminate\Support\Facades\Schema::hasTable('registro_inspeccion')) {
                $query = DB::table('registro_inspeccion')->whereNull('deleted_at');
                if ($desde && $hasta) {
                    $query->whereBetween('fecha', [$desde, $hasta]);
                }
                $visitasTotal = (int) $query->count();
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('apiario')) {
                $apiariosTotal = Apiario::activos()->count();
            }
        } catch (\Exception $e) {
            // Silencio de error
        }

        $meses = [
            1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
            5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
            9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
        ];

        $desdeCarbon = Carbon::parse($desde);
        $hastaCarbon = Carbon::parse($hasta);
        $inicio = $meses[$desdeCarbon->month] . ($desdeCarbon->year !== $hastaCarbon->year ? ' de ' . $desdeCarbon->year : '');
        $fin = $meses[$hastaCarbon->month] . ' de ' . $hastaCarbon->year;
        $periodoLabel = $desdeCarbon->format('Y-m') === $hastaCarbon->format('Y-m') ? $fin : $inicio . ' a ' . $fin;

        return [
            'miel_kg' => rtrim(rtrim(number_format($mielTotal, 2, ',', '.'), '0'), ','),
            'miel_raw' => $mielTotal,
            'periodo_label' => $periodoLabel,
            'visitas_total' => $visitasTotal,
            'apiarios_activos' => $apiariosTotal,
            'cosechas_total' => $cosechasTotal,
        ];
    }

    /**
     * Descargas rápidas disponibles por tipo de reporte.
     */
    private function getUltimosReportes()
    {
        return [
            'miel' => [
                [
                    'id' => 1,
                    'titulo' => 'Reporte Oficial de Producción de Miel',
                    'formato' => 'PDF',
                    'tipo' => 'miel'
                ]
            ],
            'inspeccion' => [
                [
                    'id' => 4,
                    'titulo' => 'Reporte Oficial de Inspecciones de Colmenas',
                    'formato' => 'PDF',
                    'tipo' => 'inspeccion'
                ]
            ],
            'colmenas' => [
                [
                    'id' => 2,
                    'titulo' => 'Estado de Colmenas',
                    'formato' => 'PDF',
                    'tipo' => 'colmenas'
                ]
            ],
            'traslados' => [
                [
                    'id' => 7,
                    'titulo' => 'Reporte de Traslados de Colmenas entre Apiarios',
                    'formato' => 'PDF',
                    'tipo' => 'traslados'
                ]
            ],
            'alimentacion' => [
                [
                    'id' => 6,
                    'titulo' => 'Reporte de Alimentación de Colmenas',
                    'formato' => 'PDF',
                    'tipo' => 'alimentacion'
                ]
            ],
            'bajas' => [
                [
                    'id' => 5,
                    'titulo' => 'Historial de Bajas (desactivaciones y eliminaciones)',
                    'formato' => 'PDF',
                    'tipo' => 'bajas'
                ]
            ],
            'inventario' => [
                [
                    'id' => 3,
                    'titulo' => 'Inventario Oficial de Herramientas e Insumos',
                    'formato' => 'PDF',
                    'tipo' => 'inventario'
                ]
            ]
        ];
    }

    /**
     * Consulta principal según el tipo de reporte.
     */
    private function getReportData($tipo, $apiario, $desde, $hasta, $estado)
    {
        if ($tipo === 'miel' || $tipo === 'produccion') {
            return $this->getProduccionMielData($apiario, $desde, $hasta, $estado);
        } elseif ($tipo === 'inspeccion') {
            return $this->getInspeccionData($apiario, $desde, $hasta, $estado);
        } elseif ($tipo === 'colmenas') {
            return $this->getEstadoColmenasData($apiario, $desde, $hasta, $estado);
        } elseif ($tipo === 'bajas') {
            return $this->getBajasData($apiario, $desde, $hasta, $estado);
        } elseif ($tipo === 'alimentacion') {
            return $this->getAlimentacionData($apiario, $desde, $hasta, $estado);
        } elseif ($tipo === 'traslados') {
            return $this->getTrasladosData($apiario, $desde, $hasta, $estado);
        } else {
            return $this->getInventarioData($apiario, $estado);
        }
    }

    /**
     * Miel por colmena: suma lo registrado en el submódulo Producción.
     * "Cosechas" es la cantidad de registros de producción de cada colmena.
     */
    private function getProduccionMielData($apiario, $desde, $hasta, $estado)
    {
        $porColmena = [];

        try {
            $colmenas = DB::table('apicola_colmenas')->whereNull('deleted_at')->get()->keyBy('code');

            // Registros del submódulo Producción
            if (\Illuminate\Support\Facades\Schema::hasTable('apicola_producciones')) {
                $q = DB::table('apicola_producciones')
                    ->join('apicola_colmenas', 'apicola_producciones.colmena_id', '=', 'apicola_colmenas.id')
                    ->leftJoin('apiario', 'apiario.id_apiarios', '=', 'apicola_producciones.apiario_id')
                    ->where('apicola_producciones.estado', 'Activa')
                    ->select('apicola_producciones.fecha', 'apicola_producciones.miel_kg', 'apicola_producciones.responsable', 'apicola_colmenas.code as codigo',
                        DB::raw('COALESCE(apiario.nombre_apiario, apicola_colmenas.apiario_name) as apiario_registro'));
                if ($desde && $hasta) {
                    $q->whereBetween('apicola_producciones.fecha', [$desde, $hasta]);
                }
                foreach ($q->get() as $r) {
                    $porColmena[$r->codigo . '|' . $r->apiario_registro][] = ['fecha' => $r->fecha, 'kg' => (float) $r->miel_kg, 'responsable' => $r->responsable, 'codigo' => $r->codigo, 'apiario' => $r->apiario_registro];
                }
            }
        } catch (\Exception $e) {
            $colmenas = collect();
        }

        $rows = [];
        foreach ($porColmena as $registros) {
            usort($registros, fn ($a, $b) => strcmp($b['fecha'], $a['fecha']));
            $ultimo = $registros[0];
            $code = $ultimo['codigo'];
            $col = $colmenas[$code] ?? null;

            $rows[] = [
                'apiario' => $ultimo['apiario'] ?: 'Sin apiario',
                'colmena' => $code,
                'ultima_visita' => Carbon::parse($ultimo['fecha'])->format('d/m/Y'),   // última cosecha
                'visitas' => count($registros),                                         // cosechas registradas
                'miel_kg' => round(array_sum(array_column($registros, 'kg')), 2),
                'responsable' => $ultimo['responsable'] ?: ($col->responsable ?? 'Usuario'),
                'estado' => $col->status ?? 'Activa',
            ];
        }

        usort($rows, fn ($a, $b) => strcmp($a['colmena'], $b['colmena']));

        if ($apiario !== 'all') {
            $rows = array_filter($rows, fn ($item) => $item['apiario'] === $apiario);
        }

        if ($estado !== 'all') {
            $rows = array_filter($rows, function ($item) use ($estado) {
                return strcasecmp($item['estado'], $estado) === 0;
            });
        }

        return array_values($rows);
    }

    /**
     * Inspecciones de colmenas: una fila por inspección vigente con los datos que se registran en ella.
     */
    private function getInspeccionData($apiario, $desde, $hasta, $estado)
    {
        $rows = [];

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('registro_inspeccion')) {
                $query = DB::table('registro_inspeccion')
                    ->leftJoin('colmenas', 'registro_inspeccion.id_colmena', '=', 'colmenas.id_colmenas')
                    ->leftJoin('apicola_colmenas', 'colmenas.codigo', '=', 'apicola_colmenas.code')
                    ->leftJoin('apiario', 'apiario.id_apiarios', '=', 'registro_inspeccion.apiario_id')
                    ->whereNull('registro_inspeccion.deleted_at')
                    ->select(
                        'registro_inspeccion.*',
                        'colmenas.codigo as colmena_codigo',
                        DB::raw('COALESCE(apiario.nombre_apiario, apicola_colmenas.apiario_name) as apiario_registro')
                    );

                if ($desde && $hasta) {
                    $query->whereBetween('registro_inspeccion.fecha', [$desde, $hasta]);
                }
                if ($apiario !== 'all') {
                    $query->whereRaw('COALESCE(apiario.nombre_apiario, apicola_colmenas.apiario_name) = ?', [$apiario]);
                }
                if ($estado !== 'all') {
                    $query->where('registro_inspeccion.estado_colmena', $estado);
                }

                $records = $query->orderBy('registro_inspeccion.fecha', 'desc')->orderBy('registro_inspeccion.id_registro', 'desc')->get();

                $enfermedades = DB::table('enfermedades_registro')->get()->groupBy('id_registro');
                $cuentas = DB::table('users')
                    ->leftJoin('people', 'users.person_id', '=', 'people.id')
                    ->select('users.id', 'users.nickname', 'people.first_name', 'people.first_last_name')
                    ->get()
                    ->keyBy('id');

                foreach ($records as $r) {
                    $responsable = $r->responsable ?: '-';
                    if (!$r->responsable && !empty($r->user_id) && isset($cuentas[$r->user_id])) {
                        $u = $cuentas[$r->user_id];
                        $responsable = trim(($u->first_name ?? '') . ' ' . ($u->first_last_name ?? '')) ?: $u->nickname;
                    }

                    $enfs = isset($enfermedades[$r->id_registro])
                        ? $enfermedades[$r->id_registro]->pluck('nombre_enfermedad')->filter()->implode(', ')
                        : '';

                    $reina = $r->reina_vista ? 'Vista' : 'No vista';
                    if ($r->reina_marcada) {
                        $reina .= ' · marcada' . (!empty($r->color_reina) && $r->color_reina !== 'Sin marcar' ? ' (' . $r->color_reina . ')' : '');
                    }

                    $rows[] = [
                        'fecha' => Carbon::parse($r->fecha)->format('d/m/Y'),
                        'registro' => $r->numero_registro ?: 'REG-' . str_pad($r->id_registro, 4, '0', STR_PAD_LEFT),
                        'colmena' => $r->colmena_codigo ?: '-',
                        'apiario' => $r->apiario_registro ?: 'Sin apiario',
                        'estado' => $r->estado_colmena ?: 'Bueno',
                        'enfermedades' => $enfs,
                        'reina' => $reina,
                        'responsable' => $responsable,
                    ];
                }
            }
        } catch (\Exception $e) {
            // Silencio
        }

        return $rows;
    }

    /**
     * Traslados de colmenas entre apiarios: una fila por colmena trasladada.
     * El filtro "apiario" busca el apiario como origen o destino; el filtro "estado" (sentido) lo
     * limita a las colmenas que salieron de ese apiario o que llegaron a él.
     */
    private function getTrasladosData($apiario, $desde, $hasta, $sentido)
    {
        $rows = [];

        try {
            if (!\Illuminate\Support\Facades\Schema::hasTable('apicola_colmena_traslados')) {
                return $rows;
            }

            $query = DB::table('apicola_colmena_traslados');

            if ($desde && $hasta) {
                $query->whereBetween('fecha', [$desde, $hasta]);
            }
            if ($apiario !== 'all') {
                $id = Apiario::where('nombre_apiario', $apiario)->value('id_apiarios');
                $en = fn ($q, string $lado) => $q->where(function ($w) use ($lado, $id, $apiario) {
                    $w->where("apiario_{$lado}", $apiario);
                    if ($id) {
                        $w->orWhere("apiario_{$lado}_id", $id);
                    }
                });
                if ($sentido === 'salida') {
                    $en($query, 'origen');
                } elseif ($sentido === 'llegada') {
                    $en($query, 'destino');
                } else {
                    $query->where(function ($q) use ($en) {
                        $en($q, 'origen');
                        $q->orWhere(fn ($o) => $en($o, 'destino'));
                    });
                }
            }

            foreach ($query->orderBy('fecha', 'desc')->orderBy('id', 'desc')->get() as $r) {
                $rows[] = [
                    'fecha' => Carbon::parse($r->fecha)->format('d/m/Y'),
                    'registro' => $r->numero_registro,
                    'colmena' => $r->colmena_code,
                    'origen' => $r->apiario_origen ?: '—',
                    'destino' => $r->apiario_destino,
                    'motivo' => $r->motivo,
                    'responsable' => $r->responsable,
                ];
            }
        } catch (\Exception $e) {
            // Silencio
        }

        return $rows;
    }

    /**
     * Alimentación: una fila por colmena alimentada (la cantidad es la parte que le tocó a cada una).
     * El filtro "apiario" es el apiario donde estaba la colmena y el filtro "estado" es el alimento.
     */
    private function getAlimentacionData($apiario, $desde, $hasta, $alimento)
    {
        $rows = [];

        try {
            if (!\Illuminate\Support\Facades\Schema::hasTable('apicola_alimentaciones')) {
                return $rows;
            }

            $query = DB::table('apicola_alimentacion_colmenas as r')
                ->join('apicola_alimentaciones as a', 'r.alimentacion_id', '=', 'a.id')
                ->join('apicola_colmenas as c', 'r.colmena_id', '=', 'c.id')
                ->leftJoin('apiario', 'apiario.id_apiarios', '=', 'r.apiario_id')
                ->where('a.estado', 'Activa')
                ->select('a.fecha', 'a.numero_registro', 'a.insumo_nombre', 'a.unidad', 'a.responsable', 'r.cantidad', 'c.code',
                    DB::raw('COALESCE(apiario.nombre_apiario, c.apiario_name) as apiario_registro'));

            if ($desde && $hasta) {
                $query->whereBetween('a.fecha', [$desde, $hasta]);
            }
            if ($apiario !== 'all') {
                $query->whereRaw('COALESCE(apiario.nombre_apiario, c.apiario_name) = ?', [$apiario]);
            }
            if ($alimento !== 'all') {
                $query->where('a.insumo_nombre', $alimento);
            }

            foreach ($query->orderBy('a.fecha', 'desc')->orderBy('a.id', 'desc')->orderBy('c.code')->get() as $r) {
                $rows[] = [
                    'fecha' => Carbon::parse($r->fecha)->format('d/m/Y'),
                    'registro' => $r->numero_registro,
                    'colmena' => $r->code,
                    'apiario' => $r->apiario_registro,
                    'alimento' => $r->insumo_nombre,
                    'cantidad' => (float) $r->cantidad,
                    'unidad' => $r->unidad,
                    'responsable' => $r->responsable,
                ];
            }
        } catch (\Exception $e) {
            // Silencio
        }

        return $rows;
    }

    /**
     * Historial de bajas: toda desactivación o eliminación con su motivo, fecha y quién la hizo.
     * Aquí el filtro "apiario" es el tipo de elemento y el filtro "estado" es la acción.
     */
    private function getBajasData($tipoElemento, $desde, $hasta, $accion)
    {
        $rows = [];

        try {
            if (!\Illuminate\Support\Facades\Schema::hasTable('apicola_motivos_baja')) {
                return $rows;
            }

            $query = DB::table('apicola_motivos_baja');

            if ($desde && $hasta) {
                $query->whereBetween('created_at', [Carbon::parse($desde)->startOfDay(), Carbon::parse($hasta)->endOfDay()]);
            }
            if ($tipoElemento !== 'all') {
                $query->where('entidad', $tipoElemento);
            }
            if ($accion !== 'all') {
                $query->where('accion', $accion);
            }

            $registros = $query->orderByDesc('created_at')->orderByDesc('id')->get();

            $usuarios = \App\Models\User::whereIn('id', $registros->pluck('user_id')->filter()->unique())->get()->keyBy('id');

            foreach ($registros as $r) {
                $u = $usuarios[$r->user_id] ?? null;
                $quien = $u ? (trim((string) $u->full_name) ?: $u->nickname) : 'No registrado';

                $rows[] = [
                    'fecha' => Carbon::parse($r->created_at)->format('d/m/Y H:i'),
                    'tipo' => MotivoBaja::etiquetaTipo($r->entidad),
                    'elemento' => $r->entidad_nombre ?: '-',
                    'accion' => $r->accion === 'eliminar' ? 'Eliminación' : 'Desactivación',
                    'motivo' => $r->motivo,
                    'usuario' => $quien,
                ];
            }
        } catch (\Exception $e) {
            // Silencio
        }

        return $rows;
    }

    /**
     * Datos 100% reales de Estado de Colmenas desde apicola_colmenas.
     */
    private function getEstadoColmenasData($apiario, $desde, $hasta, $estado)
    {
        $rows = [];

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('apicola_colmenas')) {
                $query = DB::table('apicola_colmenas')->whereNull('deleted_at');

                if ($apiario !== 'all') {
                    $query->where('apiario_name', $apiario);
                }

                if ($estado !== 'all') {
                    $query->where('status', $estado);
                }

                $colmenas = $query->orderBy('code', 'asc')->get();

                foreach ($colmenas as $c) {
                    $rows[] = [
                        'codigo' => $c->code,
                        'apiario' => $c->apiario_name ?: 'Sin apiario',
                        'tipo_abeja' => $c->tipo_abeja ?: 'Apis mellifera',
                        'instalacion' => $c->installation_date ? Carbon::parse($c->installation_date)->format('d/m/Y') : '-',
                        'ultima_visita' => $c->last_visit_date ? Carbon::parse($c->last_visit_date)->format('d/m/Y') : '-',
                        'estado' => $c->status ?: 'Activa',
                        'responsable' => $c->responsable ?: '-'
                    ];
                }
            }
        } catch (\Exception $e) {
            // Silencio
        }

        return $rows;
    }

    /**
     * Datos 100% reales de Inventario desde apicola_inventarios.
     */
    private function getInventarioData($bodega, $estado)
    {
        $rows = [];

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('apicola_inventarios')) {
                $query = DB::table('apicola_inventarios')->whereNull('deleted_at');

                if ($bodega !== 'all') {
                    $query->where('bodega', $bodega);
                }

                if ($estado !== 'all') {
                    $query->where('estado', $estado);
                }

                $items = $query->orderBy('nombre', 'asc')->get();

                foreach ($items as $item) {
                    $rows[] = [
                        'codigo' => $item->codigo ?: 'INV-' . str_pad($item->id, 3, '0', STR_PAD_LEFT),
                        'nombre' => $item->nombre,
                        'categoria' => $item->categoria ?: 'General',
                        'bodega' => $item->bodega ?: 'Bodega del Apiario',
                        'cantidad' => (float)$item->cantidad,
                        'stock_minimo' => (float)$item->stock_minimo,
                        'unidad' => $item->unidad_medida ?: 'unidad',
                        'estado' => $item->estado ?: 'Activo',
                        'responsable' => $item->responsable ?: '-'
                    ];
                }
            }
        } catch (\Exception $e) {
            // Silencio
        }

        return $rows;
    }
}
