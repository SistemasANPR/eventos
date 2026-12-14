<?php

declare(strict_types=1);

namespace App\Support\Landings;

use App\Models\Event;
use App\Models\Organization;
use App\Models\Sponsor;
use App\Models\SponsorCategory;
use App\Support\Files\MediaThumbnail;

/**
 * Los patrocinadores del evento agrupados por su categoría («Nivel») para el bloque `sponsors` de la landing (plan 033, DA-13).
 * Todo se lee AL MOSTRAR la página: el bloque no guarda copia, así que crear una categoría o un patrocinador lo refleja solo.
 * Lo que sale es solo lo público de un patrocinador (nombre, sitio web `http(s)` y la dirección PÚBLICA de su logotipo, nunca la
 * ruta del disco privado) y está acotado al evento y a la organización. Sin patrocinadores el bloque se omite.
 *
 * La forma de un grupo es `{name: ?string, sponsors: [{name, url, logoUrl}]}`; el editor recibe además el `id` de la categoría
 * (`null` en el grupo «Sin categoría») y los grupos vacíos, para elegir entre ellos.
 */
final class SponsorsBlockResolver
{
    /** Logotipos que el lienzo del editor dibuja como miniatura incrustada (cada una es una lectura del disco); el resto va sin imagen. */
    private const MAX_PREVIEW_LOGOS = 48;

    public function __construct(
        private readonly Event $event,
        private readonly Organization $organization,
        private readonly string $locale,
    ) {}

    /**
     * El bloque ya resuelto, o `null` si no hay ningún patrocinador que mostrar (el bloque se omite en la página pública).
     *
     * @param  array<string, mixed>  $block  el bloque guardado
     * @return array<string, mixed>|null
     */
    public function resolve(array $block): ?array
    {
        $groups = self::shape($this->groups(false), $block, $this->uncategorizedLabel());

        if ($groups === []) {
            return null;
        }

        return [
            'title' => $this->title($block),
            'tone' => (string) ($block['tone'] ?? 'light'),
            'align' => (string) ($block['align'] ?? 'start'),
            'logoSize' => (string) ($block['logoSize'] ?? 'md'),
            'groups' => $groups,
        ];
    }

    /**
     * Lo que el lienzo del editor necesita para dibujar el bloque y para listar, en Ajustes, las categorías con cuántos
     * patrocinadores tiene cada una: todas las categorías del evento (también las vacías) y, al final, «Sin categoría» si hay.
     *
     * @return array{groups: list<array{id: ?string, name: string, sponsors: list<array{name: string, url: ?string, logoUrl: ?string}>}>, uncategorizedLabel: string}
     */
    public function preview(): array
    {
        return ['groups' => $this->groups(true), 'uncategorizedLabel' => $this->uncategorizedLabel()];
    }

    /**
     * Los grupos del evento en el orden de las categorías (y el de los patrocinadores dentro de cada una); los patrocinadores sin
     * categoría, o con una que ya no existe, van al final en su propio grupo (`id` nulo).
     *
     * @return list<array{id: ?string, name: string, sponsors: list<array{name: string, url: ?string, logoUrl: ?string}>}>
     */
    private function groups(bool $forEditor): array
    {
        $categories = SponsorCategory::query()
            ->where('organization_id', $this->organization->id)
            ->where('event_id', $this->event->id)
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $sponsors = Sponsor::query()
            ->where('organization_id', $this->organization->id)
            ->where('event_id', $this->event->id)
            ->orderBy('position')
            ->orderBy('name')
            ->orderBy('id')
            ->limit(LandingBlockRules::MAX_SPONSORS_SHOWN)
            ->get();

        $byCategory = [];
        $loose = [];
        $logos = 0;

        foreach ($sponsors as $sponsor) {
            $card = $this->card($sponsor, $forEditor, $logos);

            if ($sponsor->sponsor_category_id !== null && $categories->contains('id', $sponsor->sponsor_category_id)) {
                $byCategory[$sponsor->sponsor_category_id][] = $card;
            } else {
                $loose[] = $card;
            }
        }

        $groups = [];

        foreach ($categories as $category) {
            $groups[] = ['id' => $category->id, 'name' => $category->name, 'sponsors' => $byCategory[$category->id] ?? []];
        }

        if ($loose !== []) {
            $groups[] = ['id' => null, 'name' => $this->uncategorizedLabel(), 'sponsors' => $loose];
        }

        return $groups;
    }

    /**
     * Qué se muestra de un patrocinador: su nombre, su sitio web (solo `http` o `https`) y su logotipo por su dirección pública
     * (en el editor, una miniatura incrustada: el evento puede no estar publicado todavía y entonces esa dirección no responde).
     *
     * @return array{name: string, url: ?string, logoUrl: ?string}
     */
    private function card(Sponsor $sponsor, bool $forEditor, int &$logos): array
    {
        $url = $sponsor->website_url;
        $logoUrl = null;

        if (is_string($sponsor->logo_path) && $sponsor->logo_path !== '') {
            if ($forEditor) {
                $logoUrl = $logos < self::MAX_PREVIEW_LOGOS ? MediaThumbnail::dataUri($sponsor->logo_path, 160) : null;
                $logos++;
            } else {
                $logoUrl = route('public.sponsors.logo', [
                    'organization' => $this->organization->slug,
                    'event' => $this->event->slug,
                    'sponsor' => $sponsor->id,
                    // Solo cambia con el archivo: el navegador no muestra el anterior durante la caché corta de la ruta.
                    'v' => hash('crc32b', $sponsor->logo_path),
                ], false);
            }
        }

        return [
            'name' => $sponsor->name,
            'url' => is_string($url) && preg_match('#^https?://#i', $url) === 1 ? $url : null,
            'logoUrl' => $logoUrl,
        ];
    }

    /**
     * Los grupos que muestra un bloque según sus ajustes: todas las categorías o solo las elegidas (un id que ya no existe se
     * ignora), sin los grupos vacíos; «Sin categoría» solo con «todas» y si no está oculto; y, con los nombres ocultos, un solo
     * grupo sin subtítulo. Es la misma regla que aplica el lienzo del editor (`resolveDraftBlock`).
     *
     * @param  list<array{id: ?string, name: string, sponsors: list<array{name: string, url: ?string, logoUrl: ?string}>}>  $groups
     * @param  array<string, mixed>  $block
     * @return list<array{name: ?string, sponsors: list<array{name: string, url: ?string, logoUrl: ?string}>}>
     */
    public static function shape(array $groups, array $block, string $uncategorizedLabel): array
    {
        $custom = ($block['mode'] ?? 'all') === 'custom';
        $chosen = [];

        foreach (is_array($block['categories'] ?? null) ? $block['categories'] : [] as $item) {
            if (is_array($item) && is_string($item['categoryId'] ?? null)) {
                $chosen[] = strtolower($item['categoryId']);
            }
        }

        $showUncategorized = ($block['showUncategorized'] ?? 'show') !== 'hide';
        $shown = [];

        foreach ($groups as $group) {
            if ($group['sponsors'] === []) {
                continue;
            }

            $keep = $group['id'] === null
                ? ! $custom && $showUncategorized
                : (! $custom || in_array(strtolower($group['id']), $chosen, true));

            if ($keep) {
                $shown[] = $group;
            }
        }

        if (($block['showCategoryNames'] ?? 'show') === 'hide') {
            $all = array_merge(...array_map(static fn (array $group): array => $group['sponsors'], $shown));

            return $all === [] ? [] : [['name' => null, 'sponsors' => $all]];
        }

        return array_map(static fn (array $group): array => ['name' => $group['name'], 'sponsors' => $group['sponsors']], $shown);
    }

    /** @param  array<string, mixed>  $block */
    private function title(array $block): ?string
    {
        $localized = $block['title'] ?? null;

        if (! is_array($localized)) {
            return null;
        }

        $text = $localized[$this->locale] ?? null;

        if (! is_string($text) || $text === '') {
            $text = $localized[$this->event->default_locale] ?? '';
        }

        $text = is_string($text) ? trim($text) : '';

        return $text === '' ? null : $text;
    }

    private function uncategorizedLabel(): string
    {
        return (string) trans('public.landing.sponsors_uncategorized', [], $this->locale);
    }
}
