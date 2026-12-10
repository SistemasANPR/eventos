<?php

declare(strict_types=1);

namespace App\Support\Landings;

use App\Actions\Landings\ResolveLandingBlocks;
use App\Enums\LandingPage;
use App\Models\CallForSubmissions;
use App\Models\Event;
use App\Models\EventLanding;
use App\Models\Organization;
use App\Support\Calls\ResolveCallState;
use App\Support\Events\PublicPageAvailability;
use Illuminate\Support\Facades\Lang;

/**
 * Lo que recibe el editor visual de la landing al montarse en el panel (plan 022, F4): la forma de
 * `LandingEditorProps` (`resources/js/types/landing.ts`). El borrador viaja con todos los idiomas del
 * evento, las imágenes con su URL autenticada del editor y los datos vivos del evento (en el idioma base)
 * para que el lienzo dibuje los bloques que no guardan copia. Nunca incluye la versión publicada ni
 * identificadores de organización.
 */
final class LandingEditorProps
{
    /** @return array<string, mixed> */
    public static function from(Event $event, Organization $organization, EventLanding $landing, ResolveLandingBlocks $resolve, ?CallForSubmissions $call = null, ?LandingPage $page = null): array
    {
        $locales = $event->offeredLocales();

        return [
            // La landing del evento siempre tiene encabezado y pie (los de por defecto, mientras nadie los edite); la de una convocatoria, no.
            'blocks' => LandingBlocks::forEditor(($call === null && $page === null) ? LandingChrome::ensure($landing->draft_blocks, $event, $organization) : $landing->draft_blocks, $locales, LandingImageUrls::forEditor($event, $organization, $landing)),
            'version' => $landing->version,
            'locales' => $locales,
            'defaultLocale' => $event->default_locale,
            // Los mismos textos de `lang/public.php` que el sitio público; el editor añade los suyos (`landing_editor.*`).
            'translations' => Lang::get('public'),
            'preview' => $resolve->preview($event, $organization, $event->default_locale, $call, LandingImageUrls::forEditor($event, $organization, $landing)),
            // Sin página pública (evento archivado o sin publicar, o convocatoria en borrador) no hay enlace que ofrecer (plan 032, CA-032-6).
            'publicUrl' => $page !== null ? self::pageUrl($event, $organization, $landing, $page) : ($call === null ? PublicPageAvailability::eventUrl($event, $organization) : self::callUrl($event, $organization, $call)),
            'hasUnpublishedChanges' => $landing->hasUnpublishedChanges(),
            // La plantilla de convocatoria, lista para que el editor la aplique si el organizador la pide (plan 033).
            'template' => $call === null ? null : LandingBlocks::forEditor(LandingTemplate::callBlocks($event), $locales, static fn (string $id): ?string => null),
            'kind' => $page !== null ? 'page' : ($call === null ? 'event' : 'call'),
            'showDirectory' => $landing->show_directory,
        ];
    }

    /** La página pública solo existe con su landing publicada y el evento disponible; sin ellas no hay enlace que ofrecer. */
    private static function pageUrl(Event $event, Organization $organization, EventLanding $landing, LandingPage $page): ?string
    {
        if (! $landing->isPublished() || PublicPageAvailability::eventUrl($event, $organization) === null) {
            return null;
        }

        return route($page->routeName(), ['organization' => $organization->slug, 'event' => $event->slug], false);
    }

    private static function callUrl(Event $event, Organization $organization, CallForSubmissions $call): ?string
    {
        if (! PublicPageAvailability::isAvailable($event, $call) || ResolveCallState::for($call) === null) {
            return null;
        }

        return route('calls.show', ['organization' => $organization->slug, 'event' => $event->slug, 'call' => $call->slug], false);
    }
}
