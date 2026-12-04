<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Verifica el tipo real de un certificado médico por su contenido (firma del
 * archivo y tipo MIME detectado), no solo por la extensión del nombre.
 * Se aceptan PDF, JPG y PNG.
 */
class ArchivoCertificadoMedico implements ValidationRule
{
    /** Firma inicial de cada tipo aceptado => [extensión que se guarda, extensiones válidas del nombre, MIME esperados]. */
    private const TIPOS = [
        'pdf' => ["%PDF-", ['pdf'], ['application/pdf']],
        'jpg' => ["\xFF\xD8\xFF", ['jpg', 'jpeg'], ['image/jpeg', 'image/pjpeg']],
        'png' => ["\x89PNG\r\n\x1A\n", ['png'], ['image/png']],
    ];

    public const MENSAJE = 'El certificado tiene que ser un PDF, JPG o PNG real (el contenido no coincide con el tipo de archivo).';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || self::extensionReal($value) === null) {
            $fail(self::MENSAJE);
        }
    }

    /**
     * Extensión a usar al guardar (según el contenido), o null si el archivo no es válido.
     */
    public static function extensionReal(UploadedFile $archivo): ?string
    {
        $contenido = (string) $archivo->get();
        $cabecera = substr($contenido, 0, 16);
        $extensionNombre = strtolower((string) $archivo->getClientOriginalExtension());
        $mimeDetectado = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contenido) ?: '';

        foreach (self::TIPOS as $extension => [$firma, $extensionesNombre, $mimes]) {
            if (str_starts_with($cabecera, $firma)) {
                $coincideNombre = in_array($extensionNombre, $extensionesNombre, true);
                $coincideMime = in_array($mimeDetectado, $mimes, true);

                return $coincideNombre && $coincideMime ? $extension : null;
            }
        }

        return null;
    }
}
