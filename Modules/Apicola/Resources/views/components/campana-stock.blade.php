{{-- Campana de la barra superior (solo apicultor): productos activos que llegaron a su stock mínimo.
     La lista la pinta y la actualiza layout.js. --}}
<div class="ap-campana" id="apCampana" data-url="{{ route('apicola.admin.inventario.stock-bajo') }}" data-items="{{ json_encode(\Modules\Apicola\Entities\Inventario::porAcabarse()) }}">
    <button type="button" class="ap-campana-boton" id="apCampanaBoton" onclick="toggleCampana(event)" title="Productos por acabarse" aria-label="Productos por acabarse">
        <i class="fas fa-bell"></i>
        <span class="ap-campana-numero" id="apCampanaNumero" style="display: none;">0</span>
    </button>

    <div class="ap-campana-menu" id="apCampanaMenu">
        <div class="ap-campana-titulo">Productos por acabarse</div>
        <div class="ap-campana-lista" id="apCampanaLista"></div>
        <div class="ap-campana-pie">
            <a href="{{ route('apicola.admin.inventario.index') }}"><i class="fas fa-box-archive"></i> Ver inventario</a>
            <a href="{{ route('apicola.admin.inventario.movimientos.index') }}"><i class="fas fa-arrow-down"></i> Registrar entrada</a>
        </div>
    </div>
</div>
