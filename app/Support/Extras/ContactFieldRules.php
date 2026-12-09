<?php

declare(strict_types=1);

namespace App\Support\Extras;

/**
 * Reglas del teléfono y del correo de los campos fijos de patrocinadores y hospedajes (plan 040, CA-040-7). Una sola
 * definición para los dos módulos: el teléfono admite `+`, dígitos, espacios, paréntesis, puntos y guiones (de 5 a 40
 * caracteres) y el correo debe tener formato de correo (hasta 254).
 */
final class ContactFieldRules
{
    /** `+52 (669) 123-4567`, `6691234567`; nada de letras. */
    private const PHONE_PATTERN = '/^\+?[0-9][0-9\s().\-]{4,38}$/';

    /** @return list<string> */
    public static function phone(bool $required): array
    {
        return [$required ? 'required' : 'nullable', 'string', 'max:40', 'regex:'.self::PHONE_PATTERN];
    }

    /** @return list<string> */
    public static function email(bool $required): array
    {
        return [$required ? 'required' : 'nullable', 'string', 'max:254', 'email'];
    }
}
