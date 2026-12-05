<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\Socio;
use App\Models\Asistencia;
use App\Models\Pago;
use App\Support\FiltroAsistencias;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;

class ReporteController extends Controller
{
    /**
     * Genera el PDF con la Ficha de Socio completa.
     */
    public function fichaSocio(Socio $socio)
    {
        // Cargar relaciones necesarias de manera optimizada
        $socio->load([
            'membresia',
            'pagos' => function ($query) {
                $query->orderBy('fecha_pago', 'desc')->take(10);
            },
            'asistencias' => function ($query) {
                $query->orderBy('fecha', 'desc')->orderBy('hora_ingreso', 'desc')->take(15);
            },
            'aptosFisicos' => function ($query) {
                $query->orderBy('fecha_emision', 'desc');
            }
        ]);

        $pdf = Pdf::loadView('reportes.ficha-socio', compact('socio'));
        Auditoria::registrar('descarga', 'ficha_pdf_descargada', $socio);
        
        return $pdf->stream("ficha_socio_{$socio->dni}.pdf");
    }

    /**
     * Genera el PDF del historial de asistencias con los mismos filtros que /asistencias:
     * período (día, mes o rango), disciplina, grupo, día y horario de clase, socio y
     * estados. Exporta todas las filas, aunque la pantalla las pagine.
     */
    public function asistencias(Request $request)
    {
        $parametros = $request->query();
        $sinPeriodo = collect(['periodo', 'dia', 'mes', 'fechaDesde', 'fechaHasta', 'fecha_desde', 'fecha_hasta'])
            ->every(fn ($clave) => ! $request->filled($clave));
        if ($sinPeriodo) {
            // Sin período explícito se mantienen los últimos 30 días.
            $parametros['periodo'] = 'rango';
            $parametros['fechaDesde'] = now()->subDays(30)->toDateString();
            $parametros['fechaHasta'] = now()->toDateString();
        }
        $filtro = FiltroAsistencias::desdeArreglo($parametros);
        foreach (['fechaDesde', 'fechaHasta', 'fecha_desde', 'fecha_hasta', 'dia'] as $clave) {
            if ($request->filled($clave) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($clave)) !== 1) {
                return back()->with('error', 'Formato de fecha inválido.');
            }
        }
        if ($error = $filtro->error()) {
            return back()->with('error', $error);
        }

        $asistencias = $filtro->permanencias()->get();
        $resumen = $filtro->resumen();
        [$fechaDesde, $fechaHasta] = $filtro->rango();

        $pdf = Pdf::loadView('reportes.asistencias', [
            'asistencias' => $asistencias,
            'resumen' => $resumen,
            'filtro' => $filtro,
            'descripcionFiltros' => $filtro->descripcionFiltros(),
            'fechaDesde' => $fechaDesde,
            'fechaHasta' => $fechaHasta,
            'generadoPor' => auth()->user()->name,
        ]);

        Auditoria::registrar('descarga', 'reporte_asistencias_descargado', datosDespues: [
            'fecha_desde' => $fechaDesde?->toDateString(),
            'fecha_hasta' => $fechaHasta?->toDateString(),
            'filtros' => $filtro->aParametros(),
            'registros' => $asistencias->count(),
        ]);

        return $pdf->stream('reporte_asistencias.pdf');
    }

    /**
     * Genera el PDF con el listado filtrado de Pagos (Solo para Administradores).
     */
    public function pagos(Request $request)
    {
        // Defensa de seguridad de rol (adicional al middleware)
        if (! auth()->user()->esDuena()) {
            abort(403, 'Acceso denegado a reportes financieros.');
        }

        $query = Pago::with('socio.membresia');

        // Búsqueda por Socio
        if ($request->filled('buscar')) {
            $buscar = $request->input('buscar');
            $query->whereHas('socio', function ($q) use ($buscar) {
                $q->where('nombre', 'like', "%{$buscar}%")
                  ->orWhere('apellido', 'like', "%{$buscar}%")
                  ->orWhere('dni', 'like', "%{$buscar}%");
            });
        }

        // Control y definición de fechas
        $fechaDesdeInput = $request->input('fecha_desde');
        $fechaHastaInput = $request->input('fecha_hasta');

        try {
            $fechaDesde = $fechaDesdeInput ? Carbon::parse($fechaDesdeInput)->startOfDay() : now()->subDays(30)->startOfDay();
            $fechaHasta = $fechaHastaInput ? Carbon::parse($fechaHastaInput)->endOfDay() : now()->endOfDay();
        } catch (\Exception $e) {
            return back()->with('error', 'Formato de fecha inválido.');
        }

        // Validaciones de rango
        if ($fechaDesde->isAfter($fechaHasta)) {
            return back()->with('error', 'La fecha desde no puede ser posterior a la fecha hasta.');
        }

        if ($fechaDesde->diffInDays($fechaHasta) > 366) {
            return back()->with('error', 'El rango máximo de búsqueda para reportes no puede superar 1 año.');
        }

        $query->whereBetween('fecha_pago', [$fechaDesde, $fechaHasta]);

        // Filtrado por Método de Pago
        if ($request->filled('metodo_pago')) {
            $query->where('metodo_pago', $request->input('metodo_pago'));
        }

        $pagos = $query->orderBy('fecha_pago', 'desc')->get();
        $sumaTotal = $pagos->sum('importe');

        // Calcular distribución por método para resumen ejecutivo
        $metodos = [
            'efectivo' => $pagos->where('metodo_pago', 'efectivo')->sum('importe'),
            'tarjeta' => $pagos->where('metodo_pago', 'tarjeta')->sum('importe'),
            'transferencia' => $pagos->where('metodo_pago', 'transferencia')->sum('importe'),
        ];

        $pdf = Pdf::loadView('reportes.pagos', [
            'pagos' => $pagos,
            'sumaTotal' => $sumaTotal,
            'metodos' => $metodos,
            'fechaDesde' => $fechaDesde,
            'fechaHasta' => $fechaHasta,
            'filtros' => $request->only(['buscar', 'metodo_pago'])
        ]);

        Auditoria::registrar('descarga', 'reporte_pagos_descargado', datosDespues: [
            'fecha_desde' => $fechaDesde->toDateString(),
            'fecha_hasta' => $fechaHasta->toDateString(),
            'filtros' => $request->only(['buscar', 'metodo_pago']),
            'registros' => $pagos->count(),
        ]);

        return $pdf->stream('reporte_pagos.pdf');
    }

    /**
     * Genera la tarjeta imprimible del socio (PDF CR80: 85mm x 54mm).
     * Muestra únicamente el nombre/apellido en grande y el código QR centrado.
     */
    public function tarjeta(Socio $socio)
    {
        $svgData = null;
        $logoData = 'data:image/jpeg;base64,' . base64_encode(
            file_get_contents(public_path('images/fenix/logo-oficial.jpg'))
        );
        if ($socio->tieneCredencialesActivas()) {
            $svgContenido = \SimpleSoftwareIO\QrCode\Facades\QrCode::format('svg')
                ->size(200)
                ->generate(config('app.url') . '/terminal/scan/' . $socio->qr_token);
            $svgData = 'data:image/svg+xml;base64,' . base64_encode($svgContenido);
        }

        $pdf = Pdf::loadView('reportes.tarjeta', compact('socio', 'svgData', 'logoData'));
        Auditoria::registrar('descarga', 'tarjeta_pdf_descargada', $socio, datosDespues: [
            'con_qr' => $svgData !== null,
        ]);
        $pdf->setPaper([0, 0, 153.07, 243.78], 'portrait');
        $pdf->setOption('isHtml5ParserEnabled', true);
        $pdf->setOption('isRemoteEnabled', false);
        $pdf->setOption('dpi', 96);
        $pdf->setOption('margin-top', 0);
        $pdf->setOption('margin-right', 0);
        $pdf->setOption('margin-bottom', 0);
        $pdf->setOption('margin-left', 0);
        return $pdf->stream('tarjeta-socio.pdf');
    }
}
