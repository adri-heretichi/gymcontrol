// Navegación «Volver» común a Administración y Recepción.
// Cada pestaña guarda su propio recorrido (con búsqueda, filtros, fecha, pestaña y página en la URL).
// «Volver» lleva, en este orden, a: el destino explícito ?volver=, la pantalla anterior del recorrido
// que no sea la misma ni un formulario, o el destino por defecto del enlace (válido para el rol).

export const CLAVE_RECORRIDO = 'gym.recorrido';
const MAXIMO = 40;
const FORMULARIO = /\/(crear|editar)\/?$/;

export function destinoSeguro(valor, origen = window.location.origin) {
    if (typeof valor !== 'string' || !valor.startsWith('/') || valor.startsWith('//') || valor.includes('\\') || valor.length > 1000) return null;
    try {
        const url = new URL(valor, origen);
        if (url.origin !== origen || /^\/(livewire|login|logout|broadcasting|terminal)(\/|$)/.test(url.pathname)) return null;
        return url.pathname + url.search + url.hash;
    } catch { return null; }
}

const ruta = url => new URL(url, window.location.origin).pathname.replace(/\/+$/, '') || '/';
const actual = () => window.location.pathname + window.location.search + window.location.hash;

function leer() {
    try { const datos = JSON.parse(sessionStorage.getItem(CLAVE_RECORRIDO) ?? '[]'); return Array.isArray(datos) ? datos.filter(e => typeof e === 'string') : []; } catch { return []; }
}
function guardar(recorrido) {
    try { sessionStorage.setItem(CLAVE_RECORRIDO, JSON.stringify(recorrido.slice(-MAXIMO))); } catch { /* sin almacenamiento */ }
}

// Registra la pantalla actual: reemplaza si es la misma ruta (cambió un filtro) y recorta si se volvió atrás.
export function registrar(recorrido = leer(), url = actual()) {
    const destino = ruta(url);
    if (recorrido.length && ruta(recorrido[recorrido.length - 1]) === destino) {
        recorrido[recorrido.length - 1] = url;
    } else if (recorrido.length > 1 && ruta(recorrido[recorrido.length - 2]) === destino) {
        recorrido.pop();
        recorrido[recorrido.length - 1] = url;
    } else {
        recorrido.push(url);
    }
    return recorrido;
}

// Elige a dónde volver desde la pantalla actual; devuelve también el recorrido recortado.
export function elegirDestino(recorrido, url, volver) {
    const explicito = destinoSeguro(volver);
    if (explicito) return { destino: explicito, recorrido };
    const aqui = ruta(url);
    for (let i = recorrido.length - 1; i >= 0; i--) {
        const candidato = recorrido[i];
        const camino = ruta(candidato);
        if (camino === aqui || FORMULARIO.test(camino)) continue;
        return { destino: candidato, recorrido: recorrido.slice(0, i + 1) };
    }
    return { destino: null, recorrido };
}

function ir(url) {
    // Con un ancla (#bloque) se recarga para que el navegador lleve al bloque exacto.
    if (window.Livewire?.navigate && !url.includes('#')) window.Livewire.navigate(url); else window.location.assign(url);
}

// Un formulario abierto desde una pantalla recibe ?volver= para regresar a ella al guardar.
export function conVolver(href, desde, origen = window.location.origin) {
    try {
        const url = new URL(href, origen);
        if (url.origin !== origen || !FORMULARIO.test(url.pathname) || url.searchParams.has('volver')) return null;
        const volver = destinoSeguro(desde, origen);
        if (!volver || ruta(volver) === ruta(url.pathname)) return null;
        url.searchParams.set('volver', volver);
        return url.pathname + url.search + url.hash;
    } catch { return null; }
}

function prepararEnlace(evento) {
    const enlace = evento.target.closest?.('a[href]');
    if (!enlace || enlace.hasAttribute('data-gym-volver')) return;
    const href = conVolver(enlace.getAttribute('href'), actual());
    if (href) enlace.setAttribute('href', href);
}

function alHacerClic(evento) {
    prepararEnlace(evento);
    const enlace = evento.target.closest?.('a[href]');
    if (!enlace || evento.defaultPrevented || evento.button !== 0 || evento.metaKey || evento.ctrlKey || evento.shiftKey || evento.altKey) return;
    // Antes de salir, la pantalla actual queda guardada con sus filtros vigentes.
    guardar(registrar());
    if (!enlace.hasAttribute('data-gym-volver')) return;
    const parametros = new URLSearchParams(window.location.search);
    const { destino, recorrido } = elegirDestino(leer(), actual(), parametros.get('volver'));
    if (!destino) return; // Sin recorrido: el enlace lleva al destino por defecto del rol.
    evento.preventDefault();
    evento.stopImmediatePropagation();
    guardar(recorrido);
    ir(destino);
}

export function bootNavegacion() {
    if (window.__gymNavegacion) return;
    window.__gymNavegacion = true;
    const anotar = () => guardar(registrar());
    anotar();
    document.addEventListener('livewire:navigated', anotar);
    window.addEventListener('pagehide', anotar);
    window.addEventListener('hashchange', anotar);
    document.addEventListener('mousedown', prepararEnlace, true);
    document.addEventListener('touchstart', prepararEnlace, { capture: true, passive: true });
    document.addEventListener('click', alHacerClic, true);
}
