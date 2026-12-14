<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Páginas públicas propias de un evento que tienen su landing editable (plan 041): el directorio de patrocinadores y el de
 * hospedajes. Cada una es una fila de `event_landings` con `page` (sin `call_id`); `NULL` es la landing del evento y la de
 * una convocatoria. El valor es también el segmento de la dirección canónica: `…/events/{evento}/sponsors` y `…/lodgings`.
 */
enum LandingPage: string
{
    case Sponsors = 'sponsors';
    case Lodgings = 'lodgings';

    /** Dirección en español que redirige a la canónica (las rutas del proyecto van en inglés, ADR-0006). */
    public function spanishAlias(): string
    {
        return match ($this) {
            self::Sponsors => 'patrocinadores',
            self::Lodgings => 'hospedajes',
        };
    }

    /** Nombre de la ruta pública canónica. */
    public function routeName(): string
    {
        return "events.{$this->value}.index";
    }
}
