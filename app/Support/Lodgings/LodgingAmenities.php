<?php

declare(strict_types=1);

namespace App\Support\Lodgings;

/**
 * Lista fija de servicios que un hospedaje puede ofrecer (plan 040, DA-3). Se guardan las claves; el texto de cada una
 * vive en `lang/<idioma>/lodgings.php` (`amenities.<clave>`), así que se traduce sin tocar los datos.
 */
final class LodgingAmenities
{
    /** @var list<string> */
    public const KEYS = ['breakfast', 'wifi', 'shuttle', 'parking', 'pool', 'gym'];

    /** @return array<string, string> clave => texto en el idioma actual */
    public static function options(): array
    {
        $options = [];

        foreach (self::KEYS as $key) {
            $options[$key] = __("lodgings.amenities.{$key}");
        }

        return $options;
    }
}
