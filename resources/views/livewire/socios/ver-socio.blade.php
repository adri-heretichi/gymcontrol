<div data-gym-sync="members groups payments medical access requests clock permissions" class="py-12 bg-slate-50 dark:bg-slate-900 min-h-screen">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-8">
        
        <!-- Mensajes Flash de Retroalimentación -->
        @if (session()->has('message') || session()->has('mensaje'))
            <div class="p-4 bg-emerald-50 dark:bg-emerald-950/30 border-l-4 border-emerald-500 text-emerald-700 dark:text-emerald-300 rounded-r-xl font-bold text-sm shadow-md animate-pulse">
                {{ session('message') ?? session('mensaje') }}
            </div>
        @endif
        @if (session()->has('error'))
            <div class="p-4 bg-rose-50 dark:bg-rose-950/30 border-l-4 border-rose-500 text-rose-700 dark:text-rose-300 rounded-r-xl font-bold text-sm shadow-md">
                {{ session('error') }}
            </div>
        @endif
        
        <!-- Breadcrumbs & Encabezado Principal -->
        <div class="flex flex-col md:flex-row md:items-center md:justify-between pb-6 border-b border-slate-200 dark:border-slate-800 gap-4">
            <div>
                <a data-gym-volver href="{{ route('socios.index') }}" class="inline-flex items-center text-sm font-bold text-indigo-700 dark:text-indigo-400 hover:text-indigo-900 dark:hover:text-indigo-300 transition-colors duration-150 mb-2 group">
                    <svg class="w-4 h-4 mr-1.5 transform group-hover:-translate-x-1 transition-transform duration-150" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                    </svg>
                    Volver al Listado
                </a>
                <h2 class="text-3xl font-black tracking-tight text-slate-900 dark:text-white">
                    Ficha del Socio
                </h2>
                <p class="text-sm font-semibold mt-1 text-slate-700 dark:text-slate-400">Consulta de información personal, inscripciones, coberturas y asistencias.</p>
            </div>
            
            <div class="flex flex-wrap items-center gap-3">
                @if($socio->estado === 'activo')
                    <a href="{{ route('inscripciones.create', ['socio_id' => $socio->id]) }}" class="btn-primary">
                        Inscribir socio
                    </a>
                @endif

                <!-- Botón para Imprimir Tarjeta (Disponible para Admin y Recepcionista) -->
                <a href="{{ route('socios.tarjeta-pdf', $socio->id) }}" target="_blank" class="btn-secondary">
                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path>
                    </svg>
                    <span>Imprimir Tarjeta</span>
                </a>

                <!-- Botón de Exportación PDF (Disponible para Admin y Recepcionista) -->
                <a href="{{ route('reportes.ficha-socio', $socio->id) }}" target="_blank" class="btn-secondary">
                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                    </svg>
                    <span>Exportar Ficha (PDF)</span>
                </a>

                @if(auth()->check() && auth()->user()->esDuena())
                    <a href="{{ route('socios.edit', $socio->id) }}" class="btn-primary">
                        <svg class="w-4 h-4 mr-2 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path>
                        </svg>
                        <span>Editar Ficha de Socio</span>
                    </a>
                @endif
            </div>
        </div>

        <!-- Grid de dos columnas -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            
            <!-- COLUMNA IZQUIERDA: Credencial Virtual y Códigos -->
            <div class="space-y-8">
                
                <!-- Credencial Digital Premium -->
                <div class="rounded-3xl shadow-2xl border border-slate-800 bg-gradient-to-br from-slate-900 to-indigo-950 text-white relative overflow-hidden group hover:shadow-indigo-950/20 hover:shadow-3xl transition-all duration-300">
                    <!-- Efecto de iluminación de fondo -->
                    <div class="absolute -right-10 -top-10 w-40 h-40 bg-indigo-500/10 rounded-full blur-3xl group-hover:bg-indigo-500/20 transition-all duration-300"></div>
                    <div class="absolute -left-10 -bottom-10 w-48 h-48 bg-purple-500/10 rounded-full blur-3xl group-hover:bg-purple-500/20 transition-all duration-300"></div>
                    
                    <!-- Línea superior de presencia -->
                    <div class="h-2 w-full {{ $estaPresente ? 'bg-emerald-400' : 'bg-slate-700' }} transition-colors duration-300"></div>
                    
                    <div class="p-8">
                        <!-- Cabecera de la credencial -->
                        <div class="flex flex-wrap items-start justify-between gap-3 mb-6">
                            <div class="flex items-center gap-3">
                                <img src="{{ asset('images/fenix/logo-oficial.jpg') }}" alt="Gimnasio Fénix" class="h-10 w-10 rounded-lg object-cover ring-1 ring-amber-400/40">
                                <div>
                                    <span class="block text-xs font-black tracking-widest text-amber-400 uppercase">GIMNASIO FÉNIX</span>
                                    <span class="block text-[9px] font-bold text-slate-400 uppercase tracking-widest mt-0.5">CREDENCIAL · GYMCONTROL</span>
                                </div>
                            </div>
                            <!-- Badge de presencia premium -->
                            @if($estaPresente)
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-2xs font-extrabold border bg-emerald-500/20 text-emerald-400 border-emerald-500/30 animate-pulse">
                                    <span class="w-1.5 h-1.5 mr-1.5 rounded-full bg-emerald-400"></span>
                                    EN SALA
                                </span>
                            @else
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-2xs font-black border bg-rose-500/20 text-rose-400 border-rose-500/30">
                                    <span class="w-1.5 h-1.5 mr-1.5 rounded-full bg-rose-400"></span>
                                    AUSENTE
                                </span>
                            @endif
                        </div>

                        <!-- Foto / Avatar circular -->
                        <div class="flex flex-col items-center mt-6">
                            <div class="relative mb-4">
                                <div class="w-32 h-32 rounded-full flex items-center justify-center p-1.5 shadow-2xl bg-gradient-to-br from-indigo-500 to-purple-600">
                                    <!-- Iniciales en alta resolución -->
                                    <div class="w-full h-full rounded-full flex items-center justify-center border border-indigo-400/20 bg-slate-900">
                                        <span class="text-4xl font-black text-white tracking-wider">
                                            {{ $iniciales }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <h3 class="text-2xl font-black tracking-tight mt-2 text-white">
                                {{ $socio->nombre }} {{ $socio->apellido }}
                            </h3>
                            <p class="text-sm text-indigo-300 font-medium tracking-wide mt-1">DNI: {{ $socio->dni }}</p>
                        </div>

                        <!-- Separador -->
                        <div class="my-6 border-t border-slate-800/80"></div>

                        <!-- Detalles rápidos de estado y token -->
                        <div class="space-y-4">
                            <div class="flex items-center justify-between text-sm">
                                <span class="text-slate-400 font-semibold">Estado de cuenta:</span>
                                @if($socio->estado === 'activo')
                                    <span class="px-3 py-1 text-xs font-black bg-emerald-500 text-slate-950 rounded-full shadow-lg shadow-emerald-500/20">
                                        ACTIVO
                                    </span>
                                @else
                                    <span class="px-3 py-1 text-xs font-black bg-rose-500 text-white rounded-full shadow-lg shadow-rose-500/20">
                                        INACTIVO
                                    </span>
                                @endif
                            </div>

                            <!-- PIN permanente de la credencial emitida -->
                            <div class="border border-slate-800 p-4 rounded-2xl bg-slate-950">
                                <span class="block text-2xs font-bold uppercase tracking-widest text-center mb-1.5 text-slate-400">
                                    CREDENCIAL
                                </span>
                                @if($socio->tieneCredencialesActivas())
                                    @can('verCredencial', $socio)
                                        <span class="block text-center text-xs text-slate-400 mb-1">PIN de seis dígitos</span>
                                        <code data-credential-pin class="text-2xl font-mono font-black tracking-widest block text-center text-amber-400">
                                            {{ $socio->pin }}
                                        </code>
                                    @else
                                        <span class="block text-center text-sm font-bold text-emerald-400">Credencial emitida</span>
                                    @endcan
                                @else
                                    <span class="block text-center text-sm font-bold text-slate-400">
                                        {{ $socio->estado_credencial === 'revocado' ? 'Revocada' : 'Sin emitir' }}
                                    </span>
                                @endif
                                @if($socio->credenciales_emitidas_at)
                                    <span class="block mt-2 text-center text-xs text-slate-400">
                                        Emitida: {{ $socio->credenciales_emitidas_at->format('d/m/Y H:i') }}
                                    </span>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                <!-- QR persistente de la credencial -->
                <div class="rounded-2xl border border-slate-800 bg-black p-5 text-center">
                    <p class="mb-3 text-xs font-black uppercase tracking-widest text-amber-400">QR de acceso · Fénix</p>
                    @if($socio->tieneCredencialesActivas() && auth()->user()?->can('verCredencial', $socio))
                        <img data-credential-qr src="{{ route('socios.qr', ['socio' => $socio, 'v' => hash_hmac('sha256', $socio->qr_token, config('app.key'))]) }}"
                             alt="QR de acceso"
                             class="mx-auto h-40 w-40 rounded bg-white p-1">
                        <p class="mt-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Sistema GymControl</p>
                    @else
                        <p class="text-sm text-gray-400">QR disponible después de emitir la credencial.</p>
                    @endif
                </div>

                @can('emitirCredenciales', $socio)
                    <div class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 p-5 space-y-4">
                        <h3 class="font-black text-slate-900 dark:text-white">Gestión de credenciales</h3>

                        @if($socio->estado_credencial === 'sin_emitir')
                            @if(!($evaluacionCredenciales['habilitado'] ?? false))
                                <p class="text-sm text-amber-700 dark:text-amber-300">
                                    {{ $evaluacionCredenciales['motivo'] ?? 'No se cumplen los requisitos de emisión.' }}
                                </p>
                            @endif
                            <button type="button" wire:click="emitirCredenciales" class="btn-primary disabled:opacity-50 disabled:cursor-not-allowed"
                                    @disabled(!($evaluacionCredenciales['habilitado'] ?? false))
                                    wire:loading.attr="disabled">
                                Emitir credenciales
                            </button>
                        @else
                            <div>
                                <label class="form-label" for="motivoCredenciales">Motivo de reposición o revocación</label>
                                <textarea id="motivoCredenciales" wire:model="motivoCredenciales" maxlength="1000"
                                          class="form-input" rows="2"></textarea>
                                @error('motivoCredenciales')
                                    <p class="mt-1 text-xs text-rose-500">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <button type="button" wire:click="reponerCredenciales" class="btn-secondary">
                                    Reponer credenciales
                                </button>
                                @if($socio->estado_credencial === 'activo')
                                    <button type="button" wire:click="revocarCredenciales"
                                            wire:confirm="¿Confirmás la revocación excepcional de estas credenciales?"
                                            class="btn-action-danger">
                                        Revocar credenciales
                                    </button>
                                @endif
                            </div>
                        @endif

                        @error('credenciales')
                            <p class="text-sm font-semibold text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>
                @endcan
            </div>

            <!-- COLUMNA DERECHA: Información Detallada y Tablas -->
            <div class="lg:col-span-2 space-y-8">
                
                <!-- Tarjeta Principal de Información General -->
                <div class="bg-white dark:bg-slate-800 shadow-xl rounded-3xl border border-slate-100 dark:border-slate-800 p-8">
                    <div class="border-b border-slate-100 dark:border-slate-700 pb-4 mb-6">
                        <h3 class="text-xl font-black text-slate-900 dark:text-white uppercase tracking-wider">
                            Información del Socio
                        </h3>
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                        <!-- Grupo 1: Datos Personales (Alta Legibilidad) -->
                        <div class="space-y-6">
                            <h4 class="text-xs font-black uppercase tracking-widest text-indigo-500 dark:text-indigo-400">Datos Personales y Contacto</h4>
                            
                            <div class="bg-slate-50 dark:bg-slate-900/40 p-4 rounded-xl space-y-4">
                                <div>
                                    <span class="block text-2xs font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">Correo Electrónico</span>
                                    <span class="text-sm font-bold text-slate-800 dark:text-slate-200 break-all">
                                        {{ $socio->correo ?? 'No registrado' }}
                                    </span>
                                </div>
                                <div>
                                    <span class="block text-2xs font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">Teléfono Celular</span>
                                    <span class="text-sm font-bold text-slate-800 dark:text-slate-200">
                                        {{ $socio->celular ?? 'No registrado' }}
                                    </span>
                                </div>
                                <div class="grid grid-cols-2 gap-4">
                                    <div>
                                        <span class="block text-2xs font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">Sexo</span>
                                        <span class="text-sm font-bold text-slate-800 dark:text-slate-200">
                                            {{ $socio->sexo === 'M' ? 'Masculino' : ($socio->sexo === 'F' ? 'Femenino' : 'Otro') }}
                                        </span>
                                    </div>
                                    <div>
                                        <span class="block text-2xs font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">Fecha de Alta</span>
                                        <span class="text-sm font-bold text-slate-800 dark:text-slate-200">
                                            {{ $socio->fecha_alta ? $socio->fecha_alta->format('d/m/Y') : 'N/A' }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Grupo 2: Actividad y Estados Médicos -->
                        <div class="space-y-6">
                            <h4 class="text-xs font-black uppercase tracking-widest text-indigo-500 dark:text-indigo-400">Actividad y requisito médico</h4>
                            
                            <div class="bg-slate-50 dark:bg-slate-900/40 p-4 rounded-xl space-y-4">
                                <div>
                                    <span class="block text-2xs font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500 mb-2">Gestión de actividad</span>
                                    <div class="flex flex-wrap gap-2">
                                        <a href="{{ route('inscripciones.index') }}" class="btn-secondary">Ver inscripciones</a>
                                        <a href="{{ route('pagos.coberturas-socio', $socio) }}" class="btn-secondary">Ver coberturas</a>
                                    </div>
                                </div>

                                <div>
                                    <span class="block text-2xs font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                        Grupos y horarios
                                    </span>
                                    @forelse($inscripcionesSocio as $inscripcion)
                                        <div class="mt-2 rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-700 dark:bg-slate-800">
                                            <p class="text-sm font-bold text-slate-800 dark:text-slate-100">
                                                {{ $inscripcion->grupo?->disciplina?->nombre ?? 'Disciplina' }}
                                                — {{ $inscripcion->grupo?->nombre ?? 'Grupo' }}
                                                <span class="ml-1 text-xs font-semibold text-slate-500 dark:text-slate-400">
                                                    ({{ ucfirst($inscripcion->estado) }})
                                                </span>
                                            </p>
                                            @forelse($inscripcion->grupo?->horarios ?? [] as $horario)
                                                <p class="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                                    {{ $horario->dia_semana_label }},
                                                    {{ substr($horario->hora_inicio, 0, 5) }}–{{ substr($horario->hora_fin, 0, 5) }}
                                                </p>
                                            @empty
                                                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Sin horarios asignados.</p>
                                            @endforelse
                                            @if($inscripcion->grupo?->disciplina?->precio !== null)
                                                <p class="mt-1 text-xs font-semibold text-slate-600 dark:text-slate-300">Cuota de esta disciplina: ${{ number_format((float) $inscripcion->grupo->disciplina->precio, 2, ',', '.') }}</p>
                                            @endif
                                        </div>
                                    @empty
                                        <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">No hay inscripciones registradas.</p>
                                    @endforelse
                                </div>

                                <div>
                                    <span class="block text-2xs font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">Habilitación oficial por inscripción</span>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">La inscripción y la habilitación son estados distintos. Confirmar un grupo no reemplaza los requisitos de pago ni médicos.</p>
                                    <span @class([
                                        'inline-flex mt-1 rounded-full px-2.5 py-1 text-xs font-black',
                                        'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' => $habilitacionSocio['habilitado'],
                                        'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300' => !$habilitacionSocio['habilitado'],
                                    ])>
                                        {{ $habilitacionSocio['etiqueta'] }}
                                    </span>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">{{ $habilitacionSocio['detalle'] }}</p>
                                    @if($habilitacionSocio['por_inscripcion'])
                                        <ul class="mt-2 space-y-1">
                                            @foreach($habilitacionSocio['por_inscripcion'] as $inscripcion)
                                                <li class="text-xs text-slate-600 dark:text-slate-300">
                                                    <strong>{{ $inscripcion['disciplina'] }} — {{ $inscripcion['grupo'] }}:</strong>
                                                    {{ $inscripcion['habilitado'] ? 'Habilitado' : $inscripcion['detalle'] }}
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">
                                        El ingreso efectivo también valida credencial, horario y actividad seleccionada.
                                    </p>
                                </div>

                                @if(auth()->user()->esDuena())
                                    <div>
                                        <span class="block text-2xs font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                            Requisito Médico Administrativo
                                        </span>
                                        @php
                                            $eval = $evaluacionMedica ?: $socio->estadoRequisitoMedico();
                                        @endphp
                                        <div class="mt-1 flex flex-wrap items-center gap-2">
                                            @if($eval['cumple'])
                                                <span class="px-2.5 py-1 text-xs font-black bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-400 rounded-md border border-emerald-300">CUMPLIDO (Caso {{ $eval['caso'] }})</span>
                                            @else
                                                <span class="px-2.5 py-1 text-xs font-black bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-400 rounded-md border border-rose-300 animate-pulse">NO CUMPLIDO (Caso {{ $eval['caso'] }})</span>
                                            @endif
                                            <span class="text-xs text-slate-500 dark:text-slate-400 font-medium">
                                                Decisión: <strong>{{ strtoupper(str_replace('_', ' ', $socio->decision_medica ?? 'pendiente')) }}</strong>
                                            </span>
                                        </div>
                                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 italic">{{ $eval['mensaje'] }}</p>
                                    </div>
                                @else
                                    <div>
                                        <span class="block text-2xs font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">Estado operativo</span>
                                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">El estado de habilitación se informa sin detalles administrativos.</p>
                                    </div>
                                @endif

                                <div>
                                    <span class="block text-2xs font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">Permanencia Promedio</span>
                                    <span class="text-sm font-bold text-slate-800 dark:text-slate-200 block mt-1">
                                        {{ $permanenciaPromedio > 0 ? $permanenciaPromedio . ' minutos' : 'Sin registros suficientes' }}
                                    </span>
                                    <span class="block text-xs text-slate-500">Solo salidas registradas de hasta 24 horas; las permanencias anómalas requieren revisión.</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Historial de Pagos -->
                <div class="bg-white dark:bg-slate-800 shadow-xl rounded-3xl border border-slate-100 dark:border-slate-800 p-8">
                    <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-700 pb-4 mb-4">
                        <h3 class="text-lg font-black text-slate-900 dark:text-white uppercase tracking-wider">Últimos Pagos</h3>
                        <div class="flex items-center gap-2">
                            <a href="{{ route('pagos.create', $socio->id) }}" class="btn-primary">
                                <svg class="w-3.5 h-3.5 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                                </svg>
                                Registrar Cobro
                            </a>
                            <span class="text-2xs font-extrabold bg-slate-100 dark:bg-slate-700 text-slate-500 dark:text-slate-400 px-2 py-1 rounded-md">Últimos 5</span>
                        </div>
                    </div>
                    
                    <div class="table-container">
                        <table class="custom-table">
                            <thead>
                                <tr class="custom-table-head">
                                    <th class="custom-table-th">Fecha</th>
                                    <th class="custom-table-th">Importe</th>
                                    <th class="custom-table-th">Método</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                @forelse($ultimosPagos as $pago)
                                    <tr class="custom-table-row">
                                        <td class="custom-table-td font-bold">{{ $pago->fecha_pago->format('d/m/Y') }}</td>
                                        <td class="custom-table-td font-extrabold text-emerald-600 dark:text-emerald-400">${{ number_format($pago->importe, 2, ',', '.') }}</td>
                                        <td class="custom-table-td capitalize font-medium">{{ $pago->metodo_pago }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="custom-table-td text-center text-slate-400 dark:text-slate-500 italic">
                                            No se han registrado pagos para este socio.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-6 border-t border-slate-100 pt-5 dark:border-slate-700">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <h4 class="text-sm font-black uppercase tracking-wide text-slate-800 dark:text-slate-200">Estado de cuota por membresía</h4>
                            <a href="{{ route('pagos.coberturas-socio', $socio) }}" class="text-xs font-bold text-orange-600 hover:underline">
                                Ver detalle de coberturas
                            </a>
                        </div>
                        @forelse($coberturasPorInscripcion as $cobertura)
                            <div class="flex flex-col gap-2 border-b border-slate-100 py-3 last:border-0 sm:flex-row sm:items-center sm:justify-between dark:border-slate-700">
                                <div>
                                    <span class="text-sm font-bold text-slate-900 dark:text-white">{{ $cobertura['disciplina'] }}</span>
                                    <span class="text-xs text-slate-500 dark:text-slate-400"> — {{ $cobertura['grupo'] }}</span>
                                    <span class="ml-2 text-xs text-slate-500 dark:text-slate-400">Inscripción: {{ ucfirst($cobertura['inscripcion_estado']) }}</span>
                                </div>
                                <div class="flex items-center gap-3">
                                    <span class="text-xs text-slate-600 dark:text-slate-300">
                                        @if($cobertura['fecha_fin'])
                                            ${{ number_format((float) $cobertura['importe'], 2, ',', '.') }} · cobertura hasta {{ \Carbon\Carbon::parse($cobertura['fecha_fin'])->format('d/m/Y') }}
                                        @else
                                            Sin pagos asociados
                                        @endif
                                    </span>
                                    @if($cobertura['vigente'])
                                        <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-black text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">Al día</span>
                                    @elseif($cobertura['estado'] === 'proxima')
                                        <span class="rounded bg-blue-100 px-2 py-1 text-xs text-blue-700">Próxima</span>
                                    @elseif($cobertura['estado'] === 'vencida')
                                        <span class="rounded-full bg-rose-100 px-2.5 py-1 text-xs font-black text-rose-800 dark:bg-rose-950 dark:text-rose-300">Vencida</span>
                                    @else
                                        <span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-black text-amber-800 dark:bg-amber-950 dark:text-amber-300">Pendiente de pago</span>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <p class="text-sm text-slate-500 dark:text-slate-400">No hay inscripciones activas para consultar cuotas.</p>
                        @endforelse
                    </div>
                </div>

                <!-- Panel de Gestión de Decisión Médica Individual (Fase 6) -->
                <div id="decision-medica" class="scroll-mt-6 bg-white dark:bg-slate-800 shadow-xl rounded-3xl border border-slate-100 dark:border-slate-800 p-8">
                    <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-700 pb-4 mb-4">
                        <div class="flex items-center gap-2">
                            <h3 class="text-lg font-black text-slate-900 dark:text-white uppercase tracking-wider">
                                {{ auth()->user()->esDuena() ? 'Situación Médica Administrativa' : 'Estado operativo' }}
                            </h3>
                            @if(auth()->user()->esDuena())
                                <span class="text-2xs font-extrabold bg-indigo-50 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300 px-2.5 py-1 rounded-md border border-indigo-200">
                                    Fase 6
                                </span>
                            @endif
                        </div>
                    </div>

                    @if(session()->has('mensaje_medico'))
                        <div class="mb-4 flex flex-col gap-2 p-3 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200 text-sm font-semibold sm:flex-row sm:items-center sm:justify-between" role="status">
                            <span>{{ session('mensaje_medico') }}</span>
                            @if($volver)
                                <a href="{{ $volver }}" class="btn-secondary self-start sm:self-auto" data-volver-origen>Volver a {{ str_contains($volver, '#decisiones-medicas') ? 'Decisiones médicas pendientes' : 'la pantalla anterior' }}</a>
                            @endif
                        </div>
                    @endif

                    <!-- Bloque para la Dueña -->
                    @can('gestionarDecisionMedica', $socio)
                        <form wire:submit.prevent="actualizarDecisionMedica" class="space-y-4">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase mb-1">
                                        Decisión Médica Individual (Exclusivo Dueña)
                                    </label>
                                    <select wire:model="decision_medica_seleccionada" class="w-full text-sm rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-slate-900 dark:text-white">
                                        <option value="pendiente">Pendiente (Aún sin definir)</option>
                                        <option value="requerido">Requiere certificado médico</option>
                                        <option value="no_requerido">No requiere certificado médico</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase mb-1">
                                        Observación / Motivo
                                    </label>
                                    <input type="text" wire:model="decision_medica_observacion"
                                           placeholder="Ej: Aprobación legal, excepción o detalle administrativo"
                                           class="w-full text-sm rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-slate-900 dark:text-white">
                                </div>
                            </div>
                            <div class="flex items-center justify-between pt-2">
                                <div class="text-xs text-slate-500">
                                    @if($socio->decision_medica_at)
                                        Última decisión: {{ $socio->decision_medica_at->format('d/m/Y H:i') }}
                                        @if($socio->decisionMedicaPor)
                                            por {{ $socio->decisionMedicaPor->name }}
                                        @endif
                                    @else
                                        Sin decisión previa registrada.
                                    @endif
                                </div>
                                <button type="submit" class="btn-primary">
                                    Guardar Decisión Médica
                                </button>
                            </div>
                        </form>
                    @else
                        <!-- Vista para Recepción -->
                        <div class="space-y-4">
                            @if($ultimaRevisionRecepcion)
                                <p class="text-sm font-semibold text-indigo-700 dark:text-indigo-300">{{ $ultimaRevisionRecepcion }}</p>
                            @endif
                            <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <span class="block text-2xs font-extrabold uppercase text-slate-400">Estado de trámite</span>
                                    <span class="text-sm font-bold text-slate-800 dark:text-slate-200">{{ $socio->decision_medica === 'no_requerido' ? 'Evaluación médica resuelta' : ($requisitoMedicoCumplido ? 'Requisito médico cumplido' : 'Consultar con la dueña para continuar.') }}</span>
                                </div>
                            </div>

                            <div class="pt-2 border-t border-slate-100 dark:border-slate-700">
                                <p class="mb-2 text-xs text-slate-500">Recepción no puede consultar ni registrar documentación médica.</p>
                                <button type="button" wire:click="enviarSolicitudRevisionMedica" class="btn-secondary">
                                    Solicitar revisión administrativa
                                </button>
                            </div>
                        </div>
                    @endcan
                </div>

                @if(auth()->user()->esDuena())
                <!-- Historial de Aptos Físicos -->
                <div class="bg-white dark:bg-slate-800 shadow-xl rounded-3xl border border-slate-100 dark:border-slate-800 p-8">
                    <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-700 pb-4 mb-4">
                        <h3 class="text-lg font-black text-slate-900 dark:text-white uppercase tracking-wider">Historial de Aptos Físicos</h3>
                        <a href="{{ route('aptos-fisicos.create', $socio->id) }}" class="btn-primary">
                            <svg class="w-3.5 h-3.5 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h.01M9 21h6a2 2 0 002-2V5a2 2 0 00-2-2H9a2 2 0 00-2 2v14a2 2 0 002 2zm3-3h.01M9 17h.01M9 13h.01M12 13h.01M15 13h.01M9 9h.01M12 9h.01M15 9h.01"></path>
                            </svg>
                            Registrar Apto
                        </a>
                    </div>
                    
                    <div class="table-container">
                        <table class="custom-table">
                            <thead>
                                <tr class="custom-table-head">
                                    <th class="custom-table-th">Emisión</th>
                                    <th class="custom-table-th">Vencimiento</th>
                                    <th class="custom-table-th">Estado</th>
                                    <th class="custom-table-th text-right">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                @forelse($historialAptos as $apto)
                                    @php
                                        $esVencido = $apto->fecha_vencimiento->isPast() || $apto->estado === 'vencido';
                                    @endphp
                                    <tr class="custom-table-row">
                                        <td class="custom-table-td font-bold">{{ $apto->fecha_emision->format('d/m/Y') }}</td>
                                        <td class="custom-table-td font-bold">
                                            @if($esVencido)
                                                <span class="text-rose-600 dark:text-rose-400">{{ $apto->fecha_vencimiento->format('d/m/Y') }}</span>
                                            @else
                                                <span class="text-emerald-600 dark:text-emerald-400">{{ $apto->fecha_vencimiento->format('d/m/Y') }}</span>
                                            @endif
                                        </td>
                                        <td class="custom-table-td">
                                            @if(!$esVencido)
                                                <span class="badge-success">
                                                    VIGENTE
                                                </span>
                                            @else
                                                <span class="badge-danger">
                                                    VENCIDO
                                                </span>
                                            @endif
                                        </td>
                                        <td class="custom-table-td text-right space-x-1">
                                            <a href="{{ route('aptos-fisicos.download', $apto->id) }}" target="_blank" class="btn-action-view">
                                                Ver Certificado
                                            </a>
                                            @if(auth()->check() && auth()->user()->esDuena())
                                                <a href="{{ route('aptos-fisicos.edit', $apto->id) }}" class="btn-action-edit" wire:navigate>
                                                    Editar
                                                </a>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="custom-table-td text-center text-slate-400 dark:text-slate-500 italic">
                                            No se han registrado certificados para este socio.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                @endif

                <!-- Historial de Asistencias (Accesos) -->
                <div class="bg-white dark:bg-slate-800 shadow-xl rounded-3xl border border-slate-100 dark:border-slate-800 p-8">
                    <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-700 pb-4 mb-4">
                        <h3 class="text-lg font-black text-slate-900 dark:text-white uppercase tracking-wider">Historial de Accesos</h3>
                        <span class="text-2xs font-extrabold bg-slate-100 dark:bg-slate-700 text-slate-500 dark:text-slate-400 px-2 py-1 rounded-md">Todos los registros</span>
                    </div>

                    <div class="table-container">
                        <table class="custom-table">
                            <thead>
                                <tr class="custom-table-head">
                                    <th class="custom-table-th">Fecha</th>
                                    <th class="custom-table-th">Ingreso</th>
                                    <th class="custom-table-th">Salida</th>
                                    <th class="custom-table-th">Permanencia</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                @forelse($asistenciasPaginadas as $asistencia)
                                    <tr class="custom-table-row">
                                        <td class="custom-table-td font-bold">{{ $asistencia->fecha->format('d/m/Y') }}</td>
                                        <td class="custom-table-td font-mono text-slate-500 dark:text-slate-300 font-semibold">
                                            {{ \Carbon\Carbon::parse($asistencia->hora_ingreso)->format('H:i:s') }}
                                        </td>
                                        <td class="custom-table-td font-mono text-slate-500 dark:text-slate-300 font-semibold">
                                            @if($asistencia->cierre_automatico_at)
                                                {{ $asistencia->salida_mostrada }}
                                            @elseif($asistencia->hora_salida)
                                                {{ \Carbon\Carbon::parse($asistencia->hora_salida)->format('H:i:s') }}
                                            @else
                                                <span class="badge-success">En sala</span>
                                            @endif
                                        </td>
                                        <td class="custom-table-td">
                                            @unless($asistencia->estaAbierta())
                                                <span class="badge-info">
                                                    {{ $asistencia->permanencia_formateada }}
                                                </span>
                                            @else
                                                <span class="badge-success animate-pulse">
                                                    {{ $asistencia->permanencia_formateada }}
                                                </span>
                                            @endunless
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="custom-table-td text-center text-slate-400 dark:text-slate-500 italic">
                                            No se han registrado visitas para este socio.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <!-- Paginación de Asistencias del Socio -->
                    <div class="mt-4">
                        {{ $asistenciasPaginadas->links() }}
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>
