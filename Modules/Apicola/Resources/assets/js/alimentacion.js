// ==================== SUBMÓDULO ALIMENTACIÓN (comida que reciben las colmenas) ====================
(function () {
    const cfg = window.AlimentacionConfig || {};
    let alimentaciones = cfg.alimentacionesList || [];
    let insumos = cfg.insumos || [];
    let nuevoAlimento = null;   // alimento que aún no está en el inventario (se agrega al guardar)
    let activeColmena = cfg.selected || '';
    const soloRegistro = !!cfg.soloRegistro;   // el aprendiz solo consulta y registra

    const esc = (t) => String(t ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const csrf = () => cfg.csrfToken || (document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '');
    const UNIDADES_DECIMALES = ['kg', 'g', 'litro', 'ml'];
    const admiteDecimales = (u) => UNIDADES_DECIMALES.includes(String(u || '').toLowerCase());
    // 2 -> "2", 1.5 -> "1,5", 0.25 -> "0,25"
    const fmt = (n) => { const v = parseFloat(n); return isNaN(v) ? '0' : v.toLocaleString('es-CO', { maximumFractionDigits: 3 }); };
    const aviso = (icon, title, text) => Swal.fire({ icon, title, text, confirmButtonColor: '#286043' });
    const toast = (msg) => { if (typeof window.showToast === 'function') window.showToast(msg); };

    // Después de gastar o devolver alimento: aviso si quedó poco y campana al día
    function avisarStock(result) {
        window.apRefrescarCampana?.();
        window.apAvisarStock?.(result.avisos, soloRegistro ? 'Avísale al apicultor.' : '');
    }

    document.addEventListener('DOMContentLoaded', () => {
        renderTabla();
        updateMetrics();
    });

    // ---------------------------------------------------------------- filtros y tabla
    function parseDMY(str) {
        if (!str) return null;
        const p = str.split('/');
        return p.length === 3 ? new Date(`${p[2]}-${p[1]}-${p[0]}T00:00:00`) : null;
    }

    function getFiltered() {
        const ini = document.getElementById('filterFechaInicio')?.value;
        const fin = document.getElementById('filterFechaFin')?.value;
        const dIni = ini ? new Date(ini + 'T00:00:00') : null;
        const dFin = fin ? new Date(fin + 'T23:59:59') : null;

        return alimentaciones.filter(a => {
            if (activeColmena && !(a.colmenas || []).includes(activeColmena)) return false;
            const d = parseDMY(a.fecha);
            if (dIni && d && d < dIni) return false;
            if (dFin && d && d > dFin) return false;
            return true;
        });
    }

    function cantidadTexto(a) {
        const total = `${fmt(a.cantidad)} ${esc(a.unidad)}`;
        if (activeColmena && (a.colmenas || []).length > 1 && a.porColmena && a.porColmena[activeColmena] != null) {
            return `${total} <span style="color:#64748b; font-weight:600; font-size:0.78rem;">(${fmt(a.porColmena[activeColmena])} ${esc(a.unidad)} a ${esc(activeColmena)})</span>`;
        }
        return total;
    }

    function renderTabla() {
        const tbody = document.getElementById('alimentacionesTableBody');
        if (!tbody) return;
        const items = getFiltered();

        if (items.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="7" style="text-align:center; padding: 2.5rem 1rem; color: #94a3b8;">
                        <i class="fas fa-bowl-food" style="font-size: 1.5rem; margin-bottom: 0.5rem; display:block;"></i>
                        No se encontraron alimentaciones registradas.
                    </td>
                </tr>`;
            return;
        }

        tbody.innerHTML = items.map(a => {
            const inactiva = a.estado === 'Inactiva';
            const chips = (a.colmenas || []).map(c => `<span class="ali-chip">${esc(c)}</span>`).join('');
            return `
                <tr style="${inactiva ? 'opacity:0.65; background-color:#f8fafc;' : ''}">
                    <td style="font-weight: 700; color: #0f172a;">${esc(a.fecha)}</td>
                    <td style="color: #475569; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 0.85rem;">
                        ${esc(a.regNumber)}
                        ${inactiva ? '<span class="ap-status-badge inactiva" style="margin-left: 6px; font-size: 0.68rem; padding: 2px 7px;">Inactiva</span>' : ''}
                    </td>
                    <td style="color: #334155; font-weight: 600;">${esc(a.insumo)}</td>
                    <td style="color: #0f172a; font-weight: 700;">${cantidadTexto(a)}</td>
                    <td>${chips}</td>
                    <td style="color: #334155;">${esc(a.responsable)}</td>
                    <td style="text-align: center;">
                        <div class="ap-actions-group" style="justify-content: center;">
                            <button type="button" class="ap-action-btn view" onclick="openAlimentacionDetailModal(${a.id})" title="Ver detalle"><i class="fas fa-eye"></i></button>
                            ${soloRegistro ? '' : (inactiva
                                ? `<button type="button" class="ap-action-btn activate" style="color: #059669;" onclick="toggleAlimentacionStatus(${a.id})" title="Activar alimentación"><i class="fas fa-circle-check"></i></button>`
                                : `<button type="button" class="ap-action-btn deactivate" style="color: #ef4444;" onclick="desactivarAlimentacion(${a.id})" title="Desactivar alimentación"><i class="fas fa-ban"></i></button>`)}
                        </div>
                    </td>
                </tr>`;
        }).join('');
    }

    function updateMetrics() {
        const items = getFiltered();
        const activas = items.filter(a => a.estado !== 'Inactiva');
        const distintas = new Set();
        activas.forEach(a => (a.colmenas || []).forEach(c => { if (!activeColmena || c === activeColmena) distintas.add(c); }));

        document.getElementById('metricTotalAli').textContent = activas.length;
        document.getElementById('metricColmenasAli').textContent = distintas.size;
        document.getElementById('metricUltimaAli').textContent = activas.length ? activas[0].fecha : '-';

        const ini = document.getElementById('filterFechaInicio')?.value;
        const fin = document.getElementById('filterFechaFin')?.value;
        const anuladas = window.apDesactivadas?.(items.length - activas.length) || '';
        document.getElementById('alimentacionesSummaryText').textContent = (ini && fin)
            ? `${activas.length} alimentaciones entre el ${ini} y el ${fin}${anuladas}`
            : `${activas.length} alimentaciones registradas${anuladas}`;
    }

    function filterAlimentaciones() {
        renderTabla();
        updateMetrics();
    }

    function changeActiveColmena(code) {
        activeColmena = code || '';
        const set = (id, txt) => { const el = document.getElementById(id); if (el) el.textContent = txt; };
        set('currentColmenaCode', activeColmena || 'Todas las colmenas');
        set('colmenaTag', activeColmena || 'GENERAL');
        set('metricColmenaSub', activeColmena ? `Colmena ${activeColmena}` : 'Todas las colmenas');
        set('historyColmenaTitle', activeColmena ? `Alimentación de la colmena ${activeColmena}` : 'Alimentación de todas las colmenas');
        renderTabla();
        updateMetrics();
    }

    // ---------------------------------------------------------------- colmenas (lista de selección)
    function colmenasMarcadas() {
        return Array.from(document.querySelectorAll('#aliColmenasBox input[name="ali_colmenas"]:checked')).map(i => i.value);
    }

    function cajasVisibles() {
        return Array.from(document.querySelectorAll('#aliColmenasBox .ap-checkbox-card'))
            .filter(l => l.style.display !== 'none')
            .map(l => l.querySelector('input'))
            .filter(i => i && !i.disabled);
    }

    // Apiarios que tienen colmenas (nombre tal como aparece en cada colmena)
    function apiariosConColmenas() {
        const nombres = new Set();
        document.querySelectorAll('#aliColmenasBox .ap-checkbox-card').forEach(l => { if (l.dataset.apiario) nombres.add(l.dataset.apiario); });
        return Array.from(nombres).sort((a, b) => a.localeCompare(b, 'es'));
    }

    function construirApiariosAli(seleccion) {
        const sel = document.getElementById('aliApiario');
        const lista = apiariosConColmenas();
        sel.innerHTML = '<option value="" disabled ' + (seleccion ? '' : 'selected') + '>Selecciona el apiario...</option>'
            + lista.map(n => `<option value="${esc(n)}" ${n === seleccion ? 'selected' : ''}>${esc(n)}</option>`).join('');
    }

    // Muestra solo las colmenas del apiario elegido y desmarca las que quedan ocultas
    function alCambiarApiarioAli() {
        const apiario = document.getElementById('aliApiario').value;
        let visibles = 0;
        document.querySelectorAll('#aliColmenasBox .ap-checkbox-card').forEach(l => {
            const coincide = !!apiario && l.dataset.apiario === apiario;
            l.style.display = coincide ? '' : 'none';
            if (coincide) visibles++;
            else {
                const cb = l.querySelector('input');
                if (cb) { cb.checked = false; l.classList.remove('is-checked'); }
            }
        });
        const msg = document.getElementById('aliSinColmenas');
        if (msg) {
            msg.style.display = visibles ? 'none' : '';
            msg.textContent = apiario ? 'Este apiario no tiene colmenas.' : 'Elige primero el apiario para ver sus colmenas.';
        }
        document.getElementById('btnTodasColmenasAli').textContent = 'Seleccionar todas';
        actualizarAyudaCantidad();
    }

    function onColmenaAliChange(checkbox, labelId) {
        const lbl = document.getElementById(labelId);
        if (lbl) lbl.classList.toggle('is-checked', checkbox.checked);
        actualizarAyudaCantidad();
    }

    function toggleTodasColmenasAli() {
        const cajas = cajasVisibles();
        const marcar = cajas.some(c => !c.checked);
        cajas.forEach(c => {
            c.checked = marcar;
            c.closest('.ap-checkbox-card')?.classList.toggle('is-checked', marcar);
        });
        document.getElementById('btnTodasColmenasAli').textContent = marcar ? 'Quitar todas' : 'Seleccionar todas';
        actualizarAyudaCantidad();
    }

    // ---------------------------------------------------------------- alimento (lista de selección)
    function construirOpcionesAlimento(seleccion) {
        const sel = document.getElementById('aliInsumo');
        let html = '<option value="" disabled>Selecciona el alimento...</option>';

        if (insumos.length) {
            html += '<optgroup label="Del inventario (se descuenta)">'
                + insumos.map(i => `<option value="inv:${i.id}" data-unidad="${esc(i.unidad)}" data-stock="${i.stock}">${esc(i.nombre)} — disponible ${fmt(i.stock)} ${esc(i.unidad)}</option>`).join('')
                + '</optgroup>';
        }
        if (nuevoAlimento) {
            html += '<optgroup label="Nuevo (se agrega al inventario)">'
                + `<option value="nuevo" data-unidad="${esc(nuevoAlimento.unidad)}" data-stock="${nuevoAlimento.disponible}">${esc(nuevoAlimento.nombre)} — disponible ${fmt(nuevoAlimento.disponible)} ${esc(nuevoAlimento.unidad)}</option>`
                + '</optgroup>';
        }
        html += '<option value="__nuevo__" style="color:#047857; font-weight:700;">➕ Registrar otro alimento...</option>';

        sel.innerHTML = html;
        sel.value = seleccion && Array.from(sel.options).some(o => o.value === seleccion) ? seleccion : '';
    }

    function alimentoElegido() {
        const sel = document.getElementById('aliInsumo');
        const opt = sel.options[sel.selectedIndex];
        if (!opt || !sel.value || sel.value === '__nuevo__') return null;
        return {
            valor: sel.value,
            inventarioId: sel.value.startsWith('inv:') ? parseInt(sel.value.slice(4)) : null,
            nombre: sel.value === 'nuevo' && nuevoAlimento ? nuevoAlimento.nombre : opt.textContent.split(' — ')[0],
            unidad: opt.dataset.unidad || 'unidad',
            stock: opt.dataset.stock !== undefined ? parseFloat(opt.dataset.stock) : null
        };
    }

    function onInsumoAliChange(val) {
        const caja = document.getElementById('aliNuevoAlimento');
        if (val === '__nuevo__') {
            caja.style.display = 'block';
            const input = document.getElementById('aliNuevoNombre');
            input.value = '';
            document.getElementById('aliNuevoDisponible').value = '';
            document.getElementById('aliNuevoMinimo').value = '';
            input.focus();
        } else {
            caja.style.display = 'none';
        }
        actualizarAyudaCantidad();
    }

    function confirmarNuevoAlimento() {
        const input = document.getElementById('aliNuevoNombre');
        const unidad = document.getElementById('aliNuevoUnidad').value;
        const nombre = (input.value || '').trim().replace(/\s+/g, ' ');

        if (!nombre) { aviso('warning', 'Nombre requerido', 'Escribe el nombre del alimento.'); input.focus(); return false; }
        if (/\d/.test(nombre) || !/^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ\s.'-]+$/.test(nombre) || nombre.length < 3) {
            aviso('error', 'Nombre inválido', 'Escribe un nombre solo con letras (mínimo 3 caracteres), sin números.');
            input.focus();
            return false;
        }

        // Si ya está en el inventario con existencias, se usa ese
        const enInventario = insumos.find(i => i.nombre.toLowerCase() === nombre.toLowerCase());
        if (enInventario) {
            construirOpcionesAlimento(`inv:${enInventario.id}`);
            toast(`"${enInventario.nombre}" ya está en el inventario: se usará ese.`);
        } else {
            const campo = document.getElementById('aliNuevoDisponible');
            const disponible = parseFloat(campo.value);
            if (!disponible || disponible <= 0) {
                aviso('warning', 'Cantidad disponible', 'Indica cuánto hay disponible de este alimento.');
                campo.focus();
                return false;
            }
            if (!admiteDecimales(unidad) && disponible % 1 !== 0) {
                aviso('warning', 'Cantidad inválida', `Este alimento se cuenta en piezas enteras (${unidad}); usa números sin decimales.`);
                campo.focus();
                return false;
            }
            const campoMinimo = document.getElementById('aliNuevoMinimo');
            const minimo = parseFloat(campoMinimo.value);
            if (!minimo || minimo <= 0) {
                aviso('warning', 'Stock mínimo', 'Indica el stock mínimo: cuando quede esa cantidad o menos, el sistema avisa.');
                campoMinimo.focus();
                return false;
            }
            if (!admiteDecimales(unidad) && minimo % 1 !== 0) {
                aviso('warning', 'Stock mínimo inválido', `Este alimento se cuenta en piezas enteras (${unidad}); usa números sin decimales.`);
                campoMinimo.focus();
                return false;
            }
            nuevoAlimento = { nombre, unidad, disponible, minimo };
            construirOpcionesAlimento('nuevo');
        }
        document.getElementById('aliNuevoAlimento').style.display = 'none';
        actualizarAyudaCantidad();
        return true;
    }

    function actualizarAyudaCantidad() {
        const el = document.getElementById('aliInsumo');
        const alimento = alimentoElegido();
        const hint = document.getElementById('aliHintCantidad');
        const unidadTxt = document.getElementById('aliUnidadTxt');
        const input = document.getElementById('aliCantidad');
        const n = colmenasMarcadas().length;
        if (!el || !hint) return;

        if (!alimento) {
            unidadTxt.textContent = '';
            hint.className = 'ali-hint';
            hint.textContent = 'Elige las colmenas y el alimento. La cantidad se reparte en partes iguales entre las colmenas.';
            return;
        }

        unidadTxt.textContent = `(en ${alimento.unidad})`;
        input.step = admiteDecimales(alimento.unidad) ? 'any' : '1';
        input.min = admiteDecimales(alimento.unidad) ? '0.001' : '1';

        const cant = parseFloat(input.value) || 0;
        const partes = [];
        let clase = 'ali-hint';
        partes.push(alimento.inventarioId
            ? `Disponible en inventario: ${fmt(alimento.stock)} ${alimento.unidad}. Se descontará al guardar.`
            : `Se agregará al inventario con ${fmt(alimento.stock)} ${alimento.unidad} y se descontará lo que uses.`);
        clase = 'ali-hint ok';
        if (cant > alimento.stock) { partes.push('La cantidad supera lo disponible.'); clase = 'ali-hint warn'; }
        if (n > 1 && cant > 0) {
            if (admiteDecimales(alimento.unidad)) {
                partes.push(`Reparto: ${fmt(cant / n)} ${alimento.unidad} por colmena (${n} colmenas).`);
            } else if (cant < n) {
                partes.push(`Se cuenta en piezas enteras: la cantidad debe alcanzar al menos una por colmena (${n}).`);
                clase = 'ali-hint warn';
            } else {
                // Piezas enteras: las que sobran van de a una a las primeras colmenas
                const base = Math.floor(cant / n), sobran = Math.round(cant % n);
                partes.push(sobran
                    ? `Reparto en piezas enteras: ${sobran} ${sobran === 1 ? 'colmena recibe' : 'colmenas reciben'} ${base + 1} y ${n - sobran} ${n - sobran === 1 ? 'recibe' : 'reciben'} ${base}.`
                    : `Reparto: ${base} ${alimento.unidad} por colmena (${n} colmenas).`);
            }
        }
        hint.className = clase;
        hint.textContent = partes.join(' ');
    }

    // ---------------------------------------------------------------- modal registrar
    function openNewAlimentacionModal() {
        document.getElementById('formAlimentacion').reset();
        document.querySelectorAll('#aliColmenasBox .ap-checkbox-card').forEach(l => l.classList.remove('is-checked'));
        document.getElementById('btnTodasColmenasAli').textContent = 'Seleccionar todas';

        // Apiario primero; si se está viendo una colmena, se elige su apiario y ella aparece marcada
        const lblActiva = activeColmena
            ? Array.from(document.querySelectorAll('#aliColmenasBox .ap-checkbox-card')).find(l => l.querySelector('input')?.value === activeColmena && !l.querySelector('input').disabled)
            : null;
        construirApiariosAli(lblActiva ? lblActiva.dataset.apiario : '');
        alCambiarApiarioAli();
        if (lblActiva) {
            const caja = lblActiva.querySelector('input');
            caja.checked = true;
            lblActiva.classList.add('is-checked');
            actualizarAyudaCantidad();
        }

        nuevoAlimento = null;
        construirOpcionesAlimento('');
        document.getElementById('aliNuevoAlimento').style.display = 'none';
        document.getElementById('aliFecha').value = hoyLocal();
        document.getElementById('aliCantidad').value = '';

        actualizarAyudaCantidad();
        document.getElementById('modalAlimentacionBackdrop').classList.add('is-open');
    }

    function closeAlimentacionModal() {
        document.getElementById('modalAlimentacionBackdrop').classList.remove('is-open');
    }

    async function saveAlimentacionForm(e) {
        e.preventDefault();

        if (!document.getElementById('aliApiario').value) {
            aviso('warning', 'Selecciona el apiario', 'Elige primero el apiario para ver y marcar sus colmenas.');
            return;
        }
        const colmenas = colmenasMarcadas();
        if (colmenas.length === 0) {
            aviso('warning', 'Selecciona las colmenas', 'Marca al menos una colmena que se va a alimentar.');
            return;
        }

        // Si dejó escrito un alimento nuevo sin confirmar, se confirma primero
        if (document.getElementById('aliInsumo').value === '__nuevo__') {
            if (!confirmarNuevoAlimento()) return;
        }
        const alimento = alimentoElegido();
        if (!alimento) {
            aviso('warning', 'Selecciona el alimento', 'Elige un alimento de la lista o registra uno nuevo.');
            return;
        }

        const cantidad = parseFloat(document.getElementById('aliCantidad').value);
        if (!cantidad || cantidad <= 0) {
            aviso('warning', 'Cantidad inválida', 'La cantidad debe ser mayor a 0.');
            return;
        }
        if (!admiteDecimales(alimento.unidad) && cantidad % 1 !== 0) {
            aviso('warning', 'Cantidad inválida', `Este alimento se cuenta en piezas enteras (${alimento.unidad}); usa números sin decimales.`);
            return;
        }
        if (!admiteDecimales(alimento.unidad) && cantidad < colmenas.length) {
            aviso('warning', 'Cantidad insuficiente', `Se cuenta en piezas enteras: se necesita al menos una por colmena (${colmenas.length}).`);
            return;
        }
        if (cantidad > alimento.stock) {
            aviso('error', 'No alcanza el inventario', `Solo hay ${fmt(alimento.stock)} ${alimento.unidad} de "${alimento.nombre}" disponibles.`);
            return;
        }

        const payload = {
            colmenas,
            fecha: document.getElementById('aliFecha').value,
            inventario_id: alimento.inventarioId,
            insumo_nuevo: alimento.inventarioId ? null : alimento.nombre,
            unidad: alimento.inventarioId ? null : alimento.unidad,
            disponible: alimento.inventarioId ? null : alimento.stock,
            stock_minimo: alimento.inventarioId ? null : nuevoAlimento?.minimo,
            cantidad,
            observaciones: document.getElementById('aliObs').value.trim()
        };

        const btn = document.getElementById('btnSaveAlimentacion');
        const textoOriginal = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Guardando...';

        try {
            const resp = await fetch(cfg.storeUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify(payload)
            });
            const result = await resp.json();
            if (!resp.ok || !result.success) {
                let msg = result.message || 'No se pudo guardar la alimentación.';
                if (result.errors) msg = Object.values(result.errors).flat().join(' | ');
                throw new Error(msg);
            }

            alimentaciones.unshift(result.data);
            alimentaciones.sort((a, b) => (b.fechaRaw || '').localeCompare(a.fechaRaw || '') || b.id - a.id);
            if (Array.isArray(result.insumos)) insumos = result.insumos;

            closeAlimentacionModal();
            if (activeColmena && !(result.data.colmenas || []).includes(activeColmena)) {
                const selector = document.getElementById('selectChangeColmena');
                if (selector) selector.value = '';
                changeActiveColmena('');
            }
            renderTabla();
            updateMetrics();
            toast(result.message);
            avisarStock(result);
        } catch (err) {
            aviso('error', 'No se pudo guardar', err.message);
        } finally {
            btn.disabled = false;
            btn.textContent = textoOriginal;
        }
    }

    // ---------------------------------------------------------------- detalle
    function openAlimentacionDetailModal(id) {
        const a = alimentaciones.find(x => x.id == id);
        if (!a) return;
        document.getElementById('detailAliRegNum').textContent = a.regNumber;
        const badge = document.getElementById('detailAliEstado');
        badge.textContent = a.estado;
        badge.className = 'ap-status-badge ' + (a.estado === 'Inactiva' ? 'inactiva' : 'bueno');
        document.getElementById('detailAliTitulo').textContent = a.insumo;
        document.getElementById('detailAliFecha').textContent = a.fecha;
        document.getElementById('detailAliCantidad').textContent = `${fmt(a.cantidad)} ${a.unidad}`;
        document.getElementById('detailAliResp').textContent = a.responsable;
        document.getElementById('detailAliColmenas').innerHTML = (a.colmenas || []).map(c =>
            `<span class="ali-chip">${esc(c)} · ${fmt((a.porColmena || {})[c])} ${esc(a.unidad)}</span>`).join('') || '-';
        document.getElementById('detailAliInventario').textContent = a.descuenta
            ? (a.estado === 'Inactiva' ? 'Se descontó del inventario y luego se devolvió al desactivar este registro.' : 'Se descontó del inventario como salida por consumo.')
            : 'Alimento fuera de inventario: no se descontó nada.';
        document.getElementById('detailAliNotas').textContent = a.notas || 'Sin observaciones.';
        document.getElementById('modalAlimentacionDetailBackdrop').classList.add('is-open');
    }

    function closeAlimentacionDetailModal() {
        document.getElementById('modalAlimentacionDetailBackdrop').classList.remove('is-open');
    }

    // ---------------------------------------------------------------- activar / desactivar (con motivo)
    async function enviarEstado(url, method, motivo) {
        const resp = await fetch(url, {
            method,
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
            body: JSON.stringify({ motivo })
        });
        const result = await resp.json();
        if (!resp.ok || !result.success) {
            throw new Error(result.message || 'No se pudo cambiar el estado.');
        }
        return result;
    }

    async function desactivarAlimentacion(id) {
        const a = alimentaciones.find(x => x.id == id);
        if (!a) return;
        const motivo = await pedirMotivoBaja({
            titulo: '¿Desactivar alimentación?',
            texto: `Vas a desactivar la alimentación <b>${esc(a.regNumber)}</b> (${esc(a.insumo)}).` + (a.descuenta ? ' El insumo volverá al inventario.' : ''),
            confirmar: 'Sí, desactivar'
        });
        if (!motivo) return;

        try {
            const result = await enviarEstado(`${cfg.baseUrl}/${id}`, 'DELETE', motivo);
            a.estado = 'Inactiva';
            if (Array.isArray(result.insumos)) insumos = result.insumos;
            renderTabla();
            updateMetrics();
            toast(result.message);
            avisarStock(result);
        } catch (err) {
            aviso('error', 'No se pudo desactivar', err.message);
        }
    }

    async function toggleAlimentacionStatus(id) {
        const a = alimentaciones.find(x => x.id == id);
        if (!a) return;
        if (a.estado !== 'Inactiva') return desactivarAlimentacion(id);

        if (!(await apConfirmar('¿Activar de nuevo la alimentación?', `${a.regNumber}.` + (a.descuenta ? ' Se volverá a descontar el alimento del inventario.' : ''), 'Sí, activar'))) return;
        try {
            const result = await enviarEstado(`${cfg.baseUrl}/${id}/toggle-status`, 'POST', null);
            a.estado = result.nuevo_estado || 'Activa';
            if (Array.isArray(result.insumos)) insumos = result.insumos;
            renderTabla();
            updateMetrics();
            toast(result.message);
            avisarStock(result);
        } catch (err) {
            aviso('error', 'No se pudo activar', err.message);
        }
    }

    Object.assign(window, {
        filterAlimentaciones, changeActiveColmena,
        openNewAlimentacionModal, closeAlimentacionModal, saveAlimentacionForm,
        openAlimentacionDetailModal, closeAlimentacionDetailModal,
        desactivarAlimentacion, toggleAlimentacionStatus,
        onColmenaAliChange, toggleTodasColmenasAli, alCambiarApiarioAli, onInsumoAliChange, confirmarNuevoAlimento
    });

    // La cantidad también actualiza la ayuda (reparto y disponibilidad)
    document.addEventListener('input', (e) => {
        if (e.target && e.target.id === 'aliCantidad') actualizarAyudaCantidad();
    });
})();
