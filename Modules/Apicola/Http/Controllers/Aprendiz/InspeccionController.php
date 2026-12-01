<?php

namespace Modules\Apicola\Http\Controllers\Aprendiz;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Apicola\Http\Controllers\Admin\InspeccionController as AdminInspeccionController;

/**
 * Inspección para el rol de aprendiz: ve todas las inspecciones y registra igual que el apicultor,
 * pero solo puede editar las que registró él mismo y no puede desactivar ninguna.
 */
class InspeccionController extends AdminInspeccionController
{
    public function index(Request $request)
    {
        return $this->render($request->get('colmena'), true);
    }

    public function byColmena($code)
    {
        return $this->render($code, true);
    }

    protected function idAprendiz(): ?int
    {
        return auth()->user()?->person?->apprentices?->first()?->id;
    }

    /**
     * El aprendiz puede corregir solo las inspecciones que registró él mismo y que sigan vigentes.
     */
    public function update(Request $request, $id)
    {
        $registro = DB::table('registro_inspeccion')->where('id_registro', $id)->first();
        if (!$registro) {
            return response()->json(['success' => false, 'message' => 'Inspección no encontrada.'], 404);
        }
        if ((int) $registro->user_id !== (int) auth()->id()) {
            return response()->json(['success' => false, 'message' => 'Solo puedes editar las inspecciones que registraste tú.'], 403);
        }
        if ($registro->deleted_at || $registro->estado === 'Inactiva') {
            return response()->json(['success' => false, 'message' => 'Esta inspección está desactivada: no se puede editar.'], 403);
        }

        return parent::update($request, $id);
    }

    public function toggleStatus(Request $request, $id)
    {
        return response()->json(['success' => false, 'message' => 'El rol de aprendiz no tiene permisos para desactivar o modificar el estado de las inspecciones.'], 403);
    }

    public function destroy(Request $request, $id)
    {
        return response()->json(['success' => false, 'message' => 'El rol de aprendiz no tiene permisos para desactivar inspecciones.'], 403);
    }
}
