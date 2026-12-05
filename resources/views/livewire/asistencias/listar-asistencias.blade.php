<div data-gym-sync="access members groups requests clock permissions" class="py-12 bg-slate-50 dark:bg-slate-900 min-h-screen">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">

        @if (session()->has('message'))
            <div class="mb-6 p-4 bg-emerald-50 dark:bg-emerald-950/30 border-l-4 border-emerald-500 text-emerald-700 dark:text-emerald-300 rounded-r-xl font-bold text-sm shadow-md" role="status">
                {{ session('message') }}
            </div>
        @endif
        @if (session()->has('error'))
            <div class="mb-6 p-4 bg-rose-50 dark:bg-rose-950/30 border-l-4 border-rose-500 text-rose-700 dark:text-rose-300 rounded-r-xl font-bold text-sm" role="alert">
                {{ session('error') }}
            </div>
        @endif

        <!-- Encabezado -->
        <div class="pb-6 border-b border-slate-200 dark:border-slate-800 mb-8 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <h2 class="text-3xl font-black text-slate-900 dark:text-white tracking-tight">Historial de Asistencias</h2>
                <p class="text-sm text-slate-500 dark:text-slate-300 mt-1 font-semibold">Ingresos, salidas y asistencia a clases registrados al confirmar el acceso por QR o PIN.</p>
            </div>
            <div class="flex-shrink-0">
                @if($errorFiltro)
                    <span class="btn-primary opacity-50 cursor-not-allowed" aria-disabled="true">Exportar PDF</span>
                @else
                    <a href="{{ route('reportes.asistencias', $filtroAplicado->aParametros()) }}" target="_blank" rel="noopener" class="btn-primary" id="exportar-pdf">
                        <svg class="w-4 h-4 mr-2 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                        </svg>
                        Exportar PDF
                    </a>
                @endif
            </div>
        </div>

        <!-- Banner del Clima (Open-Meteo) -->
        @if ($climaCargado)
            <div class="mb-8 p-5 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-sm">
                <div class="flex items-center gap-4">
                    <div class="w-12 h-12 rounded-2xl bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-100 dark:border-indigo-900/50 flex items-center justify-center text-3xl shadow-inner">
                        {{ $iconoClima }}
                    </div>
                    <div>
                        <h4 class="text-base font-extrabold text-slate-950 dark:text-white">Clima actual en Formosa</h4>
                        <p class="text-xs text-slate-500 dark:text-slate-400 font-semibold mt-0.5">{{ $descripcionClima }}</p>
                    </div>
                </div>
                <div class="flex items-center gap-6 sm:gap-8 border-t sm:border-t-0 border-slate-100 dark:border-slate-800 pt-3 sm:pt-0">
                    <div>
                        <span class="block text-2xs font-extrabold text-slate-400 dark:text-slate-500 uppercase tracking-widest">Temperatura</span>
                        <span class="text-lg font-black text-slate-900 dark:text-white mt-0.5 block">{{ $temperatura }} °C</span>
                    </div>
                    <div class="border-l border-slate-150 dark:border-slate-800 pl-6 sm:pl-8">
                        <span class="block text-2xs font-extrabold text-slate-400 dark:text-slate-500 uppercase tracking-widest">Humedad</span>
                        <span class="text-lg font-black text-slate-900 dark:text-white mt-0.5 block">{{ $humedad }} %</span>
                    </div>
                    <div class="border-l border-slate-150 dark:border-slate-800 pl-6 sm:pl-8">
                        <span class="block text-2xs font-extrabold text-slate-400 dark:text-slate-500 uppercase tracking-widest">Viento</span>
                        <span class="text-lg font-black text-slate-900 dark:text-white mt-0.5 block">{{ $viento }} km/h</span>
                    </div>
                </div>
            </div>
        @endif

        <!-- Filtros combinables (los mismos que usa el PDF) -->
        <div class="filters-container">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div>
                    <label for="periodo" class="form-label">Período</label>
                    <select id="periodo" wire:model.live="periodo" class="form-input">
                        <option value="dia">Un día</option>
                        <option value="mes">Un mes</option>
                        <option value="rango">Rango de fechas</option>
                    </select>
                </div>
                @if($periodo === 'dia')
                    <div>
                        <label for="dia" class="form-label">Día</label>
                        <input type="date" id="dia" wire:model.live="dia" class="form-input" />
                    </div>
                @elseif($periodo === 'mes')
                    <div>
                        <label for="mes" class="form-label">Mes</label>
                        <input type="month" id="mes" wire:model.live="mes" class="form-input" />
                    </div>
                @else
                    <div>
                        <label for="fechaDesde" class="form-label">Fecha desde</label>
                        <input type="date" id="fechaDesde" wire:model.live="fechaDesde" class="form-input" />
                    </div>
                    <div>
                        <label for="fechaHasta" class="form-label">Fecha hasta</label>
                        <input type="date" id="fechaHasta" wire:model.live="fechaHasta" class="form-input" />
                    </div>
                @endif
                <div>
                    <label for="search" class="form-label">Socio (opcional)</label>
                    <input type="text" id="search" wire:model.live.debounce.300ms="search" placeholder="Nombre, apellido o DNI" class="form-input" />
                </div>

                <div>
                    <label for="disciplina" class="form-label">Disciplina</label>
                    <select id="disciplina" wire:model.live="disciplina" class="form-input">
                        <option value="">Todas</option>
                        @foreach($disciplinas as $item)
                            <option value="{{ $item->id }}">{{ $item->nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="grupo" class="form-label">Grupo</label>
                    <select id="grupo" wire:model.live="grupo" class="form-input">
                        <option value="">Todos</option>
                        @foreach($gruposFiltro as $item)
                            <option value="{{ $item->id }}">{{ $disciplina === '' ? ($item->disciplina?->nombre.' · ') : '' }}{{ $item->nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="franja" class="form-label">Día y horario de clase</label>
                    <select id="franja" wire:model.live="franja" class="form-input">
                        <option value="">Todos</option>
                        @foreach($opcionesFranja as $clave => $etiqueta)
                            <option value="{{ $clave }}">{{ $etiqueta }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="estadoClase" class="form-label">Estado de asistencia</label>
                    <select id="estadoClase" wire:model.live="estadoClase" class="form-input">
                        <option value="todos">Todos</option>
                        <option value="puntual">Presente · puntual</option>
                        <option value="tarde">Presente · tarde</option>
                        <option value="pendiente">Presente · tardanza sin determinar</option>
                        <option value="ausencia_confirmada">Ausencia confirmada</option>
                    </select>
                </div>
                <div>
                    <label for="estado" class="form-label">Permanencia</label>
                    <select id="estado" wire:model.live="estado" class="form-input">
                        <option value="todos">Todas</option>
                        <option value="en_sala">En sala</option>
                        <option value="finalizados">Completadas</option>
                    </select>
                </div>
                <div class="flex items-end">
                    <button type="button" wire:click="limpiarFiltros" class="btn-secondary">Limpiar filtros</button>
                </div>
            </div>
            @if($errorFiltro)
                <p class="mt-3 text-sm font-bold text-rose-600" role="alert">{{ $errorFiltro }}</p>
            @endif
        </div>

        <!-- Resumen del período filtrado -->
        @if($resumen)
            <section class="mb-8 rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900" aria-labelledby="titulo-resumen">
                <h3 id="titulo-resumen" class="text-lg font-black text-slate-900 dark:text-white">Resumen · {{ $filtroAplicado->descripcionPeriodo() }}</h3>
                <div class="mt-4 grid grid-cols-2 gap-4 md:grid-cols-4">
                    <div class="rounded-xl bg-slate-50 p-4 dark:bg-slate-800">
                        <span class="block text-xs font-bold uppercase text-slate-500">Asistencias</span>
                        <span class="text-2xl font-black text-slate-900 dark:text-white" data-total="asistencias">{{ $resumen['total']['asistencias'] }}</span>
                    </div>
                    <div class="rounded-xl bg-slate-50 p-4 dark:bg-slate-800">
                        <span class="block text-xs font-bold uppercase text-slate-500">Socios distintos</span>
                        <span class="text-2xl font-black text-slate-900 dark:text-white" data-total="socios">{{ $resumen['total']['socios'] }}</span>
                    </div>
                    @if($resumen['cupo'])
                        <div class="rounded-xl bg-indigo-50 p-4 dark:bg-indigo-950/40">
                            <span class="block text-xs font-bold uppercase text-slate-500">Cupo del grupo</span>
                            <span class="text-2xl font-black text-slate-900 dark:text-white" data-total="cupo">{{ $resumen['cupo']['inscriptos'] }}/{{ $resumen['cupo']['cupo'] }}</span>
                            <span class="block text-xs text-slate-500">Inscripciones confirmadas · {{ $resumen['cupo']['grupo'] }}</span>
                        </div>
                        <div class="rounded-xl bg-emerald-50 p-4 dark:bg-emerald-950/40">
                            <span class="block text-xs font-bold uppercase text-slate-500">Presentes en {{ $resumen['cupo']['clases'] === 1 ? 'la clase' : 'las clases' }}</span>
                            <span class="text-2xl font-black text-slate-900 dark:text-white" data-total="presentes">{{ $resumen['cupo']['presentes'] }}</span>
                            <span class="block text-xs text-slate-500">{{ $resumen['cupo']['clases'] }} {{ $resumen['cupo']['clases'] === 1 ? 'clase' : 'clases' }} en el período</span>
                        </div>
                    @endif
                </div>

                <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <div>
                        <h4 class="font-bold text-slate-800 dark:text-white">Totales diarios</h4>
                        <table class="custom-table mt-2">
                            <thead><tr class="custom-table-head"><th class="custom-table-th">Día</th><th class="custom-table-th">Asistencias</th><th class="custom-table-th">Socios</th></tr></thead>
                            <tbody>
                                @forelse($resumen['por_dia'] as $fila)
                                    <tr class="custom-table-row"><td class="custom-table-td">{{ $fila['fecha']->format('d/m/Y') }}</td><td class="custom-table-td">{{ $fila['asistencias'] }}</td><td class="custom-table-td">{{ $fila['socios'] }}</td></tr>
                                @empty
                                    <tr><td colspan="3" class="custom-table-td text-center text-slate-400">Sin asistencias en el período.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div>
                        <h4 class="font-bold text-slate-800 dark:text-white">Totales mensuales</h4>
                        <table class="custom-table mt-2">
                            <thead><tr class="custom-table-head"><th class="custom-table-th">Mes</th><th class="custom-table-th">Asistencias</th><th class="custom-table-th">Socios</th></tr></thead>
                            <tbody>
                                @forelse($resumen['por_mes'] as $fila)
                                    <tr class="custom-table-row"><td class="custom-table-td">{{ $fila['mes']->format('m/Y') }}</td><td class="custom-table-td">{{ $fila['asistencias'] }}</td><td class="custom-table-td">{{ $fila['socios'] }}</td></tr>
                                @empty
                                    <tr><td colspan="3" class="custom-table-td text-center text-slate-400">Sin asistencias en el período.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div>
                        <h4 class="font-bold text-slate-800 dark:text-white">Por disciplina, grupo y horario</h4>
                        <table class="custom-table mt-2">
                            <thead><tr class="custom-table-head"><th class="custom-table-th">Clase</th><th class="custom-table-th">Asist.</th><th class="custom-table-th">Socios</th></tr></thead>
                            <tbody>
                                @forelse($resumen['desglose'] as $nombreDisciplina => $bloque)
                                    <tr class="custom-table-row bg-slate-50 dark:bg-slate-800"><td class="custom-table-td font-bold">{{ $nombreDisciplina }}</td><td class="custom-table-td font-bold">{{ $bloque['total']['asistencias'] }}</td><td class="custom-table-td font-bold">{{ $bloque['total']['socios'] }}</td></tr>
                                    @foreach($bloque['grupos'] as $fila)
                                        <tr class="custom-table-row"><td class="custom-table-td pl-6">{{ $fila['grupo'] }} · {{ $fila['horario'] }}</td><td class="custom-table-td">{{ $fila['asistencias'] }}</td><td class="custom-table-td">{{ $fila['socios'] }}</td></tr>
                                    @endforeach
                                @empty
                                    <tr><td colspan="3" class="custom-table-td text-center text-slate-400">Sin asistencias a clases en el período.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        @endif

        <section class="space-y-6">
            @if(auth()->user()->esDuena())
                <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                    <h4 class="font-bold text-slate-800 dark:text-white">Confirmar ausencias de una clase finalizada hoy</h4>
                    <p class="mt-1 text-sm text-slate-500">La selección siempre corresponde a un grupo y horario concretos; no se procesan fechas históricas.</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach($gruposActivos as $grupoActivo)
                            @foreach($grupoActivo->horarios as $horario)
                                <button type="button"
                                        wire:click="confirmarAusencias({{ $grupoActivo->id }}, '{{ $horario->hora_inicio }}')"
                                        wire:loading.attr="disabled"
                                        class="rounded-lg border border-amber-300 px-3 py-2 text-sm font-bold text-amber-800 dark:border-amber-800 dark:text-amber-200">
                                    {{ $grupoActivo->nombre }} · {{ $horario->dia_semana }} {{ substr($horario->hora_inicio, 0, 5) }}
                                </button>
                            @endforeach
                        @endforeach
                    </div>
                    @error('fecha') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
                    @error('grupo') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
                </div>
            @endif

            <div class="rounded-2xl border border-indigo-200 bg-indigo-50 p-5 dark:border-indigo-900 dark:bg-indigo-950/30">
                <h3 class="text-lg font-black text-slate-900 dark:text-white">Permanencias abiertas</h3>
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">La asistencia a la clase se registra sola al confirmar el ingreso por QR o PIN. El registro manual queda solo para ingresos sin clase vinculada.</p>
                @if($mensajeClase)
                    <p class="mt-3 font-bold text-emerald-700 dark:text-emerald-300" role="status">{{ $mensajeClase }}</p>
                @endif
                @error('grupoClaseSeleccionado') <p class="mt-2 text-sm font-semibold text-rose-600">{{ $message }}</p> @enderror
                <div class="mt-4 space-y-3">
                    @forelse($permanenciasAbiertas as $permanencia)
                        <div class="rounded-xl bg-white p-4 dark:bg-slate-900">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-bold text-slate-900 dark:text-white">
                                    {{ $permanencia->socio->nombre }} {{ $permanencia->socio->apellido }}
                                </span>
                                <span class="text-sm text-slate-500">
                                    Ingreso {{ $permanencia->fecha->format('d/m/Y') }} {{ $permanencia->hora_ingreso }}
                                </span>
                            </div>
                            <div class="mt-3 flex flex-wrap gap-2">
                                @foreach($permanencia->asistenciasClases as $claseVinculada)
                                    <span class="badge-success">Asistencia registrada · {{ $claseVinculada->grupo?->disciplina?->nombre }} · {{ $claseVinculada->grupo?->nombre }}</span>
                                @endforeach
                                {{-- Solo grupos sin marca en esta permanencia (por ejemplo, una segunda clase). --}}
                                @foreach($permanencia->socio->inscripciones->where('estado', 'aprobada') as $inscripcion)
                                    @if($inscripcion->grupo && $inscripcion->grupo->estado === 'activo' && ! $permanencia->asistenciasClases->contains('grupo_id', $inscripcion->grupo->id))
                                        <button type="button"
                                                wire:click="marcarAsistenciaClase({{ $permanencia->id }}, {{ $inscripcion->grupo->id }})"
                                                wire:loading.attr="disabled"
                                                class="rounded-lg bg-indigo-600 px-3 py-2 text-sm font-bold text-white disabled:opacity-50">
                                            Registrar {{ $inscripcion->grupo->disciplina?->nombre }} · {{ $inscripcion->grupo->nombre }}
                                        </button>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">No hay permanencias abiertas.</p>
                    @endforelse
                </div>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <h3 class="text-lg font-black text-slate-900 dark:text-white">Asistencias por clase <span class="text-sm font-semibold text-slate-500">({{ $asistenciasClases->total() }})</span></h3>
                <div class="mt-4 overflow-x-auto">
                    <table class="custom-table" id="tabla-asistencias-clase">
                        <thead><tr class="custom-table-head">
                            <th class="custom-table-th">Fecha</th>
                            <th class="custom-table-th">Socio</th>
                            <th class="custom-table-th">Disciplina · Grupo</th>
                            <th class="custom-table-th">Horario</th>
                            <th class="custom-table-th">Estado</th>
                            <th class="custom-table-th">Entrada</th>
                            <th class="custom-table-th">Salida</th>
                            <th class="custom-table-th">Acciones</th>
                        </tr></thead>
                        <tbody>
                            @forelse($asistenciasClases as $clase)
                                @php($fisica = $clase->asistenciaFisica)
                                <tr class="custom-table-row" wire:key="clase-{{ $clase->id }}">
                                    <td class="custom-table-td">{{ $clase->fecha->format('d/m/Y') }}</td>
                                    <td class="custom-table-td">{{ $clase->socio->nombre }} {{ $clase->socio->apellido }}</td>
                                    <td class="custom-table-td">{{ $clase->grupo?->disciplina?->nombre }} · {{ $clase->grupo?->nombre ?? 'Grupo no registrado' }}</td>
                                    <td class="custom-table-td">{{ $filtroAplicado->etiquetaHorarioDeMarca($clase) }}</td>
                                    <td class="custom-table-td">{{ \App\Support\FiltroAsistencias::etiquetaEstado($clase->estado) }}{{ $clase->hora_marcado ? ' · '.substr($clase->hora_marcado, 0, 5) : '' }}</td>
                                    <td class="custom-table-td">{{ $fisica ? substr($fisica->hora_ingreso, 0, 5) : '—' }}</td>
                                    <td class="custom-table-td">
                                        @if(! $fisica)
                                            —
                                        @elseif($fisica->cierre_automatico_at)
                                            <span class="text-xs">Cierre automático · salida no registrada</span>
                                        @elseif($fisica->hora_salida)
                                            {{ substr($fisica->hora_salida, 0, 5) }} · {{ $fisica->permanencia_formateada }}
                                        @else
                                            <span class="badge-success">En sala</span>
                                        @endif
                                    </td>
                                    <td class="custom-table-td">
                                        @if(auth()->user()->esDuena())
                                            <button type="button" wire:click="editarAsistenciaClase({{ $clase->id }})" class="btn-action-edit">Corregir</button>
                                        @else
                                            <button type="button" wire:click="prepararSolicitudCorreccion('clase', {{ $clase->id }})" class="btn-action-edit">Solicitar corrección</button>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="custom-table-td text-center">No hay asistencias por clase para los filtros aplicados.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="mt-4">{{ $asistenciasClases->links() }}</div>
            </div>

            @if($mensajeCorreccion)
                <p class="font-bold text-emerald-700 dark:text-emerald-300" role="status">{{ $mensajeCorreccion }}</p>
            @endif
        </section>

        <!-- Historial general de ingresos -->
        <h3 class="mt-8 mb-3 text-lg font-black text-slate-900 dark:text-white">Historial general de ingresos <span class="text-sm font-semibold text-slate-500">({{ $asistencias->total() }})</span></h3>
        <div class="table-container">
            <table class="custom-table" id="tabla-historial">
                <thead>
                    <tr class="custom-table-head">
                        <th class="custom-table-th">Socio</th>
                        <th class="custom-table-th">Fecha</th>
                        <th class="custom-table-th">Clase</th>
                        <th class="custom-table-th">Hora Ingreso</th>
                        <th class="custom-table-th">Salida</th>
                        <th class="custom-table-th">Permanencia</th>
                        <th class="custom-table-th text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse($asistencias as $asistencia)
                        <tr class="custom-table-row" wire:key="permanencia-{{ $asistencia->id }}">
                            <td class="custom-table-td">
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 rounded-full bg-indigo-50 dark:bg-indigo-950/50 border border-indigo-100 dark:border-indigo-900 flex items-center justify-center text-xs font-black text-indigo-600 dark:text-indigo-400">
                                        {{ mb_strtoupper(mb_substr($asistencia->socio->nombre, 0, 1) . mb_substr($asistencia->socio->apellido, 0, 1)) }}
                                    </div>
                                    <div>
                                        <a href="{{ route('socios.show', $asistencia->socio->id) }}" class="text-sm font-extrabold text-slate-950 dark:text-white hover:text-indigo-600 dark:hover:text-indigo-400 hover:underline leading-tight">
                                            {{ $asistencia->socio->nombre }} {{ $asistencia->socio->apellido }}
                                        </a>
                                        <span class="block text-2xs font-semibold text-slate-500 dark:text-slate-300 mt-0.5">DNI: {{ $asistencia->socio->dni }}</span>
                                    </div>
                                </div>
                            </td>
                            <td class="custom-table-td">{{ $asistencia->fecha->format('d/m/Y') }}</td>
                            <td class="custom-table-td">
                                @forelse($asistencia->asistenciasClases as $clase)
                                    <span class="block text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $clase->grupo?->disciplina?->nombre }} · {{ $clase->grupo?->nombre ?? 'Grupo no registrado' }}</span>
                                    <span class="block text-2xs text-slate-500">{{ $filtroAplicado->etiquetaHorarioDeMarca($clase) }} · {{ \App\Support\FiltroAsistencias::etiquetaEstado($clase->estado) }}</span>
                                @empty
                                    <span class="text-xs text-slate-400">Grupo no registrado</span>
                                @endforelse
                            </td>
                            <td class="custom-table-td">{{ \Carbon\Carbon::parse($asistencia->hora_ingreso)->format('H:i:s') }}</td>
                            <td class="custom-table-td">
                                @if($asistencia->cierre_automatico_at)
                                    {{ $asistencia->salida_mostrada }}
                                @elseif($asistencia->hora_salida)
                                    {{ $asistencia->fecha_salida?->format('d/m/Y') ?? $asistencia->fecha->format('d/m/Y') }}
                                    {{ \Carbon\Carbon::parse($asistencia->hora_salida)->format('H:i:s') }}
                                @else
                                    <span class="badge-success">En sala</span>
                                @endif
                            </td>
                            <td class="custom-table-td">
                                <span class="text-xs font-bold {{ $asistencia->estaAbierta() ? 'text-indigo-600 dark:text-indigo-400' : 'text-slate-500 dark:text-slate-400' }}">
                                    {{ $asistencia->permanencia_formateada }}
                                </span>
                            </td>
                            <td class="custom-table-td text-right">
                                @if(auth()->user()->esDuena())
                                    <button type="button" wire:click="edit({{ $asistencia->id }})" class="btn-action-edit">Corregir</button>
                                @else
                                    <button type="button" wire:click="prepararSolicitudCorreccion('permanencia', {{ $asistencia->id }})" class="btn-action-edit">Solicitar corrección</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center text-slate-400 dark:text-slate-500 italic">
                                <p class="text-xs font-semibold">No se encontraron registros de asistencias para los filtros aplicados.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            <div class="px-6 py-4 bg-slate-50/75 dark:bg-slate-900/50 border-t border-slate-100 dark:border-slate-800">
                {{ $asistencias->links() }}
            </div>
        </div>

        <!-- Corrección de un ingreso físico (Administración) -->
        @if ($showEditModal && auth()->user()->esDuena())
            <div class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="titulo-correccion-permanencia" role="dialog" aria-modal="true">
                <div class="modal-wrapper">
                    <div class="modal-backdrop" wire:click="closeEdit" aria-hidden="true"></div>
                    <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
                    <div class="modal-panel">
                        <div class="modal-header">
                            <div>
                                <h3 id="titulo-correccion-permanencia" class="text-xl font-black text-slate-900 dark:text-white">Corregir ingreso físico</h3>
                                <p class="text-xs text-slate-500 font-bold mt-0.5">Socio: {{ $socioNombre }}</p>
                            </div>
                            <button type="button" wire:click="closeEdit" class="text-slate-400 hover:text-slate-500" aria-label="Cerrar">✕</button>
                        </div>
                        <div class="modal-body">
                            @include('livewire.asistencias.partials.detalle-registro', ['detalle' => $registroSeleccionado])
                            <div>
                                <label for="fecha" class="form-label">Fecha de ingreso</label>
                                <input type="date" id="fecha" wire:model="fecha" class="form-input" />
                                @error('fecha') <span class="text-xs text-rose-500 font-semibold mt-1 block">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label for="hora_ingreso" class="form-label">Hora de ingreso</label>
                                <input type="time" id="hora_ingreso" step="1" wire:model="hora_ingreso" class="form-input" />
                                @error('hora_ingreso') <span class="text-xs text-rose-500 font-semibold mt-1 block">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label for="fecha_salida" class="form-label">Fecha de salida</label>
                                <input type="date" id="fecha_salida" wire:model="fecha_salida" class="form-input" />
                                @error('fecha_salida') <span class="text-xs text-rose-500 font-semibold mt-1 block">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label for="hora_salida" class="form-label">Hora de salida (vacía si sigue en sala o no se registró)</label>
                                <input type="time" id="hora_salida" step="1" wire:model="hora_salida" class="form-input" />
                                @error('hora_salida') <span class="text-xs text-rose-500 font-semibold mt-1 block">{{ $message }}</span> @enderror
                            </div>
                        </div>
                        <div class="modal-body pt-0 space-y-3">
                            <div>
                                <label for="motivoCorreccion" class="form-label">Motivo de la corrección (obligatorio)</label>
                                <textarea id="motivoCorreccion" wire:model="motivoCorreccion" rows="2" maxlength="1000" class="form-input" placeholder="Por ejemplo: el socio olvidó marcar la salida"></textarea>
                                @error('motivo') <span class="text-xs text-rose-500 font-semibold mt-1 block">{{ $message }}</span> @enderror
                            </div>
                            @if($correccionRequiereConfirmacion)
                                <div class="rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-800">
                                    <p class="font-semibold">Este registro tiene más de 30 días.</p>
                                    <label class="mt-1 flex items-start gap-2">
                                        <input type="checkbox" wire:model="confirmoCorreccionAntigua" class="mt-0.5 rounded border-gray-300">
                                        <span>Confirmo que quiero corregir un registro de más de 30 días.</span>
                                    </label>
                                    @error('confirmacion') <span class="text-xs text-rose-500 font-semibold mt-1 block">{{ $message }}</span> @enderror
                                </div>
                            @endif
                        </div>
                        <div class="modal-footer">
                            <button type="button" wire:click="closeEdit" class="btn-secondary">Cancelar</button>
                            <button type="button" wire:click="save" class="btn-primary">Guardar cambios</button>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        <!-- Corrección de una asistencia a clase (Administración) -->
        @if ($showClassEditModal && auth()->user()->esDuena())
            <div class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="titulo-correccion-clase" role="dialog" aria-modal="true">
                <div class="modal-wrapper">
                    <div class="modal-backdrop" wire:click="closeClassEdit" aria-hidden="true"></div>
                    <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
                    <div class="modal-panel">
                        <div class="modal-header">
                            <h3 id="titulo-correccion-clase" class="text-xl font-black text-slate-900 dark:text-white">Corregir asistencia a clase</h3>
                            <button type="button" wire:click="closeClassEdit" class="text-slate-400 hover:text-slate-500" aria-label="Cerrar">✕</button>
                        </div>
                        <div class="modal-body">
                            @include('livewire.asistencias.partials.detalle-registro', ['detalle' => $registroSeleccionado])
                            <p class="text-xs text-slate-500">Esta corrección cambia solo la marca de la clase. La entrada y la salida físicas se corrigen desde el historial general.</p>
                            <div>
                                <label for="classAttendanceStatus" class="form-label">Estado</label>
                                <select id="classAttendanceStatus" wire:model="classAttendanceStatus" class="form-input">
                                    <option value="puntual">Presente · puntual</option>
                                    <option value="tarde">Presente · tarde</option>
                                    <option value="pendiente">Presente · tardanza sin determinar</option>
                                    <option value="ausencia_confirmada">Ausencia confirmada</option>
                                    <option value="ausente_justificado">Ausencia justificada (histórico)</option>
                                    <option value="cancelado">Cancelada</option>
                                </select>
                                @error('classAttendanceStatus') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                                @error('estado') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label for="classAttendanceTime" class="form-label">Hora real de presentación</label>
                                <input id="classAttendanceTime" type="time" step="1" wire:model="classAttendanceTime" class="form-input">
                                @error('classAttendanceTime') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                                @error('hora_marcado') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                            </div>
                        </div>
                        <div class="modal-body pt-0 space-y-3">
                            <div>
                                <label for="motivoCorreccionClase" class="form-label">Motivo de la corrección (obligatorio)</label>
                                <textarea id="motivoCorreccionClase" wire:model="motivoCorreccion" rows="2" maxlength="1000" class="form-input" placeholder="Por ejemplo: llegó tarde y se marcó como puntual"></textarea>
                                @error('motivo') <span class="text-xs text-rose-500 font-semibold mt-1 block">{{ $message }}</span> @enderror
                            </div>
                            @if($correccionRequiereConfirmacion)
                                <div class="rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-800">
                                    <p class="font-semibold">Este registro tiene más de 30 días.</p>
                                    <label class="mt-1 flex items-start gap-2">
                                        <input type="checkbox" wire:model="confirmoCorreccionAntigua" class="mt-0.5 rounded border-gray-300">
                                        <span>Confirmo que quiero corregir un registro de más de 30 días.</span>
                                    </label>
                                    @error('confirmacion') <span class="text-xs text-rose-500 font-semibold mt-1 block">{{ $message }}</span> @enderror
                                </div>
                            @endif
                        </div>
                        <div class="modal-footer">
                            <button type="button" wire:click="closeClassEdit" class="btn-secondary">Cancelar</button>
                            <button type="button" wire:click="guardarCorreccionClase" class="btn-primary">Guardar corrección</button>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        <!-- Solicitud de corrección (Recepción) -->
        @if ($tipoCorreccion !== '' && ! auth()->user()->esDuena())
            <div class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="titulo-solicitud-correccion" role="dialog" aria-modal="true">
                <div class="modal-wrapper">
                    <div class="modal-backdrop" wire:click="cancelarSolicitudCorreccion" aria-hidden="true"></div>
                    <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
                    <form wire:submit.prevent="enviarSolicitudCorreccion" class="modal-panel">
                        <div class="modal-header">
                            <h3 id="titulo-solicitud-correccion" class="text-xl font-black text-slate-900 dark:text-white">Solicitar corrección</h3>
                            <button type="button" wire:click="cancelarSolicitudCorreccion" class="text-slate-400 hover:text-slate-500" aria-label="Cerrar">✕</button>
                        </div>
                        <div class="modal-body">
                            @include('livewire.asistencias.partials.detalle-registro', ['detalle' => $registroSeleccionado])
                            <label for="descripcion-correccion" class="form-label">Motivo de la solicitud para la dueña</label>
                            <textarea id="descripcion-correccion" wire:model="descripcionCorreccion" minlength="10" maxlength="1000" required class="form-input"></textarea>
                            @error('descripcion') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                        </div>
                        <div class="modal-footer">
                            <button type="button" wire:click="cancelarSolicitudCorreccion" class="btn-secondary">Cancelar</button>
                            <button type="submit" class="btn-primary">Enviar solicitud</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

    </div>
</div>
