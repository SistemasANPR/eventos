<?php

declare(strict_types=1);

namespace App\Actions\Landings;

use App\Enums\CallState;
use App\Enums\CallStatus;
use App\Enums\LandingBlockType;
use App\Enums\LandingPage;
use App\Models\CallForSubmissions;
use App\Models\Event;
use App\Models\EventLanding;
use App\Models\Lodging;
use App\Models\Organization;
use App\Models\Sponsor;
use App\Models\SubmissionType;
use App\Models\Track;
use App\Support\Calls\CallLandingData;
use App\Support\Calls\PublicCallData;
use App\Support\Calls\ResolveCallState;
use App\Support\Events\PublicEventData;
use App\Support\Html\LandingCssSanitizer;
use App\Support\Html\LandingCustomHtmlSanitizer;
use App\Support\Html\LandingHtmlSanitizer;
use App\Support\Html\RichTextSanitizer;
use App\Support\Landings\CallBlocksResolver;
use App\Support\Landings\LandingBlockRules;
use App\Support\Landings\LandingChrome;
use App\Support\Landings\LandingColumns;
use App\Support\Landings\LodgingsBlockResolver;
use App\Support\Landings\MapEmbed;
use App\Support\Landings\SponsorsBlockResolver;
use App\Support\Landings\VideoEmbed;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;

/**
 * Convierte los bloques guardados de la landing en lo que recibe la página pública (plan 022, DA-3, DA-5,
 * CA-022-21, 24 a 27): textos en el idioma pedido (o el idioma base del evento si falta), URLs de las
 * imágenes ya construidas y los datos vivos del evento, las convocatorias y los ejes leídos AL MOSTRAR,
 * nunca copiados en la landing. No devuelve el borrador, ni identificadores de organización, ni datos
 * del equipo; las convocatorias no llevan su identificador. La forma es la de `PublicLandingBlock`
 * (`resources/js/types/landing.ts`):
 *
 * - `hero`: `title`, `subtitle`, `imageUrl`, `imageAlt`, `button: {label, url}|null`, `tone`, `align`.
 * - `rich_text`: `html` (saneado de nuevo) y `width`.
 * - `event_info`: `name`, `description`, `startsAt`, `endsAt`, `timezone`, `timeFormat`, `venueName`, `city`.
 * - `calls`: `title` y `calls: [{title, submissionType, state, opensAt, closesAt, timezone, timeFormat,
 *   registerUrl}]`. Solo las convocatorias PUBLICADAS del evento (nunca borradores), por fecha de apertura.
 *   `registerUrl` es la URL de la PÁGINA de la convocatoria; es nulo si no está abierta: el cliente muestra el botón bloqueado (DA-17).
 * - `tracks`: `title` y `tracks: [{name, description}]` (ejes activos).
 * - `category` (plan 033, DA-11): `name` (la categoría de propuesta), `title`, `bodyHtml`, `tone`, `align`, `showCalls`,
 *   `showButton` y `calls` (las convocatorias publicadas de esa categoría, con la forma de `calls`). Se omite si la categoría
 *   ya no existe en el evento.
 * - `sponsors` (plan 033, DA-13): `title`, `tone`, `align`, `logoSize` y `groups: [{name, sponsors: [{name, url, logoUrl}]}]` (los
 *   patrocinadores del evento por categoría; `logoUrl` es la dirección pública del logotipo). Se omite si no hay patrocinadores que mostrar.
 * - `faq`: `title` e `items: [{question, answerHtml}]`.
 * - `image_gallery`: `title` e `images: [{url, alt}]`.
 * - `spacer`: `size`.
 * - `button` (plan 038, F2): `label`, `url`, `newTab`, `variant`, `size`, `align`, `fullWidth`, `marginTop`, `marginBottom` y `hideMobile`/`hideTablet`/`hideDesktop`. Se omite sin etiqueta o sin enlace.
 * - `video` (plan 038, F5): `provider` (`youtube` o `vimeo`), `embedUrl` (siempre sin cookies), `watchUrl`, `title`, `ratio`, `width`, `marginTop`, `marginBottom` y `hideMobile`/`hideTablet`/`hideDesktop`. Se omite si la dirección no se reconoce.
 * - `heading` (`text`, `level`, alineaciones), `image` (`imageUrl`, `alt`, `width`, `align`), `divider` (`line`, `width`) e `icon` (`icon`, `label`, `size`, `color`, `align`), todos con márgenes y ocultar por dispositivo (plan 038, F5). El encabezado sin texto y la imagen que no existe se omiten.
 * - `map` (plan 038, F5): `mode` (`embed` con clave configurada, `link` sin ella), `embedUrl` (o `null`), `linkUrl`, `query`, `title`, `zoom`, `height`, márgenes y ocultar por dispositivo. La clave sale de la configuración y no se guarda. Se omite sin dirección.
 * - `site_header` (plan 033, DA-10): `brand`, `tagline`, `url`, `logoUrl`, `style`, `links: [{label, url}]`, `cta: {label, url}|null`
 *   y `calls: [{label, url}]` (las convocatorias del menú); `site_footer`: `title`, `text`, `links`, `cta` y `copyright`.
 * - `columns` (plan 033, DA-12, «Columnas / Contenedor»): `ratio` (solo con dos columnas), `valign`, `gap` y `columns: [{blocks}, ...]` (de 1 a 4), cada bloque ya resuelto como uno de nivel superior.
 * - `call_*` (plan 033, solo con la convocatoria): los resuelve `CallBlocksResolver`.
 *
 * Las imágenes que ya no existen (borradas) se omiten en la galería y como fondo, sin romper la página.
 */
final class ResolveLandingBlocks
{
    /**
     * @param  list<array<string, mixed>>  $blocks
     * @param  Closure(string): ?string  $imageUrl  URL de una imagen por su id, o null si no está disponible
     * @param  CallForSubmissions|null  $call  la convocatoria dueña de la landing; sin ella se omiten los bloques `call_*`
     * @return list<array<string, mixed>>
     */
    public function handle(Event $event, Organization $organization, array $blocks, string $locale, Closure $imageUrl, ?CallForSubmissions $call = null): array
    {
        $resolved = [];
        // Lo que se reparte entre bloques (las convocatorias y los ejes se leen una sola vez, y el resolvedor de la convocatoria).
        $shared = ['calls' => null, 'tracks' => null, 'callResolver' => null];

        foreach ($blocks as $block) {
            $one = $this->resolveOne((array) $block, $event, $organization, $locale, $imageUrl, $call, $shared, false);

            if ($one !== null) {
                $resolved[] = $one;
            }
        }

        return $resolved;
    }

    /**
     * Un bloque, de nivel superior o dentro de una columna (`$nested`). `null` si no se muestra: tipo desconocido, sección
     * de convocatoria sin convocatoria, categoría que ya no existe o, dentro de una columna, un tipo que ahí no cabe (cabe otro contenedor).
     *
     * @param  array<string, mixed>  $block
     * @param  Closure(string): ?string  $imageUrl
     * @param  array{calls: ?list<array<string, mixed>>, tracks: ?list<array{name: string, description: ?string}>, callResolver: ?CallBlocksResolver}  $shared
     * @return array<string, mixed>|null
     */
    private function resolveOne(array $block, Event $event, Organization $organization, string $locale, Closure $imageUrl, ?CallForSubmissions $call, array &$shared, bool $nested): ?array
    {
        $type = LandingBlockType::tryFrom((string) ($block['type'] ?? ''));

        if ($type === null || ($nested && ! $type->isNestable() && $type !== LandingBlockType::Columns)) {
            return null;
        }

        $base = ['id' => (string) $block['id'], 'type' => $type->value];

        if ($type->isForCall()) {
            if ($call === null) {
                return null;
            }

            $shared['callResolver'] ??= new CallBlocksResolver($event, $organization, $call, $locale, $imageUrl);

            return $base + $shared['callResolver']->resolve($type, $block);
        }

        if ($type === LandingBlockType::Category) {
            $category = $this->categoryBlock($event, $organization, $block, $locale);

            // Una categoría que ya no existe (o que no es de este evento) no se muestra: el bloque se omite sin romper la página.
            return $category === null ? null : $base + $category;
        }

        if ($type === LandingBlockType::Button) {
            $button = $this->buttonBlock($event, $block, $locale);

            // Un botón sin etiqueta o sin enlace no se muestra: sería un botón roto.
            return $button === null ? null : $base + $button;
        }

        if (in_array($type, [LandingBlockType::Heading, LandingBlockType::Image], true)) {
            $widget = $this->contentWidget($type, $event, $block, $locale, $imageUrl);

            // Un encabezado sin texto o una imagen que ya no existe no se muestran: nada de un bloque vacío o roto.
            return $widget === null ? null : $base + $widget;
        }

        if ($type === LandingBlockType::Map) {
            $map = $this->mapBlock($event, $block, $locale);

            // Un mapa sin dirección no se muestra.
            return $map === null ? null : $base + $map;
        }

        if ($type === LandingBlockType::Video) {
            $video = $this->videoBlock($event, $block, $locale);

            // Un video con una dirección que ya no se reconoce no se muestra: nada de un marco roto o de otro servidor.
            return $video === null ? null : $base + $video;
        }

        if ($type === LandingBlockType::CustomHtml) {
            $custom = $this->customHtml($event, $block, $locale);

            // Un HTML personalizado sin HTML (o que el saneado dejó vacío) no se muestra.
            return $custom === null ? null : $base + $custom;
        }

        if ($type === LandingBlockType::Sponsors) {
            // Los patrocinadores y sus categorías se leen al mostrar la página; sin ningún patrocinador que mostrar el bloque se omite (DA-13).
            $sponsors = (new SponsorsBlockResolver($event, $organization, $locale))->resolve($block);

            return $sponsors === null ? null : $base + $sponsors;
        }

        return $base + match ($type) {
            LandingBlockType::Hero => $this->hero($event, $block, $locale, $imageUrl),
            LandingBlockType::RichText => [
                'html' => RichTextSanitizer::clean($this->text($event, $block['html'] ?? null, $locale)),
                'width' => (string) ($block['width'] ?? 'narrow'),
            ],
            LandingBlockType::HtmlText => $this->htmlText($event, $block, $locale),
            LandingBlockType::EventInfo => $this->eventInfo($event, $organization, $locale),
            LandingBlockType::Calls => [
                'title' => $this->nullable($this->text($event, $block['title'] ?? null, $locale)),
                'calls' => $shared['calls'] ??= $this->calls($event, $organization, $locale),
            ],
            LandingBlockType::Tracks => [
                'title' => $this->nullable($this->text($event, $block['title'] ?? null, $locale)),
                'tracks' => $shared['tracks'] ??= $this->tracks($event, $locale),
            ],
            // Directorio de hospedajes (plan 041): se lee del evento al mostrar la página y solo con campos públicos.
            LandingBlockType::Lodgings => [
                'title' => $this->nullable($this->text($event, $block['title'] ?? null, $locale)),
            ] + (new LodgingsBlockResolver($event, $organization))->resolve(),
            LandingBlockType::Faq => [
                'title' => $this->nullable($this->text($event, $block['title'] ?? null, $locale)),
                'items' => $this->faqItems($event, $block, $locale),
            ],
            LandingBlockType::ImageGallery => [
                'title' => $this->nullable($this->text($event, $block['title'] ?? null, $locale)),
                'images' => $this->gallery($event, $block, $locale, $imageUrl),
            ],
            LandingBlockType::Spacer => ['size' => (string) ($block['size'] ?? 'md')],
            LandingBlockType::Divider => $this->widgetOptions(LandingBlockType::Divider, $block),
            LandingBlockType::Icon => [
                'label' => $this->nullable($this->text($event, $block['label'] ?? null, $locale)),
            ] + $this->widgetOptions(LandingBlockType::Icon, $block),
            LandingBlockType::SiteHeader => $this->siteHeaderBlock($event, $organization, $block, $locale),
            LandingBlockType::SiteFooter => $this->siteFooterBlock($event, $organization, $block, $locale),
            LandingBlockType::Columns => $this->columnsBlock($event, $organization, $block, $locale, $imageUrl, $call, $shared),
            // Los `call_*` y la categoría ya salieron arriba.
            default => [],
        };
    }

    /**
     * Bloque de categoría de propuesta (plan 033, DA-11): el nombre de la categoría y sus convocatorias publicadas se leen de
     * ella AL MOSTRAR; el bloque solo guarda su id y lo que el organizador personaliza. `null` si la categoría no existe en el
     * evento (borrada o de otro evento u organización). Una categoría archivada se sigue mostrando.
     *
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>|null
     */
    private function categoryBlock(Event $event, Organization $organization, array $block, string $locale): ?array
    {
        $id = $block['submissionTypeId'] ?? null;

        $type = is_string($id)
            ? SubmissionType::query()->where('organization_id', $event->organization_id)->where('event_id', $event->id)->find($id)
            : null;

        return $type === null ? null : $this->categoryData($event, $organization, $type, $block, $locale);
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private function categoryData(Event $event, Organization $organization, SubmissionType $type, array $block, string $locale): array
    {
        $showCalls = ($block['showCalls'] ?? 'show') !== 'hide';
        $showButton = ($block['showButton'] ?? 'show') !== 'hide';

        return [
            'name' => $this->translated($type, 'name', $locale, $event->default_locale),
            'title' => $this->nullable($this->text($event, $block['title'] ?? null, $locale)),
            'bodyHtml' => $this->nullable(RichTextSanitizer::clean($this->text($event, $block['body'] ?? null, $locale))),
            'tone' => (string) ($block['tone'] ?? 'light'),
            'align' => (string) ($block['align'] ?? 'start'),
            'showCalls' => $showCalls,
            'showButton' => $showButton,
            'calls' => $showCalls || $showButton ? $this->calls($event, $organization, $locale, $type->id) : [],
        ];
    }

    /**
     * Las categorías de propuesta del evento con sus convocatorias publicadas: el editor elige entre ellas y el lienzo dibuja
     * cada bloque de categoría con los mismos datos que verá el público.
     *
     * @return list<array{id: string, name: string, archived: bool, calls: list<array<string, mixed>>}>
     */
    private function categoryChoices(Event $event, Organization $organization, string $locale): array
    {
        return SubmissionType::query()
            ->where('event_id', $event->id)
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->map(fn (SubmissionType $type): array => [
                'id' => $type->id,
                'name' => $this->translated($type, 'name', $locale, $event->default_locale),
                'archived' => $type->isArchived(),
                'calls' => $this->calls($event, $organization, $locale, $type->id),
            ])
            ->values()
            ->all();
    }

    /**
     * El encabezado del sitio de la landing del evento, para las páginas de sus convocatorias: el publicado o, si la landing
     * no se ha publicado o nadie lo editó, el de por defecto (el nombre de la organización). Siempre hay uno.
     *
     * @return array<string, mixed>
     */
    public function siteHeader(Event $event, Organization $organization, string $locale): array
    {
        return $this->siteHeaderBlock($event, $organization, $this->publishedChrome($event, $organization, LandingBlockType::SiteHeader), $locale);
    }

    /**
     * El pie del sitio de la landing del evento (publicado o el de por defecto), para las páginas de sus convocatorias.
     *
     * @return array<string, mixed>
     */
    public function siteFooter(Event $event, Organization $organization, string $locale): array
    {
        return $this->siteFooterBlock($event, $organization, $this->publishedChrome($event, $organization, LandingBlockType::SiteFooter), $locale);
    }

    /**
     * Bloque guardado del encabezado o del pie en la versión publicada de la landing del evento, o el de por defecto.
     *
     * @return array<string, mixed>
     */
    private function publishedChrome(Event $event, Organization $organization, LandingBlockType $type): array
    {
        $landing = EventLanding::currentPublished($event);

        foreach (LandingChrome::ensure($landing->published_blocks ?? [], $event, $organization) as $block) {
            if (($block['type'] ?? null) === $type->value) {
                return $block;
            }
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private function siteHeaderBlock(Event $event, Organization $organization, array $block, string $locale): array
    {
        $brand = $this->text($event, $block['brand'] ?? null, $locale);

        return [
            'brand' => $brand !== '' ? $brand : $organization->name,
            'tagline' => $this->nullable($this->text($event, $block['tagline'] ?? null, $locale)),
            'url' => $this->link($block['url'] ?? null),
            'logoUrl' => ($block['logo'] ?? 'show') === 'hide' ? null : PublicEventData::logoUrl($event, $organization),
            'style' => (string) ($block['style'] ?? 'brand'),
            'links' => [...$this->links($event, $block['links'] ?? null, $locale), ...$this->directoryLinks($event, $organization, $locale)],
            'cta' => $this->cta($event, $block, $locale),
            'calls' => $this->menuCalls($event, $organization, $block, $locale),
        ];
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private function siteFooterBlock(Event $event, Organization $organization, array $block, string $locale): array
    {
        $title = $this->text($event, $block['title'] ?? null, $locale);
        $title = $title !== '' ? $title : $organization->name;
        $copyright = $this->text($event, $block['copyright'] ?? null, $locale);

        return [
            'title' => $title,
            'text' => $this->nullable($this->text($event, $block['text'] ?? null, $locale)),
            'links' => $this->links($event, $block['links'] ?? null, $locale),
            'cta' => $this->cta($event, $block, $locale),
            // Sin texto propio: «© año Nombre».
            'copyright' => $copyright !== '' ? $copyright : '© '.now()->year.' '.$title,
        ];
    }

    private function link(mixed $url): ?string
    {
        return is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * Los enlaces automáticos del menú a las páginas de patrocinadores y de hospedajes (plan 041, CA-041-11): solo con la página PUBLICADA, el
     * evento publicado y al menos un registro; sin ellos no hay enlace (no se ofrece una página vacía ni inexistente).
     *
     * @return list<array{label: string, url: string}>
     */
    private function directoryLinks(Event $event, Organization $organization, string $locale): array
    {
        if (! $event->isPublished()) {
            return [];
        }

        $links = [];

        foreach ([[LandingPage::Sponsors, Sponsor::class], [LandingPage::Lodgings, Lodging::class]] as [$page, $model]) {
            $hasRecords = $model::query()->where('organization_id', $organization->id)->where('event_id', $event->id)->exists();

            if ($hasRecords && EventLanding::currentPublishedForPage($event, $page) !== null) {
                $links[] = [
                    'label' => (string) trans('landings.pages.'.$page->value.'.title', [], $locale),
                    'url' => route($page->routeName(), ['organization' => $organization->slug, 'event' => $event->slug], false),
                ];
            }
        }

        return $links;
    }

    /** @return list<array{label: string, url: string}> */
    private function links(Event $event, mixed $items, string $locale): array
    {
        $links = [];

        foreach (is_array($items) ? $items : [] as $item) {
            $item = (array) $item;
            $label = $this->text($event, $item['label'] ?? null, $locale);
            $url = $this->link($item['url'] ?? null);

            if ($label !== '' && $url !== null) {
                $links[] = ['label' => $label, 'url' => $url];
            }
        }

        return $links;
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array{label: string, url: string}|null
     */
    private function cta(Event $event, array $block, string $locale): ?array
    {
        $url = $this->link($block['ctaUrl'] ?? null);
        $label = $this->text($event, $block['ctaLabel'] ?? null, $locale);

        return $url !== null && $label !== '' ? ['label' => $label, 'url' => $url] : null;
    }

    /**
     * Las convocatorias del menú del encabezado: las publicadas del evento (todas, por fecha de apertura) o las elegidas en
     * el orden elegido. Cada una lleva a la PÁGINA de la convocatoria.
     *
     * @param  array<string, mixed>  $block
     * @return list<array{label: string, url: string}>
     */
    private function menuCalls(Event $event, Organization $organization, array $block, string $locale): array
    {
        $route = ['organization' => $organization->slug, 'event' => $event->slug];
        $bySlug = [];

        foreach ($this->publishedCalls($event) as $call) {
            $state = ResolveCallState::for($call);

            if ($state === null) {
                continue;
            }

            $bySlug[$call->slug] = [
                'label' => (string) PublicCallData::from($call, $event, $state, $locale)['title'],
                'url' => route('calls.show', $route + ['call' => $call->slug], false)."?lang={$locale}",
            ];
        }

        if (($block['callsMode'] ?? 'all') !== 'custom') {
            return array_values($bySlug);
        }

        $chosen = [];

        foreach ((array) ($block['calls'] ?? []) as $item) {
            $slug = is_array($item) ? ($item['slug'] ?? null) : null;

            if (is_string($slug) && isset($bySlug[$slug])) {
                $chosen[$slug] = $bySlug[$slug];
            }
        }

        return array_values($chosen);
    }

    /** @return Collection<int, CallForSubmissions> */
    private function publishedCalls(Event $event): Collection
    {
        return CallForSubmissions::query()
            ->where('event_id', $event->id)
            ->where('status', '!=', CallStatus::Draft)
            ->with('submissionType')
            ->orderBy('opens_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Convocatorias publicadas con su identificador de ruta: entre ellas elige el editor del evento las del menú del encabezado.
     *
     * @return list<array{slug: string, title: string}>
     */
    private function menuCallChoices(Event $event, string $locale): array
    {
        $choices = [];

        foreach ($this->publishedCalls($event) as $call) {
            $state = ResolveCallState::for($call);

            if ($state !== null) {
                $choices[] = ['slug' => $call->slug, 'title' => (string) PublicCallData::from($call, $event, $state, $locale)['title']];
            }
        }

        return $choices;
    }

    /**
     * Los datos vivos con que el lienzo del editor dibuja los bloques que no guardan copia (`LandingPreviewData`).
     *
     * @return array{event: array<string, mixed>, calls: list<array<string, mixed>>, tracks: list<array{name: string, description: ?string}>, categories: list<array{id: string, name: string, archived: bool, calls: list<array<string, mixed>>}>, sponsors: array{groups: list<array{id: ?string, name: string, sponsors: list<array{name: string, url: ?string, logoUrl: ?string}>}>, uncategorizedLabel: string}, menuCalls: list<array{slug: string, title: string}>, logoUrl: ?string}
     */
    public function preview(Event $event, Organization $organization, string $locale, ?CallForSubmissions $call = null, ?Closure $imageUrl = null): array
    {
        $preview = [
            'event' => $this->eventInfo($event, $organization, $locale),
            'calls' => $this->calls($event, $organization, $locale),
            'tracks' => $this->tracks($event, $locale),
            'lodgings' => $this->lodgingsPreview($event, $organization),
            'categories' => $this->categoryChoices($event, $organization, $locale),
            'sponsors' => (new SponsorsBlockResolver($event, $organization, $locale))->preview(),
            'menuCalls' => $this->menuCallChoices($event, $locale),
            'logoUrl' => PublicEventData::logoUrl($event, $organization),
            // Solo si hay clave de la Maps Embed API (nunca la clave): el editor avisa cuando el mapa quedará como enlace.
            'mapsConfigured' => MapEmbed::isConfigured(),
        ];

        if ($call !== null) {
            $preview['call'] = $this->callPreview($event, $organization, $call, $locale, $imageUrl ?? static fn (string $id): ?string => null);
        }

        return $preview;
    }

    /**
     * Lo que el lienzo del editor necesita de la convocatoria para dibujar sus bloques `call_*` (plan 033): la
     * convocatoria como la ve el público (un borrador cuenta como «próximamente»), el logotipo del evento y los
     * datos vivos (líneas de requisitos, formulario y anuncios de las otras convocatorias).
     *
     * @param  Closure(string): ?string  $imageUrl
     * @return array<string, mixed>
     */
    private function callPreview(Event $event, Organization $organization, CallForSubmissions $call, string $locale, Closure $imageUrl): array
    {
        $resolver = new CallBlocksResolver($event, $organization, $call, $locale, $imageUrl);

        return [
            'call' => PublicCallData::from($call, $event, ResolveCallState::for($call) ?? CallState::Scheduled, $locale),
            'logoUrl' => PublicEventData::logoUrl($event, $organization),
            // Con esto el lienzo arma la misma página automática que ve el público (textos propios de la convocatoria y datos reales).
            'data' => CallLandingData::from($call, $event, $organization, $locale),
            'slugs' => ['organization' => $organization->slug, 'event' => $event->slug, 'call' => $call->slug],
            'promos' => $resolver->promoCovers(),
            // El encabezado que publicó la landing del evento: la barra de arriba se ve igual que en la página pública.
            'header' => $this->siteHeader($event, $organization, $locale),
            'footer' => $this->siteFooter($event, $organization, $locale),
            'organizationName' => $organization->name,
        ];
    }

    /**
     * Título, descripción e imagen para el `<title>`, la descripción y `og:image` de la página (CA-022-28).
     *
     * @param  list<array<string, mixed>>  $blocks
     * @param  Closure(string): ?string  $imageUrl
     * @return array{title: string, description: ?string, imageUrl: ?string}
     */
    public function meta(Event $event, array $blocks, string $locale, Closure $imageUrl): array
    {
        $hero = null;

        foreach ($blocks as $block) {
            if (($block['type'] ?? null) === LandingBlockType::Hero->value) {
                $hero = $block;
                break;
            }
        }

        $title = $hero === null ? '' : $this->text($event, $hero['title'] ?? null, $locale);
        $subtitle = $hero === null ? '' : $this->text($event, $hero['subtitle'] ?? null, $locale);
        $imageId = $hero !== null && is_array($hero['image'] ?? null) ? ($hero['image']['id'] ?? null) : null;

        return [
            'title' => $title !== '' ? $title : $event->getTranslation('name', $locale),
            'description' => $subtitle !== '' ? $subtitle : ($event->getTranslation('description', $locale, false) ?: null),
            'imageUrl' => is_string($imageId) ? $imageUrl($imageId) : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  Closure(string): ?string  $imageUrl
     * @return array<string, mixed>
     */
    private function hero(Event $event, array $block, string $locale, Closure $imageUrl): array
    {
        $url = is_string($block['buttonUrl'] ?? null) && $block['buttonUrl'] !== '' ? $block['buttonUrl'] : null;
        $label = $this->text($event, $block['buttonLabel'] ?? null, $locale);
        $imageId = is_array($block['image'] ?? null) ? ($block['image']['id'] ?? null) : null;

        return [
            'title' => $this->text($event, $block['title'] ?? null, $locale),
            'subtitle' => $this->nullable($this->text($event, $block['subtitle'] ?? null, $locale)),
            'imageUrl' => is_string($imageId) ? $imageUrl($imageId) : null,
            'imageAlt' => $this->nullable($this->text($event, $block['imageAlt'] ?? null, $locale)),
            'button' => $url !== null && $label !== '' ? ['label' => $label, 'url' => $url] : null,
            'tone' => (string) ($block['tone'] ?? 'accent'),
            'align' => (string) ($block['align'] ?? 'center'),
        ];
    }

    /** @return array<string, mixed> */
    private function eventInfo(Event $event, Organization $organization, string $locale): array
    {
        return Arr::only(PublicEventData::from($event, $organization, $locale), ['name', 'description', 'startsAt', 'endsAt', 'timezone', 'timeFormat', 'venueName', 'city']);
    }

    /**
     * @param  array<string, mixed>  $block
     * @return list<array{question: string, answerHtml: string}>
     */
    private function faqItems(Event $event, array $block, string $locale): array
    {
        $items = [];

        foreach ((array) ($block['items'] ?? []) as $item) {
            $items[] = [
                'question' => $this->text($event, $item['question'] ?? null, $locale),
                'answerHtml' => RichTextSanitizer::clean($this->text($event, $item['answer'] ?? null, $locale)),
            ];
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  Closure(string): ?string  $imageUrl
     * @return list<array{url: string, alt: string}>
     */
    private function gallery(Event $event, array $block, string $locale, Closure $imageUrl): array
    {
        $images = [];

        foreach ((array) ($block['images'] ?? []) as $item) {
            $url = $this->imageUrlOf($item['image'] ?? null, $imageUrl);

            if ($url !== null) {
                $images[] = ['url' => $url, 'alt' => $this->text($event, $item['alt'] ?? null, $locale)];
            }
        }

        return $images;
    }

    /**
     * «Dos columnas» (plan 033, DA-12): su aspecto y los bloques de cada columna ya resueltos, cada uno como uno de nivel
     * superior. Una landing guardada con el contenido simple de antes (texto o imagen) se lee como sus bloques equivalentes.
     *
     * @param  array<string, mixed>  $block
     * @param  Closure(string): ?string  $imageUrl
     * @param  array{calls: ?list<array<string, mixed>>, tracks: ?list<array{name: string, description: ?string}>, callResolver: ?CallBlocksResolver}  $shared
     * @return array<string, mixed>
     */
    private function columnsBlock(Event $event, Organization $organization, array $block, string $locale, Closure $imageUrl, ?CallForSubmissions $call, array &$shared): array
    {
        $block = LandingColumns::normalize($block);
        $stored = array_values((array) ($block['columns'] ?? []));
        $columns = [];

        // De 1 a 4 columnas; sin ninguna guardada, las dos de por defecto (vacías).
        foreach (range(0, ($stored === [] ? LandingColumns::DEFAULT_COLUMNS : min(count($stored), LandingColumns::MAX_COLUMNS)) - 1) as $position) {
            $column = $stored[$position] ?? null;
            $children = [];

            foreach (is_array($column) && is_array($column['blocks'] ?? null) ? $column['blocks'] : [] as $child) {
                $one = $this->resolveOne((array) $child, $event, $organization, $locale, $imageUrl, $call, $shared, true);

                if ($one !== null) {
                    $children[] = $one;
                }
            }

            $columns[] = ['blocks' => $children];
        }

        return [
            'ratio' => (string) ($block['ratio'] ?? '50-50'),
            'valign' => (string) ($block['valign'] ?? 'start'),
            'gap' => (string) ($block['gap'] ?? 'md'),
            'layout' => (string) ($block['layout'] ?? 'grid'),
            'justify' => (string) ($block['justify'] ?? 'start'),
            'columns' => $columns,
        ];
    }

    /** @param  Closure(string): ?string  $imageUrl */
    private function imageUrlOf(mixed $image, Closure $imageUrl): ?string
    {
        return is_array($image) && is_string($image['id'] ?? null) ? $imageUrl($image['id']) : null;
    }

    /**
     * Convocatorias publicadas del evento, calculadas al mostrar (CA-022-24). Un borrador no tiene estado
     * público y no aparece; el filtro de organización y el de evento acotan la consulta.
     *
     * Con `$submissionTypeId`, solo las de esa categoría de propuesta.
     *
     * @return list<array<string, mixed>>
     */
    private function calls(Event $event, Organization $organization, string $locale, ?string $submissionTypeId = null): array
    {
        $route = ['organization' => $organization->slug, 'event' => $event->slug];
        $calls = [];

        $query = CallForSubmissions::query()
            ->where('event_id', $event->id)
            ->where('status', '!=', CallStatus::Draft)
            ->when($submissionTypeId !== null, static fn ($query) => $query->where('submission_type_id', $submissionTypeId))
            ->with('submissionType')
            ->orderBy('opens_at')
            ->orderBy('id');

        foreach ($query->get() as $call) {
            $state = ResolveCallState::for($call);

            if ($state === null) {
                continue;
            }

            $data = PublicCallData::from($call, $event, $state, $locale);

            $calls[] = [
                ...Arr::only($data, ['title', 'submissionType', 'state', 'opensAt', 'closesAt', 'timezone', 'timeFormat']),
                // Solo con la convocatoria abierta hay enlace; si no, el botón queda bloqueado (DA-17). El
                // botón lleva a la PÁGINA de la convocatoria, no directo al formulario (decisión del organizador).
                'registerUrl' => $state === CallState::Open
                    ? route('calls.show', $route + ['call' => $call->slug], false)."?lang={$locale}"
                    : null,
            ];
        }

        return $calls;
    }

    /** @return array{items: list<array{name: string, address: ?string, stars: ?int, rate: ?string, bookingUrl: ?string}>, pageUrl: ?string} */
    private function lodgingsPreview(Event $event, Organization $organization): array
    {
        $resolved = (new LodgingsBlockResolver($event, $organization))->resolve();

        return ['items' => $resolved['lodgings'], 'pageUrl' => $resolved['pageUrl']];
    }

    /** @return list<array{name: string, description: ?string}> */
    private function tracks(Event $event, string $locale): array
    {
        return $event->tracks()->active()->orderBy('position')->get()
            ->map(fn (Track $track): array => [
                'name' => $this->translated($track, 'name', $locale, $event->default_locale),
                'description' => $this->nullable($this->translated($track, 'description', $locale, $event->default_locale)),
            ])
            ->values()
            ->all();
    }

    /** Texto traducible de un eje en el idioma pedido; si falta, en el idioma base del evento. */
    private function translated(Track|SubmissionType $model, string $attribute, string $locale, string $fallback): string
    {
        $text = (string) $model->getTranslation($attribute, $locale, false);

        return $text !== '' ? $text : (string) $model->getTranslation($attribute, $fallback, false);
    }

    /**
     * El bloque «Editor de texto» (plan 038, F0): su HTML en el idioma pedido (o el base), saneado otra vez al mostrar, más las
     * opciones de estilo y avanzadas del esquema con su valor por defecto cuando falta. El ancla vacía es `null`.
     *
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private function htmlText(Event $event, array $block, string $locale): array
    {
        $out = ['html' => LandingHtmlSanitizer::clean($this->text($event, $block['html'] ?? null, $locale))];

        foreach (LandingBlockRules::schema(LandingBlockType::HtmlText) as $name => $field) {
            if ($field['kind'] === 'enum') {
                $out[$name] = (string) ($block[$name] ?? $field['default']);
            }
        }

        $anchor = $block['anchor'] ?? null;
        $out['anchor'] = is_string($anchor) && $anchor !== '' ? $anchor : null;

        return $out;
    }

    /**
     * Encabezado e imagen suelta (plan 038, F5): el texto o la imagen en el idioma pedido más las opciones de lista cerrada. `null` si
     * el encabezado no tiene texto o la imagen ya no existe (borrada o de otra landing).
     *
     * @param  array<string, mixed>  $block
     * @param  Closure(string): ?string  $imageUrl
     * @return array<string, mixed>|null
     */
    private function contentWidget(LandingBlockType $type, Event $event, array $block, string $locale, Closure $imageUrl): ?array
    {
        if ($type === LandingBlockType::Heading) {
            $text = $this->text($event, $block['text'] ?? null, $locale);

            return $text === '' ? null : ['text' => $text] + $this->widgetOptions($type, $block);
        }

        $url = $this->imageUrlOf($block['image'] ?? null, $imageUrl);

        if ($url === null) {
            return null;
        }

        return ['imageUrl' => $url, 'alt' => $this->text($event, $block['alt'] ?? null, $locale)] + $this->widgetOptions($type, $block);
    }

    /**
     * Las opciones de lista cerrada (los campos `enum` del esquema) de un widget sencillo, con su valor por defecto.
     *
     * @param  array<string, mixed>  $block
     * @return array<string, string>
     */
    private function widgetOptions(LandingBlockType $type, array $block): array
    {
        $out = [];

        foreach (LandingBlockRules::schema($type) as $name => $field) {
            if ($field['kind'] === 'enum') {
                $out[$name] = (string) ($block[$name] ?? $field['default']);
            }
        }

        return $out;
    }

    /**
     * El widget Mapa (plan 038, F5, DA-3): con clave de la Maps Embed API se arma el marco; sin ella solo el enlace «Ver en Google Maps».
     *
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>|null
     */
    private function mapBlock(Event $event, array $block, string $locale): ?array
    {
        $query = is_string($block['query'] ?? null) ? trim($block['query']) : '';

        if ($query === '' || mb_strlen($query) > MapEmbed::MAX_QUERY_LENGTH) {
            return null;
        }

        $key = MapEmbed::key();
        $zoom = (string) ($block['zoom'] ?? MapEmbed::DEFAULT_ZOOM);
        $title = $this->text($event, $block['title'] ?? null, $locale);
        $out = [
            'mode' => $key === null ? 'link' : 'embed',
            'embedUrl' => $key === null ? null : MapEmbed::embedUrl($query, $zoom, $key),
            'linkUrl' => MapEmbed::linkUrl($query),
            'query' => $query,
            'title' => $title === '' ? null : $title,
        ];

        foreach (LandingBlockRules::schema(LandingBlockType::Map) as $name => $field) {
            if ($field['kind'] === 'enum') {
                $out[$name] = (string) ($block[$name] ?? $field['default']);
            }
        }

        return $out;
    }

    /**
     * El widget Video (plan 038, F5, DA-11): la dirección guardada se vuelve a reconocer al mostrar (lo guardado antes o editado a mano
     * no se confía) y el marco sale siempre de `VideoEmbed`: YouTube sin cookies o Vimeo con `dnt=1`. `null` si ya no se reconoce.
     *
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>|null
     */
    private function videoBlock(Event $event, array $block, string $locale): ?array
    {
        $video = is_string($block['url'] ?? null) ? VideoEmbed::parse($block['url']) : null;

        if ($video === null) {
            return null;
        }

        $title = $this->text($event, $block['title'] ?? null, $locale);
        $out = [
            'provider' => $video['provider'],
            'embedUrl' => VideoEmbed::embedUrl($video),
            'watchUrl' => VideoEmbed::watchUrl($video),
            'title' => $title === '' ? null : $title,
        ];

        foreach (LandingBlockRules::schema(LandingBlockType::Video) as $name => $field) {
            if ($field['kind'] === 'enum') {
                $out[$name] = (string) ($block[$name] ?? $field['default']);
            }
        }

        return $out;
    }

    /**
     * El widget «HTML personalizado» (plan 038, F4): el HTML en el idioma pedido, saneado otra vez y con las clases `lwc-`, y el CSS
     * propio saneado y acotado a `.lw<hash>`: nada de lo que escribió puede salirse del bloque. `null` sin HTML.
     *
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>|null
     */
    private function customHtml(Event $event, array $block, string $locale): ?array
    {
        $html = LandingCustomHtmlSanitizer::forDisplay($this->text($event, $block['html'] ?? null, $locale));

        if ($html === '') {
            return null;
        }

        $scope = 'lw'.substr(hash('sha256', (string) ($block['id'] ?? '')), 0, 10);
        $css = is_string($block['css'] ?? null) ? LandingCssSanitizer::scoped($block['css'], $scope) : '';
        $out = ['html' => $html, 'css' => $css, 'scope' => $scope];

        foreach (LandingBlockRules::schema(LandingBlockType::CustomHtml) as $name => $field) {
            if ($field['kind'] === 'enum') {
                $out[$name] = (string) ($block[$name] ?? $field['default']);
            }
        }

        $anchor = $block['anchor'] ?? null;
        $out['anchor'] = is_string($anchor) && $anchor !== '' ? $anchor : null;

        return $out;
    }

    /**
     * El widget Botón (plan 038, F2): etiqueta en el idioma pedido, enlace (https o ancla) y sus opciones cerradas con el valor por
     * defecto cuando faltan. `null` sin etiqueta o sin enlace.
     *
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>|null
     */
    private function buttonBlock(Event $event, array $block, string $locale): ?array
    {
        $label = $this->text($event, $block['label'] ?? null, $locale);
        $url = $this->link($block['url'] ?? null);

        if ($label === '' || $url === null) {
            return null;
        }

        $out = ['label' => $label, 'url' => $url];

        foreach (LandingBlockRules::schema(LandingBlockType::Button) as $name => $field) {
            if ($field['kind'] === 'enum') {
                $out[$name] = (string) ($block[$name] ?? $field['default']);
            }
        }

        return $out;
    }

    /** Texto por idioma en el idioma pedido; si falta, en el idioma base del evento. */
    private function text(Event $event, mixed $localized, string $locale): string
    {
        if (! is_array($localized)) {
            return '';
        }

        $text = $localized[$locale] ?? null;

        if (! is_string($text) || $text === '') {
            $text = $localized[$event->default_locale] ?? '';
        }

        return is_string($text) ? $text : '';
    }

    private function nullable(string $text): ?string
    {
        return $text === '' ? null : $text;
    }
}
