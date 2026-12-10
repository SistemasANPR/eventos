<?php

declare(strict_types=1);

namespace App\Support\Landings;

use App\Enums\LandingBlockType;
use App\Enums\LandingPage;
use App\Models\Event;
use Illuminate\Support\Str;
use LogicException;

/**
 * Plantilla predeterminada de la landing de un evento (plan 022, DA-3, DA-6): portada, datos del
 * evento, convocatorias y ejes. La portada toma el nombre del evento en cada uno de sus idiomas; los
 * demás bloques no guardan copia de datos. Cada llamada genera identificadores nuevos.
 */
final class LandingTemplate
{
    /** @return list<array<string, mixed>> */
    public static function blocks(Event $event): array
    {
        $title = [];

        foreach ($event->offeredLocales() as $locale) {
            $name = (string) $event->getTranslation('name', $locale, false);

            if ($name !== '') {
                $title[$locale] = Str::limit($name, 160, '');
            }
        }

        // Sin un nombre en el idioma base no hay título válido: se usa el que tenga el evento.
        $title[$event->default_locale] ??= Str::limit((string) $event->getTranslation('name', $event->default_locale, true), 160, '');

        return [
            self::block($event, LandingBlockType::Hero, ['title' => $title]),
            self::block($event, LandingBlockType::EventInfo, []),
            self::block($event, LandingBlockType::Calls, []),
            self::block($event, LandingBlockType::Tracks, []),
        ];
    }

    /**
     * Plantilla de la landing de una convocatoria (plan 033): portada con estado y cuenta regresiva, fechas, ejes,
     * requisitos, pasos, preguntas y anuncio de otras convocatorias. Solo es la ESTRUCTURA: cada sección sale vacía y
     * muestra lo mismo que la página automática de la convocatoria (sus textos propios, si los tiene, y sus datos
     * reales); el organizador escribe solo lo que quiera cambiar. Así el editor y la página pública coinciden.
     *
     * @return list<array<string, mixed>>
     */
    public static function callBlocks(Event $event): array
    {
        return array_map(
            static fn (LandingBlockType $type): array => self::block($event, $type, []),
            [
                LandingBlockType::CallHero,
                LandingBlockType::CallDates,
                LandingBlockType::CallAxes,
                LandingBlockType::CallRequirements,
                LandingBlockType::CallSteps,
                LandingBlockType::Faq,
                LandingBlockType::CallPromos,
            ],
        );
    }

    /**
     * Plantilla de la landing de una página pública (plan 041): una portada con el título y la descripción de la página en cada
     * idioma del evento. El directorio de registrados va debajo, lo pinta la propia página; no es un bloque guardado.
     *
     * @return list<array<string, mixed>>
     */
    public static function pageBlocks(Event $event, LandingPage $page): array
    {
        $title = [];
        $subtitle = [];

        foreach ($event->offeredLocales() as $locale) {
            $title[$locale] = (string) trans("landings.pages.{$page->value}.title", [], $locale);
            $subtitle[$locale] = (string) trans("landings.pages.{$page->value}.subtitle", [], $locale);
        }

        return [self::block($event, LandingBlockType::Hero, ['title' => $title, 'subtitle' => $subtitle, 'tone' => 'light'])];
    }

    /**
     * Cada bloque pasa por las reglas de su tipo: la plantilla nunca produce algo que el editor rechazaría.
     *
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    private static function block(Event $event, LandingBlockType $type, array $content): array
    {
        $checked = LandingBlockRules::check($type, $content, $event->offeredLocales(), $event->default_locale);

        if ($checked['errors'] !== []) {
            throw new LogicException('La plantilla de la landing no cumple las reglas de «'.$type->value.'»: '.json_encode($checked['errors']));
        }

        return ['id' => (string) Str::uuid(), 'type' => $type->value, ...$checked['content']];
    }
}
