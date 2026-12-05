<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de asistencias - GymControl Fénix</title>
    <style>
        @page { size: A4 landscape; margin: 22mm 12mm 16mm 12mm; }
        body { font-family: DejaVu Sans, sans-serif; color: #1e293b; font-size: 8.5px; line-height: 1.35; margin: 0; }
        header { position: fixed; top: -16mm; left: 0; right: 0; height: 12mm; border-bottom: 1.5px solid #4f46e5; }
        footer { position: fixed; bottom: -11mm; left: 0; right: 0; height: 7mm; border-top: 1px solid #e2e8f0; color: #64748b; font-size: 7.5px; }
        .pagina:after { content: counter(page); }
        h1 { font-size: 15px; margin: 0; color: #0f172a; text-transform: uppercase; }
        h2 { font-size: 10.5px; margin: 12px 0 5px; color: #0f172a; }
        .sub { color: #64748b; font-size: 8px; }
        table { width: 100%; border-collapse: collapse; }
        .caja { background: #f1f5f9; border: 1px solid #e2e8f0; padding: 6px 8px; margin-bottom: 8px; }
        .caja td { padding: 1.5px 4px; vertical-align: top; }
        .totales td { border: 1px solid #e2e8f0; padding: 5px 8px; text-align: center; }
        .totales .num { font-size: 14px; font-weight: bold; color: #0f172a; }
        .totales .lbl { font-size: 7.5px; color: #64748b; text-transform: uppercase; }
        .datos th { background: #f8fafc; color: #475569; text-align: left; padding: 4px 5px; border-bottom: 1.5px solid #cbd5e1; font-size: 7.5px; text-transform: uppercase; }
        .datos td { padding: 3.5px 5px; border-bottom: 1px solid #eef2f7; vertical-align: top; }
        .datos tr { page-break-inside: avoid; }
        .datos thead { display: table-header-group; }
        .disciplina td { background: #eef2ff; font-weight: bold; }
        .derecha { text-align: right; }
        .tenue { color: #64748b; }
        .columnas td.col { width: 33%; vertical-align: top; padding-right: 8px; }
    </style>
</head>
<body>
    <header>
        <table>
            <tr>
                <td>
                    <h1>Reporte de asistencias</h1>
                    <div class="sub">GymControl Fénix · Ingresos, salidas y asistencia a clases</div>
                </td>
                <td class="derecha sub">
                    Emitido el {{ now()->format('d/m/Y H:i') }}<br>
                    {{ $filtro->descripcionPeriodo() }}
                </td>
            </tr>
        </table>
    </header>

    <footer>
        <table>
            <tr>
                <td>GymControl Fénix · Reporte de asistencias · Generado por {{ $generadoPor }}</td>
                <td class="derecha">Página <span class="pagina"></span></td>
            </tr>
        </table>
    </footer>

    <div class="caja">
        <table>
            @foreach(array_chunk($descripcionFiltros, 2, true) as $par)
                <tr>
                    @foreach($par as $etiqueta => $valor)
                        <td style="width: 50%;"><strong>{{ $etiqueta }}:</strong> {{ $valor }}</td>
                    @endforeach
                </tr>
            @endforeach
        </table>
    </div>

    <table class="totales">
        <tr>
            <td><div class="num">{{ $resumen['total']['asistencias'] }}</div><div class="lbl">Asistencias</div></td>
            <td><div class="num">{{ $resumen['total']['socios'] }}</div><div class="lbl">Socios distintos</div></td>
            @if($resumen['cupo'])
                <td><div class="num">{{ $resumen['cupo']['inscriptos'] }}/{{ $resumen['cupo']['cupo'] }}</div><div class="lbl">Cupo del grupo (inscripciones)</div></td>
                <td><div class="num">{{ $resumen['cupo']['presentes'] }}</div><div class="lbl">Presentes en {{ $resumen['cupo']['clases'] === 1 ? 'la clase' : $resumen['cupo']['clases'].' clases' }}</div></td>
            @endif
        </tr>
    </table>

    <table class="columnas" style="margin-top: 6px;">
        <tr>
            <td class="col">
                <h2>Totales diarios</h2>
                <table class="datos">
                    <thead><tr><th>Día</th><th class="derecha">Asistencias</th><th class="derecha">Socios</th></tr></thead>
                    <tbody>
                        @forelse($resumen['por_dia'] as $fila)
                            <tr><td>{{ $fila['fecha']->format('d/m/Y') }}</td><td class="derecha">{{ $fila['asistencias'] }}</td><td class="derecha">{{ $fila['socios'] }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="tenue">Sin asistencias.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </td>
            <td class="col">
                <h2>Totales mensuales</h2>
                <table class="datos">
                    <thead><tr><th>Mes</th><th class="derecha">Asistencias</th><th class="derecha">Socios</th></tr></thead>
                    <tbody>
                        @forelse($resumen['por_mes'] as $fila)
                            <tr><td>{{ $fila['mes']->format('m/Y') }}</td><td class="derecha">{{ $fila['asistencias'] }}</td><td class="derecha">{{ $fila['socios'] }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="tenue">Sin asistencias.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </td>
            <td class="col">
                <h2>Por disciplina, grupo y horario</h2>
                <table class="datos">
                    <thead><tr><th>Clase</th><th class="derecha">Asist.</th><th class="derecha">Socios</th></tr></thead>
                    <tbody>
                        @forelse($resumen['desglose'] as $nombreDisciplina => $bloque)
                            <tr class="disciplina"><td>{{ $nombreDisciplina }}</td><td class="derecha">{{ $bloque['total']['asistencias'] }}</td><td class="derecha">{{ $bloque['total']['socios'] }}</td></tr>
                            @foreach($bloque['grupos'] as $fila)
                                <tr><td>&nbsp;&nbsp;{{ $fila['grupo'] }} · {{ $fila['horario'] }}</td><td class="derecha">{{ $fila['asistencias'] }}</td><td class="derecha">{{ $fila['socios'] }}</td></tr>
                            @endforeach
                        @empty
                            <tr><td colspan="3" class="tenue">Sin asistencias a clases.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </td>
        </tr>
    </table>

    <h2>Detalle ({{ count($asistencias) }} {{ count($asistencias) === 1 ? 'registro' : 'registros' }})</h2>
    <table class="datos">
        <thead>
            <tr>
                <th>Fecha</th>
                <th>Socio</th>
                <th>DNI</th>
                <th>Disciplina</th>
                <th>Grupo</th>
                <th>Horario</th>
                <th>Estado de asistencia</th>
                <th>Entrada</th>
                <th>Salida</th>
                <th>Permanencia</th>
            </tr>
        </thead>
        <tbody>
            @forelse($asistencias as $asistencia)
                @php($clases = $asistencia->asistenciasClases)
                <tr>
                    <td>{{ $asistencia->fecha->format('d/m/Y') }}</td>
                    <td><strong>{{ $asistencia->socio?->apellido }}, {{ $asistencia->socio?->nombre }}</strong></td>
                    <td>{{ $asistencia->socio?->dni }}</td>
                    @if($clases->isEmpty())
                        <td class="tenue">—</td>
                        <td class="tenue">Grupo no registrado</td>
                        <td class="tenue">—</td>
                        <td class="tenue">—</td>
                    @else
                        <td>{!! $clases->map(fn ($c) => e($c->grupo?->disciplina?->nombre ?? '—'))->implode('<br>') !!}</td>
                        <td>{!! $clases->map(fn ($c) => e($c->grupo?->nombre ?? 'Grupo no registrado'))->implode('<br>') !!}</td>
                        <td>{!! $clases->map(fn ($c) => e($filtro->etiquetaHorarioDeMarca($c)))->implode('<br>') !!}</td>
                        <td>{!! $clases->map(fn ($c) => e(\App\Support\FiltroAsistencias::etiquetaEstado($c->estado)))->implode('<br>') !!}</td>
                    @endif
                    <td>{{ substr($asistencia->hora_ingreso, 0, 5) }}</td>
                    <td>
                        @if($asistencia->cierre_automatico_at)
                            Cierre automático · salida no registrada
                        @elseif($asistencia->hora_salida)
                            {{ $asistencia->fecha_salida && ! $asistencia->fecha_salida->isSameDay($asistencia->fecha) ? $asistencia->fecha_salida->format('d/m/Y').' ' : '' }}{{ substr($asistencia->hora_salida, 0, 5) }}
                        @else
                            En sala
                        @endif
                    </td>
                    <td>{{ $asistencia->permanencia_formateada }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="tenue" style="text-align: center; padding: 12px;">
                        No hay asistencias que coincidan con los filtros en el período indicado.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
