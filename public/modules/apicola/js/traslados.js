// ==================== TRASLADOS DE COLMENAS ENTRE APIARIOS (módulo Colmenas) ====================
(function () {
    const cfg = window.TrasladosConfig || {};
    let historial = cfg.historial || [];
    let motivos = cfg.motivos || [];
    const apiarios = cfg.apiarios || [];

    const esc = (t) => String(t ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const csrf = () => cfg.csrfToken || (document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '');
    const aviso = (icon, title, text) => Swal.fire({ icon, title, text, confirmButtonColor: '#286043' });
    const toast = (msg) => { if (typeof window.showToast === 'function') window.showToast(msg); };

    // Colmenas de la pantalla (las mismas que muestra la tabla de Colmenas)
    const colmenasDe = () => (window.ColmenasConfig?.colmenasList || []);

    // ---------------------------------------------------------------- ventana y pestañas
    function abrirModalTraslados() {
        document.getElementById('formTraslado').reset();
        document.getElementById('traFecha').value = new Date().toISOString().split('T')[0];

        // Origen: solo apiarios que tienen colmenas (no inactivas)
        const conColmenas = apiarios.filter(a => colmenasDe().some(c => c.apiario === a.nombre && c.estado !== 'Inactiva'));
        const selOrigen = document.getElementById('traOrigen');
        selOrigen.innerHTML = '<option value="" disabled selected>Selecciona el apiario de origen...</option>'
            + conColmenas.map(a => `<option value="${a.id}">${esc(a.nombre)}${a.activo ? '' : ' (desactivado)'}</option>`).join('');

        document.getElementById('traColmenasBox').innerHTML = '';
        document.getElementById('traHintColmenas').textContent = conColmenas.length
            ? 'Elige primero el apiario de origen.'
            : 'No hay colmenas activas para trasladar.';
        document.getElementById('btnTraTodas').textContent = 'Seleccionar todas';
        document.getElementById('traDestino').innerHTML = '<option value="" disabled selected>Primero elige el origen...</option>';

        construirMotivos('');
        document.getElementById('traMotivoNuevoBox').style.display = 'none';

        mostrarTabTraslados('nuevo');
        document.getElementById('modalTrasladosBackdrop').classList.add('is-open');
    }

    function cerrarModalTraslados() {
        document.getElementById('modalTrasladosBackdrop').classList.remove('is-open');
    }

    function mostrarTabTraslados(cual) {
        const nuevo = cual === 'nuevo';
        document.getElementById('panelTraNuevo').style.display = nuevo ? 'block' : 'none';
        document.getElementById('panelTraHistorial').style.display = nuevo ? 'none' : 'block';
        document.getElementById('tabTraNuevo').classList.toggle('is-active', nuevo);
        document.getElementById('tabTraHistorial').classList.toggle('is-active', !nuevo);
        if (!nuevo) renderHistorialTraslados();
    }

    // ---------------------------------------------------------------- origen, colmenas y destino
    function alCambiarOrigenTraslado() {
        const origenId = parseInt(document.getElementById('traOrigen').value);
        const origen = apiarios.find(a => a.id === origenId);
        const box = document.getElementById('traColmenasBox');
        const lista = origen ? colmenasDe().filter(c => c.apiario === origen.nombre && c.estado !== 'Inactiva') : [];

        box.innerHTML = lista.map(c => `
            <label class="ap-checkbox-card" id="lblTraCol_${c.id}">
                <input type="checkbox" name="tra_colmenas" value="${esc(c.code)}" onchange="this.closest('.ap-checkbox-card').classList.toggle('is-checked', this.checked); actualizarHintTraslado();">
                <span>${esc(c.code)}</span>
            </label>`).join('');
        document.getElementById('btnTraTodas').textContent = 'Seleccionar todas';
        actualizarHintTraslado();

        // Destino: cualquier apiario activo distinto al origen
        const destinos = apiarios.filter(a => a.activo && a.id !== origenId);
        document.getElementById('traDestino').innerHTML = destinos.length
            ? '<option value="" disabled selected>Selecciona el apiario de destino...</option>' + destinos.map(a => `<option value="${a.id}">${esc(a.nombre)}</option>`).join('')
            : '<option value="" disabled selected>No hay otro apiario activo</option>';
    }

    function marcadas() {
        return Array.from(document.querySelectorAll('#traColmenasBox input[name="tra_colmenas"]:checked')).map(i => i.value);
    }

    function actualizarHintTraslado() {
        const n = marcadas().length;
        const total = document.querySelectorAll('#traColmenasBox input[name="tra_colmenas"]').length;
        document.getElementById('traHintColmenas').textContent = total
            ? (n ? `${n} de ${total} colmenas seleccionadas.` : `Este apiario tiene ${total} colmenas activas. Marca las que se trasladan.`)
            : 'Este apiario no tiene colmenas activas para trasladar.';
    }

    function toggleTodasTraslado() {
        const cajas = Array.from(document.querySelectorAll('#traColmenasBox input[name="tra_colmenas"]'));
        const marcar = cajas.some(c => !c.checked);
        cajas.forEach(c => { c.checked = marcar; c.closest('.ap-checkbox-card').classList.toggle('is-checked', marcar); });
        document.getElementById('btnTraTodas').textContent = marcar ? 'Quitar todas' : 'Seleccionar todas';
        actualizarHintTraslado();
    }

    // ---------------------------------------------------------------- motivo (con opción de registrar uno nuevo)
    function construirMotivos(seleccion) {
        const sel = document.getElementById('traMotivoSel');
        sel.innerHTML = '<option value="" disabled ' + (seleccion ? '' : 'selected') + '>Selecciona el motivo...</option>'
            + motivos.map(m => `<option value="${esc(m)}" ${m === seleccion ? 'selected' : ''}>${esc(m)}</option>`).join('')
            + '<option value="__otro__" style="color:#047857; font-weight:700;">➕ Registrar otro motivo...</option>';
    }

    function alCambiarMotivoTraslado(val) {
        const box = document.getElementById('traMotivoNuevoBox');
        if (val === '__otro__') {
            box.style.display = 'block';
            const input = document.getElementById('traMotivoNuevo');
            input.value = '';
            input.focus();
        } else {
            box.style.display = 'none';
        }
    }

    function confirmarMotivoTraslado() {
        const input = document.getElementById('traMotivoNuevo');
        const texto = (input.value || '').trim().replace(/\s+/g, ' ');
        if (texto.length < 5) { aviso('warning', 'Motivo muy corto', 'Escribe un motivo de al menos 5 caracteres.'); input.focus(); return false; }
        const existente = motivos.find(m => m.toLowerCase() === texto.toLowerCase());
        const valor = existente || texto;
        if (!existente) motivos.push(valor);
        construirMotivos(valor);
        document.getElementById('traMotivoNuevoBox').style.display = 'none';
        return true;
    }

    // ---------------------------------------------------------------- guardar
    async function guardarTraslado(e) {
        e.preventDefault();

        const colmenas = marcadas();
        if (!colmenas.length) { aviso('warning', 'Selecciona las colmenas', 'Marca al menos una colmena para trasladar.'); return; }

        const destinoId = parseInt(document.getElementById('traDestino').value);
        if (!destinoId) { aviso('warning', 'Falta el destino', 'Elige el apiario al que se trasladan las colmenas.'); return; }

        if (document.getElementById('traMotivoSel').value === '__otro__' && !confirmarMotivoTraslado()) return;
        const motivo = document.getElementById('traMotivoSel').value;
        if (!motivo || motivo === '__otro__') { aviso('warning', 'Falta el motivo', 'Selecciona el motivo del traslado o registra uno nuevo.'); return; }

        const destino = apiarios.find(a => a.id === destinoId);
        const confirma = await Swal.fire({
            icon: 'question',
            title: '¿Trasladar colmenas?',
            html: `Se pasarán <b>${colmenas.length}</b> colmena(s) (${colmenas.map(esc).join(', ')}) al apiario <b>${esc(destino ? destino.nombre : '')}</b>.`,
            showCancelButton: true,
            confirmButtonText: 'Sí, trasladar',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#286043'
        });
        if (!confirma.isConfirmed) return;

        const btn = document.getElementById('btnGuardarTraslado');
        const textoOriginal = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Guardando...';

        try {
            const resp = await fetch(cfg.storeUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify({
                    colmenas,
                    destino_id: destinoId,
                    fecha: document.getElementById('traFecha').value,
                    motivo
                })
            });
            const result = await resp.json();
            if (!resp.ok || !result.success) {
                let msg = result.message || 'No se pudo registrar el traslado.';
                if (result.errors) msg = Object.values(result.errors).flat().join(' | ');
                throw new Error(msg);
            }

            historial = result.data.concat(historial);
            if (Array.isArray(result.motivos)) motivos = result.motivos;

            // La tabla de colmenas muestra ya el nuevo apiario
            (window.ColmenasConfig?.colmenasList || []).forEach(c => {
                if (colmenas.includes(c.code)) c.apiario = result.apiario_destino;
            });
            if (typeof window.filterColmenas === 'function') window.filterColmenas();

            cerrarModalTraslados();
            toast(result.message);
        } catch (err) {
            aviso('error', 'No se pudo trasladar', err.message);
        } finally {
            btn.disabled = false;
            btn.textContent = textoOriginal;
        }
    }

    // ---------------------------------------------------------------- historial
    function renderHistorialTraslados() {
        const tbody = document.getElementById('traHistorialBody');
        const q = (document.getElementById('traBuscar')?.value || '').toLowerCase().trim();
        const items = historial.filter(t => !q || [t.colmena, t.origen, t.destino, t.motivo, t.regNumber, t.responsable].some(x => String(x || '').toLowerCase().includes(q)));

        if (!items.length) {
            tbody.innerHTML = `<tr><td colspan="6" style="text-align:center; padding:2rem 1rem; color:#94a3b8;">
                <i class="fas fa-right-left" style="font-size:1.4rem; display:block; margin-bottom:6px;"></i>
                ${historial.length ? 'No hay traslados que coincidan con la búsqueda.' : 'Todavía no se han registrado traslados.'}</td></tr>`;
        } else {
            tbody.innerHTML = items.map(t => `
                <tr>
                    <td style="white-space:nowrap; font-weight:700; color:#0f172a;">${esc(t.fecha)}</td>
                    <td style="white-space:nowrap; font-family: ui-monospace, Menlo, Consolas, monospace; font-size:0.82rem; color:#475569;">${esc(t.regNumber)}</td>
                    <td style="white-space:nowrap;"><strong>${esc(t.colmena)}</strong></td>
                    <td>${esc(t.origen)} <span class="tra-flecha">→</span> ${esc(t.destino)}</td>
                    <td style="color:#334155;">${esc(t.motivo)}</td>
                    <td style="color:#334155;">${esc(t.responsable)}</td>
                </tr>`).join('');
        }
        document.getElementById('traResumen').textContent = `${items.length} traslado${items.length === 1 ? '' : 's'}${q ? ' encontrados' : ' registrados'}`;
    }

    Object.assign(window, {
        abrirModalTraslados, cerrarModalTraslados, mostrarTabTraslados,
        alCambiarOrigenTraslado, toggleTodasTraslado, actualizarHintTraslado,
        alCambiarMotivoTraslado, confirmarMotivoTraslado,
        guardarTraslado, renderHistorialTraslados
    });
})();
