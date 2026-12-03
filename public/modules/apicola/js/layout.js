function showToast(message) {
            const toast = document.getElementById('apToast');
            const toastText = document.getElementById('apToastText');
            if (!toast || !toastText) return;
            toastText.textContent = message;
            toast.classList.add('show');
            setTimeout(() => {
                toast.classList.remove('show');
            }, 3000);
        }

        function toggleSidebarMenu() {
            document.getElementById('apSidebar').classList.toggle('open-sidebar');
        }

        function toggleSidebarSubmenu(id, el) {
    const parent = el.closest('.ap-nav-item');
    if (!parent) return;
    parent.classList.toggle('open');
}

// ==================== DROPDOWN PERFIL DE USUARIO ====================
function toggleProfileDropdown(e) {
    if (e) {
        e.stopPropagation();
    }
    const menu = document.getElementById('apProfileMenu');
    const chevron = document.getElementById('apProfileChevron');
    if (!menu) return;

    document.getElementById('apCampanaMenu')?.classList.remove('is-open');

    const isOpen = menu.classList.contains('is-open');
    if (isOpen) {
        menu.classList.remove('is-open');
        if (chevron) chevron.style.transform = 'rotate(0deg)';
    } else {
        menu.classList.add('is-open');
        if (chevron) chevron.style.transform = 'rotate(180deg)';
    }
}

// Cerrar dropdown al hacer clic en cualquier parte fuera
document.addEventListener('click', (e) => {
    const wrapper = document.querySelector('.ap-profile-dropdown-wrapper');
    const menu = document.getElementById('apProfileMenu');
    const chevron = document.getElementById('apProfileChevron');
    if (wrapper && menu && !wrapper.contains(e.target)) {
        menu.classList.remove('is-open');
        if (chevron) chevron.style.transform = 'rotate(0deg)';
    }
});


// Complemento del resumen de una lista: los contadores solo cuentan lo vigente
function apDesactivadas(n) {
    return n > 0 ? ` · ${n} desactivada${n === 1 ? '' : 's'}` : '';
}
window.apDesactivadas = apDesactivadas;

// ==================== CAMPANA DE AVISOS: ALERTAS SANITARIAS Y STOCK BAJO ====================
const escaparTexto = (t) => String(t ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
const datosCampana = { sanidad: [], stock: [] };

function pintarCampana() {
    const numero = document.getElementById('apCampanaNumero');
    if (!numero) return;
    const { sanidad, stock } = datosCampana;
    const total = sanidad.length + stock.length;

    numero.textContent = total;
    numero.style.display = total ? '' : 'none';
    document.getElementById('apCampanaBoton').classList.toggle('con-avisos', total > 0);

    document.getElementById('apCampanaSanidad').innerHTML = sanidad.length
        ? sanidad.map(a => `
            <a class="ap-campana-item sanidad" href="${escaparTexto(a.url)}">
                <strong>Colmena ${escaparTexto(a.colmena)} · ${escaparTexto(a.apiario)}</strong>
                <span>${escaparTexto(a.enfermedades)} · inspección del ${escaparTexto(a.fecha)}</span>
            </a>`).join('')
        : '<p class="ap-campana-vacia">Ninguna colmena está en alerta.</p>';

    document.getElementById('apCampanaLista').innerHTML = stock.length
        ? stock.map(i => `
            <div class="ap-campana-item ${i.agotado ? 'agotado' : ''}">
                <strong>${escaparTexto(i.nombre)}</strong>
                <span>${i.agotado ? 'Agotado' : 'Quedan ' + escaparTexto(i.cantidad)} · mínimo ${escaparTexto(i.minimo)}</span>
            </div>`).join('')
        : '<p class="ap-campana-vacia">Ningún producto está por acabarse.</p>';
}

// Vuelve a consultar las dos listas después de cualquier cambio (existencias, inspecciones o colmenas)
async function apRefrescarCampana() {
    const campana = document.getElementById('apCampana');
    if (!campana) return;
    await Promise.all(['sanidad', 'stock'].map(async (tipo) => {
        try {
            const resp = await fetch(campana.dataset[`${tipo}Url`], { headers: { 'Accept': 'application/json' } });
            const datos = await resp.json();
            if (datos.success && Array.isArray(datos.data)) datosCampana[tipo] = datos.data;
        } catch (e) {
            console.warn('No se pudo actualizar la campana de avisos:', e.message);
        }
    }));
    pintarCampana();
}

function toggleCampana(e) {
    e?.stopPropagation();
    document.getElementById('apProfileMenu')?.classList.remove('is-open');
    const chevron = document.getElementById('apProfileChevron');
    if (chevron) chevron.style.transform = 'rotate(0deg)';
    document.getElementById('apCampanaMenu')?.classList.toggle('is-open');
}

document.addEventListener('click', (e) => {
    const campana = document.getElementById('apCampana');
    if (campana && !campana.contains(e.target)) document.getElementById('apCampanaMenu')?.classList.remove('is-open');
});

document.addEventListener('DOMContentLoaded', () => {
    const campana = document.getElementById('apCampana');
    if (!campana) return;
    datosCampana.sanidad = JSON.parse(campana.dataset.sanidad || '[]');
    datosCampana.stock = JSON.parse(campana.dataset.stock || '[]');
    pintarCampana();
});

// Texto de los avisos que devuelve el servidor al guardar
function apHtmlAvisos(avisos, nota = '') {
    if (!avisos || !avisos.length) return '';
    return `<div class="ap-aviso-stock">${avisos.map(a => `<div><i class="fas fa-triangle-exclamation"></i> ${escaparTexto(a)}</div>`).join('')}${nota ? `<small>${escaparTexto(nota)}</small>` : ''}</div>`;
}

function mostrarAvisos(titulo, avisos, nota) {
    if (!avisos || !avisos.length) return Promise.resolve();
    if (typeof Swal === 'undefined') { window.alert(avisos.join('\n')); return Promise.resolve(); }
    return Swal.fire({ icon: 'warning', title: titulo, html: apHtmlAvisos(avisos, nota), confirmButtonColor: '#286043' });
}

const apAvisarStock = (avisos, nota = '') => mostrarAvisos('Stock bajo', avisos, nota);
const apAvisarSanidad = (avisos, nota = '') => mostrarAvisos('Alerta sanitaria', avisos, nota);

window.toggleCampana = toggleCampana;
window.apRefrescarCampana = apRefrescarCampana;
window.apHtmlAvisos = apHtmlAvisos;
window.apAvisarStock = apAvisarStock;
window.apAvisarSanidad = apAvisarSanidad;

// ==================== MOTIVO OBLIGATORIO AL DESACTIVAR / ELIMINAR ====================
// Muestra un cuadro que obliga a escribir por qué se desactiva o elimina algo.
// Devuelve una Promise con el motivo (texto) o null si el usuario cancela.
async function pedirMotivoBaja(opciones) {
    const o = Object.assign({
        titulo: '¿Desactivar?',
        texto: '',
        confirmar: 'Sí, desactivar',
        color: '#dc2626'
    }, opciones || {});

    if (typeof Swal === 'undefined') {
        const m = (window.prompt(`${o.titulo}\n${o.texto}\n\nEscribe el motivo (mínimo 5 caracteres):`) || '').trim();
        return m.length >= 5 ? m : null;
    }

    const res = await Swal.fire({
        title: o.titulo,
        html: `<div style="text-align:left; color:#475569; font-size:0.92rem; margin-bottom:6px;">${o.texto}</div>`,
        icon: 'warning',
        input: 'textarea',
        inputLabel: 'Motivo (obligatorio)',
        inputPlaceholder: 'Describe por qué se realiza esta acción...',
        inputAttributes: { maxlength: 500, 'aria-label': 'Motivo' },
        showCancelButton: true,
        confirmButtonColor: o.color,
        cancelButtonColor: '#64748b',
        confirmButtonText: o.confirmar,
        cancelButtonText: 'Cancelar',
        inputValidator: (value) => {
            const v = (value || '').trim();
            if (!v) return 'Debes escribir el motivo.';
            if (v.length < 5) return 'El motivo debe tener al menos 5 caracteres.';
            return null;
        }
    });

    return res.isConfirmed ? (res.value || '').trim() : null;
}
window.pedirMotivoBaja = pedirMotivoBaja;

// ==================== AVISOS Y CONFIRMACIONES (un solo estilo en todo el módulo) ====================
function apAviso(texto, icono = 'warning', titulo = '') {
    if (typeof Swal === 'undefined') { window.alert(texto); return Promise.resolve(); }
    const titulos = { warning: 'Revisa los datos', error: 'No se pudo completar', success: 'Listo', info: 'Aviso' };
    return Swal.fire({ icon: icono, title: titulo || titulos[icono] || 'Aviso', text: texto, confirmButtonColor: '#286043' });
}

async function apConfirmar(titulo, texto = '', confirmar = 'Sí, continuar') {
    if (typeof Swal === 'undefined') return window.confirm(`${titulo}\n${texto}`);
    const res = await Swal.fire({
        icon: 'question', title: titulo, text: texto,
        showCancelButton: true, confirmButtonText: confirmar, cancelButtonText: 'Cancelar',
        confirmButtonColor: '#286043', cancelButtonColor: '#64748b'
    });
    return res.isConfirmed;
}
window.apAviso = apAviso;
window.apConfirmar = apConfirmar;

// ==================== REGLAS COMUNES DE LOS FORMULARIOS ====================
// Fecha de hoy según el reloj del equipo (toISOString usa otra zona horaria y de noche daba "mañana")
function hoyLocal() {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

// Aviso corto debajo de un campo
function avisoCampo(campo, texto) {
    let aviso = document.getElementById('apAvisoCampo');
    if (!aviso) {
        aviso = document.createElement('div');
        aviso.id = 'apAvisoCampo';
        aviso.className = 'ap-aviso-campo';
        document.body.appendChild(aviso);
    }
    const r = campo.getBoundingClientRect();
    aviso.textContent = texto;
    aviso.style.left = `${Math.max(8, r.left)}px`;
    aviso.style.top = `${r.bottom + 4}px`;
    aviso.style.display = 'block';
    clearTimeout(aviso._temporizador);
    aviso._temporizador = setTimeout(() => { aviso.style.display = 'none'; }, 3000);
}

// Campos de nombres (data-solo-letras): no se pueden escribir ni pegar números.
// Campos como la ficha (data-solo-numeros): solo números.
document.addEventListener('input', (e) => {
    const campo = e.target;
    if (!campo || !campo.matches) return;

    let quitar = null;
    let mensaje = '';
    if (campo.matches('[data-solo-letras]')) {
        quitar = /\d/g;
        mensaje = 'Este campo solo admite letras, no números.';
    } else if (campo.matches('[data-solo-numeros]')) {
        quitar = /\D/g;
        mensaje = 'Este campo solo admite números.';
    }
    if (!quitar || !campo.value.match(quitar)) return;

    const cursor = campo.selectionStart;
    const nuevaPosicion = cursor === null ? null : campo.value.slice(0, cursor).replace(quitar, '').length;
    campo.value = campo.value.replace(quitar, '');
    if (nuevaPosicion !== null) campo.setSelectionRange(nuevaPosicion, nuevaPosicion);
    avisoCampo(campo, mensaje);
}, true);

// Fechas: en ningún formulario ni filtro se pueden elegir días futuros
function limitarFechas() {
    document.querySelectorAll('input[type="date"]').forEach(f => { f.max = hoyLocal(); });
}
document.addEventListener('DOMContentLoaded', limitarFechas);
document.addEventListener('focusin', (e) => {
    if (e.target && e.target.matches && e.target.matches('input[type="date"]')) e.target.max = hoyLocal();
});
document.addEventListener('change', (e) => {
    const campo = e.target;
    if (!campo || !campo.matches || !campo.matches('input[type="date"]')) return;
    if (campo.value && campo.value > hoyLocal()) {
        campo.value = hoyLocal();
        avisoCampo(campo, 'No se pueden elegir fechas futuras.');
    }
}, true);

// ==================== SELECTOR DE APIARIO Y COLMENA (Inspección y Producción) ====================
// Primero el apiario y luego UNA de sus colmenas. El código elegido queda en el campo oculto `id`.
function tarjetasColmena(id) {
    return Array.from(document.querySelectorAll(`#${id}Caja .ap-checkbox-card`));
}

function alElegirColmena(id, codigo) {
    document.getElementById(id).value = codigo;
    tarjetasColmena(id).forEach(tarjeta => {
        const opcion = tarjeta.querySelector('input');
        const elegida = !!codigo && opcion.value === codigo;
        opcion.checked = elegida;
        tarjeta.classList.toggle('is-checked', elegida);
    });
}

// Muestra solo las colmenas del apiario elegido; al cambiar de apiario hay que volver a elegir colmena
function alCambiarApiarioColmena(id) {
    const apiario = document.getElementById(`${id}Apiario`).value;
    let visibles = 0;
    tarjetasColmena(id).forEach(tarjeta => {
        const delApiario = !!apiario && tarjeta.dataset.apiario === apiario;
        tarjeta.style.display = delApiario ? '' : 'none';
        if (delApiario) visibles++;
    });
    const nota = document.getElementById(`${id}Nota`);
    nota.style.display = visibles ? 'none' : '';
    nota.textContent = apiario ? 'Este apiario no tiene colmenas.' : 'Elige primero el apiario para ver sus colmenas.';
    alElegirColmena(id, '');
}

// Deja marcada una colmena (con su apiario) o el selector vacío. Al registrar solo se marca si admite
// registros; al editar se muestra la del registro aunque hoy esté inactiva.
function seleccionarColmena(id, codigo, aunqueEsteBloqueada = false) {
    // Solo la colmena del registro que se edita queda habilitada aunque hoy esté bloqueada
    tarjetasColmena(id).forEach(t => {
        const opcion = t.querySelector('input');
        const habilitar = aunqueEsteBloqueada && opcion.value === codigo;
        const bloqueada = t.dataset.bloqueada === '1' && !habilitar;
        opcion.disabled = bloqueada;
        t.classList.toggle('is-disabled', bloqueada);
    });
    const tarjeta = tarjetasColmena(id).find(t => t.querySelector('input').value === codigo);
    const sePuede = !!tarjeta && (aunqueEsteBloqueada || !tarjeta.querySelector('input').disabled);
    document.getElementById(`${id}Apiario`).value = sePuede ? tarjeta.dataset.apiario : '';
    alCambiarApiarioColmena(id);
    if (sePuede) alElegirColmena(id, codigo);
}
