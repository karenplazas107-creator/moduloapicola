let colmenasList = window.ColmenasConfig?.colmenasList || [];
    const soloConsulta = !!window.ColmenasConfig?.soloConsulta;   // el aprendiz solo consulta

    document.addEventListener('DOMContentLoaded', () => {
        renderColmenasTable();
        updateColmenasMetrics();
    });

    function updateColmenasMetrics() {
        const total = colmenasList.length;
        const activas = colmenasList.filter(c => c.estado === 'Activa').length;
        const revision = colmenasList.filter(c => c.estado === 'En revisión').length;
        const inactivas = colmenasList.filter(c => c.estado === 'Inactiva').length;

        document.getElementById('colmenaMetricTotal').textContent = total;
        document.getElementById('colmenaMetricActivas').textContent = activas;
        document.getElementById('colmenaMetricRevision').textContent = revision;
        document.getElementById('colmenaMetricInactivas').textContent = inactivas;

        document.getElementById('colmenasTotalCount').textContent = total;
    }

    function filterColmenas() {
        renderColmenasTable();
    }

    function renderColmenasTable() {
        const searchVal = (document.getElementById('colmenaSearchInput')?.value || '').toLowerCase().trim();
        const apiarioVal = document.getElementById('colmenaApiarioFilter')?.value || 'all';
        const estadoVal = document.getElementById('colmenaEstadoFilter')?.value || 'all';

        const filtered = colmenasList.filter(item => {
            const matchSearch = item.code.toLowerCase().includes(searchVal) ||
                                (item.responsable && item.responsable.toLowerCase().includes(searchVal)) ||
                                (item.apiario && item.apiario.toLowerCase().includes(searchVal)) ||
                                (item.tipoAbeja && item.tipoAbeja.toLowerCase().includes(searchVal));
            const matchApiario = (apiarioVal === 'all') || (item.apiario === apiarioVal);
            const matchEstado = (estadoVal === 'all') || (item.estado === estadoVal);

            return matchSearch && matchApiario && matchEstado;
        });

        const tbody = document.getElementById('colmenasTableBody');
        if (!tbody) return;
        tbody.innerHTML = '';

        document.getElementById('colmenasShownCount').textContent = filtered.length;

        if (filtered.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="8" style="text-align:center; padding: 2.5rem 1rem; color: #94a3b8;">
                        <i class="fas fa-search" style="font-size: 1.5rem; margin-bottom: 0.5rem; display:block;"></i>
                        No se encontraron colmenas con los filtros aplicados.
                    </td>
                </tr>
            `;
            return;
        }

        filtered.forEach(c => {
            const tr = document.createElement('tr');
            
            let badgeClass = 'activa';
            if (c.estado === 'En revisión') badgeClass = 'en-revision';
            if (c.estado === 'Inactiva') badgeClass = 'inactiva';

            const isInactive = c.estado === 'Inactiva';
            const toggleActionText = isInactive ? 'Activar' : 'Desactivar';
            const toggleActionClass = isInactive ? 'activate' : 'deactivate';

            const inspectionUrl = `${window.ColmenasConfig?.baseUrl || "/apicola/colmenas"}/${encodeURIComponent(c.code)}/inspecciones`;

            tr.innerHTML = `
                <td style="font-weight: 800; color: #0f172a;">${c.code}</td>
                <td style="color: #334155;">${c.apiario}</td>
                <td style="color: #1e293b; font-weight: 500;">${c.tipoAbeja || 'Apis mellifera'}</td>
                <td style="color: #334155;">${c.responsable}</td>
                <td style="color: #64748b;">${c.instalacion}</td>
                <td style="color: #64748b;">${c.ultimaVisita || '-'}</td>
                <td>
                    <span class="ap-status-badge ${badgeClass}">${c.estado}</span>
                </td>
                <td style="text-align: center;">
                    <div class="ap-actions-group" style="justify-content: center;">
                        <button type="button" class="ap-action-btn view" onclick="openColmenaDetailModal(${c.id})" title="Ver detalle"><i class="fas fa-eye"></i></button>
                        ${soloConsulta ? '' : `<button type="button" class="ap-action-btn edit" onclick="openEditColmenaModal(${c.id})" title="Editar colmena"><i class="fas fa-pen-to-square"></i></button>`}
                        <a href="${inspectionUrl}" class="ap-action-btn" style="color: #0284c7;" title="Ir a inspección de ${c.code}"><i class="fas fa-notes-medical"></i></a>
                        ${soloConsulta ? '' : isInactive
                            ? `<button type="button" class="ap-action-btn activate" style="color: #059669;" onclick="toggleColmenaStatus(${c.id})" title="Activar colmena"><i class="fas fa-circle-check"></i></button>` 
                            : `<button type="button" class="ap-action-btn deactivate" style="color: #ef4444;" onclick="desactivarColmena(${c.id}, '${c.code}')" title="Desactivar colmena"><i class="fas fa-ban"></i></button>`
                        }
                    </div>
                </td>
            `;
            tbody.appendChild(tr);
        });
    }

    // ==================== GESTIÓN DE TIPO DE ABEJA ====================
    function handleTipoAbejaChange(val) {
        const container = document.getElementById('containerOtroTipoAbeja');
        const input = document.getElementById('modalColmenaOtroTipoAbeja');
        if (val === '__otra__') {
            container.style.display = 'block';
            input.focus();
        } else {
            container.style.display = 'none';
        }
    }

    function confirmarNuevoTipoAbeja() {
        const input = document.getElementById('modalColmenaOtroTipoAbeja');
        const select = document.getElementById('modalColmenaTipoAbeja');
        const container = document.getElementById('containerOtroTipoAbeja');
        const errorSpan = document.getElementById('errorTipoAbeja');
        const val = input.value.trim();
        if (!val) {
            showToast('Por favor escribe el nombre de la nueva especie.');
            input.focus();
            return;
        }

        // Validación: no números
        if (/\d/.test(val)) {
            if (errorSpan) errorSpan.style.display = 'block';
            input.style.borderColor = '#dc2626';
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'error',
                    title: 'Especie inválida',
                    text: 'No se permiten números en la especie de abeja. Solo se aceptan letras.',
                    confirmButtonColor: '#286043'
                });
            } else {
                apAviso('No se permiten números en la especie de abeja. Solo se aceptan letras.');
            }
            input.focus();
            return;
        }
        if (errorSpan) errorSpan.style.display = 'none';
        input.style.borderColor = '#cbd5e1';

        let exists = false;
        for (let i = 0; i < select.options.length; i++) {
            if (select.options[i].value.toLowerCase() === val.toLowerCase()) {
                select.selectedIndex = i;
                exists = true;
                break;
            }
        }

        if (!exists) {
            const opt = document.createElement('option');
            opt.value = val;
            opt.textContent = val;
            const otraOption = select.querySelector('option[value="__otra__"]');
            if (otraOption) {
                select.insertBefore(opt, otraOption);
            } else {
                select.appendChild(opt);
            }
            select.value = val;
        }

        container.style.display = 'none';
        input.value = '';
        showToast(`Especie "${val}" agregada.`);
    }

    // ==================== NOMBRES SIN NÚMEROS ====================
    function validarTextoSinNumerosColmena(input, errorSpanId) {
        const errorSpan = document.getElementById(errorSpanId);
        if (/\d/.test(input.value)) {
            if (errorSpan) errorSpan.style.display = 'block';
            input.style.borderColor = '#dc2626';
        } else {
            if (errorSpan) errorSpan.style.display = 'none';
            input.style.borderColor = '#cbd5e1';
        }
    }

    // ==================== MODAL DE NUEVA / EDITAR COLMENA ====================
    // Sugiere el siguiente código libre según el tipo: COL-001 (colmena) o NUC-001 (núcleo)
    function sugerirCodigoColmena(prefijo) {
        const sel = document.getElementById('modalColmenaTipoCodigo');
        if (sel) sel.value = prefijo;
        const patron = new RegExp('^' + prefijo + '-(\\d+)$');
        const usados = colmenasList
            .map(c => String(c.code).match(patron))
            .filter(Boolean)
            .map(m => parseInt(m[1]));
        const siguiente = (usados.length ? Math.max(...usados) : 0) + 1;
        document.getElementById('modalColmenaCode').value = `${prefijo}-${String(siguiente).padStart(3, '0')}`;
    }

    function openNewColmenaModal() {
        document.getElementById('modalColmenaTitle').textContent = 'Nueva colmena';
        document.getElementById('modalColmenaId').value = '';
        sugerirCodigoColmena('COL');
        document.getElementById('modalColmenaFecha').value = '';
        document.getElementById('modalColmenaEstado').value = 'Activa';

        const apiarioSelect = document.getElementById('modalColmenaApiario');
        bloquearApiario(false);
        apiarioSelect.selectedIndex = Array.from(apiarioSelect.options).findIndex(o => !o.disabled);
        document.getElementById('modalColmenaNotas').value = '';

        const tipoSelect = document.getElementById('modalColmenaTipoAbeja');
        if (tipoSelect && tipoSelect.options.length > 0) {
            tipoSelect.selectedIndex = 0;
        }
        document.getElementById('containerOtroTipoAbeja').style.display = 'none';
        document.getElementById('modalColmenaOtroTipoAbeja').value = '';

        document.getElementById('modalColmenaBackdrop').classList.add('is-open');
    }

    // Al editar, el apiario no se cambia: para eso están los Traslados
    function bloquearApiario(editando) {
        const select = document.getElementById('modalColmenaApiario');
        select.disabled = editando;
        select.style.background = editando ? '#f1f5f9' : '#ffffff';
        select.style.color = editando ? '#64748b' : '#0f172a';
        select.style.cursor = editando ? 'not-allowed' : '';
        document.getElementById('modalColmenaApiarioNota').textContent = editando
            ? 'Para pasar la colmena a otro apiario usa el botón "Traslados".'
            : 'Solo se puede elegir un apiario activo.';
    }

    function openEditColmenaModal(id) {
        const item = colmenasList.find(c => c.id === id);
        if (!item) return;

        document.getElementById('modalColmenaTitle').textContent = 'Editar colmena';
        document.getElementById('modalColmenaId').value = item.id;
        document.getElementById('modalColmenaCode').value = item.code;
        const prefijoCodigo = (String(item.code).match(/^(COL|NUC)-/) || [])[1];
        if (prefijoCodigo) document.getElementById('modalColmenaTipoCodigo').value = prefijoCodigo;

        // Seleccionar apiario
        const apiarioSelect = document.getElementById('modalColmenaApiario');
        let apiarioFound = false;
        for (let i = 0; i < apiarioSelect.options.length; i++) {
            if (apiarioSelect.options[i].value === item.apiario) {
                apiarioSelect.selectedIndex = i;
                apiarioFound = true;
                break;
            }
        }
        if (!apiarioFound && item.apiario) {
            const opt = document.createElement('option');
            opt.value = item.apiario;
            opt.textContent = item.apiario;
            apiarioSelect.appendChild(opt);
            apiarioSelect.value = item.apiario;
        }

        // Tipo de abeja
        const tipoSelect = document.getElementById('modalColmenaTipoAbeja');
        const abejaVal = item.tipoAbeja || 'Apis mellifera';
        let tipoFound = false;
        for (let i = 0; i < tipoSelect.options.length; i++) {
            if (tipoSelect.options[i].value.toLowerCase() === abejaVal.toLowerCase()) {
                tipoSelect.selectedIndex = i;
                tipoFound = true;
                break;
            }
        }
        if (!tipoFound) {
            const opt = document.createElement('option');
            opt.value = abejaVal;
            opt.textContent = abejaVal;
            const otraOption = tipoSelect.querySelector('option[value="__otra__"]');
            if (otraOption) tipoSelect.insertBefore(opt, otraOption);
            else tipoSelect.appendChild(opt);
            tipoSelect.value = abejaVal;
        }
        document.getElementById('containerOtroTipoAbeja').style.display = 'none';
        document.getElementById('modalColmenaOtroTipoAbeja').value = '';

        document.getElementById('modalColmenaEstado').value = item.estado;
        document.getElementById('modalColmenaNotas').value = item.notas || '';
        bloquearApiario(true);

        let dateVal = item.instalacionRaw;
        if (!dateVal && item.instalacion && item.instalacion.includes('/')) {
            const parts = item.instalacion.split('/');
            dateVal = `${parts[2]}-${parts[1].padStart(2, '0')}-${parts[0].padStart(2, '0')}`;
        }
        document.getElementById('modalColmenaFecha').value = dateVal || '';

        document.getElementById('modalColmenaBackdrop').classList.add('is-open');
    }

    function closeColmenaModal() {
        document.getElementById('modalColmenaBackdrop').classList.remove('is-open');
    }

    async function saveColmenaForm(e) {
        e.preventDefault();

        const id = document.getElementById('modalColmenaId').value;
        const code = document.getElementById('modalColmenaCode').value.trim().toUpperCase();
        if (!/^(COL|NUC)-\d{3}$/.test(code)) {
            showToast('El código debe tener el formato COL-001 (colmena) o NUC-001 (núcleo).');
            document.getElementById('modalColmenaCode').focus();
            return;
        }
        const apiario = document.getElementById('modalColmenaApiario').value;
        let tipoAbeja = document.getElementById('modalColmenaTipoAbeja').value;
        const rawFecha = document.getElementById('modalColmenaFecha').value;
        const estado = document.getElementById('modalColmenaEstado').value;

        if (tipoAbeja === '__otra__') {
            const otroInput = document.getElementById('modalColmenaOtroTipoAbeja');
            const customVal = otroInput.value.trim();
            if (!customVal) {
                showToast('Por favor escribe el nombre de la nueva especie de abeja.');
                otroInput.focus();
                return;
            }
            tipoAbeja = customVal;
        }

        // Si la colmena pasa a Inactiva desde el formulario, hay que indicar el motivo
        let motivo = null;
        if (id) {
            const previo = colmenasList.find(c => c.id == id);
            if (previo && previo.estado !== 'Inactiva' && estado === 'Inactiva') {
                motivo = await pedirMotivoBaja({
                    titulo: '¿Desactivar colmena?',
                    texto: `Vas a desactivar la colmena <b>${String(code).replace(/&/g,'&amp;').replace(/</g,'&lt;')}</b>.`,
                    confirmar: 'Sí, desactivar'
                });
                if (!motivo) return;
            }
        }

        const btnSave = document.getElementById('btnSaveColmena');
        const prevBtnText = btnSave.innerHTML;
        btnSave.disabled = true;
        btnSave.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Guardando...';

        try {
            const url = id ? `${window.ColmenasConfig?.baseUrl || "/apicola/colmenas"}/${id}` : `${window.ColmenasConfig?.storeUrl || "/apicola/colmenas"}`;
            const method = id ? 'PUT' : 'POST';

            const payload = {
                code: code,
                apiario_name: apiario,
                tipo_abeja: tipoAbeja,
                installation_date: rawFecha,
                status: estado,
                motivo: motivo,
                notes: document.getElementById('modalColmenaNotas').value.trim()
            };

            const response = await fetch(url, {
                method: method,
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': (window.ColmenasConfig?.csrfToken || (document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '')),
                    'Accept': 'application/json'
                },
                body: JSON.stringify(payload)
            });

            const result = await response.json();

            if (!response.ok || !result.success) {
                let errorMsg = result.message || 'Error al guardar la colmena.';
                if (result.errors) {
                    errorMsg = Object.values(result.errors).flat().join(' | ');
                }
                throw new Error(errorMsg);
            }

            const savedItem = result.data;
            const aDMY = (iso) => {
                const partes = String(iso || '').substring(0, 10).split('-');
                return partes.length === 3 ? `${partes[2]}/${partes[1]}/${partes[0]}` : '';
            };
            const instalacionFormatted = aDMY(rawFecha);
            // La última visita la calcula el sistema a partir de las inspecciones
            const visitaIso = String(savedItem.last_visit_date || rawFecha).substring(0, 10);

            const formattedRow = {
                id: savedItem.id,
                code: savedItem.code,
                apiario: savedItem.apiario_name,
                tipoAbeja: savedItem.tipo_abeja || tipoAbeja,
                responsable: savedItem.responsable,
                instalacion: instalacionFormatted,
                instalacionRaw: rawFecha,
                ultimaVisita: aDMY(visitaIso),
                ultimaVisitaRaw: visitaIso,
                estado: savedItem.status,
                notas: savedItem.notes || ''
            };

            if (id) {
                const idx = colmenasList.findIndex(c => c.id === parseInt(id));
                if (idx !== -1) {
                    colmenasList[idx] = { ...colmenasList[idx], ...formattedRow };
                }
                showToast(result.message || `Colmena "${code}" actualizada correctamente.`);
            } else {
                colmenasList.unshift(formattedRow);
                showToast(result.message || `Colmena "${code}" registrada con éxito.`);
            }

            // Asegurar que la especie esté en el select
            const select = document.getElementById('modalColmenaTipoAbeja');
            let exists = false;
            for (let i = 0; i < select.options.length; i++) {
                if (select.options[i].value.toLowerCase() === tipoAbeja.toLowerCase()) {
                    exists = true;
                    break;
                }
            }
            if (!exists) {
                const opt = document.createElement('option');
                opt.value = tipoAbeja;
                opt.textContent = tipoAbeja;
                const otraOption = select.querySelector('option[value="__otra__"]');
                if (otraOption) select.insertBefore(opt, otraOption);
                else select.appendChild(opt);
            }

            closeColmenaModal();
            renderColmenasTable();
            updateColmenasMetrics();
            window.apRefrescarCampana?.();
        } catch (err) {
            showToast(err.message || 'No se pudo guardar la colmena en la base de datos.');
        } finally {
            btnSave.disabled = false;
            btnSave.innerHTML = prevBtnText;
        }
    }

    // ==================== DETALLE DE COLMENA ====================
    function openColmenaDetailModal(id) {
        const item = colmenasList.find(c => c.id === id);
        if (!item) return;

        document.getElementById('colmenaDetailCode').textContent = item.code;
        document.getElementById('colmenaDetailApiario').textContent = item.apiario;
        document.getElementById('colmenaDetailResp').textContent = item.responsable;
        document.getElementById('colmenaDetailInstall').textContent = item.instalacion;
        document.getElementById('colmenaDetailLastVisit').textContent = item.ultimaVisita || 'Sin visita reciente';
        document.getElementById('colmenaDetailTipoAbeja').textContent = item.tipoAbeja || 'Apis mellifera';
        document.getElementById('colmenaDetailNotas').textContent = item.notas || 'Sin observaciones.';

        const badge = document.getElementById('colmenaDetailStatusBadge');
        badge.textContent = item.estado;
        badge.className = 'ap-status-badge ' + (item.estado === 'Activa' ? 'activa' : (item.estado === 'En revisión' ? 'en-revision' : 'inactiva'));

        document.getElementById('linkIrInspeccionColmena').href = `${window.ColmenasConfig?.baseUrl || "/apicola/colmenas"}/${encodeURIComponent(item.code)}/inspecciones`;
        const linkProd = document.getElementById('linkIrProduccionColmena');
        if (linkProd) linkProd.href = `${window.ColmenasConfig?.baseUrl || "/apicola/colmenas"}/${encodeURIComponent(item.code)}/producciones`;

        const linkAli = document.getElementById('linkIrAlimentacionColmena');
        if (linkAli) linkAli.href = `${window.ColmenasConfig?.baseUrl || "/apicola/colmenas"}/${encodeURIComponent(item.code)}/alimentaciones`;

        const btnEditar = document.getElementById('btnEditFromColmenaDetail');
        if (btnEditar) btnEditar.onclick = () => {
            closeColmenaDetailModal();
            openEditColmenaModal(item.id);
        };

        document.getElementById('modalColmenaDetailBackdrop').classList.add('is-open');
    }

    function closeColmenaDetailModal() {
        document.getElementById('modalColmenaDetailBackdrop').classList.remove('is-open');
    }

    // ==================== ALTERNAR ESTADO COLMENA ====================
    async function toggleColmenaStatus(id) {
        const item = colmenasList.find(c => c.id === id);
        if (!item) return;

        // Para desactivar una colmena hay que indicar el motivo
        let motivo = null;
        if (item.estado !== 'Inactiva') {
            motivo = await pedirMotivoBaja({
                titulo: '¿Desactivar colmena?',
                texto: `Vas a desactivar la colmena <b>${String(item.code).replace(/&/g,'&amp;').replace(/</g,'&lt;')}</b>.`,
                confirmar: 'Sí, desactivar'
            });
            if (!motivo) return;
        }

        try {
            const response = await fetch(`${window.ColmenasConfig?.baseUrl || "/apicola/colmenas"}/${id}/toggle-status`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': (window.ColmenasConfig?.csrfToken || (document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '')),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ motivo })
            });

            const result = await response.json();
            if (!response.ok || !result.success) {
                throw new Error(result.message || 'No se pudo cambiar el estado.');
            }

            item.estado = result.data.status;
            showToast(result.message || `Estado de la colmena "${item.code}" actualizado.`);
            renderColmenasTable();
            updateColmenasMetrics();
            window.apRefrescarCampana?.();
        } catch (err) {
            showToast(err.message || 'Error al cambiar estado en el servidor.');
        }
    }

    // ==================== DESACTIVAR COLMENA ====================
    async function desactivarColmena(id, code) {
        const motivo = await pedirMotivoBaja({
            titulo: '¿Desactivar colmena?',
            texto: `Vas a desactivar la colmena <b>${String(code).replace(/&/g,'&amp;').replace(/</g,'&lt;')}</b>.`,
            confirmar: 'Sí, desactivar'
        });
        if (!motivo) return;

        try {
            const response = await fetch(`${window.ColmenasConfig?.baseUrl || "/apicola/colmenas"}/${id}`, {
                method: 'DELETE',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': (window.ColmenasConfig?.csrfToken || (document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '')),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ motivo })
            });

            const result = await response.json();
            if (!response.ok || !result.success) {
                throw new Error(result.message || 'No se pudo desactivar la colmena.');
            }

            const colmena = colmenasList.find(c => c.id === id);
            if (colmena) {
                colmena.estado = 'Inactiva';
            }
            showToast(result.message || `Colmena "${code}" desactivada con éxito.`);
            renderColmenasTable();
            updateColmenasMetrics();
            window.apRefrescarCampana?.();
        } catch (err) {
            showToast(err.message || 'Error al desactivar la colmena en el servidor.');
        }
    }

    // Exponer funciones en window para llamadas HTML
    window.openNewColmenaModal = openNewColmenaModal;
    window.openEditColmenaModal = openEditColmenaModal;
    window.closeColmenaModal = closeColmenaModal;
    window.saveColmenaForm = saveColmenaForm;
    window.filterColmenas = filterColmenas;
    window.openColmenaDetailModal = openColmenaDetailModal;
    window.closeColmenaDetailModal = closeColmenaDetailModal;
    window.toggleColmenaStatus = toggleColmenaStatus;
    window.desactivarColmena = desactivarColmena;
    window.handleTipoAbejaChange = handleTipoAbejaChange;
    window.sugerirCodigoColmena = sugerirCodigoColmena;
    window.validarTextoSinNumerosColmena = validarTextoSinNumerosColmena;
