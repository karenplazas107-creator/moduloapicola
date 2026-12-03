{{-- Campana de la barra superior (solo apicultor): colmenas en alerta sanitaria y productos que llegaron
     a su stock mínimo. Las listas las pinta y las actualiza layout.js. --}}
<div class="ap-campana" id="apCampana"
     data-sanidad-url="{{ route('apicola.admin.inspecciones.alertas') }}"
     data-sanidad="{{ json_encode(\Modules\Apicola\Entities\Inspeccion::alertasSanitarias()) }}"
     data-stock-url="{{ route('apicola.admin.inventario.stock-bajo') }}"
     data-stock="{{ json_encode(\Modules\Apicola\Entities\Inventario::porAcabarse()) }}">
    <button type="button" class="ap-campana-boton" id="apCampanaBoton" onclick="toggleCampana(event)" title="Avisos" aria-label="Avisos">
        <i class="fas fa-bell"></i>
        <span class="ap-campana-numero" id="apCampanaNumero" style="display: none;">0</span>
    </button>

    <div class="ap-campana-menu" id="apCampanaMenu">
        <div class="ap-campana-titulo"><i class="fas fa-virus"></i> Alertas sanitarias</div>
        <div class="ap-campana-lista" id="apCampanaSanidad"></div>
        <div class="ap-campana-pie">
            <a href="{{ route('apicola.admin.inspecciones.index') }}"><i class="fas fa-clipboard-check"></i> Ver inspecciones</a>
        </div>

        <div class="ap-campana-titulo"><i class="fas fa-box-archive"></i> Productos por acabarse</div>
        <div class="ap-campana-lista" id="apCampanaLista"></div>
        <div class="ap-campana-pie">
            <a href="{{ route('apicola.admin.inventario.index') }}"><i class="fas fa-box-archive"></i> Ver inventario</a>
            <a href="{{ route('apicola.admin.inventario.movimientos.index') }}"><i class="fas fa-arrow-down"></i> Registrar entrada</a>
        </div>
    </div>
</div>
