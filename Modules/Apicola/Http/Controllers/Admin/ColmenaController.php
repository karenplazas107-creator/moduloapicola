<?php

namespace Modules\Apicola\Http\Controllers\Admin;

use Modules\Apicola\Entities\MotivoBaja;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Apicola\Entities\Colmena;
use Modules\Apicola\Entities\Apiario;
use Modules\Apicola\Entities\Responsable;

class ColmenaController extends Controller
{
    /** Los códigos son COL-001 (colmena) o NUC-001 (núcleo). */
    private const FORMATO_CODIGO = '/^(COL|NUC)-\d{3}$/';
    private const MENSAJE_CODIGO = 'El código debe tener el formato COL-001 (colmena) o NUC-001 (núcleo).';

    /**
     * Display a listing of colmenas.
     */
    public function index(Request $request)
    {
        $query = Colmena::query();

        if ($request->filled('search')) {
            $search = $request->get('search');
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                  ->orWhere('responsable', 'like', "%{$search}%")
                  ->orWhere('apiario_name', 'like', "%{$search}%")
                  ->orWhere('tipo_abeja', 'like', "%{$search}%");
            });
        }

        if ($request->filled('apiario') && $request->apiario !== 'all') {
            $query->where('apiario_name', $request->apiario);
        }

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        $colmenas = $query->orderBy('code', 'asc')->get();

        $metrics = [
            'total' => Colmena::count(),
            'activas' => Colmena::activas()->count(),
            'en_revision' => Colmena::enRevision()->count(),
            'inactivas' => Colmena::inactivas()->count(),
        ];

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'data' => $colmenas,
                'metrics' => $metrics
            ]);
        }

        // Todos los apiarios registrados (los inactivos se marcan en el selector)
        $apiarios = Apiario::orderBy('nombre_apiario')->get();

        $tiposAbejaBase = ['Apis mellifera', 'Melipona eburnea', 'Tetragonisca angustula', 'Scaptotrigona pectoralis'];
        $tiposAbejaDb = Colmena::whereNotNull('tipo_abeja')->where('tipo_abeja', '!=', '')->distinct()->pluck('tipo_abeja')->toArray();
        $tiposAbeja = array_values(array_unique(array_filter(array_merge($tiposAbejaBase, $tiposAbejaDb))));

        // Historial y motivos de los traslados entre apiarios
        $trasladosInit = [];
        $motivosTraslado = \Modules\Apicola\Entities\Traslado::MOTIVOS_BASE;
        if (\Illuminate\Support\Facades\Schema::hasTable('apicola_colmena_traslados')) {
            $trasladosInit = \Modules\Apicola\Entities\Traslado::orderByDesc('fecha')->orderByDesc('id')->get()->map->paraVista()->values()->all();
            $motivosTraslado = \Modules\Apicola\Entities\Traslado::motivos();
        }

        return view('apicola::Admin.Colmenas.index', compact('colmenas', 'metrics', 'apiarios', 'tiposAbeja', 'trasladosInit', 'motivosTraslado'));
    }

    /**
     * Store a newly created colmena in storage.
     */
    public function store(Request $request)
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        $validated = $request->validate([
            'code' => ['required', 'string', 'regex:' . self::FORMATO_CODIGO, 'unique:apicola_colmenas,code'],
            'apiario_name' => 'required|string|max:150',
            'tipo_abeja' => ['nullable', 'string', 'max:150', 'not_regex:/\d/'],
            'installation_date' => 'required|date|before_or_equal:today',
            'status' => 'required|in:Activa,En revisión,Inactiva',
            'notes' => 'nullable|string|max:500',
        ], [
            'code.regex' => self::MENSAJE_CODIGO,
            'tipo_abeja.not_regex' => 'El tipo de abeja no puede contener números.',
            'installation_date.before_or_equal' => 'La fecha de instalación no puede ser futura.',
            'code.unique' => 'Ya existe una colmena o núcleo con ese código.',
        ]);

        // El responsable es siempre la cuenta que registra la colmena
        $validated['responsable'] = Responsable::delUsuario();
        $validated['last_visit_date'] = $validated['installation_date'];

        if (empty($validated['tipo_abeja'])) {
            $validated['tipo_abeja'] = 'Apis mellifera';
        }

        $apiario = Apiario::where('nombre_apiario', trim($validated['apiario_name']))->first();
        if (!$apiario) {
            return response()->json(['success' => false, 'message' => 'El apiario seleccionado no existe.'], 422);
        }
        if ($apiario->estado === 'Inactivo') {
            return response()->json(['success' => false, 'message' => "El apiario \"{$apiario->nombre_apiario}\" está desactivado: elige un apiario activo."], 422);
        }
        $validated['apiario_id'] = $apiario->id_apiarios;
        $validated['apiario_name'] = $apiario->nombre_apiario;

        $colmena = Colmena::create($validated);
        $this->syncToColmenasTable($colmena);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Colmena {$colmena->code} creada exitosamente.",
                'data' => $colmena
            ], 201);
        }

        return redirect()->route('apicola.admin.colmenas.index')
            ->with('success', 'Colmena registrada con éxito.');
    }

    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        $colmena = Colmena::findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $colmena
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $colmena = Colmena::findOrFail($id);
        $codigoAnterior = $colmena->code;

        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        $validated = $request->validate([
            'code' => ['required', 'string', 'regex:' . self::FORMATO_CODIGO, 'unique:apicola_colmenas,code,' . $colmena->id],
            'apiario_name' => 'required|string|max:150',
            'tipo_abeja' => ['nullable', 'string', 'max:150', 'not_regex:/\d/'],
            'installation_date' => 'required|date|before_or_equal:today',
            'status' => 'required|in:Activa,En revisión,Inactiva',
            'notes' => 'nullable|string|max:500',
        ], [
            'code.regex' => self::MENSAJE_CODIGO,
            'tipo_abeja.not_regex' => 'El tipo de abeja no puede contener números.',
            'installation_date.before_or_equal' => 'La fecha de instalación no puede ser futura.',
            'code.unique' => 'Ya existe una colmena o núcleo con ese código.',
        ]);

        // La instalación no puede quedar después de lo que ya se registró en la colmena
        $instalacionNueva = substr((string) $validated['installation_date'], 0, 10);
        if ($instalacionNueva !== $colmena->installation_date?->format('Y-m-d')) {
            $primera = $colmena->primeraFechaRegistrada();
            if ($primera && $instalacionNueva > $primera->format('Y-m-d')) {
                $mensaje = "La colmena {$colmena->code} tiene registros desde el {$primera->format('d/m/Y')}: la instalación no puede ser posterior a esa fecha.";

                return response()->json(['success' => false, 'message' => $mensaje], 422);
            }
        }

        // El apiario solo cambia con un traslado (así queda en el historial)
        if (trim($validated['apiario_name']) !== trim((string) $colmena->apiario_name)) {
            return response()->json(['success' => false, 'message' => 'El apiario no se cambia al editar: usa el botón "Traslados".'], 422);
        }
        unset($validated['apiario_name']);

        if ($colmena->status === 'Inactiva' && $validated['status'] !== 'Inactiva' && ($bloqueo = $this->bloqueoReactivacion($colmena))) {
            return response()->json(['success' => false, 'message' => $bloqueo], 422);
        }

        // Al editar se conserva el responsable original
        $validated['responsable'] = $colmena->responsable ?: Responsable::delUsuario();

        // Si la colmena pasa a Inactiva desde el formulario, el motivo es obligatorio
        $motivoBaja = ($validated['status'] === 'Inactiva' && $colmena->status !== 'Inactiva')
            ? MotivoBaja::exigir($request)
            : null;

        if (empty($validated['tipo_abeja'])) {
            $validated['tipo_abeja'] = $colmena->tipo_abeja ?? 'Apis mellifera';
        }

        $colmena->update($validated);

        // Si cambió el código, la tabla física 'colmenas' también cambia (así sus inspecciones siguen ligadas)
        if ($codigoAnterior !== $colmena->code) {
            \Illuminate\Support\Facades\DB::table('colmenas')->where('codigo', $codigoAnterior)->update(['codigo' => $colmena->code]);
        }
        $this->syncToColmenasTable($colmena);
        Colmena::recalcularUltimaVisita($colmena->code);
        $colmena->refresh();
        if ($motivoBaja) {
            MotivoBaja::registrar('colmena', $colmena->id, $colmena->code, 'desactivar', $motivoBaja);
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Colmena {$colmena->code} actualizada correctamente.",
                'data' => $colmena
            ]);
        }

        return redirect()->back()->with('success', "Colmena {$colmena->code} actualizada.");
    }

    /**
     * Toggle status or deactivate/activate colmena.
     */
    public function toggleStatus(Request $request, $id)
    {
        $colmena = Colmena::findOrFail($id);

        // Para desactivar es obligatorio indicar el motivo
        $motivo = $colmena->status !== 'Inactiva' ? MotivoBaja::exigir($request) : null;

        if ($colmena->status === 'Inactiva' && ($bloqueo = $this->bloqueoReactivacion($colmena))) {
            return response()->json(['success' => false, 'message' => $bloqueo], 422);
        }

        $colmena->status = ($colmena->status === 'Inactiva') ? 'Activa' : 'Inactiva';
        $colmena->save();
        if ($motivo) {
            MotivoBaja::registrar('colmena', $colmena->id, $colmena->code, 'desactivar', $motivo);
        }
        $this->syncToColmenasTable($colmena);

        return response()->json([
            'success' => true,
            'message' => "Estado de la colmena {$colmena->code} cambiado a {$colmena->status}.",
            'data' => $colmena
        ]);
    }

    /**
     * Desactiva la colmena (marca su estado como Inactiva sin eliminarla).
     */
    public function destroy(Request $request, $id)
    {
        $colmena = Colmena::findOrFail($id);
        $motivo = MotivoBaja::exigir($request);
        $code = $colmena->code;
        $colmena->status = 'Inactiva';
        $colmena->save();
        MotivoBaja::registrar('colmena', $colmena->id, $code, 'desactivar', $motivo);
        $this->syncToColmenasTable($colmena, false);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Colmena {$code} desactivada con éxito.",
                'data' => $colmena
            ]);
        }

        return redirect()->back()->with('success', "Colmena {$code} desactivada con éxito.");
    }

    /** Una colmena no se reactiva mientras su apiario esté desactivado. */
    private function bloqueoReactivacion(Colmena $colmena): ?string
    {
        $apiario = $colmena->apiario;

        return $apiario && $apiario->estado === 'Inactivo'
            ? "El apiario \"{$apiario->nombre_apiario}\" está desactivado: actívalo o traslada la colmena antes de reactivarla."
            : null;
    }

    /**
     * Sincroniza la colmena con la tabla física 'colmenas' de la base de datos MySQL.
     */
    protected function syncToColmenasTable($colmena, $isDelete = false)
    {
        try {
            if ($isDelete) {
                \Illuminate\Support\Facades\DB::table('colmenas')
                    ->where('codigo', $colmena->code)
                    ->orWhere('id_colmenas', $colmena->id)
                    ->delete();
                return;
            }

            $apiarioId = $colmena->apiario_id;
            if (!$apiarioId) {
                $ap = Apiario::where('nombre_apiario', $colmena->apiario_name)->first();
                $apiarioId = $ap ? $ap->id_apiarios : (Apiario::first()->id_apiarios ?? 1);
            }

            \Illuminate\Support\Facades\DB::table('colmenas')->updateOrInsert(
                ['codigo' => $colmena->code],
                [
                    'fecha_instalacion' => $colmena->installation_date,
                    'estado' => $colmena->status,
                    'id_apiario' => $apiarioId,
                    'updated_at' => now(),
                    'created_at' => $colmena->created_at ?? now(),
                ]
            );
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::warning("Error sincronizando colmena {$colmena->code} con tabla colmenas: " . $e->getMessage());
        }
    }
}
