<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Reglas comunes de las correcciones directas de la dueña (permanencias y
 * asistencias a clase): motivo obligatorio, igual que en las solicitudes, y
 * confirmación extra para registros de más de 30 días.
 */
class ReglasCorreccion
{
    public const MOTIVO_MINIMO = 10;

    public const MOTIVO_MAXIMO = 1000;

    public const DIAS_SIN_CONFIRMACION = 30;

    public static function validarMotivo(?string $motivo): string
    {
        $motivo = trim((string) $motivo);
        $largo = mb_strlen($motivo);

        if ($largo < self::MOTIVO_MINIMO || $largo > self::MOTIVO_MAXIMO) {
            throw ValidationException::withMessages([
                'motivo' => 'Indicá el motivo de la corrección (entre '.self::MOTIVO_MINIMO.' y '.self::MOTIVO_MAXIMO.' caracteres).',
            ]);
        }

        return $motivo;
    }

    public static function antiguedadEnDias(Carbon|string|null $fecha): int
    {
        if ($fecha === null) {
            return 0;
        }

        return (int) Carbon::parse($fecha)->startOfDay()
            ->diffInDays(Carbon::now(config('app.timezone'))->startOfDay(), false);
    }

    public static function requiereConfirmacion(Carbon|string|null $fecha): bool
    {
        return self::antiguedadEnDias($fecha) > self::DIAS_SIN_CONFIRMACION;
    }

    public static function exigirConfirmacionSiCorresponde(Carbon|string|null $fecha, bool $confirmado): void
    {
        if (self::requiereConfirmacion($fecha) && ! $confirmado) {
            throw ValidationException::withMessages([
                'confirmacion' => 'El registro tiene más de '.self::DIAS_SIN_CONFIRMACION.' días: confirmá que querés corregirlo.',
            ]);
        }
    }
}
