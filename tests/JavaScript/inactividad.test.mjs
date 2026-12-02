import test from 'node:test';
import assert from 'node:assert/strict';
import { InactivityTracker, ActivityReporter, EVENTOS_DE_INTERACCION } from '../../resources/js/inactividad.js';

const reloj = (inicio = 0) => { const c = { t: inicio, now: () => c.t }; return c; };
const tresMinutos = 180000;

test('a los 2:30 sin interacción aparece el aviso y a los 3:00 vence', () => {
    const c = reloj();
    const t = new InactivityTracker({ limitMs: tresMinutos, warnMs: 30000, now: c.now });
    c.t = 149999; assert.equal(t.state(), 'active');
    c.t = 150000; assert.equal(t.state(), 'warning');
    assert.equal(t.remaining(), 30000);
    c.t = 180000; assert.equal(t.state(), 'expired');
});

test('la interacción real reinicia el contador', () => {
    const c = reloj();
    const t = new InactivityTracker({ limitMs: tresMinutos, warnMs: 30000, now: c.now });
    c.t = 170000; t.record();
    c.t = 300000; assert.equal(t.state(), 'active');
    assert.equal(t.remaining(), 50000);
});

test('una interacción vieja o futura de otra pestaña no hace retroceder ni adelantar el contador', () => {
    const c = reloj(1000);
    const t = new InactivityTracker({ limitMs: tresMinutos, warnMs: 30000, now: c.now });
    c.t = 100000; t.record();
    t.record(50000);
    assert.equal(t.last, 100000);
    t.record(10_000_000);
    assert.equal(t.last, 100000, 'una marca futura se recorta al momento actual');
    t.record(Number.NaN);
    assert.equal(t.last, 100000);
});

test('solo se consideran eventos de interacción del operador', () => {
    assert.deepEqual([...EVENTOS_DE_INTERACCION].sort(), ['click', 'keydown', 'mousedown', 'mousemove', 'scroll', 'touchstart', 'wheel']);
});

test('el aviso al servidor se limita a uno cada 30 segundos y solo si hubo interacción', () => {
    const c = reloj(100000);
    const r = new ActivityReporter({ everyMs: 30000, now: c.now });
    assert.equal(r.shouldSend(), false);
    r.mark(); assert.equal(r.shouldSend(), true); r.sent();
    c.t += 10000; r.mark(); assert.equal(r.shouldSend(), false);
    c.t += 20000; assert.equal(r.shouldSend(), true);
});

test('el límite tiene que ser positivo', () => {
    assert.throws(() => new InactivityTracker({ limitMs: 0, warnMs: 0 }));
});
