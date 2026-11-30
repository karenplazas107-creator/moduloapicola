<?php

namespace Modules\Apicola\Http\Controllers\Aprendiz;

use Illuminate\Http\Request;
use Modules\Apicola\Http\Controllers\Admin\AlimentacionController as AdminAlimentacionController;

/**
 * Alimentación para el rol de aprendiz: puede consultar y registrar alimentaciones (el insumo se
 * descuenta del inventario igual que si lo hiciera el apicultor), pero no desactivar registros.
 */
class AlimentacionController extends AdminAlimentacionController
{
    public function index(Request $request)
    {
        return $this->render($request->get('colmena'), true);
    }

    public function byColmena($code)
    {
        return $this->render($code, true);
    }

    public function store(Request $request)
    {
        return parent::store($request);
    }

    public function toggleStatus(Request $request, $id)
    {
        return response()->json(['success' => false, 'message' => 'El rol de aprendiz no puede cambiar el estado de la alimentación.'], 403);
    }

    public function destroy(Request $request, $id)
    {
        return response()->json(['success' => false, 'message' => 'El rol de aprendiz no puede desactivar registros de alimentación.'], 403);
    }
}
