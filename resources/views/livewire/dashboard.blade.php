<div data-gym-sync="members groups payments medical access requests clock permissions" class="py-10 bg-slate-50 dark:bg-slate-900 min-h-screen">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
        <header class="border-b border-slate-200 dark:border-slate-700 pb-5">
            <h1 class="text-3xl font-black text-slate-900 dark:text-white">
                {{ $esDuena ? 'Panel administrativo' : 'Panel de recepción' }}
            </h1>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
                Indicadores operativos actualizados desde los registros del gimnasio.
            </p>
        </header>

        @if($esDuena && count($alertasSeguridad))
            <section id="alertas-seguridad" aria-label="Alertas de seguridad" class="rounded-2xl border border-rose-200 bg-rose-50 p-5 dark:border-rose-900 dark:bg-rose-950/30">
                <h2 class="font-black text-rose-800 dark:text-rose-200">Alertas de seguridad</h2>
                <p class="text-xs text-rose-700 dark:text-rose-300">Últimas 24 horas. No se muestran PIN ni tokens.</p>
                <ul class="mt-3 space-y-2">
                    @foreach($alertasSeguridad as $alerta)
                        <li class="rounded-xl border border-rose-100 bg-white p-3 dark:border-rose-900 dark:bg-slate-900/60" data-alerta="{{ $alerta['tipo'] }}">
                            <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                                <span class="font-bold text-slate-900 dark:text-white">{{ $alerta['titulo'] }}</span>
                                <time class="text-xs text-slate-500">{{ $alerta['momento']->format('d/m H:i') }}</time>
                            </div>
                            <p class="mt-1 text-sm text-slate-700 dark:text-slate-200">{{ $alerta['detalle'] }}</p>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @include('livewire.realtime.recent-access-events')

        @unless($esDuena)
            <section class="rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 p-5 space-y-4">
                <h2 class="font-bold text-slate-900 dark:text-white">Buscar socio</h2>
                <form action="{{ route('socios.index') }}" method="GET" class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_auto]">
                    <input type="search" name="buscar" placeholder="Nombre, apellido o DNI"
                        class="form-input min-w-0" aria-label="Buscar socio">
                    <button type="submit" class="btn-primary">Buscar</button>
                </form>
                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('control-acceso') }}" class="btn-primary">Registrar ingreso o salida</a>
                    <a href="{{ route('inscripciones.index') }}" class="btn-secondary">Inscripciones</a>
                    <a href="#solicitudes" class="btn-secondary">Ver mis solicitudes</a>
                    <a href="{{ route('pagos.index') }}" class="btn-secondary">Pagos y seguimiento</a>
                </div>
            </section>
        @endunless

        @php
            $indicadores = $esDuena ? [
                ['Socios registrados', $totalSocios],
                ['Socios activos', $sociosActivos],
                ['Inscripciones pendientes', $inscripcionesPendientes],
                ['Inscripciones aprobadas', $inscripcionesAprobadas],
                ['Pagos cobrados hoy', $ingresosHoy],
                ['Recaudación de hoy', '$'.number_format($recaudacionHoy, 2, ',', '.')],
                ['Recaudación del mes', '$'.number_format($ingresosMes, 2, ',', '.')],
                ['Permanencias abiertas', $sociosEnSala],
                ['Asistencias a clase hoy', $asistenciasClasesHoy],
                ['Cuotas vigentes', $cuotasVigentes],
                ['Inscripciones con cobertura vencida', $cuotasVencidas],
                ['Solicitudes pendientes', $solicitudesPendientes],
                ['Decisiones médicas pendientes', $decisionesMedicasPendientes],
                ['Certificados faltantes o vencidos', $certificadosFaltantesOVencidos],
                ['Certificados pendientes de revisión', $certificadosPendientesRevision],
                ['Accesos denegados (7 días)', $accesosDenegadosRecientes],
            ] : [
                ['Socios activos', $sociosActivos],
                ['Inscripciones pendientes', $inscripcionesPendientes],
                ['Inscripciones aprobadas', $inscripcionesAprobadas],
                ['Personas en sala', $sociosEnSala],
                ['Asistencias a clase hoy', $asistenciasClasesHoy],
                ['Cuotas vigentes', $cuotasVigentes],
                ['Inscripciones con cobertura vencida', $cuotasVencidas],
                ['Mis solicitudes pendientes', $solicitudesPendientes],
            ];
        @endphp
        <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4" aria-label="Indicadores">
            @foreach($indicadores as [$etiqueta, $valor])
                <article class="rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 p-5">
                    <p class="text-sm font-semibold text-slate-500 dark:text-slate-300">{{ $etiqueta }}</p>
                    <p class="mt-2 text-3xl font-black text-slate-900 dark:text-white">{{ $valor }}</p>
                </article>
            @endforeach
        </section>

        @if($esDuena)
            <section id="decisiones-medicas" class="scroll-mt-6 rounded-2xl border border-amber-200 bg-white p-5 dark:border-amber-900 dark:bg-slate-800" aria-labelledby="titulo-decisiones-medicas">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 id="titulo-decisiones-medicas" class="text-lg font-bold text-slate-900 dark:text-white">Decisiones médicas pendientes</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-300">Socios activos sin definir si requieren certificado. Se actualiza al dar de alta un socio o al guardar la decisión.</p>
                    </div>
                    <span class="rounded-full bg-amber-100 px-3 py-1 text-sm font-black text-amber-800 dark:bg-amber-900/40 dark:text-amber-200" data-contador-decisiones>{{ $decisionesMedicasPendientes }}</span>
                </div>
                <ul class="divide-y divide-slate-200 dark:divide-slate-700">
                    @forelse($decisionesMedicasLista as $pendiente)
                        <li wire:key="decision-{{ $pendiente['id'] }}" class="flex flex-col gap-2 py-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                            <span class="text-slate-700 dark:text-slate-200">
                                <span class="font-semibold">{{ $pendiente['nombre'] }}</span>
                                <span class="block text-xs text-slate-500">DNI {{ $pendiente['dni'] }} · Alta {{ $pendiente['alta'] }}</span>
                            </span>
                            <a href="{{ route('socios.show', ['socio' => $pendiente['id'], 'volver' => '/dashboard#decisiones-medicas']) }}#decision-medica"
                                class="btn-primary self-start sm:self-auto" data-revisar-decision="{{ $pendiente['id'] }}">Revisar</a>
                        </li>
                    @empty
                        <li class="py-3 text-sm text-slate-500">No hay decisiones médicas pendientes.</li>
                    @endforelse
                </ul>
                @if($decisionesMedicasPendientes > count($decisionesMedicasLista))
                    <p class="mt-2 text-xs text-slate-500">Se muestran las {{ count($decisionesMedicasLista) }} altas más recientes de {{ $decisionesMedicasPendientes }}.</p>
                @endif
            </section>
        @endif

        <section class="rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 p-5">
            <div class="flex items-center justify-between gap-3 mb-4">
                <h2 class="text-lg font-bold text-slate-900 dark:text-white">Cupos por grupo</h2>
                <a href="{{ route('grupos.index') }}" class="text-sm font-semibold text-indigo-600 dark:text-indigo-300">Ver grupos</a>
            </div>
            <div class="overflow-x-auto">
                <table class="custom-table w-full">
                    <thead>
                        <tr class="custom-table-head">
                            <th class="custom-table-th">Disciplina</th>
                            <th class="custom-table-th">Grupo</th>
                            <th class="custom-table-th">Ocupados</th>
                            <th class="custom-table-th">Disponibles</th>
                            <th class="custom-table-th">Lista de espera</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($grupos as $grupo)
                            <tr class="custom-table-row">
                                <td class="custom-table-td">{{ $grupo['disciplina'] ?? '—' }}</td>
                                <td class="custom-table-td font-semibold">{{ $grupo['nombre'] }}</td>
                                <td class="custom-table-td">{{ $grupo['ocupados'] }} / {{ $grupo['cupo'] }}</td>
                                <td class="custom-table-td">{{ $grupo['disponibles'] }}</td>
                                <td class="custom-table-td">{{ $grupo['en_espera'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="custom-table-td text-center text-slate-500">Sin grupos registrados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
            <section class="rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 p-5">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">Permanencias abiertas</h2>
                    <a href="{{ route('control-acceso') }}" class="text-sm font-semibold text-indigo-600 dark:text-indigo-300">Control de acceso</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="custom-table w-full">
                        <thead>
                            <tr class="custom-table-head">
                                <th class="custom-table-th">Socio</th>
                                <th class="custom-table-th">Fecha</th>
                                <th class="custom-table-th">Ingreso</th>
                                <th class="custom-table-th">Método</th>
                                <th class="custom-table-th">Grupo</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($permanenciasAbiertas as $movimiento)
                                <tr class="custom-table-row" wire:key="permanencia-{{ $movimiento['id'] }}">
                                    <td class="custom-table-td font-semibold">{{ $movimiento['socio'] }}</td>
                                    <td class="custom-table-td">{{ $movimiento['fecha'] }}</td>
                                    <td class="custom-table-td">{{ $movimiento['ingreso'] }}</td>
                                    <td class="custom-table-td">{{ $movimiento['metodo'] }}</td>
                                    <td class="custom-table-td">{{ $movimiento['grupo'] ?? 'Grupo no registrado' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="custom-table-td text-center text-slate-500">No hay permanencias abiertas.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 p-5">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900 dark:text-white">Asistencias a clase de hoy</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-300" data-resumen-clases-hoy>
                            {{ now(config('app.timezone'))->format('d/m/Y') }} · {{ $asistenciasClasesHoy }} {{ $asistenciasClasesHoy === 1 ? 'socio' : 'socios' }} · {{ $filasClaseHoy }} {{ $filasClaseHoy === 1 ? 'registro de clase' : 'registros de clase' }}
                        </p>
                    </div>
                    <a href="{{ route('asistencias.index', ['periodo' => 'dia', 'dia' => now(config('app.timezone'))->toDateString()]) }}" class="text-sm font-semibold text-indigo-600 dark:text-indigo-300">Ver asistencias</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="custom-table w-full">
                        <thead>
                            <tr class="custom-table-head">
                                <th class="custom-table-th">Socio</th>
                                <th class="custom-table-th">Clase</th>
                                <th class="custom-table-th">Inicio</th>
                                <th class="custom-table-th">Marca</th>
                                <th class="custom-table-th">Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($asistenciasClaseRecientes as $asistencia)
                                <tr class="custom-table-row" wire:key="clase-hoy-{{ $asistencia['id'] }}">
                                    <td class="custom-table-td font-semibold">{{ $asistencia['socio'] }}</td>
                                    <td class="custom-table-td">{{ $asistencia['clase'] }}</td>
                                    <td class="custom-table-td">{{ $asistencia['horario'] }}</td>
                                    <td class="custom-table-td">{{ $asistencia['marca'] }}</td>
                                    <td class="custom-table-td">{{ $asistencia['estado'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="custom-table-td text-center text-slate-500">Sin asistencias registradas hoy.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 p-5">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">Solicitudes recientes</h2>
                    <a href="#solicitudes" class="text-sm font-semibold text-indigo-600 dark:text-indigo-300">Gestionar solicitudes en este panel</a>
                </div>
                <ul class="divide-y divide-slate-200 dark:divide-slate-700">
                    @forelse($solicitudesRecientes as $solicitud)
                        <li class="py-3 flex items-center justify-between gap-4">
                            <span class="text-sm text-slate-700 dark:text-slate-200">
                                {{ $solicitud->socio?->apellido }}, {{ $solicitud->socio?->nombre }}
                                <span class="block text-xs text-slate-500">{{ str_replace('_', ' ', $solicitud->tipo) }}</span>
                            </span>
                            <span class="text-xs font-bold">{{ ucfirst($solicitud->estado) }}</span>
                        </li>
                    @empty
                        <li class="py-3 text-sm text-slate-500">Sin solicitudes recientes.</li>
                    @endforelse
                </ul>
            </section>

            @if($esDuena)
                <section class="rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 p-5">
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-lg font-bold text-slate-900 dark:text-white">Accesos denegados recientes</h2>
                        <a href="{{ route('auditoria.index') }}" class="text-sm font-semibold text-indigo-600 dark:text-indigo-300">Auditoría</a>
                    </div>
                    <ul class="divide-y divide-slate-200 dark:divide-slate-700">
                        @forelse($accesosDenegados as $evento)
                            <li class="py-3 flex items-center justify-between gap-4 text-sm">
                                <span class="text-slate-700 dark:text-slate-200">{{ $evento->usuario?->name ?? 'Terminal o QR' }}</span>
                                <time class="text-slate-500">{{ $evento->created_at?->format('d/m/Y H:i') }}</time>
                            </li>
                        @empty
                            <li class="py-3 text-sm text-slate-500">Sin accesos denegados recientes.</li>
                        @endforelse
                    </ul>
                </section>

                <section class="rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 p-5">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white mb-4">Socios registrados recientemente</h2>
                    <ul class="divide-y divide-slate-200 dark:divide-slate-700">
                        @forelse($sociosRecientes as $socio)
                            <li class="py-3 flex items-center justify-between gap-4 text-sm">
                                <a class="font-semibold text-indigo-600 dark:text-indigo-300" href="{{ route('socios.show', $socio) }}">{{ $socio->apellido }}, {{ $socio->nombre }}</a>
                                <span class="text-slate-500">{{ ucfirst($socio->estado) }}</span>
                            </li>
                        @empty
                            <li class="py-3 text-sm text-slate-500">Sin socios registrados.</li>
                        @endforelse
                    </ul>
                </section>
            @endif
        </div>

        <section class="rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 p-5">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-bold text-slate-900 dark:text-white">Últimas operaciones</h2>
                <a href="{{ route('control-acceso') }}" class="text-sm font-semibold text-indigo-600 dark:text-indigo-300">Ver movimientos</a>
            </div>
            <div class="overflow-x-auto">
                <table class="custom-table w-full">
                    <thead>
                        <tr class="custom-table-head">
                            <th class="custom-table-th">Socio</th>
                            <th class="custom-table-th">Fecha</th>
                            <th class="custom-table-th">Ingreso</th>
                            <th class="custom-table-th">Salida</th>
                            <th class="custom-table-th">Grupo</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($movimientosRecientes as $movimiento)
                            <tr class="custom-table-row" wire:key="operacion-{{ $movimiento['id'] }}">
                                <td class="custom-table-td font-semibold">{{ $movimiento['socio'] }}</td>
                                <td class="custom-table-td">{{ $movimiento['fecha'] }}</td>
                                <td class="custom-table-td">{{ $movimiento['ingreso'] }}</td>
                                <td class="custom-table-td">{{ $movimiento['salida'] }}</td>
                                <td class="custom-table-td">{{ $movimiento['grupo'] ?? 'Grupo no registrado' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="custom-table-td text-center text-slate-500">Sin operaciones recientes.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section id="solicitudes" aria-label="{{ $esDuena ? 'Solicitudes del Panel Administrativo' : 'Mis solicitudes' }}" class="scroll-mt-6">
            <livewire:solicitudes.gestionar-solicitudes :integrado="true" />
        </section>
    </div>
</div>
