<?php

namespace App\Services;

use App\Models\IntentoCredencial;
use App\Models\Socio;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Registra los intentos con PIN o QR y detecta patrones sospechosos para el panel
 * de la dueña: una misma credencial que falla muchas veces, muchos PIN distintos
 * probados en poco tiempo y una misma persona entrando por Terminal y por QR casi
 * al mismo tiempo.
 */
class MonitorCredencialesService
{
    public const CODIGOS_DE_CREDENCIAL_INVALIDA = ['credencial_invalida', 'credencial_revocada', 'credencial_legada'];

    public const ETIQUETAS_CANAL = [
        'terminal' => 'Terminal',
        'qr' => 'QR',
        'recepcion' => 'Recepción',
    ];

    public static function canal(string $metodo, ?string $origen): string
    {
        return match (true) {
            $origen === 'qr_movil', $metodo === ControlAccesoService::METODO_QR && $origen === null => 'qr',
            $origen === 'pin_recepcion' => 'recepcion',
            default => 'terminal',
        };
    }

    public function registrarIntento(string $identificador, string $metodo, string $canal, array $resultado): void
    {
        if ($identificador === '' || ! in_array($metodo, [ControlAccesoService::METODO_PIN, ControlAccesoService::METODO_QR], true)) {
            return;
        }

        $socio = ($resultado['socio'] ?? null) instanceof Socio ? $resultado['socio'] : null;
        $codigo = (string) ($resultado['codigo'] ?? 'desconocido');

        IntentoCredencial::query()->create([
            'huella' => Socio::huellaCredencial($identificador),
            'metodo' => $metodo,
            'canal' => mb_substr($canal, 0, 20),
            'exitoso' => ! in_array($codigo, self::CODIGOS_DE_CREDENCIAL_INVALIDA, true),
            'codigo' => mb_substr($codigo, 0, 60),
            'socio_id' => $socio?->getKey(),
            'ip' => request()?->ip(),
            'created_at' => now(),
        ]);
    }

    /**
     * Alertas de las últimas horas, de la más reciente a la más vieja.
     *
     * @return list<array{tipo: string, titulo: string, detalle: string, momento: CarbonInterface}>
     */
    public function alertas(?CarbonInterface $hasta = null): array
    {
        $hasta ??= now();
        $desde = $hasta->copy()->subHours(max(1, (int) config('gymcontrol.alertas.horas_visibles', 24)));
        $ventana = max(1, (int) config('gymcontrol.alertas.ventana_minutos', 10)) * 60;

        $intentos = IntentoCredencial::query()
            ->with('socio:id,nombre,apellido')
            ->whereBetween('created_at', [$desde, $hasta])
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(5000)
            ->get();

        return collect()
            ->merge($this->fallosRepetidos($intentos->where('exitoso', false), $ventana))
            ->merge($this->pruebaDePins($intentos->where('exitoso', false)->where('metodo', ControlAccesoService::METODO_PIN), $ventana))
            ->merge($this->terminalYQrSimultaneos($intentos->whereNotNull('socio_id')))
            ->sortByDesc(fn (array $alerta) => $alerta['momento']->getTimestamp())
            ->values()
            ->all();
    }

    private function fallosRepetidos(Collection $fallidos, int $ventana): array
    {
        $umbral = max(2, (int) config('gymcontrol.alertas.fallos_misma_credencial', 5));
        $alertas = [];

        foreach ($fallidos->groupBy('huella') as $grupo) {
            [$maximo, $ultimo] = $this->maximoEnVentana($grupo->values(), $ventana);
            if ($maximo < $umbral) {
                continue;
            }
            $socio = $grupo->first(fn ($intento) => $intento->socio)?->socio;
            $alertas[] = [
                'tipo' => 'credencial_fallida',
                'titulo' => 'Una misma credencial falló '.$maximo.' veces',
                'detalle' => sprintf(
                    '%s por %s en menos de %d minutos%s.',
                    $grupo->first()->metodo === ControlAccesoService::METODO_QR ? 'QR' : 'PIN',
                    $this->canales($grupo),
                    intdiv($ventana, 60),
                    $socio ? ' (credencial revocada de '.$socio->nombre_completo.')' : ''
                ),
                'momento' => $ultimo,
            ];
        }

        return $alertas;
    }

    private function pruebaDePins(Collection $fallidos, int $ventana): array
    {
        $umbral = max(2, (int) config('gymcontrol.alertas.pins_distintos', 8));
        $lista = $fallidos->values();
        $mejor = ['cantidad' => 0, 'inicio' => 0, 'fin' => 0];

        for ($inicio = 0, $fin = 0; $fin < $lista->count(); $fin++) {
            while ($lista[$fin]->created_at->getTimestamp() - $lista[$inicio]->created_at->getTimestamp() > $ventana) {
                $inicio++;
            }
            $distintos = $lista->slice($inicio, $fin - $inicio + 1)->pluck('huella')->unique()->count();
            if ($distintos >= $mejor['cantidad']) {
                $mejor = ['cantidad' => $distintos, 'inicio' => $inicio, 'fin' => $fin];
            }
        }

        if ($mejor['cantidad'] < $umbral) {
            return [];
        }

        $tramo = $lista->slice($mejor['inicio'], $mejor['fin'] - $mejor['inicio'] + 1);

        return [[
            'tipo' => 'prueba_de_pins',
            'titulo' => 'Se probaron '.$mejor['cantidad'].' PIN distintos',
            'detalle' => sprintf('Todos inválidos, por %s, en menos de %d minutos. Puede ser alguien intentando adivinar un PIN.', $this->canales($tramo), intdiv($ventana, 60)),
            'momento' => $tramo->last()->created_at,
        ]];
    }

    private function terminalYQrSimultaneos(Collection $intentos): array
    {
        $segundos = max(1, (int) config('gymcontrol.alertas.terminal_qr_segundos', 120));
        $alertas = [];

        foreach ($intentos->groupBy('socio_id') as $grupo) {
            $terminal = $grupo->where('canal', 'terminal')->values();
            $qr = $grupo->where('canal', 'qr')->values();
            foreach ($terminal as $porTerminal) {
                $cercano = $qr->first(fn ($porQr) => abs($porQr->created_at->getTimestamp() - $porTerminal->created_at->getTimestamp()) <= $segundos);
                if (! $cercano) {
                    continue;
                }
                $diferencia = abs($cercano->created_at->getTimestamp() - $porTerminal->created_at->getTimestamp());
                $alertas[] = [
                    'tipo' => 'terminal_y_qr',
                    'titulo' => 'Credencial usada por Terminal y QR casi al mismo tiempo',
                    'detalle' => sprintf(
                        '%s intentó entrar por la Terminal y por QR con %d segundos de diferencia. Puede haber una credencial compartida.',
                        $porTerminal->socio?->nombre_completo ?? 'Un socio',
                        $diferencia
                    ),
                    'momento' => $porTerminal->created_at->max($cercano->created_at),
                ];
                break;
            }
        }

        return $alertas;
    }

    /**
     * @return array{0: int, 1: CarbonInterface}
     */
    private function maximoEnVentana(Collection $lista, int $ventana): array
    {
        $maximo = 0;
        $ultimo = $lista->last()->created_at;
        for ($inicio = 0, $fin = 0; $fin < $lista->count(); $fin++) {
            while ($lista[$fin]->created_at->getTimestamp() - $lista[$inicio]->created_at->getTimestamp() > $ventana) {
                $inicio++;
            }
            if ($fin - $inicio + 1 >= $maximo) {
                $maximo = $fin - $inicio + 1;
                $ultimo = $lista[$fin]->created_at;
            }
        }

        return [$maximo, $ultimo];
    }

    private function canales(Collection $intentos): string
    {
        return $intentos->pluck('canal')->unique()
            ->map(fn ($canal) => self::ETIQUETAS_CANAL[$canal] ?? ucfirst($canal))
            ->implode(' y ');
    }
}
