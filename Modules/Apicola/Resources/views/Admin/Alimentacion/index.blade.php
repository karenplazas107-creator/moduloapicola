@extends(($esAprendiz ?? false) ? 'apicola::Aprendiz.layout' : 'apicola::Admin.layout')

@section('title', 'Alimentación • ' . ($selected ?: 'Colmenas') . ' • Unidad Apícola')

@section('breadcrumb')
    <a href="{{ route(($esAprendiz ?? false) ? 'apicola.aprendiz.colmenas.index' : 'apicola.admin.colmenas.index') }}">Colmenas</a>
    <span>/</span>
    <span style="font-weight: 700; color: #059669;" id="currentColmenaCode">{{ $selected ?: 'Todas las colmenas' }}</span>
    <span>/</span>
    <span class="active-page">Alimentación</span>
@endsection

@section('styles')
<style>
    .swal2-container { z-index: 999999 !important; }
    .ali-colmenas-box { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; max-height: 170px; overflow-y: auto; padding: 4px 2px; }
    .ali-colmenas-box .ap-checkbox-card { padding: 8px 12px; font-size: 0.85rem; }
    .ali-colmenas-box .ap-checkbox-card.is-disabled { opacity: 0.5; cursor: not-allowed; background: #f8fafc; }
    .ali-hint { font-size: 0.78rem; color: #64748b; margin: 5px 0 0; line-height: 1.4; }
    .ali-hint.ok { color: #047857; }
    .ali-hint.warn { color: #b45309; }
    .ali-chip { display: inline-block; padding: 2px 8px; margin: 1px 3px 1px 0; border-radius: 20px; background: #ecfdf5; color: #047857; font-size: 0.75rem; font-weight: 700; border: 1px solid #a7f3d0; }
    .ali-select-all { background: none; border: none; color: #047857; font-weight: 700; font-size: 0.78rem; cursor: pointer; padding: 0; }
    .ali-select-all:hover { text-decoration: underline; }
</style>
@endsection

@section('content')
    <!-- Encabezado de la vista -->
    <div class="ap-view-header-row">
        <div>
            <span class="ap-view-subtitle-tag">
                COLMENAS / <span id="colmenaTag">{{ $selected ?: 'GENERAL' }}</span> / ALIMENTACIÓN
            </span>
            <h1 class="ap-view-main-title">Alimentación</h1>
        </div>
    </div>

    <!-- 3 Tarjetas de Métricas -->
    <div class="ap-metrics-grid cols-3">
        <div class="ap-metric-card border-green">
            <div class="ap-metric-card-title">ALIMENTACIONES REGISTRADAS</div>
            <div class="ap-metric-card-num" id="metricTotalAli">0</div>
            <div class="ap-metric-card-sub" id="metricColmenaSub">{{ $selected ? 'Colmena ' . $selected : 'Todas las colmenas' }}</div>
        </div>

        <div class="ap-metric-card border-amber">
            <div class="ap-metric-card-title">COLMENAS ALIMENTADAS</div>
            <div class="ap-metric-card-num" id="metricColmenasAli">0</div>
            <div class="ap-metric-card-sub">Colmenas distintas en el período</div>
        </div>

        <div class="ap-metric-card border-green">
            <div class="ap-metric-card-title">ÚLTIMA ALIMENTACIÓN</div>
            <div class="ap-metric-card-num" id="metricUltimaAli" style="font-size: 1.6rem;">-</div>
            <div class="ap-metric-card-sub">Fecha del último registro</div>
        </div>
    </div>

    <!-- Sección: Historial de alimentación -->
    <div class="ap-list-section">
        <div class="ap-list-top-bar" style="display:flex; justify-content:space-between; align-items:flex-end; flex-wrap:wrap; gap:1rem;">
            <div>
                <h2 class="ap-list-title" id="historyColmenaTitle">{{ $selected ? 'Alimentación de la colmena ' . $selected : 'Alimentación de todas las colmenas' }}</h2>
                <p class="ap-list-desc">Una fila por cada vez que se alimentan una o varias colmenas. No hace falta hacer una inspección.</p>
            </div>

            <!-- Selector de colmena rápido -->
            <div style="display:flex; align-items:center; gap:8px;">
                <label class="ap-field-label" style="margin-bottom:0;" for="selectChangeColmena">Cambiar colmena:</label>
                <select id="selectChangeColmena" class="ap-filter-select" onchange="changeActiveColmena(this.value)">
                    <option value="" {{ $selected === '' ? 'selected' : '' }}>Todas las colmenas</option>
                    @foreach($colmenas as $colm)
                        <option value="{{ $colm->code }}" {{ $selected == $colm->code ? 'selected' : '' }}>
                            {{ $colm->code }} ({{ $colm->apiario_name ?? 'Apiario' }})
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        <!-- Fila de Controles: Filtro de fechas y Botón + Registrar alimentación -->
        <div class="ap-controls-bar" style="margin-top: 1rem;">
            <div class="ap-controls-left">
                <input type="date" id="filterFechaInicio" class="ap-date-input" value="" title="Fecha inicial" onclick="try{this.showPicker()}catch(e){}" style="cursor: pointer;">
                <input type="date" id="filterFechaFin" class="ap-date-input" value="" title="Fecha final" onclick="try{this.showPicker()}catch(e){}" style="cursor: pointer;">
                <button type="button" class="ap-btn-outline-green" onclick="filterAlimentaciones()">
                    Filtrar
                </button>
            </div>

            <div class="ap-controls-right" style="display: flex; gap: 10px; align-items: center;">
                <button type="button" class="ap-btn-solid-green" onclick="openNewAlimentacionModal()">
                    <i class="fas fa-plus"></i> Registrar alimentación
                </button>
            </div>
        </div>

        <!-- Tabla de alimentaciones -->
        <div class="ap-table-card">
            <div class="ap-table-scroll">
                <table class="ap-table">
                    <thead>
                        <tr>
                            <th>FECHA</th>
                            <th>N.° REGISTRO</th>
                            <th>ALIMENTO</th>
                            <th>CANTIDAD</th>
                            <th>COLMENAS</th>
                            <th>RESPONSABLE</th>
                            <th style="text-align: center;">ACCIONES</th>
                        </tr>
                    </thead>
                    <tbody id="alimentacionesTableBody">
                        <!-- Renderizado dinámicamente con JavaScript -->
                    </tbody>
                </table>
            </div>

            <div class="ap-table-footer-row">
                <div id="alimentacionesSummaryText">0 alimentaciones registradas</div>
            </div>
        </div>
    </div>
@endsection

@section('modals')
    <!-- ==================== MODAL: REGISTRAR ALIMENTACIÓN ==================== -->
    <div class="ap-modal-backdrop" id="modalAlimentacionBackdrop">
        <div class="ap-modal-window" style="max-width: 560px;">
            <div class="ap-modal-body" style="padding: 2rem 2.2rem 1.5rem; max-height: 92vh; overflow-y: auto;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.4rem;">
                    <h2 class="ap-modal-title" style="font-size: 1.65rem; font-weight: 900; color: #0f172a; margin-bottom: 0;">Registrar alimentación</h2>
                    <button type="button" class="ap-modal-close-btn" onclick="closeAlimentacionModal()" title="Cerrar">&times;</button>
                </div>

                <form id="formAlimentacion" onsubmit="saveAlimentacionForm(event)">
                    <!-- Apiario: primero se elige el apiario y luego se ven sus colmenas -->
                    <div class="ap-form-field" style="margin-bottom: 0.9rem;">
                        <label class="ap-field-label" for="aliApiario">APIARIO</label>
                        <select id="aliApiario" class="ap-field-input" required onchange="alCambiarApiarioAli()" style="width: 100%; padding: 10px 14px; border-radius: 10px; border: 1px solid #cbd5e1; font-size: 0.90rem; color: #0f172a; background: #ffffff;"></select>
                    </div>

                    <!-- Colmenas del apiario elegido (una o varias) -->
                    <div class="ap-form-field" style="margin-bottom: 0.9rem;">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 6px;">
                            <label class="ap-field-label" style="margin-bottom:0;">COLMENAS QUE SE ALIMENTAN</label>
                            <button type="button" class="ali-select-all" onclick="toggleTodasColmenasAli()" id="btnTodasColmenasAli">Seleccionar todas</button>
                        </div>
                        <div class="ali-colmenas-box" id="aliColmenasBox">
                            <p class="ali-hint" id="aliSinColmenas" style="grid-column: 1 / -1;">Elige primero el apiario para ver sus colmenas.</p>
                            @foreach($colmenas as $colm)
                                @php $bloqueo = $colm->motivoNoRegistrable(); @endphp
                                <label class="ap-checkbox-card {{ $bloqueo ? 'is-disabled' : '' }}" id="lblAliCol{{ $colm->id }}" data-apiario="{{ $colm->apiario_name }}" style="display:none;" title="{{ $bloqueo ?: $colm->apiario_name }}">
                                    <input type="checkbox" name="ali_colmenas" value="{{ $colm->code }}" {{ $bloqueo ? 'disabled' : '' }} onchange="onColmenaAliChange(this, 'lblAliCol{{ $colm->id }}')">
                                    <span>{{ $colm->code }}{{ $colm->status === 'Inactiva' ? ' (Inactiva)' : ($bloqueo ? ' (apiario desactivado)' : '') }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="ap-coords-row cols-2" style="margin-bottom: 0.9rem; gap: 10px;">
                        <div>
                            <label class="ap-field-label" for="aliInsumo">ALIMENTO</label>
                            <select id="aliInsumo" class="ap-field-input" required onchange="onInsumoAliChange(this.value)" style="width: 100%; padding: 10px 14px; border-radius: 10px; border: 1px solid #cbd5e1; font-size: 0.90rem; color: #0f172a; background: #ffffff;"></select>
                        </div>
                        <div>
                            <label class="ap-field-label" for="aliFecha">FECHA</label>
                            <input type="date" id="aliFecha" class="ap-field-input" value="" max="{{ date('Y-m-d') }}" required onclick="try{this.showPicker()}catch(e){}" style="cursor: pointer;">
                        </div>
                    </div>

                    <!-- Registrar otro alimento (cuando no está en la lista) -->
                    <div id="aliNuevoAlimento" style="display: none; margin-bottom: 0.9rem; background: #f0fdf4; padding: 12px; border-radius: 12px; border: 1.5px solid #bbf7d0;">
                        <label style="display: block; font-size: 0.74rem; font-weight: 800; color: #166534; margin-bottom: 5px; text-transform: uppercase;">Nuevo alimento: nombre, unidad, cuánto hay disponible y stock mínimo</label>
                        <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                            <input data-solo-letras type="text" id="aliNuevoNombre" class="ap-field-input" maxlength="100" placeholder="Ej: Jarabe de azúcar, Torta proteica..." style="flex: 1 1 62%; min-width: 160px; padding: 8px 12px; border-radius: 8px; border: 1px solid #10b981; font-size: 0.88rem; color: #0f172a; background: #ffffff;" onkeydown="if(event.key==='Enter'){event.preventDefault(); confirmarNuevoAlimento();}">
                            <select id="aliNuevoUnidad" class="ap-field-input" style="flex: 1 1 25%; min-width: 90px; padding: 8px 10px; border-radius: 8px; border: 1px solid #10b981; font-size: 0.88rem; background: #ffffff;">
                                <option value="kg">kg</option>
                                <option value="g">g</option>
                                <option value="litro">litro</option>
                                <option value="ml">ml</option>
                                <option value="unidad">unidad</option>
                            </select>
                            <input type="number" id="aliNuevoDisponible" class="ap-field-input" min="0.001" step="any" placeholder="Cantidad disponible" aria-label="Cantidad disponible" style="flex: 1 1 140px; min-width: 0; padding: 8px 12px; border-radius: 8px; border: 1px solid #10b981; font-size: 0.88rem; color: #0f172a; background: #ffffff;" onkeydown="if(event.key==='Enter'){event.preventDefault(); confirmarNuevoAlimento();}">
                            <input type="number" id="aliNuevoMinimo" class="ap-field-input" min="0.001" step="any" placeholder="Stock mínimo" aria-label="Stock mínimo" title="Cuando quede esta cantidad o menos, el sistema avisa" style="flex: 1 1 120px; min-width: 0; padding: 8px 12px; border-radius: 8px; border: 1px solid #10b981; font-size: 0.88rem; color: #0f172a; background: #ffffff;" onkeydown="if(event.key==='Enter'){event.preventDefault(); confirmarNuevoAlimento();}">
                            <button type="button" onclick="confirmarNuevoAlimento()" style="background: #047857; color: #ffffff; border: none; padding: 8px 14px; border-radius: 8px; font-size: 0.82rem; font-weight: 700; cursor: pointer; white-space: nowrap;">
                                <i class="fas fa-plus"></i> Usar este
                            </button>
                        </div>
                        <p class="ali-hint ok" style="margin-top: 6px;">Quedará guardado en el inventario como alimento: de la cantidad disponible se descuenta lo que uses y, al llegar al stock mínimo, el sistema avisa.</p>
                    </div>

                    <div class="ap-form-field" style="margin-bottom: 0.9rem;">
                        <label class="ap-field-label" for="aliCantidad">CANTIDAD TOTAL <span id="aliUnidadTxt" style="text-transform: none; font-weight: 600; color: #64748b;"></span></label>
                        <input type="number" id="aliCantidad" class="ap-field-input" min="0.001" step="any" placeholder="Ej: 1.5" required>
                        <p class="ali-hint" id="aliHintCantidad">Elige las colmenas y el alimento. La cantidad se reparte en partes iguales entre las colmenas.</p>
                    </div>

                    <div class="ap-form-field" style="margin-bottom: 1.25rem;">
                        <label class="ap-field-label" for="aliObs">OBSERVACIONES (OPCIONAL)</label>
                        <textarea id="aliObs" class="ap-field-input" rows="3" maxlength="500" placeholder="Ej: Alimentación de refuerzo por poca floración..." style="resize: vertical;"></textarea>
                    </div>

                    <div class="ap-modal-footer" style="padding:0; border:none;">
                        <button type="button" class="ap-btn-modal-cancel" onclick="closeAlimentacionModal()">Cancelar</button>
                        <button type="submit" class="ap-btn-modal-save" id="btnSaveAlimentacion">Guardar alimentación</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ==================== MODAL: DETALLE DE ALIMENTACIÓN ==================== -->
    <div class="ap-modal-backdrop" id="modalAlimentacionDetailBackdrop">
        <div class="ap-modal-window" style="max-width: 520px;">
            <div class="ap-modal-body" style="padding: 2rem 2.2rem 1.5rem;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.25rem;">
                    <div>
                        <div style="display:flex; align-items:center; gap:8px;">
                            <span class="ap-view-subtitle-tag" id="detailAliRegNum">ALI-0001</span>
                            <span id="detailAliEstado" class="ap-status-badge bueno" style="font-size:0.75rem; padding: 2px 9px;">Activa</span>
                        </div>
                        <h2 class="ap-modal-title" id="detailAliTitulo" style="margin-bottom:0; margin-top:4px;">Alimentación</h2>
                    </div>
                    <button type="button" class="ap-modal-close-btn" onclick="closeAlimentacionDetailModal()" title="Cerrar">&times;</button>
                </div>

                <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:1.25rem; margin-bottom:1.25rem;">
                    <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:0.75rem;">
                        <div>
                            <span class="ap-field-label">FECHA</span>
                            <strong id="detailAliFecha" style="font-size:0.9rem; color:#0f172a;">-</strong>
                        </div>
                        <div>
                            <span class="ap-field-label">CANTIDAD TOTAL</span>
                            <strong id="detailAliCantidad" style="font-size:1.05rem; color:#059669;">-</strong>
                        </div>
                        <div>
                            <span class="ap-field-label">RESPONSABLE</span>
                            <span id="detailAliResp" style="font-size:0.85rem; color:#334155; font-weight:600;">-</span>
                        </div>
                    </div>
                </div>

                <div style="margin-bottom: 1rem;">
                    <span class="ap-field-label">COLMENAS Y PARTE QUE RECIBIÓ CADA UNA</span>
                    <div id="detailAliColmenas" style="margin-top: 6px;"></div>
                </div>

                <div style="margin-bottom: 1rem;">
                    <span class="ap-field-label">INVENTARIO</span>
                    <p id="detailAliInventario" style="font-size:0.85rem; color:#475569; margin: 4px 0 0;"></p>
                </div>

                <div style="margin-bottom: 1.25rem;">
                    <span class="ap-field-label">OBSERVACIONES</span>
                    <p id="detailAliNotas" style="font-size:0.85rem; color:#475569; line-height:1.5; background: #f1f5f9; padding: 10px 14px; border-radius: 8px;"></p>
                </div>

                <div class="ap-modal-footer" style="padding:0; border:none;">
                    <button type="button" class="ap-btn-modal-cancel" onclick="closeAlimentacionDetailModal()">Cerrar</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('scripts')
<script>
    window.AlimentacionConfig = {
        selected: @json($selected),
        alimentacionesList: @json($alimentacionesInit),
        insumos: @json($insumos),
        storeUrl: "{{ route(($esAprendiz ?? false) ? 'apicola.aprendiz.alimentaciones.store' : 'apicola.admin.alimentaciones.store') }}",
        baseUrl: "{{ url(($esAprendiz ?? false) ? 'apicola/aprendiz/alimentaciones' : 'apicola/alimentaciones') }}",
        soloRegistro: @json($esAprendiz ?? false),
        csrfToken: "{{ csrf_token() }}"
    };
</script>
<script src="{{ asset('modules/apicola/js/alimentacion.js') }}?v={{ time() }}"></script>
@endsection
