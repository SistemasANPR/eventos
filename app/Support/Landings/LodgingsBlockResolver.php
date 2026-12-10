<?php

declare(strict_types=1);

namespace App\Support\Landings;

use App\Enums\LandingPage;
use App\Models\Event;
use App\Models\EventLanding;
use App\Models\ExtraFieldDefinition;
use App\Models\Lodging;
use App\Models\Organization;
use App\Support\Directory\PublicFields;

/**
 * Los hospedajes del evento para el bloque `lodgings` («Directorio de hospedajes») de la landing (plan 041, CA-041-10). Se leen AL
 * MOSTRAR la página: el bloque no guarda copia. Solo salen los campos públicos que el equipo dejó visibles (`PublicFields`), acotados
 * al evento y a la organización, hasta `MAX_SHOWN`; con la página de hospedajes publicada se ofrece el enlace «Ver todos».
 */
final class LodgingsBlockResolver
{
    /** Tarjetas que muestra el bloque; el resto se ve en la página de hospedajes. */
    public const MAX_SHOWN = 12;

    public function __construct(
        private readonly Event $event,
        private readonly Organization $organization,
    ) {}

    /**
     * @return array{lodgings: list<array{name: string, address: ?string, stars: ?int, rate: ?string, bookingUrl: ?string}>, pageUrl: ?string}
     */
    public function resolve(): array
    {
        $show = PublicFields::for($this->event, ExtraFieldDefinition::SCOPE_LODGING);

        $cards = Lodging::query()
            ->where('organization_id', $this->organization->id)
            ->where('event_id', $this->event->id)
            ->orderBy('position')
            ->orderBy('name')
            ->orderBy('id')
            ->limit(self::MAX_SHOWN)
            ->get()
            ->map(static fn (Lodging $lodging): array => [
                'name' => $lodging->name,
                'address' => isset($show['address']) && is_string($lodging->address) && trim($lodging->address) !== '' ? trim($lodging->address) : null,
                'stars' => isset($show['stars']) && is_int($lodging->stars) && $lodging->stars >= 1 && $lodging->stars <= 5 ? $lodging->stars : null,
                'rate' => isset($show['rate']) && is_string($lodging->rate) && trim($lodging->rate) !== '' ? trim($lodging->rate) : null,
                'bookingUrl' => isset($show['booking_url']) && is_string($lodging->booking_url) && preg_match('#^https?://#i', $lodging->booking_url) === 1 ? $lodging->booking_url : null,
            ])
            ->values()
            ->all();

        return ['lodgings' => $cards, 'pageUrl' => $this->pageUrl()];
    }

    /** La página de hospedajes solo existe con su landing publicada y el evento publicado. */
    private function pageUrl(): ?string
    {
        if (! $this->event->isPublished() || EventLanding::currentPublishedForPage($this->event, LandingPage::Lodgings) === null) {
            return null;
        }

        return route(LandingPage::Lodgings->routeName(), ['organization' => $this->organization->slug, 'event' => $this->event->slug], false);
    }
}
