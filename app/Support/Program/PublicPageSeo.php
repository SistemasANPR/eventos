<?php

declare(strict_types=1);

namespace App\Support\Program;

use App\Models\Event;
use Illuminate\Http\Request;

/**
 * Direcciones absolutas para `canonical` y `hreflang` de las páginas públicas del programa (plan 029,
 * CA-029-18, DA-9 y DA-10). El `canonical` lleva `?lang=` solo si el idioma pedido no es el idioma por
 * defecto del evento; cada alternativa lleva el suyo explícito. Solo se anuncian es y en: el producto no
 * ofrece portugués.
 */
final class PublicPageSeo
{
    /** Idiomas que el producto sabe mostrar; el resto de los del evento no se anuncia. */
    private const ANNOUNCED_LOCALES = ['es', 'en'];

    /**
     * @param  array<string, string>  $parameters  parámetros de la ruta, sin `?lang=`
     * @param  array<string, string>  $query  otros parámetros que identifican el contenido (p. ej. `day`)
     * @return array{canonicalUrl: string, alternates: list<array{locale: string, url: string}>}
     */
    public static function for(Request $request, Event $event, string $routeName, array $parameters, array $query = []): array
    {
        $language = PublicProgramLinks::explicitLanguage($request, $event);
        $canonicalLanguage = $language === $event->default_locale ? null : $language;

        $alternates = [];
        foreach ($event->offeredLocales() as $locale) {
            if (in_array($locale, self::ANNOUNCED_LOCALES, true)) {
                $alternates[] = ['locale' => $locale, 'url' => route($routeName, [...$parameters, 'lang' => $locale, ...$query])];
            }
        }

        return [
            'canonicalUrl' => route($routeName, [...$parameters, ...PublicProgramLinks::languageQuery($canonicalLanguage), ...$query]),
            'alternates' => $alternates,
        ];
    }
}
