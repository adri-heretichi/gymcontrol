{{-- «Volver al panel» en la pantalla principal de cada módulo (Administración y Recepción). --}}
@php
    $principales = ['socios.index', 'inscripciones.index', 'membresias.index', 'disciplinas.index', 'grupos.index',
        'aptos-fisicos.index', 'pagos.index', 'control-acceso', 'asistencias.index',
        'auditoria.index', 'operadores.index', 'profile'];
@endphp
@if(request()->routeIs(...$principales))
    <div class="mx-auto max-w-7xl px-4 pt-4 sm:px-6 lg:px-8">
        <a href="{{ route('dashboard') }}" wire:navigate data-gym-volver-panel
            class="inline-flex items-center gap-1 text-sm font-bold text-indigo-700 hover:text-indigo-900 dark:text-indigo-300">
            <span aria-hidden="true">←</span>
            {{ auth()->user()?->esDuena() ? 'Volver al Panel administrativo' : 'Volver al Panel de recepción' }}
        </a>
    </div>
@endif
