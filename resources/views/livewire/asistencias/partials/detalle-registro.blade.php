{{-- Resumen de solo lectura del registro seleccionado: socio, clase y fecha. --}}
@if(! empty($detalle))
    <dl class="grid grid-cols-3 gap-x-3 gap-y-1 rounded-xl bg-slate-50 p-3 text-sm dark:bg-slate-800" data-detalle-registro>
        <dt class="font-bold text-slate-500">Registro</dt><dd class="col-span-2 text-slate-900 dark:text-white">{{ $detalle['tipo'] }}</dd>
        <dt class="font-bold text-slate-500">Socio</dt><dd class="col-span-2 text-slate-900 dark:text-white">{{ $detalle['socio'] }}</dd>
        <dt class="font-bold text-slate-500">Fecha</dt><dd class="col-span-2 text-slate-900 dark:text-white">{{ $detalle['fecha'] }}</dd>
        <dt class="font-bold text-slate-500">Clase</dt><dd class="col-span-2 text-slate-900 dark:text-white">{{ $detalle['clase'] }}</dd>
        @isset($detalle['estado'])
            <dt class="font-bold text-slate-500">Estado</dt><dd class="col-span-2 text-slate-900 dark:text-white">{{ $detalle['estado'] }}</dd>
        @endisset
        <dt class="font-bold text-slate-500">Entrada</dt><dd class="col-span-2 text-slate-900 dark:text-white">{{ $detalle['entrada'] }}</dd>
        <dt class="font-bold text-slate-500">Salida</dt><dd class="col-span-2 text-slate-900 dark:text-white">{{ $detalle['salida'] }}</dd>
    </dl>
@endif
