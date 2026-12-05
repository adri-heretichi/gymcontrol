<?php

namespace App\Livewire;

use App\Livewire\Concerns\SyncsGymState;
use App\Services\ControlAccesoService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Locked;
use Livewire\Component;

class TerminalAcceso extends Component
{
    use SyncsGymState;

    protected array $gymSyncResources = ['availability'];

    protected bool $gymSyncPublic = true;

    public $pin = '';

    #[Locked]
    public ?string $operacion = null;

    public ?int $minutosPermanencia = null;

    public ?string $salidaRegistradaEn = null;

    public bool $datosOperativosActualizados = false;

    protected function refreshGymReadState(): void
    {
        if (in_array('availability', $this->gymSyncIncomingResources, true) || (in_array('*', $this->gymSyncIncomingResources, true) && $this->estadoAcceso !== null)) {
            $this->datosOperativosActualizados = true;
        }
    }

    // Estados para la respuesta visual
    public $mensajeAcceso = null;

    public $estadoAcceso = null; // 'exito' (verde), 'salida' (naranja), 'error' (rojo)

    public $socioInfo = null;

    public $motivoRechazo = '';

    public $actividadAcceso = null;

    public $horarioAcceso = null;

    public array $opcionesActividad = [];

    public $grupoSeleccionado = null;

    // Propiedades para la consulta del clima
    public $temperatura;

    public $humedad;

    public $viento;

    public $iconoClima;

    public $descripcionClima;

    public $climaCargado = false;

    /**
     * Inicialización del componente.
     */
    public function mount()
    {
        $this->cargarClima();
    }

    /**
     * Consulta la API del clima de Open-Meteo para Formosa, Argentina.
     */
    public function cargarClima()
    {
        try {
            $response = Http::timeout(15)->get('https://api.open-meteo.com/v1/forecast?latitude=-26.18&longitude=-58.18&current=temperature_2m,relative_humidity_2m,weather_code,wind_speed_10m&timezone=America%2FArgentina%2FSalta');

            if ($response->successful()) {
                $data = $response->json();
                $current = $data['current'] ?? null;

                if ($current) {
                    $this->temperatura = $current['temperature_2m'] ?? null;
                    $this->humedad = $current['relative_humidity_2m'] ?? null;
                    $this->viento = $current['wind_speed_10m'] ?? null;
                    $code = $current['weather_code'] ?? null;

                    $this->mapearClima($code);
                    $this->climaCargado = true;
                } else {
                    $this->climaCargado = false;
                }
            } else {
                $this->climaCargado = false;
                Log::warning('Clima: respuesta no exitosa. Status: '.$response->status());
            }
        } catch (\Exception $e) {
            $this->climaCargado = false;
            Log::error('Error clima terminal: '.$e->getMessage());
        }
    }

    /**
     * Mapea el código del clima (weather_code) a su respectivo ícono y descripción.
     */
    private function mapearClima($code)
    {
        if ($code === 0) {
            $this->iconoClima = '☀️';
            $this->descripcionClima = 'Despejado';
        } elseif (in_array($code, [1, 2, 3])) {
            $this->iconoClima = '🌤️';
            $this->descripcionClima = 'Parcialmente nublado';
        } elseif (in_array($code, [45, 48])) {
            $this->iconoClima = '🌫️';
            $this->descripcionClima = 'Neblina';
        } elseif (in_array($code, [51, 53, 55, 61, 63, 65])) {
            $this->iconoClima = '🌧️';
            $this->descripcionClima = 'Lluvia';
        } elseif (in_array($code, [71, 73, 75])) {
            $this->iconoClima = '🌨️';
            $this->descripcionClima = 'Nieve';
        } elseif (in_array($code, [80, 81, 82])) {
            $this->iconoClima = '🌦️';
            $this->descripcionClima = 'Lluvias dispersas';
        } elseif (in_array($code, [95, 96, 99])) {
            $this->iconoClima = '⛈️';
            $this->descripcionClima = 'Tormenta';
        } else {
            $this->iconoClima = '🌡️';
            $this->descripcionClima = 'Variable';
        }
    }

    /**
     * Limpia los estados y variables para el próximo socio.
     */
    public function resetState()
    {
        $this->resetErrorBag();
        $this->pin = '';
        $this->operacion = null;
        $this->minutosPermanencia = null;
        $this->salidaRegistradaEn = null;
        $this->mensajeAcceso = null;
        $this->estadoAcceso = null;
        $this->socioInfo = null;
        $this->motivoRechazo = '';
        $this->actividadAcceso = null;
        $this->horarioAcceso = null;
        $this->opcionesActividad = [];
        $this->grupoSeleccionado = null;
    }

    public function seleccionarOperacion(string $operacion): void
    {
        abort_unless(in_array($operacion, ['ingreso', 'salida'], true), 422);

        $this->resetState();
        $this->operacion = $operacion;
    }

    public function appendDigit(string $digit): void
    {
        if (! preg_match('/^\d$/', $digit)) {
            $this->addError('pin', 'El teclado solo admite números.');

            return;
        }

        if (! preg_match('/^\d{0,6}$/', $this->pin)) {
            $this->pin = '';
        }

        if (strlen($this->pin) >= 6) {
            return;
        }

        $this->pin .= $digit;
        $this->resetErrorBag('pin');
    }

    public function removeLastDigit(): void
    {
        $this->pin = substr($this->pin, 0, -1);
        $this->resetErrorBag('pin');
    }

    public function clearPin(): void
    {
        $this->pin = '';
        $this->resetErrorBag('pin');
    }

    /**
     * Procesa el PIN ingresado o leído por el escáner USB.
     */
    public function procesar()
    {
        $this->datosOperativosActualizados = false;
        if (! in_array($this->operacion, ['ingreso', 'salida'], true)) {
            $this->addError('operacion', 'Elegí si querés registrar un ingreso o una salida.');

            return;
        }

        $term = trim($this->pin);
        $this->pin = '';
        $this->resetErrorBag('pin');

        if (empty($term)) {
            return;
        }

        if (! preg_match('/^\d{6}$/', $term)) {
            $this->addError('pin', 'Ingresá un PIN válido de seis números.');

            return;
        }

        $this->realizarMarcado($term);
    }

    protected function realizarMarcado(string $pin)
    {
        $controlAcceso = app(ControlAccesoService::class);
        $resultado = $this->operacion === 'salida'
            ? $controlAcceso->registrarSalidaPorCredencial(
                identificador: $pin,
                metodo: ControlAccesoService::METODO_PIN,
                metodoSalida: 'pin_terminal'
            )
            : $controlAcceso->registrarIngreso(
                identificador: $pin,
                metodo: ControlAccesoService::METODO_PIN,
                grupoId: $this->grupoSeleccionado ? (int) $this->grupoSeleccionado : null
            );
        $resultado = $controlAcceso->ocultarDetalleMedico($resultado);

        $this->estadoAcceso = $resultado['autorizado']
            ? ($this->operacion === 'salida' ? 'salida' : 'exito')
            : 'error';
        $this->minutosPermanencia = isset($resultado['minutos_permanencia'])
            ? (int) $resultado['minutos_permanencia']
            : null;
        $asistencia = $resultado['asistencia'] ?? null;
        $this->salidaRegistradaEn = $this->operacion === 'salida'
            && $asistencia?->fecha_salida
            && $asistencia->hora_salida
                ? $asistencia->fecha_salida->format('d/m/Y').' '.$asistencia->hora_salida
                : null;
        $this->socioInfo = $resultado['socio'];
        $this->mensajeAcceso = $resultado['mensaje'];
        $this->motivoRechazo = $resultado['autorizado'] ? '' : $resultado['mensaje'];
        $this->actividadAcceso = $resultado['actividad'];
        $this->horarioAcceso = $resultado['horario'];
        $this->opcionesActividad = $resultado['codigo'] === 'actividad_ambigua'
            ? ($resultado['actividad']['opciones'] ?? [])
            : [];
        $this->grupoSeleccionado = null;

        if ($resultado['autorizado'] && $this->operacion === 'ingreso') {
            $this->dispatch('asistenciaRegistrada');
        }
    }

    public function render()
    {
        return view('livewire.terminal-acceso')
            ->layout('layouts.terminal');
    }
}
