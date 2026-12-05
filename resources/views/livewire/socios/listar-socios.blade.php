<div data-gym-sync="members groups payments medical access requests clock permissions" class="py-12 bg-slate-50 dark:bg-slate-900 min-h-screen">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
        
        <!-- Mensajes Flash de Retroalimentación -->
        @if (session()->has('message'))
            <div class="mb-6 p-4 bg-emerald-50 dark:bg-emerald-950/30 border-l-4 border-emerald-500 text-emerald-700 dark:text-emerald-300 rounded-r-xl font-bold text-sm shadow-md animate-pulse">
                {{ session('message') }}
            </div>
        @endif
        @if (session()->has('error'))
            <div class="mb-6 p-4 bg-rose-50 dark:bg-rose-950/30 border-l-4 border-rose-500 text-rose-700 dark:text-rose-300 rounded-r-xl font-bold text-sm shadow-md">
                {{ session('error') }}
            </div>
        @endif

        <div class="main-card">
            <!-- Encabezado y Botón de Alta Superior -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between pb-6 border-b border-slate-200 dark:border-slate-800 gap-4 mb-6">
                <div>
                    <h2 class="text-3xl font-black text-slate-900 dark:text-white tracking-tight">Listado de Socios</h2>
                    <p class="text-sm text-slate-500 dark:text-slate-300 mt-1 font-semibold">Administración, estado y control de accesos de socios</p>
                </div>
                @can('create', \App\Models\Socio::class)
                    <div class="flex-shrink-0">
                        <a href="{{ route('socios.create') }}" class="btn-primary">
                            <svg class="w-4 h-4 mr-2 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h.01M9 21h6a2 2 0 002-2V5a2 2 0 00-2-2H9a2 2 0 00-2 2v14a2 2 0 002 2zm3-3h.01M9 17h.01M9 13h.01M12 13h.01M15 13h.01M9 9h.01M12 9h.01M15 9h.01"></path>
                            </svg>
                            Registrar Socio
                        </a>
                    </div>
                @endcan
            </div>

            <!-- Barra de Búsqueda y Resultados -->
            <div class="filters-container !shadow-none !p-0 !border-0 mb-6">
                <div class="max-w-md flex flex-col gap-1">
                    <label for="buscar" class="form-label">Buscador en tiempo real</label>
                    <input 
                        wire:model.live="buscar" 
                        type="text" 
                        id="buscar"
                        placeholder="Buscar por DNI, Nombre, Celular, Correo o Token..." 
                        class="form-input"
                    />
                    <span class="text-xs text-slate-400 dark:text-slate-300 pl-1 mt-1 font-semibold">
                        Se encontraron {{ $socios->total() }} socios.
                    </span>
                </div>
                <div class="mt-3 max-w-xs flex flex-col gap-1">
                    <label for="orden" class="form-label">Ordenar por</label>
                    <select id="orden" wire:model.live="orden" class="form-input">
                        <option value="recientes">Alta más reciente</option>
                        <option value="alfabetico">Apellido y nombre (A–Z)</option>
                    </select>
                </div>
            </div>

            <ul class="divide-y divide-slate-200 dark:divide-slate-700">
                @forelse($socios as $socio)
                    <li wire:key="socio-{{ $socio->id }}" class="grid min-w-0 gap-3 py-4 sm:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)_auto] sm:items-start sm:gap-4">
                        <div class="min-w-0 break-words">
                            <p class="font-bold text-slate-900 dark:text-white">{{ $socio->apellido }}, {{ $socio->nombre }}</p>
                            @foreach($novedades[$socio->id] as $novedad)
                                <p class="mt-1 text-xs font-semibold text-indigo-700 dark:text-indigo-300">{{ $novedad }}</p>
                            @endforeach
                        </div>
                        <p class="text-sm text-slate-700 dark:text-slate-300">DNI {{ $socio->dni }}</p>
                        <div class="flex flex-wrap gap-1">
                            <span class="{{ $socio->estado === 'activo' ? 'badge-success' : 'badge-danger' }}">
                                {{ ucfirst($socio->estado) }}
                            </span>
                            @if($socio->estado === 'activo')
                                <span class="badge-info whitespace-normal">{{ $estadosAcceso[$socio->id] }}</span>
                            @endif
                        </div>
                        <div class="flex flex-wrap items-start gap-2">
                            <a href="{{ route('socios.show', $socio) }}" wire:navigate class="btn-action-view">Ver ficha</a>
                            @can('update', $socio)
                                <details>
                                    <summary class="cursor-pointer rounded px-2 py-1 text-sm font-semibold text-indigo-700 dark:text-indigo-300">Acciones</summary>
                                    <div class="mt-1 grid gap-1">
                                        <a href="{{ route('socios.edit', $socio) }}" wire:navigate class="btn-action-edit">Editar</a>
                                        <button type="button" wire:click="alternarEstado({{ $socio->id }})"
                                            wire:confirm="¿Confirmás el cambio de estado de este socio?"
                                            class="{{ $socio->estado === 'activo' ? 'btn-action-danger' : 'btn-action-success' }}">
                                            {{ $socio->estado === 'activo' ? 'Desactivar' : 'Activar' }}
                                        </button>
                                    </div>
                                </details>
                            @endcan
                        </div>
                    </li>
                @empty
                    <li class="px-4 py-8 text-center text-slate-600 dark:text-slate-300">No se encontraron socios que coincidan con la búsqueda.</li>
                @endforelse
            </ul>

            <!-- Paginación -->
            <div class="mt-6">
                {{ $socios->links() }}
            </div>
        </div>
    </div>
</div>
