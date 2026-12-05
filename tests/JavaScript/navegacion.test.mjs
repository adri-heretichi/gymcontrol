import test from 'node:test';
import assert from 'node:assert/strict';

globalThis.window = { location: { origin: 'http://gym.test' } };
const { destinoSeguro, registrar, elegirDestino, conVolver } = await import('../../resources/js/navegacion.js');
const O = 'http://gym.test';

test('el destino explícito solo acepta rutas internas válidas', () => {
    assert.equal(destinoSeguro('/dashboard#decisiones-medicas', O), '/dashboard#decisiones-medicas');
    assert.equal(destinoSeguro('/asistencias?periodo=dia&dia=2026-12-05', O), '/asistencias?periodo=dia&dia=2026-12-05');
    for (const malo of ['//otro.com', 'https://otro.com', '/login', '/livewire/update', 'javascript:alert(1)', '/\\otro', '', null]) {
        assert.equal(destinoSeguro(malo, O), null, String(malo));
    }
});

test('un cambio de filtro reemplaza la pantalla y volver atrás recorta el recorrido', () => {
    let r = registrar([], '/dashboard');
    r = registrar(r, '/socios?buscar=ana');
    r = registrar(r, '/socios?buscar=ana&page=2');
    r = registrar(r, '/socios/4');
    r = registrar(r, '/socios/4/editar');
    r = registrar(r, '/socios/4');
    assert.deepEqual(r, ['/dashboard', '/socios?buscar=ana&page=2', '/socios/4']);
});

test('volver salta formularios y conserva búsqueda, filtros y página', () => {
    const { destino, recorrido } = elegirDestino(['/dashboard', '/socios?buscar=ana&page=2', '/socios/crear', '/socios/9'], '/socios/9', null);
    assert.equal(destino, '/socios?buscar=ana&page=2');
    assert.deepEqual(recorrido, ['/dashboard', '/socios?buscar=ana&page=2']);
});

test('sin recorrido (enlace directo) se usa el destino por defecto del enlace', () => {
    assert.equal(elegirDestino([], '/socios/9', null).destino, null);
    assert.equal(elegirDestino(['/socios/9'], '/socios/9', null).destino, null);
});

test('el parámetro volver tiene prioridad, por ejemplo para regresar al bloque del panel', () => {
    assert.equal(elegirDestino(['/socios'], '/socios/9', '/dashboard#decisiones-medicas').destino, '/dashboard#decisiones-medicas');
    assert.equal(elegirDestino(['/socios'], '/socios/9', 'https://otro.com').destino, '/socios');
});

test('los enlaces a formularios llevan la pantalla de origen', () => {
    assert.equal(conVolver('/pagos/crear', '/pagos?estado=activo&page=3', O), '/pagos/crear?volver=%2Fpagos%3Festado%3Dactivo%26page%3D3');
    assert.equal(conVolver('/socios/9', '/socios', O), null);
    assert.equal(conVolver('/pagos/crear?volver=%2Fx', '/pagos', O), null);
    assert.equal(conVolver('https://otro.com/crear', '/pagos', O), null);
});
