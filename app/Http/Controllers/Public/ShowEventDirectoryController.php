<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Actions\Directory\ListPublicLodgings;
use App\Actions\Directory\ListPublicSponsors;
use App\Actions\Landings\ResolveLandingBlocks;
use App\Enums\LandingPage;
use App\Http\Requests\Public\ShowDirectoryRequest;
use App\Models\Event;
use App\Models\EventLanding;
use App\Models\Organization;
use App\Models\PrivacyNotice;
use App\Support\Directory\DirectoryFilters;
use App\Support\Events\PublicEventData;
use App\Support\Landings\LandingImageUrls;
use App\Support\Program\PublicPageSeo;
use App\Support\Program\PublicProgramLinks;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Páginas públicas de patrocinadores y de hospedajes de un evento publicado (plan 041):
 * `/{organization:slug}/events/{event:slug}/sponsors` y `/lodgings`. La página existe solo si su landing está PUBLICADA (CA-041-3);
 * sin ella, o con el evento sin publicar, responde 404. Arriba va la landing de la página (sin encabezado ni pie propios: son los del evento)
 * y debajo el directorio con búsqueda, filtro y paginación.
 */
final class ShowEventDirectoryController
{
    public function __invoke(
        ShowDirectoryRequest $request,
        Organization $organization,
        Event $event,
        ResolveLandingBlocks $resolve,
        ListPublicSponsors $sponsors,
        ListPublicLodgings $lodgings,
    ): Response {
        abort_unless($event->isPublished(), 404);

        $page = LandingPage::tryFrom((string) $request->route('directory'));
        abort_if($page === null, 404);

        $landing = EventLanding::currentPublishedForPage($event, $page);
        abort_if($landing === null, 404);

        $locale = PublicEventData::resolveLocale($request, $event);
        app()->setLocale($locale);

        $filters = DirectoryFilters::from($request->validated());
        $language = PublicProgramLinks::explicitLanguage($request, $event);
        $parameters = PublicProgramLinks::parameters($organization, $event);

        $directory = $page === LandingPage::Sponsors
            ? $sponsors->handle($event, $organization, $filters)
            : [...$lodgings->handle($event, $organization, $filters), 'categories' => []];

        $url = static fn (int $number): string => route($page->routeName(), [
            ...$parameters,
            ...PublicProgramLinks::languageQuery($language),
            ...$filters->query(),
            ...($number > 1 ? ['page' => (string) $number] : []),
        ], false);

        $imageUrl = LandingImageUrls::forPublic($event, $organization, $landing);
        $blocks = $resolve->handle($event, $organization, $landing->published_blocks ?? [], $locale, $imageUrl);
        $hero = collect($blocks)->firstWhere('type', 'hero');

        return Inertia::render('Events/Directory', [
            'kind' => $page->value,
            'event' => PublicEventData::from($event, $organization, $locale),
            'organization' => ['name' => $organization->name, 'slug' => $organization->slug],
            'header' => ['id' => 'site-header', 'type' => 'site_header', ...$resolve->siteHeader($event, $organization, $locale)],
            'footer' => ['id' => 'site-footer', 'type' => 'site_footer', ...$resolve->siteFooter($event, $organization, $locale)],
            'blocks' => $blocks,
            'showDirectory' => $landing->show_directory,
            'directory' => [
                ...$directory,
                'filters' => ['q' => $filters->search, 'category' => $filters->category],
                'prevUrl' => $directory['currentPage'] > 1 ? $url($directory['currentPage'] - 1) : null,
                'nextUrl' => $directory['currentPage'] < $directory['lastPage'] ? $url($directory['currentPage'] + 1) : null,
                'actionUrl' => route($page->routeName(), [...$parameters, ...PublicProgramLinks::languageQuery($language)], false),
                'language' => $language,
            ],
            'nav' => PublicProgramLinks::nav($organization, $event, $language),
            'seo' => [
                ...PublicPageSeo::for($request, $event, $page->routeName(), $parameters, $directory['currentPage'] > 1 ? ['page' => (string) $directory['currentPage']] : []),
                'title' => is_array($hero) && is_string($hero['title'] ?? null) ? $hero['title'] : __('landings.pages.'.$page->value.'.title'),
                'description' => is_array($hero) && is_string($hero['subtitle'] ?? null) ? $hero['subtitle'] : null,
                'noindex' => $filters->search !== '' || $filters->category !== null,
            ],
            'privacyUrl' => PrivacyNotice::currentPublished($event) === null
                ? null
                : route('events.privacy', $parameters, false),
        ]);
    }
}
