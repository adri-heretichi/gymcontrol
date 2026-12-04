@php($sesiones = app(\App\Services\SesionOperadorService::class))
{{-- Aviso de cierre por inactividad. El temporizador vive en resources/js/inactividad.js. --}}
<div data-gym-inactividad-aviso
     data-limite="{{ $sesiones->limiteSegundos() }}"
     data-aviso="{{ $sesiones->avisoSegundos() }}"
     data-url-actividad="{{ route('sesion.actividad') }}"
     data-url-inactividad="{{ route('sesion.inactividad') }}"
     data-url-login="{{ route('login') }}"
     class="hidden fixed inset-0 z-[60] flex items-center justify-center bg-slate-900/60 p-4"
     role="alertdialog" aria-modal="true" aria-labelledby="gym-inactividad-titulo" aria-describedby="gym-inactividad-texto">
    <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
        <h2 id="gym-inactividad-titulo" class="text-lg font-black text-slate-900">Tu sesión se va a cerrar por inactividad</h2>
        <p id="gym-inactividad-texto" class="mt-2 text-sm text-slate-600">
            No registramos actividad en los últimos minutos. Si no seguís conectado, la sesión se cierra en
            <strong><span data-gym-inactividad-segundos>{{ $sesiones->avisoSegundos() }}</span> segundos</strong>.
        </p>
        <div class="mt-5 flex justify-end">
            <button type="button" data-gym-seguir-conectado class="btn-primary">Seguir conectado</button>
        </div>
    </div>
</div>
