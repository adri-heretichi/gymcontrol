// Cierre de sesión por inactividad (Administración y Recepción).
// Solo la interacción real del operador reinicia el contador: las actualizaciones
// en vivo (Echo, syncGymState, Livewire en segundo plano) no pasan por acá.

export const EVENTOS_DE_INTERACCION = ['mousemove', 'mousedown', 'keydown', 'wheel', 'scroll', 'touchstart', 'click'];
export const CLAVE_COMPARTIDA = 'gym.ultimaInteraccion';

export class InactivityTracker {
    constructor({ limitMs, warnMs, now = () => Date.now() }) {
        if (!(limitMs > 0)) throw new Error('El límite de inactividad tiene que ser positivo.');
        this.limitMs = limitMs;
        this.warnMs = Math.min(Math.max(warnMs ?? 30000, 1000), limitMs - 1000);
        this.now = now;
        this.last = now();
    }
    // Una interacción vista en otra pestaña nunca hace retroceder el contador.
    record(at = this.now()) { if (Number.isFinite(at) && at > this.last) this.last = Math.min(at, this.now()); return this.last; }
    elapsed(at = this.now()) { return Math.max(0, at - this.last); }
    remaining(at = this.now()) { return Math.max(0, this.limitMs - this.elapsed(at)); }
    state(at = this.now()) {
        const elapsed = this.elapsed(at);
        if (elapsed >= this.limitMs) return 'expired';
        if (elapsed >= this.limitMs - this.warnMs) return 'warning';
        return 'active';
    }
}

// Decide si hace falta avisarle al servidor de una interacción (como máximo cada `everyMs`).
export class ActivityReporter {
    constructor({ everyMs = 30000, now = () => Date.now() } = {}) { this.everyMs = everyMs; this.now = now; this.lastSent = 0; this.pending = false; }
    mark() { this.pending = true; }
    shouldSend(at = this.now()) { return this.pending && at - this.lastSent >= this.everyMs; }
    sent(at = this.now()) { this.pending = false; this.lastSent = at; }
}

function csrf() { return document.querySelector('meta[name="csrf-token"]')?.content ?? ''; }

function post(url, extraHeaders = {}) {
    return fetch(url, { method: 'POST', credentials: 'same-origin', keepalive: true, headers: {
        Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf(), ...extraHeaders,
    } });
}

function goToLogin(url) { window.location.assign(url || '/login'); }

function config() {
    const el = document.querySelector('[data-gym-inactividad-aviso]');
    if (!el) return null;
    const limitSeconds = Number(el.dataset.limite);
    if (!Number.isFinite(limitSeconds) || limitSeconds <= 0) return null;
    return {
        limitSeconds,
        warnSeconds: Number(el.dataset.aviso) || 30,
        urls: { actividad: el.dataset.urlActividad, inactividad: el.dataset.urlInactividad, login: el.dataset.urlLogin },
    };
}

let livewireHooked = false;
function hookLivewire() {
    if (livewireHooked || !window.Livewire?.hook) return;
    livewireHooked = true;
    // Si el servidor ya cerró la sesión, cualquier petición de Livewire vuelve al login.
    window.Livewire.hook('request', ({ fail }) => {
        fail(({ status, preventDefault }) => {
            const current = window.__gymInactividad;
            if (status === 401 && current) { preventDefault(); current.close(); }
        });
    });
}

export function startInactividad(settings) {
    const { limitSeconds, warnSeconds, urls } = settings;
    const tracker = new InactivityTracker({ limitMs: limitSeconds * 1000, warnMs: warnSeconds * 1000 });
    const reporter = new ActivityReporter({ everyMs: Math.min(30000, (limitSeconds * 1000) / 4) });
    let closing = false;

    const modal = () => document.querySelector('[data-gym-inactividad-aviso]');
    const showWarning = show => { const el = modal(); if (el) el.classList.toggle('hidden', !show); };
    const warningVisible = () => !(modal()?.classList.contains('hidden') ?? true);
    const share = at => { try { localStorage.setItem(CLAVE_COMPARTIDA, String(at)); } catch { /* modo privado */ } };
    const close = () => { closing = true; goToLogin(urls.login); };

    const report = (force = false) => {
        if (closing || !urls.actividad || (!force && !reporter.shouldSend())) return;
        reporter.sent();
        post(urls.actividad, { 'X-Gym-Interaccion': '1' })
            .then(response => { if (response.status === 401) close(); })
            .catch(() => {});
    };
    const interact = () => {
        if (closing || warningVisible()) return; // Con el aviso abierto solo cuenta «Seguir conectado».
        share(tracker.record());
        reporter.mark();
        report();
    };
    const keepAlive = () => {
        if (closing) return;
        share(tracker.record());
        reporter.mark();
        showWarning(false);
        report(true);
    };
    const expire = () => {
        if (closing) return;
        closing = true;
        const finish = body => goToLogin(body?.redirect || urls.login);
        if (!urls.inactividad) return finish();
        post(urls.inactividad).then(r => r.json().catch(() => null)).then(finish).catch(() => finish());
    };
    const tick = () => {
        const state = tracker.state();
        const seconds = Math.ceil(tracker.remaining() / 1000);
        document.querySelectorAll('[data-gym-inactividad-segundos]').forEach(el => { el.textContent = String(seconds); });
        if (state === 'expired') expire();
        else showWarning(state === 'warning');
    };
    const onStorage = event => {
        if (event.key === CLAVE_COMPARTIDA && tracker.state() !== 'expired') {
            tracker.record(Number(event.newValue));
            if (tracker.state() === 'active') showWarning(false);
        }
    };
    const onClick = event => { if (event.target.closest?.('[data-gym-seguir-conectado]')) keepAlive(); };

    EVENTOS_DE_INTERACCION.forEach(type => window.addEventListener(type, interact, { capture: true, passive: true }));
    window.addEventListener('storage', onStorage);
    document.addEventListener('click', onClick);
    const timer = setInterval(tick, 1000);

    return { tracker, reporter, keepAlive, close, destroy() {
        clearInterval(timer);
        EVENTOS_DE_INTERACCION.forEach(type => window.removeEventListener(type, interact, { capture: true }));
        window.removeEventListener('storage', onStorage);
        document.removeEventListener('click', onClick);
    } };
}

// Arranca o detiene el control según la página actual tenga sesión de operador (también con wire:navigate).
export function bootInactividad() {
    const settings = config();
    if (!settings) { window.__gymInactividad?.destroy(); window.__gymInactividad = null; return; }
    hookLivewire();
    if (!window.__gymInactividad) window.__gymInactividad = startInactividad(settings);
}

if (typeof document !== 'undefined') {
    document.addEventListener('livewire:init', hookLivewire);
    document.addEventListener('livewire:navigated', bootInactividad);
}
