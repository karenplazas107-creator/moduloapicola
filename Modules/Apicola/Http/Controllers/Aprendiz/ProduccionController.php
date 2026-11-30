<?php

namespace Modules\Apicola\Http\Controllers\Aprendiz;

use Illuminate\Http\Request;
use Modules\Apicola\Http\Controllers\Admin\ProduccionController as AdminProduccionController;

/**
 * Producción para el rol de aprendiz: puede consultar y registrar cosechas,
 * pero no editar ni desactivar registros (eso es del administrador).
 */
class ProduccionController extends AdminProduccionController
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

    public function update(Request $request, $id)
    {
        return response()->json(['success' => false, 'message' => 'El rol de aprendiz no puede editar registros de producción.'], 403);
    }

    public function toggleStatus(Request $request, $id)
    {
        return response()->json(['success' => false, 'message' => 'El rol de aprendiz no puede cambiar el estado de la producción.'], 403);
    }

    public function destroy(Request $request, $id)
    {
        return response()->json(['success' => false, 'message' => 'El rol de aprendiz no puede desactivar registros de producción.'], 403);
    }
}
