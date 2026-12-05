{{-- Confirmación de un guardado que volvió a la pantalla de origen. --}}
@if(session()->has('gym_confirmacion'))
    <div class="mx-auto max-w-7xl px-4 pt-4 sm:px-6 lg:px-8" x-data="{ visible: true }" x-show="visible" role="status" data-gym-confirmacion>
        <div class="flex items-start justify-between gap-4 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200">
            <span>{{ session('gym_confirmacion') }}</span>
            <button type="button" class="shrink-0 font-bold" @click="visible = false" aria-label="Cerrar confirmación">Cerrar</button>
        </div>
    </div>
@endif
