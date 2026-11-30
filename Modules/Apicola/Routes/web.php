<?php

use Illuminate\Support\Facades\Route;
use Modules\Apicola\Http\Controllers\Admin\ApicolaController;
use Modules\Apicola\Http\Controllers\Admin\ApiarioController;
use Modules\Apicola\Http\Controllers\Admin\ColmenaController;
use Modules\Apicola\Http\Controllers\Admin\InspeccionController;
use Modules\Apicola\Http\Controllers\Admin\CalendarioController;
use Modules\Apicola\Http\Controllers\Admin\InventarioController;
use Modules\Apicola\Http\Controllers\Admin\UserController;
use Modules\Apicola\Http\Controllers\Admin\ReporteController;
use Modules\Apicola\Http\Controllers\Aprendiz\ColmenaController as AprendizColmenaController;
use Modules\Apicola\Http\Controllers\Aprendiz\InspeccionController as AprendizInspeccionController;

// Soporte para URL con mayúscula o minúscula según registro en SICA (/Apicola o /apicola)
Route::get('Apicola', function () {
    return redirect()->route('apicola.welcome');
});

// Ruta pública - Landing page con redirección directa al panel para usuarios autenticados
Route::get('apicola', function () {
    if (auth()->check() && !request()->has('public')) {
        $user = auth()->user();
        if ($user->roles->contains('slug', 'apicola.aprendiz') && !$user->roles->contains('slug', 'apicola.admin') && !$user->hasSuperAdmin()) {
            return redirect()->route('apicola.aprendiz.dashboard');
        }
        if ($user->roles->contains('slug', 'apicola.admin') || $user->hasSuperAdmin()) {
            return redirect()->route('apicola.admin.dashboard');
        }
    }
    // Cifras de la portada: se calculan solas a partir de lo registrado en el sistema
    $stats = [
        'apiarios' => \Modules\Apicola\Entities\Apiario::activos()->count(),
        'colmenas' => \Modules\Apicola\Entities\Colmena::where('status', '!=', 'Inactiva')->count(),
    ];

    return view('apicola::welcome', compact('stats'));
})->name('apicola.welcome');

// Ruta de redirección directa tras autenticación
Route::get('apicola/auth-redirect', function () {
    if (auth()->check()) {
        $user = auth()->user();
        if ($user->roles->contains('slug', 'apicola.aprendiz') && !$user->roles->contains('slug', 'apicola.admin') && !$user->hasSuperAdmin()) {
            return redirect()->route('apicola.aprendiz.dashboard');
        }
        if ($user->roles->contains('slug', 'apicola.admin') || $user->hasSuperAdmin()) {
            return redirect()->route('apicola.admin.dashboard');
        }
    }
    return redirect()->route('apicola.welcome');
})->name('apicola.auth.redirect');

// Rutas protegidas - Panel de administración exclusivo para el Apicultor (y Superadmin)
Route::prefix('apicola')->middleware(['auth', 'apicola.admin'])->group(function () {
    Route::get('admin', [ApicolaController::class, 'dashboard'])->name('apicola.admin.dashboard');
    Route::get('dashboard', [ApicolaController::class, 'dashboard'])->name('apicola.dashboard');
    
    // Módulo de Apiarios
    Route::get('apiarios', [ApiarioController::class, 'index'])->name('apicola.admin.apiarios.index');
    Route::post('apiarios', [ApiarioController::class, 'store'])->name('apicola.admin.apiarios.store');
    Route::match(['put', 'post'], 'apiarios/{id}', [ApiarioController::class, 'update'])->name('apicola.admin.apiarios.update');
    Route::post('apiarios/{id}/toggle-status', [ApiarioController::class, 'toggleStatus'])->name('apicola.admin.apiarios.toggle-status');


    // Traslados de colmenas entre apiarios (botón "Traslados" del módulo Colmenas)
    Route::get('traslados', [\Modules\Apicola\Http\Controllers\Admin\TrasladoController::class, 'index'])->name('apicola.admin.traslados.index');
    Route::post('traslados', [\Modules\Apicola\Http\Controllers\Admin\TrasladoController::class, 'store'])->name('apicola.admin.traslados.store');

    // Módulo de Colmenas
    Route::post('colmenas/{id}/toggle-status', [ColmenaController::class, 'toggleStatus'])->name('apicola.admin.colmenas.toggle-status');
    Route::resource('colmenas', ColmenaController::class)->names('apicola.admin.colmenas');

    // Submódulo de Producción (cosechas de miel por colmena)
    Route::get('producciones', [\Modules\Apicola\Http\Controllers\Admin\ProduccionController::class, 'index'])->name('apicola.admin.producciones.index');
    Route::get('colmenas/{code}/producciones', [\Modules\Apicola\Http\Controllers\Admin\ProduccionController::class, 'byColmena'])->name('apicola.admin.colmenas.producciones');
    Route::post('producciones', [\Modules\Apicola\Http\Controllers\Admin\ProduccionController::class, 'store'])->name('apicola.admin.producciones.store');
    Route::put('producciones/{id}', [\Modules\Apicola\Http\Controllers\Admin\ProduccionController::class, 'update'])->name('apicola.admin.producciones.update');
    Route::post('producciones/{id}/toggle-status', [\Modules\Apicola\Http\Controllers\Admin\ProduccionController::class, 'toggleStatus'])->name('apicola.admin.producciones.toggle-status');
    Route::delete('producciones/{id}', [\Modules\Apicola\Http\Controllers\Admin\ProduccionController::class, 'destroy'])->name('apicola.admin.producciones.destroy');

    // Submódulo de Alimentación (comida que reciben las colmenas; descuenta el insumo del inventario)
    Route::get('alimentaciones', [\Modules\Apicola\Http\Controllers\Admin\AlimentacionController::class, 'index'])->name('apicola.admin.alimentaciones.index');
    Route::get('colmenas/{code}/alimentaciones', [\Modules\Apicola\Http\Controllers\Admin\AlimentacionController::class, 'byColmena'])->name('apicola.admin.colmenas.alimentaciones');
    Route::post('alimentaciones', [\Modules\Apicola\Http\Controllers\Admin\AlimentacionController::class, 'store'])->name('apicola.admin.alimentaciones.store');
    Route::post('alimentaciones/{id}/toggle-status', [\Modules\Apicola\Http\Controllers\Admin\AlimentacionController::class, 'toggleStatus'])->name('apicola.admin.alimentaciones.toggle-status');
    Route::delete('alimentaciones/{id}', [\Modules\Apicola\Http\Controllers\Admin\AlimentacionController::class, 'destroy'])->name('apicola.admin.alimentaciones.destroy');

    // Submódulo de Inspección
    Route::get('inspecciones', [InspeccionController::class, 'index'])->name('apicola.admin.inspecciones.index');
    Route::get('colmenas/{code}/inspecciones', [InspeccionController::class, 'byColmena'])->name('apicola.admin.colmenas.inspecciones');
    Route::post('inspecciones', [InspeccionController::class, 'store'])->name('apicola.admin.inspecciones.store');
    Route::put('inspecciones/{id}', [InspeccionController::class, 'update'])->name('apicola.admin.inspecciones.update');
    Route::delete('inspecciones/{id}', [InspeccionController::class, 'destroy'])->name('apicola.admin.inspecciones.destroy');
    Route::post('inspecciones/{id}/toggle-status', [InspeccionController::class, 'toggleStatus'])->name('apicola.admin.inspecciones.toggle-status');
    Route::get('enfermedades', [InspeccionController::class, 'getEnfermedades'])->name('apicola.admin.enfermedades.index');
    Route::post('enfermedades', [InspeccionController::class, 'storeEnfermedad'])->name('apicola.admin.enfermedades.store');
    Route::delete('enfermedades/{id}', [InspeccionController::class, 'destroyEnfermedad'])->name('apicola.admin.enfermedades.destroy');

    // Módulo de Calendario Floral
    Route::get('calendario', [CalendarioController::class, 'index'])->name('apicola.admin.calendario.index');
    Route::post('calendario', [CalendarioController::class, 'store'])->name('apicola.admin.calendario.store');
    Route::put('calendario/{id}', [CalendarioController::class, 'update'])->name('apicola.admin.calendario.update');
    Route::delete('calendario/{id}', [CalendarioController::class, 'destroy'])->name('apicola.admin.calendario.destroy');
    Route::post('calendario/{id}/toggle-status', [CalendarioController::class, 'toggleStatus'])->name('apicola.admin.calendario.toggle-status');

    // Módulo de Inventario
    Route::get('inventario', [InventarioController::class, 'index'])->name('apicola.admin.inventario.index');
    Route::get('movimientos', [InventarioController::class, 'movimientosIndex'])->name('apicola.admin.movimientos.index');
    Route::get('inventario/movimientos', [InventarioController::class, 'movimientosIndex'])->name('apicola.admin.inventario.movimientos.index');
    Route::post('inventario/movimientos', [InventarioController::class, 'movimientosStore'])->name('apicola.admin.inventario.movimientos.store');
    Route::get('inventario/movimientos/{id}', [InventarioController::class, 'movimientosShow'])->name('apicola.admin.inventario.movimientos.show');
    Route::get('inventario/movimientos/{id}/imprimir', [InventarioController::class, 'movimientosPrint'])->name('apicola.admin.inventario.movimientos.print');
    Route::post('inventario', [InventarioController::class, 'store'])->name('apicola.admin.inventario.store');
    Route::get('inventario/{id}', [InventarioController::class, 'show'])->name('apicola.admin.inventario.show');
    Route::put('inventario/{id}', [InventarioController::class, 'update'])->name('apicola.admin.inventario.update');
    Route::delete('inventario/{id}', [InventarioController::class, 'destroy'])->name('apicola.admin.inventario.destroy');
    Route::post('inventario/{id}/toggle-status', [InventarioController::class, 'toggleStatus'])->name('apicola.admin.inventario.toggle-status');
    Route::post('inventario/{id}/movimiento', [InventarioController::class, 'registrarMovimiento'])->name('apicola.admin.inventario.movimiento');

    // Módulo de Gestión de Usuarios
    Route::get('usuarios', [UserController::class, 'index'])->name('apicola.admin.usuarios.index');
    Route::post('usuarios', [UserController::class, 'store'])->name('apicola.admin.usuarios.store');
    // Va antes de las rutas con {id}: si no, "buscar-persona" se toma como si fuera un id
    Route::post('usuarios/buscar-persona', [UserController::class, 'searchPerson'])->name('apicola.admin.usuarios.search-person');
    Route::get('usuarios/{id}', [UserController::class, 'show'])->name('apicola.admin.usuarios.show');
    Route::match(['put', 'post'], 'usuarios/{id}', [UserController::class, 'update'])->name('apicola.admin.usuarios.update');
    Route::post('usuarios/{id}/toggle-status', [UserController::class, 'toggleStatus'])->name('apicola.admin.usuarios.toggle-status');

    // Módulo de Reportes
    Route::get('reportes', [ReporteController::class, 'index'])->name('apicola.admin.reportes.index');
    Route::get('reportes/preview', [ReporteController::class, 'previewData'])->name('apicola.admin.reportes.preview');
    Route::get('reportes/excel', [ReporteController::class, 'exportExcel'])->name('apicola.admin.reportes.excel');
    Route::get('reportes/pdf', [ReporteController::class, 'exportPdf'])->name('apicola.admin.reportes.pdf');
});

Route::middleware(['auth', 'apicola.admin'])->group(function () {
    Route::resource('apicolas', ApicolaController::class)->names('apicola');
});

// Rutas exclusivas para el rol de Aprendiz (Módulo único: Colmenas)
Route::prefix('apicola/aprendiz')->middleware(['auth', 'apicola.aprendiz'])->group(function () {
    Route::get('/', [AprendizColmenaController::class, 'index'])->name('apicola.aprendiz.dashboard');
    Route::get('dashboard', [AprendizColmenaController::class, 'index'])->name('apicola.aprendiz.dashboard.alias');
    Route::get('colmenas', [AprendizColmenaController::class, 'index'])->name('apicola.aprendiz.colmenas.index');
    Route::post('colmenas', [AprendizColmenaController::class, 'store'])->name('apicola.aprendiz.colmenas.store');
    Route::put('colmenas/{id}', [AprendizColmenaController::class, 'update'])->name('apicola.aprendiz.colmenas.update');
    Route::post('colmenas/{id}/toggle-status', [AprendizColmenaController::class, 'toggleStatus'])->name('apicola.aprendiz.colmenas.toggle-status');
    Route::delete('colmenas/{id}', [AprendizColmenaController::class, 'destroy'])->name('apicola.aprendiz.colmenas.destroy');

    // Submódulo de Producción (el aprendiz consulta y registra; no edita ni desactiva)
    Route::get('producciones', [\Modules\Apicola\Http\Controllers\Aprendiz\ProduccionController::class, 'index'])->name('apicola.aprendiz.producciones.index');
    Route::get('colmenas/{code}/producciones', [\Modules\Apicola\Http\Controllers\Aprendiz\ProduccionController::class, 'byColmena'])->name('apicola.aprendiz.colmenas.producciones');
    Route::post('producciones', [\Modules\Apicola\Http\Controllers\Aprendiz\ProduccionController::class, 'store'])->name('apicola.aprendiz.producciones.store');

    // Submódulo de Alimentación (el aprendiz consulta y registra; no desactiva)
    Route::get('alimentaciones', [\Modules\Apicola\Http\Controllers\Aprendiz\AlimentacionController::class, 'index'])->name('apicola.aprendiz.alimentaciones.index');
    Route::get('colmenas/{code}/alimentaciones', [\Modules\Apicola\Http\Controllers\Aprendiz\AlimentacionController::class, 'byColmena'])->name('apicola.aprendiz.colmenas.alimentaciones');
    Route::post('alimentaciones', [\Modules\Apicola\Http\Controllers\Aprendiz\AlimentacionController::class, 'store'])->name('apicola.aprendiz.alimentaciones.store');

    // Submódulo de Inspección
    Route::get('inspecciones', [AprendizInspeccionController::class, 'index'])->name('apicola.aprendiz.inspecciones.index');
    Route::get('colmenas/{code}/inspecciones', [AprendizInspeccionController::class, 'byColmena'])->name('apicola.aprendiz.colmenas.inspecciones');
    Route::post('inspecciones', [AprendizInspeccionController::class, 'store'])->name('apicola.aprendiz.inspecciones.store');
    Route::put('inspecciones/{id}', [AprendizInspeccionController::class, 'update'])->name('apicola.aprendiz.inspecciones.update');
    Route::delete('inspecciones/{id}', [AprendizInspeccionController::class, 'destroy'])->name('apicola.aprendiz.inspecciones.destroy');
    Route::post('inspecciones/{id}/toggle-status', [AprendizInspeccionController::class, 'toggleStatus'])->name('apicola.aprendiz.inspecciones.toggle-status');
    Route::get('enfermedades', [AprendizInspeccionController::class, 'getEnfermedades'])->name('apicola.aprendiz.enfermedades.index');
    Route::post('enfermedades', [AprendizInspeccionController::class, 'storeEnfermedad'])->name('apicola.aprendiz.enfermedades.store');
});
