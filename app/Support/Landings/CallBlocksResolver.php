<?php

declare(strict_types=1);

namespace App\Support\Landings;

use App\Enums\LandingBlockType;
use App\Models\CallForSubmissions;
use App\Models\Event;
use App\Models\EventLanding;
use App\Models\Organization;
use App\Support\Calls\CallLandingData;
use Closure;

/**
 * Resuelve los bloques `call_*` de la landing de una convocatoria para la página pública y para el lienzo del
 * editor (plan 033): entrega SOLO lo que el organizador escribió, en el idioma pedido (o el base del evento si
 * falta). Un campo vacío significa «usa lo de la página automática de la convocatoria» (sus textos propios, si los
 * tiene, y sus datos reales: ejes, formulario, límite de personas, fechas, otras convocatorias), que arma el
 * navegador con `buildLandingContent` para que el editor y la página pública muestren exactamente lo mismo. Las
 * fechas, el estado y el botón al formulario tampoco viajan aquí: salen de la propia convocatoria (`call`). La
 * forma es la de `PublicCall*Block` (`resources/js/types/landing.ts`).
 */
final class CallBlocksResolver
{
    /** @param  Closure(string): ?string  $imageUrl */
    public function __construct(
        private readonly Event $event,
        private readonly Organization $organization,
        private readonly CallForSubmissions $call,
        private readonly string $locale,
        private readonly Closure $imageUrl,
    ) {}

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    public function resolve(LandingBlockType $type, array $block): array
    {
        return match ($type) {
            LandingBlockType::CallHero => $this->hero($block),
            LandingBlockType::CallDates => $this->dates($block),
            LandingBlockType::CallAxes => ['title' => $this->text($block['title'] ?? null), 'intro' => $this->text($block['intro'] ?? null)],
            LandingBlockType::CallRequirements => $this->requirements($block),
            LandingBlockType::CallSteps => $this->steps($block),
            LandingBlockType::CallPromos => ['buttonLabel' => $this->text($block['buttonLabel'] ?? null), 'promos' => $this->promoCovers()],
            default => [],
        };
    }

    /**
     * Las portadas propias de las otras convocatorias del evento (la imagen de la portada de SU landing publicada),
     * por dirección de su página: lo único de los anuncios que no sale de la página automática.
     *
     * @return list<array{url: string, coverUrl: string}>
     */
    public function promoCovers(): array
    {
        $covers = [];

        /** @var list<array{slug: string, title: string, description: ?string, url: string}> $others */
        $others = CallLandingData::from($this->call, $this->event, $this->organization, $this->locale)['otherCalls'];

        foreach ($others as $other) {
            $cover = $this->coverOf($other['slug']);

            if ($cover !== null) {
                $covers[] = ['url' => $other['url'], 'coverUrl' => $cover];
            }
        }

        return $covers;
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private function hero(array $block): array
    {
        $imageId = is_array($block['image'] ?? null) ? ($block['image']['id'] ?? null) : null;
        $url = is_string($imageId) ? ($this->imageUrl)($imageId) : null;

        return [
            'title' => $this->text($block['title'] ?? null),
            'eventLine' => $this->text($block['eventLine'] ?? null),
            'lede' => $this->text($block['lede'] ?? null),
            'notice' => $this->nullable($this->text($block['notice'] ?? null)),
            'imageUrl' => $url,
            'imageAlt' => $url === null ? null : $this->nullable($this->text($block['imageAlt'] ?? null)),
        ];
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private function dates(array $block): array
    {
        $venue = $this->text($block['venueName'] ?? null);

        return [
            'timezoneLabel' => $this->nullable($this->text($block['timezoneLabel'] ?? null)),
            'resultsLabel' => $this->nullable($this->text($block['resultsLabel'] ?? null)),
            'venue' => $venue === '' ? null : ['name' => $venue, 'note' => $this->text($block['venueNote'] ?? null)],
        ];
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private function requirements(array $block): array
    {
        $items = [];

        foreach ((array) ($block['items'] ?? []) as $item) {
            $text = $this->text(((array) $item)['text'] ?? null);

            if ($text !== '') {
                $items[] = $text;
            }
        }

        return [
            'title' => $this->text($block['title'] ?? null),
            'intro' => $this->nullable($this->text($block['intro'] ?? null)),
            'items' => $items,
            'buttonLabel' => $this->text($block['buttonLabel'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private function steps(array $block): array
    {
        $steps = [];

        foreach ((array) ($block['items'] ?? []) as $item) {
            $item = (array) $item;
            $steps[] = [
                'icon' => (string) ($item['icon'] ?? 'doc'),
                'title' => $this->text($item['title'] ?? null),
                'text' => $this->text($item['text'] ?? null),
            ];
        }

        return ['title' => $this->text($block['title'] ?? null), 'steps' => $steps];
    }

    /** La portada propia de otra convocatoria: la imagen de su `call_hero` publicado, o `null`. */
    private function coverOf(string $slug): ?string
    {
        $other = CallForSubmissions::query()->where('event_id', $this->event->id)->where('slug', $slug)->first();
        $landing = $other === null ? null : EventLanding::currentPublishedForCall($other);

        if ($landing === null) {
            return null;
        }

        foreach ($landing->published_blocks ?? [] as $published) {
            if (($published['type'] ?? null) === LandingBlockType::CallHero->value && is_array($published['image'] ?? null)) {
                $id = $published['image']['id'] ?? null;

                return is_string($id) ? LandingImageUrls::forPublic($this->event, $this->organization, $landing)($id) : null;
            }
        }

        return null;
    }

    /** Texto por idioma en el idioma pedido; si falta, en el idioma base del evento. */
    private function text(mixed $localized): string
    {
        if (! is_array($localized)) {
            return '';
        }

        $text = $localized[$this->locale] ?? null;

        if (! is_string($text) || $text === '') {
            $text = $localized[$this->event->default_locale] ?? '';
        }

        return is_string($text) ? $text : '';
    }

    private function nullable(string $text): ?string
    {
        return $text === '' ? null : $text;
    }
}
