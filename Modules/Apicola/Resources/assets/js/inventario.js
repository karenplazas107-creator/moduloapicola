// Datos inyectados desde el backend
    let inventarioData = window.InventarioConfig?.inventarioData || [];
    let selectedItemId = null;

    document.addEventListener('DOMContentLoaded', () => {
        renderInventarioTable();
        actualizarMetricas();
    });

    // ==================== RENDERIZADO Y FILTROS ====================
    function renderInventarioTable() {
        const search = (document.getElementById('searchInput')?.value || '').toLowerCase().trim();
        const bodega = document.getElementById('bodegaFilter')?.value || 'todas';
        const categoria = document.getElementById('categoriaFilter')?.value || 'todas';
        const estado = document.getElementById('estadoFilter')?.value || 'todos';

        const filtered = inventarioData.filter(item => {
            const matchSearch = item.nombre.toLowerCase().includes(search) ||
                                item.codigo.toLowerCase().includes(search);
            const matchBodega = (bodega === 'todas') || (item.bodega === bodega);
            const matchCategoria = (categoria === 'todas') || (item.categoria.toLowerCase() === categoria.toLowerCase());
            const matchEstado = (estado === 'todos') || (item.estado === estado);

            return matchSearch && matchBodega && matchCategoria && matchEstado;
        });

        const tbody = document.getElementById('inventarioTableBody');
        if (!tbody) return;
        tbody.innerHTML = '';

        document.getElementById('shownCount').textContent = filtered.length;
        document.getElementById('totalCount').textContent = inventarioData.length;

        if (filtered.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="${window.InventarioConfig?.variasBodegas ? 8 : 7}" style="text-align: center; padding: 2.5rem 1rem; color: #94a3b8;">
                        <i class="fas fa-search" style="font-size: 1.5rem; margin-bottom: 0.5rem; display: block;"></i>
                        No se encontraron registros de inventario con los filtros aplicados.
                    </td>
                </tr>
            `;
            return;
        }

        filtered.forEach(item => {
            const tr = document.createElement('tr');
            const isInactive = (item.estado === 'Inactivo');
            const isStockBajo = !isInactive && parseFloat(item.cantidad) <= parseFloat(item.stock_minimo);

            if (isStockBajo) {
                tr.className = 'row-stock-bajo';
            }

            let estadoBadge = isStockBajo 
                ? `<span class="inv-badge-bajo">Stock bajo</span>`
                : `<span class="inv-badge-disponible">Disponible</span>`;

            if (isInactive) {
                estadoBadge = ` <span style="display:inline-block; padding: 2px 8px; border-radius: 50px; font-size: 0.72rem; font-weight: 800; background: #fee2e2; color: #dc2626; border: 1px solid #fecaca; margin-left: 4px;">Inactivo</span>`;
            }

            const unidad = item.unidad_medida || 'unidad';

            tr.innerHTML = `
                <td style="font-weight: 500; color: #475569;">
                    ${item.codigo}
                </td>
                <td style="font-weight: 800; color: #0f172a;">
                    ${item.nombre}
                </td>
                <td style="color: #475569;">
                    ${item.categoria}
                </td>
                ${window.InventarioConfig?.variasBodegas ? `<td style="color: #475569;">
                    ${item.bodega}
                </td>` : ''}
                <td>
                    <strong style="color: #0f172a; font-weight: 800;">${fmtCant(item.cantidad)}</strong> 
                    <span style="color: #64748b; font-size: 0.82rem;">${unidad}</span>
                </td>
                <td style="color: #475569; font-weight: 500;">
                    ${fmtCant(item.stock_minimo)}
                </td>
                <td>
                    ${estadoBadge}
                </td>
                <td style="text-align: center;">
                    <div class="inv-action-links" style="display: flex; gap: 8px; align-items: center; justify-content: center;">
                        <button type="button" class="inv-action-link" style="color: #2563eb;" onclick="abrirModalEditar(${item.id})" title="Editar elemento"><i class="fas fa-pencil-alt"></i></button>
                        <button type="button" class="inv-action-link" onclick="abrirModalHistorial(${item.id})" title="Ver historial de movimientos"><i class="fas fa-clock-rotate-left"></i></button>
                        ${isInactive
                            ? `<button type="button" class="inv-action-link activate" style="color: #059669;" onclick="toggleInventarioStatus(${item.id})" title="Activar elemento"><i class="fas fa-circle-check"></i></button>`
                            : `<button type="button" class="inv-action-link danger" style="color: #ef4444;" onclick="desactivarInventarioItem(${item.id}, '${item.codigo}', '${item.nombre}')" title="Desactivar elemento"><i class="fas fa-ban"></i></button>`
                        }
                    </div>
                </td>
            `;
            tbody.appendChild(tr);
        });
    }

    function filtrarInventario() {
        renderInventarioTable();
    }

    function actualizarMetricas() {
        const total = inventarioData.length;
        const activos = inventarioData.filter(i => i.estado !== 'Inactivo').length;
        const alertaStock = inventarioData.filter(i => i.estado !== 'Inactivo' && parseFloat(i.cantidad) <= parseFloat(i.stock_minimo)).length;

        document.getElementById('cardTotalElementos').textContent = total;
        const cardActivos = document.getElementById('cardActivos');
        if (cardActivos) cardActivos.textContent = activos;
        document.getElementById('cardAlertaStock').textContent = alertaStock;
    }

    // ==================== UNIDADES Y CANTIDADES ====================
    const UNIDADES_DECIMALES = ['kg', 'g', 'litro', 'ml'];

    function unidadAdmiteDecimales(unidad) {
        return UNIDADES_DECIMALES.includes(String(unidad || '').toLowerCase());
    }

    // 2 -> "2", 1.5 -> "1,5", 0.25 -> "0,25"
    function fmtCant(valor) {
        const n = parseFloat(valor);
        if (isNaN(n)) return '0';
        return n.toLocaleString('es-CO', { maximumFractionDigits: 3 });
    }
    window.fmtCant = fmtCant;

    // Ajusta el formulario de agregar: si el elemento ya existe usa su unidad; si es nuevo deja elegirla
    function actualizarCamposCantidad() {
        const selElemento = document.getElementById('selectElemento');
        const selUnidad = document.getElementById('selectUnidadMedida');
        const nota = document.getElementById('notaUnidadMedida');
        const inputCant = document.getElementById('inputCantidadInicial');
        const inputMin = document.getElementById('inputStockMinimo');
        const etiqueta = document.getElementById('lblUnidadCantidad');
        if (!selElemento || !selUnidad) return;

        const nombre = (selElemento.value || '').trim().toLowerCase();
        const existente = nombre && nombre !== '__nuevo__'
            ? (window.InventarioConfig?.elementos || []).find(e => String(e.nombre || '').trim().toLowerCase() === nombre)
            : null;

        if (existente) {
            selUnidad.value = existente.unidad_medida || 'unidad';
            selUnidad.disabled = true;
            if (nota) nota.textContent = 'Este elemento ya está en el inventario y se mide en ' + selUnidad.value + '.';
        } else {
            selUnidad.disabled = false;
            if (nota) nota.textContent = 'Con kg, g, litro o ml puedes gastar una parte (por ejemplo 0,5 kg de azúcar).';
        }

        const decimales = unidadAdmiteDecimales(selUnidad.value);
        if (inputCant) { inputCant.step = decimales ? 'any' : '1'; inputCant.min = decimales ? '0.001' : '1'; }
        if (inputMin) inputMin.step = decimales ? 'any' : '1';
        if (etiqueta) etiqueta.textContent = '(en ' + selUnidad.value + ')';
    }
    window.actualizarCamposCantidad = actualizarCamposCantidad;
    window.unidadAdmiteDecimales = unidadAdmiteDecimales;

    // ==================== VALIDACIONES SIN NÚMEROS ====================
    function validarTextoSinNumerosInventario(input, errorSpanId, customMsg) {
        if (!input) return true;
        const errorSpan = errorSpanId ? document.getElementById(errorSpanId) : null;
        const val = input.value || '';
        const tieneNumeros = /\d/.test(val);

        if (tieneNumeros) {
            input.style.borderColor = '#dc2626';
            input.style.boxShadow = '0 0 0 3px rgba(220, 38, 38, 0.2)';
            if (errorSpan) {
                errorSpan.style.display = 'block';
                if (customMsg) {
                    errorSpan.innerHTML = `<i class="fas fa-circle-exclamation"></i> ${customMsg}`;
                }
            }
            return false;
        } else {
            input.style.borderColor = '';
            input.style.boxShadow = '';
            if (errorSpan) {
                errorSpan.style.display = 'none';
            }
            return true;
        }
    }
    window.validarTextoSinNumerosInventario = validarTextoSinNumerosInventario;

    // ==================== MODAL: AGREGAR AL INVENTARIO ====================
    function abrirModalAgregar() {
        document.getElementById('formAgregarInventario').reset();
        validarTextoSinNumerosInventario(document.getElementById('inputNombreNuevo'), 'errorNombreElemento');
        validarTextoSinNumerosInventario(document.getElementById('inputNombreNuevaBodega'), 'errorNombreNuevaBodega');
        seleccionarTipo('Herramienta');
        toggleRegistrarNuevo(document.getElementById('selectElemento').value);
        const selBodega = document.getElementById('selectBodega');
        if (selBodega) {
            selBodega.selectedIndex = 0;
            toggleRegistrarNuevaBodega(selBodega.value);
            poblarElementosPorTipo(document.getElementById('inputTipo').value);
        }
        document.getElementById('inputCantidadInicial').value = 1;
        document.getElementById('inputStockMinimo').value = 5;
        actualizarCamposCantidad();
        document.getElementById('modalAgregarBackdrop').classList.add('is-open');
    }

    function cerrarModalAgregar() {
        document.getElementById('modalAgregarBackdrop').classList.remove('is-open');
    }

    const TIPOS_ELEMENTO = ['Herramienta', 'Insumo', 'Alimento'];

    function seleccionarTipo(tipo) {
        document.getElementById('inputTipo').value = tipo;
        TIPOS_ELEMENTO.forEach(t => document.getElementById(`btn${t}`)?.classList.toggle('active', t === tipo));

        // El selector de elementos solo muestra los que corresponden al tipo elegido
        poblarElementosPorTipo(tipo);
        const selUnidad = document.getElementById('selectUnidadMedida');
        if (selUnidad && !selUnidad.disabled) selUnidad.value = (tipo === 'Herramienta') ? 'unidad' : 'kg';
        actualizarCamposCantidad();
    }

    function poblarElementosPorTipo(tipo) {
        const select = document.getElementById('selectElemento');
        if (!select) return;
        // No se ofrecen los que ya están en la bodega elegida (para sumarles cantidad está Movimientos)
        const bodega = (document.getElementById('selectBodega')?.value || '').toLowerCase();
        const yaEstan = new Set(inventarioData.filter(i => String(i.bodega || '').toLowerCase() === bodega).map(i => String(i.nombre).toLowerCase()));
        const lista = ((window.InventarioConfig?.elementosPorTipo || {})[tipo] || []).filter(n => !yaEstan.has(n.toLowerCase()));
        const esc = (t) => String(t).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;');
        select.innerHTML = lista.map(n => `<option value="${esc(n)}">${esc(n)}</option>`).join('')
            + '<option value="__nuevo__">+ Registrar uno nuevo...</option>';
        if (lista.length > 0) select.value = lista[0];
        toggleRegistrarNuevo(select.value);
    }

    function toggleRegistrarNuevo(val) {
        const seccion = document.getElementById('seccionRegistrarNuevo');
        const inputNombreNuevo = document.getElementById('inputNombreNuevo');
        if (val === '__nuevo__') {
            seccion.style.display = 'block';
            inputNombreNuevo.required = true;
            inputNombreNuevo.focus();
        } else {
            seccion.style.display = 'none';
            inputNombreNuevo.required = false;
        }
        actualizarCamposCantidad();
    }

    function toggleRegistrarNuevaBodega(val) {
        poblarElementosPorTipo(document.getElementById('inputTipo').value);
        const seccion = document.getElementById('seccionRegistrarNuevaBodega');
        const input = document.getElementById('inputNombreNuevaBodega');
        if (!seccion) return;
        if (val === '__nueva__') {
            seccion.style.display = 'block';
            if (input) {
                input.required = true;
                input.focus();
            }
        } else {
            seccion.style.display = 'none';
            if (input) {
                input.required = false;
            }
        }
    }

    async function guardarInventario(e) {
        e.preventDefault();

        const tipo = document.getElementById('inputTipo').value;
        const elementoSelect = document.getElementById('selectElemento').value;
        const isNuevo = (elementoSelect === '__nuevo__');
        const nombreNuevo = document.getElementById('inputNombreNuevo').value.trim();
        const unidadMedida = document.getElementById('selectUnidadMedida').value;
        
        // Bodega seleccionada o nueva
        const bodegaSelect = document.getElementById('selectBodega').value;
        const isNuevaBodega = (bodegaSelect === '__nueva__');
        const nombreNuevaBodega = document.getElementById('inputNombreNuevaBodega') ? document.getElementById('inputNombreNuevaBodega').value.trim() : '';
        
        if (isNuevo) {
            if (!nombreNuevo) {
                apAviso('Por favor ingrese el nombre del nuevo elemento.');
                document.getElementById('inputNombreNuevo').focus();
                return;
            }
            if (/\d/.test(nombreNuevo)) {
                validarTextoSinNumerosInventario(document.getElementById('inputNombreNuevo'), 'errorNombreElemento');
                apAviso('Error: El nombre del elemento no puede contener números, solo letras.');
                document.getElementById('inputNombreNuevo').focus();
                return;
            }
        }

        if (isNuevaBodega) {
            if (!nombreNuevaBodega) {
                apAviso('Por favor ingrese el nombre de la nueva bodega.');
                document.getElementById('inputNombreNuevaBodega').focus();
                return;
            }
            if (/\d/.test(nombreNuevaBodega)) {
                validarTextoSinNumerosInventario(document.getElementById('inputNombreNuevaBodega'), 'errorNombreNuevaBodega');
                apAviso('Error: El nombre de la bodega no puede contener números, solo letras.');
                document.getElementById('inputNombreNuevaBodega').focus();
                return;
            }
        }

        const bodega = isNuevaBodega ? nombreNuevaBodega : bodegaSelect;
        const cantidadInicial = parseFloat(document.getElementById('inputCantidadInicial').value) || 0;
        if (cantidadInicial <= 0) {
            apAviso('La cantidad inicial debe ser mayor a 0.');
            document.getElementById('inputCantidadInicial').focus();
            return;
        }
        const stockMinimo = parseFloat(document.getElementById('inputStockMinimo').value) || 0;

        const payload = {
            tipo: tipo,
            elemento: elementoSelect,
            nombre_nuevo: isNuevo ? nombreNuevo : '',
            unidad_medida: unidadMedida,
            bodega: bodega,
            nombre_nueva_bodega: isNuevaBodega ? nombreNuevaBodega : '',
            cantidad_inicial: cantidadInicial,
            stock_minimo: stockMinimo,
        };

        const btnSubmit = document.getElementById('btnSubmitAgregar');
        btnSubmit.disabled = true;
        btnSubmit.textContent = 'Guardando...';

        try {
            const resp = await fetch(`${window.InventarioConfig?.storeUrl || "/apicola/inventario"}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': (window.InventarioConfig?.csrfToken || (document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '')),
                    'Accept': 'application/json',
                },
                body: JSON.stringify(payload)
            });

            const data = await resp.json();

            if (resp.ok && data.success) {
                inventarioData.push(data.data);
                
                // Si fue una nueva bodega, agregarla dinámicamente a los filtros
                if (isNuevaBodega && nombreNuevaBodega) {
                    agregarBodegaASelects(nombreNuevaBodega);
                }

                cerrarModalAgregar();
                renderInventarioTable();
                actualizarMetricas();
                window.apRefrescarCampana?.();
                showToast(data.message || 'Elemento agregado con éxito');
            } else {
                apAviso(data.message || 'Error al guardar el elemento.');
            }
        } catch (err) {
            console.error(err);
            apAviso('Error de conexión al servidor al guardar elemento.');
        } finally {
            btnSubmit.disabled = false;
            btnSubmit.textContent = 'Guardar';
        }
    }

    function agregarBodegaASelects(nombreBodega) {
        const selectBodega = document.getElementById('selectBodega');
        const filterBodega = document.getElementById('bodegaFilter');

        if (selectBodega) {
            const exists = Array.from(selectBodega.options).some(o => o.value === nombreBodega);
            if (!exists) {
                const opt = new Option(nombreBodega, nombreBodega);
                // Insertar antes de la opción '__nueva__'
                selectBodega.insertBefore(opt, selectBodega.lastElementChild);
            }
        }

        if (filterBodega) {
            const existsFilter = Array.from(filterBodega.options).some(o => o.value === nombreBodega);
            if (!existsFilter) {
                const optFilter = new Option(nombreBodega, nombreBodega);
                filterBodega.appendChild(optFilter);
            }
        }

        const editSelectBodega = document.getElementById('editSelectBodega');
        if (editSelectBodega) {
            const existsEdit = Array.from(editSelectBodega.options).some(o => o.value === nombreBodega);
            if (!existsEdit) {
                const optEdit = new Option(nombreBodega, nombreBodega);
                editSelectBodega.insertBefore(optEdit, editSelectBodega.lastElementChild);
            }
        }
    }

    // ==================== MODAL: EDITAR ELEMENTO ====================
    function abrirModalEditar(id) {
        const item = inventarioData.find(i => i.id === id);
        if (!item) return;

        validarTextoSinNumerosInventario(document.getElementById('editNombre'), 'errorEditNombre');
        validarTextoSinNumerosInventario(document.getElementById('editNombreNuevaBodega'), 'errorEditNombreBodega');

        document.getElementById('editItemId').value = item.id;
        document.getElementById('editCodigoBadge').textContent = item.codigo || 'INV-000';
        document.getElementById('editNombre').value = item.nombre || '';
        seleccionarTipoEdicion(item.categoria || 'Herramienta');

        const selectBodega = document.getElementById('editSelectBodega');
        if (selectBodega) {
            const exists = Array.from(selectBodega.options).some(o => o.value === item.bodega);
            if (!exists && item.bodega) {
                const opt = new Option(item.bodega, item.bodega, true, true);
                selectBodega.insertBefore(opt, selectBodega.lastElementChild);
            }
            selectBodega.value = item.bodega || (selectBodega.options[0] ? selectBodega.options[0].value : '');
            toggleEditarNuevaBodega(selectBodega.value);
        }

        document.getElementById('editSelectUnidadMedida').value = item.unidad_medida || 'unidad';
        document.getElementById('editCantidad').value = item.cantidad || 0;
        document.getElementById('editStockMinimo').value = item.stock_minimo ?? 5;
        document.getElementById('editSelectEstado').value = item.estado || 'Activo';

        // Con movimientos registrados la bodega, la unidad y el paso a/desde Herramienta quedan fijos
        const conMovimientos = (item.movimientos || []).length > 0;
        ['editSelectBodega', 'editSelectUnidadMedida'].forEach(campo => { document.getElementById(campo).disabled = conMovimientos; });
        TIPOS_ELEMENTO.forEach(t => {
            const boton = document.getElementById(`editBtn${t}`);
            const permitido = !conMovimientos || t === item.categoria || (t !== 'Herramienta' && item.categoria !== 'Herramienta');
            boton.disabled = !permitido;
        });
        document.getElementById('editNotaBloqueo').style.display = conMovimientos ? '' : 'none';

        document.getElementById('modalEditarBackdrop').classList.add('is-open');
    }

    function cerrarModalEditar() {
        document.getElementById('modalEditarBackdrop').classList.remove('is-open');
    }

    function seleccionarTipoEdicion(tipo) {
        document.getElementById('editInputTipo').value = tipo;
        TIPOS_ELEMENTO.forEach(t => document.getElementById(`editBtn${t}`)?.classList.toggle('active', t === tipo));
    }

    function toggleEditarNuevaBodega(val) {
        const seccion = document.getElementById('seccionEditNuevaBodega');
        const input = document.getElementById('editNombreNuevaBodega');
        if (!seccion) return;
        if (val === '__nueva__') {
            seccion.style.display = 'block';
            if (input) {
                input.required = true;
                input.focus();
            }
        } else {
            seccion.style.display = 'none';
            if (input) input.required = false;
        }
    }

    async function guardarEdicionInventario(e) {
        e.preventDefault();

        const id = document.getElementById('editItemId').value;
        const tipo = document.getElementById('editInputTipo').value;
        const nombre = document.getElementById('editNombre').value.trim();
        const selectBodega = document.getElementById('editSelectBodega').value;
        const isNuevaBodega = (selectBodega === '__nueva__');
        const nombreNuevaBodega = document.getElementById('editNombreNuevaBodega') ? document.getElementById('editNombreNuevaBodega').value.trim() : '';

        if (!nombre) {
            apAviso('Por favor ingrese el nombre del elemento.');
            document.getElementById('editNombre').focus();
            return;
        }

        if (/\d/.test(nombre)) {
            validarTextoSinNumerosInventario(document.getElementById('editNombre'), 'errorEditNombre');
            apAviso('Error: El nombre del elemento no puede contener números, solo letras.');
            document.getElementById('editNombre').focus();
            return;
        }

        if (isNuevaBodega) {
            if (!nombreNuevaBodega) {
                apAviso('Por favor ingrese el nombre de la nueva bodega.');
                document.getElementById('editNombreNuevaBodega').focus();
                return;
            }
            if (/\d/.test(nombreNuevaBodega)) {
                validarTextoSinNumerosInventario(document.getElementById('editNombreNuevaBodega'), 'errorEditNombreBodega');
                apAviso('Error: El nombre de la bodega no puede contener números, solo letras.');
                document.getElementById('editNombreNuevaBodega').focus();
                return;
            }
        }

        const bodega = isNuevaBodega ? nombreNuevaBodega : selectBodega;
        const unidadMedida = document.getElementById('editSelectUnidadMedida').value;
        const stockMinimo = parseFloat(document.getElementById('editStockMinimo').value) || 0;
        const estado = document.getElementById('editSelectEstado').value;

        // Si el elemento pasa de Activo a Inactivo hay que indicar el motivo
        const previo = inventarioData.find(i => i.id == id);
        let motivo = null;
        if (previo && previo.estado !== 'Inactivo' && estado === 'Inactivo') {
            motivo = await pedirMotivoBaja({
                titulo: '¿Desactivar elemento?',
                texto: `Vas a desactivar <b>${String(nombre).replace(/&/g,'&amp;').replace(/</g,'&lt;')}</b> del inventario.`,
                confirmar: 'Sí, desactivar'
            });
            if (!motivo) return;
        }

        const payload = {
            motivo: motivo,
            nombre: nombre,
            categoria: tipo,
            bodega: bodega,
            nombre_nueva_bodega: isNuevaBodega ? nombreNuevaBodega : '',
            unidad_medida: unidadMedida,
            stock_minimo: stockMinimo,
            estado: estado,
        };

        const btnSubmit = document.getElementById('btnSubmitEditar');
        btnSubmit.disabled = true;
        btnSubmit.textContent = 'Guardando cambios...';

        try {
            const resp = await fetch(`${window.InventarioConfig?.baseUrl || "/apicola/inventario"}/${id}`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': (window.InventarioConfig?.csrfToken || (document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '')),
                    'Accept': 'application/json',
                },
                body: JSON.stringify(payload)
            });

            const data = await resp.json();

            if (resp.ok && data.success) {
                const idx = inventarioData.findIndex(i => i.id == id);
                if (idx !== -1) {
                    inventarioData[idx] = data.data;
                }

                if (isNuevaBodega && nombreNuevaBodega) {
                    agregarBodegaASelects(nombreNuevaBodega);
                }

                cerrarModalEditar();
                renderInventarioTable();
                actualizarMetricas();
                window.apRefrescarCampana?.();
                showToast(data.message || 'Elemento actualizado con éxito');
            } else {
                apAviso(data.message || 'Error al actualizar el elemento.');
            }
        } catch (err) {
            console.error(err);
            apAviso('Error de conexión al servidor al actualizar elemento.');
        } finally {
            btnSubmit.disabled = false;
            btnSubmit.textContent = 'Guardar cambios';
        }
    }

    // ==================== MODAL: HISTORIAL ====================
    async function abrirModalHistorial(id) {
        selectedItemId = id;
        const item = inventarioData.find(i => i.id === id);
        if (!item) return;

        document.getElementById('histCategoria').textContent = (item.categoria || 'HERRAMIENTA').toUpperCase();
        document.getElementById('histNombre').textContent = item.nombre;
        document.getElementById('histCodigo').textContent = item.codigo;
        document.getElementById('histBodega').textContent = item.bodega;
        document.getElementById('histDisponible').textContent = `${fmtCant(item.cantidad)} ${item.unidad_medida || 'unidad'}`;

        const isStockBajo = parseFloat(item.cantidad) <= parseFloat(item.stock_minimo);
        const badge = document.getElementById('histEstadoBadge');
        badge.removeAttribute('style');
        if (item.estado === 'Inactivo') {
            badge.className = '';
            badge.textContent = 'Inactivo';
            badge.style.cssText = 'display:inline-block; padding:2px 10px; border-radius:50px; font-size:0.75rem; font-weight:800; background:#fee2e2; color:#dc2626; border:1px solid #fecaca;';
        } else if (isStockBajo) {
            badge.className = 'inv-badge-bajo';
            badge.textContent = 'Stock bajo';
        } else {
            badge.className = 'inv-badge-disponible';
            badge.textContent = 'Disponible';
        }

        const tbody = document.getElementById('historialTableBody');
        tbody.innerHTML = '<tr><td colspan="6" style="text-align: center; color: #94a3b8; padding: 1.25rem;">Cargando historial...</td></tr>';
        document.getElementById('modalHistorialBackdrop').classList.add('is-open');

        try {
            const resp = await fetch(`${window.InventarioConfig?.baseUrl || "/apicola/inventario"}/${id}`, {
                headers: { 'Accept': 'application/json' }
            });
            const res = await resp.json();

            if (res.success && res.data.movimientos) {
                tbody.innerHTML = '';
                if (res.data.movimientos.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="6" style="text-align: center; color: #94a3b8; padding: 1.5rem;">Sin movimientos registrados aún.</td></tr>';
                    return;
                }

                res.data.movimientos.forEach(m => {
                    const tr = document.createElement('tr');
                    const badgeColor = m.tipo === 'Entrada' ? '#059669' : (m.tipo === 'Salida' ? '#dc2626' : '#0284c7');
                    const sign = m.tipo === 'Entrada' ? '+' : (m.tipo === 'Salida' ? '-' : '=');

                    tr.innerHTML = `
                        <td style="font-weight: 600; color: #64748b;">${m.fecha ? m.fecha.substring(0, 10) : '-'}</td>
                        <td>
                            <strong style="color: ${badgeColor}; font-size: 0.8rem;">
                                ${sign} ${m.tipo}
                            </strong>
                        </td>
                        <td style="font-weight: 800; color: #0f172a;">${fmtCant(m.cantidad)}</td>
                        <td style="font-weight: 600; color: #64748b;">${fmtCant(m.stock_nuevo)}</td>
                        <td>${m.motivo || '-'}</td>
                        <td style="color: #64748b;">${m.responsable || '-'}</td>
                    `;
                    tbody.appendChild(tr);
                });
            }
        } catch (e) {
            console.error(e);
            tbody.innerHTML = '<tr><td colspan="6" style="text-align: center; color: #ef4444; padding: 1rem;">No se pudo cargar el historial.</td></tr>';
        }
    }

    function cerrarModalHistorial() {
        document.getElementById('modalHistorialBackdrop').classList.remove('is-open');
    }

    async function toggleInventarioStatus(id) {
        // Para desactivar un elemento hay que indicar el motivo
        const actual = inventarioData.find(i => i.id === id);
        let motivo = null;
        if (actual && actual.estado !== 'Inactivo') {
            motivo = await pedirMotivoBaja({
                titulo: `¿Desactivar ${String(actual.categoria || 'elemento').toLowerCase()}?`,
                texto: `Vas a desactivar <b>${String(actual.nombre).replace(/&/g,'&amp;').replace(/</g,'&lt;')}</b> del inventario.`,
                confirmar: 'Sí, desactivar'
            });
            if (!motivo) return;
        }

        try {
            const resp = await fetch(`${window.InventarioConfig?.baseUrl || "/apicola/inventario"}/${id}/toggle-status`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': (window.InventarioConfig?.csrfToken || (document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '')),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ motivo })
            });

            const data = await resp.json();
            if (!resp.ok || !data.success) {
                throw new Error(data.message || 'Error al cambiar estado.');
            }

            const item = inventarioData.find(i => i.id === id);
            if (item) {
                item.estado = data.data.estado;
            }

            showToast(data.message || 'Estado actualizado con éxito.');
            renderInventarioTable();
            actualizarMetricas();
            window.apRefrescarCampana?.();
        } catch (err) {
            console.error(err);
            apAviso(err.message || 'Error al cambiar estado del elemento.');
        }
    }

    async function desactivarInventarioItem(id, codigo, nombre) {
        const motivo = await pedirMotivoBaja({
            titulo: '¿Desactivar elemento?',
            texto: `Vas a desactivar <b>${String(codigo).replace(/&/g,'&amp;').replace(/</g,'&lt;')} - ${String(nombre).replace(/&/g,'&amp;').replace(/</g,'&lt;')}</b> del inventario.`,
            confirmar: 'Sí, desactivar'
        });
        if (!motivo) return;

        try {
            const resp = await fetch(`${window.InventarioConfig?.baseUrl || "/apicola/inventario"}/${id}`, {
                method: 'DELETE',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': (window.InventarioConfig?.csrfToken || (document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '')),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ motivo })
            });

            const data = await resp.json();
            if (!resp.ok || !data.success) {
                throw new Error(data.message || 'Error al desactivar el elemento.');
            }

            const item = inventarioData.find(i => i.id === id);
            if (item) {
                item.estado = 'Inactivo';
            }
            showToast(data.message || `Elemento ${codigo} desactivado con éxito.`);
            renderInventarioTable();
            actualizarMetricas();
            window.apRefrescarCampana?.();
        } catch (err) {
            console.error(err);
            apAviso(err.message || 'Error al desactivar elemento del inventario.');
        }
    }
