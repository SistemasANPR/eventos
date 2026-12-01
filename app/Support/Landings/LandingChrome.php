<?php

declare(strict_types=1);

namespace App\Support\Landings;

use App\Enums\LandingBlockType;
use App\Models\Event;
use App\Models\Organization;

/**
 * Encabezado y pie del sitio de la landing del evento (plan 033, DA-10). Son bloques fijos: la landing del evento
 * SIEMPRE los tiene, el encabezado arriba y el pie abajo, una vez cada uno, y no se eligen de la biblioteca. Mientras
 * nadie los edita no están guardados: el editor y el sitio público los completan con valores por defecto (el nombre
 * de la organización), así que las páginas del evento y de sus convocatorias nunca quedan sin barra ni pie.
 */
final class LandingChrome
{
    public const HEADER_ID = 'chrome-header';

    public const FOOTER_ID = 'chrome-footer';

    /**
     * Completa los bloques guardados con el encabezado y el pie que les falten y los deja en su sitio.
     *
     * @param  array<array-key, mixed>  $blocks
     * @return list<array<string, mixed>>
     */
    public static function ensure(array $blocks, Event $event, Organization $organization): array
    {
        $blocks = array_values(array_map(static fn (mixed $block): array => (array) $block, $blocks));
        $has = static fn (LandingBlockType $type): bool => array_filter($blocks, static fn (array $block): bool => ($block['type'] ?? null) === $type->value) !== [];

        if (! $has(LandingBlockType::SiteHeader)) {
            $blocks[] = self::defaultHeader($event, $organization);
        }

        if (! $has(LandingBlockType::SiteFooter)) {
            $blocks[] = self::defaultFooter($event, $organization);
        }

        return self::pin($blocks);
    }

    /**
     * El encabezado va primero y el pie al final; el resto conserva su orden.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return list<array<string, mixed>>
     */
    public static function pin(array $blocks): array
    {
        $is = static fn (array $block, LandingBlockType $type): bool => ($block['type'] ?? null) === $type->value;

        $headers = array_values(array_filter($blocks, static fn (array $block): bool => $is($block, LandingBlockType::SiteHeader)));
        $footers = array_values(array_filter($blocks, static fn (array $block): bool => $is($block, LandingBlockType::SiteFooter)));
        $middle = array_values(array_filter($blocks, static fn (array $block): bool => ! $is($block, LandingBlockType::SiteHeader) && ! $is($block, LandingBlockType::SiteFooter)));

        return [...$headers, ...$middle, ...$footers];
    }

    /** @return array<string, mixed> */
    public static function defaultHeader(Event $event, Organization $organization): array
    {
        return [
            'id' => self::HEADER_ID,
            'type' => LandingBlockType::SiteHeader->value,
            'brand' => self::everyLocale($event, $organization->name),
            'tagline' => null,
            'url' => null,
            'logo' => 'show',
            'style' => 'brand',
            'links' => [],
            'ctaUrl' => null,
            'ctaLabel' => null,
            'callsMode' => 'all',
            'calls' => [],
        ];
    }

    /** @return array<string, mixed> */
    public static function defaultFooter(Event $event, Organization $organization): array
    {
        return [
            'id' => self::FOOTER_ID,
            'type' => LandingBlockType::SiteFooter->value,
            'title' => self::everyLocale($event, $organization->name),
            'text' => null,
            'links' => [],
            'ctaUrl' => null,
            'ctaLabel' => null,
            'copyright' => null,
        ];
    }

    /** @return array<string, string> el mismo texto en cada idioma del evento */
    private static function everyLocale(Event $event, string $text): array
    {
        return array_fill_keys($event->offeredLocales(), $text);
    }
}
