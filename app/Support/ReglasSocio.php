<?php

namespace App\Support;

/**
 * Reglas de formato de los datos personales de socios, compartidas por los
 * formularios de alta y edición y por la API.
 */
class ReglasSocio
{
    /** DNI de 1.000.000 a 99.999.999, solo números y sin ceros a la izquierda (descarta 0000000). */
    public const PATRON_DNI = '/^[1-9]\d{6,7}$/';

    /** Teléfono: números, +, espacios y guiones, de 8 a 20 caracteres. */
    public const PATRON_TELEFONO = '/^[0-9+\- ]{8,20}$/';

    /** Al menos 6 números en el teléfono (descarta valores como «+ - - - -»). */
    public const PATRON_TELEFONO_DIGITOS = '/^(?:\D*\d){6,}\D*$/';

    /** Letras (con tildes, diéresis y ñ) separadas por un espacio, apóstrofe o guion. */
    public const PATRON_NOMBRE = "/^\p{Latin}+(?:[ '’\-]\p{Latin}+)*$/u";

    public static function dni(): array
    {
        return ['required', 'string', 'regex:'.self::PATRON_DNI];
    }

    public static function telefono(): array
    {
        return ['nullable', 'string', 'regex:'.self::PATRON_TELEFONO, 'regex:'.self::PATRON_TELEFONO_DIGITOS];
    }

    public static function nombre(): array
    {
        return ['required', 'string', 'min:2', 'max:255', 'regex:'.self::PATRON_NOMBRE];
    }

    /**
     * @return array<string, string>
     */
    public static function mensajes(string $prefijo = ''): array
    {
        return [
            $prefijo.'dni.regex' => 'El DNI tiene que tener solo números, entre 1.000.000 y 99.999.999.',
            $prefijo.'celular.regex' => 'El teléfono admite solo números, +, espacios y guiones (de 8 a 20 caracteres).',
            $prefijo.'nombre.regex' => 'El nombre admite solo letras, espacios, apóstrofes y guiones.',
            $prefijo.'apellido.regex' => 'El apellido admite solo letras, espacios, apóstrofes y guiones.',
        ];
    }

    /**
     * Normaliza espacios repetidos antes de validar.
     */
    public static function limpiarTexto(?string $valor): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $valor));
    }
}
