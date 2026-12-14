<?php

declare(strict_types=1);

namespace App\Actions\Directory;

use App\Models\Event;
use App\Models\ExtraFieldDefinition;
use App\Models\Lodging;
use App\Models\LodgingImage;
use App\Models\Organization;
use App\Support\Directory\DirectoryFilters;
use App\Support\Directory\PublicFields;
use Illuminate\Support\Str;

/**
 * Los hospedajes de un evento para su página pública (plan 041, CA-041-2, 4, 5 y 8): paginados (24 por página), por su orden,
 * con búsqueda por nombre o dirección. Solo salen los campos PÚBLICOS que el equipo dejó visibles (`PublicFields`); teléfono y
 * correo del negocio son públicos, las notas internas no. Las rutas del disco privado nunca salen: solo direcciones públicas.
 */
final class ListPublicLodgings
{
    /**
     * @return array{items: list<array<string, mixed>>, total: int, currentPage: int, lastPage: int}
     */
    public function handle(Event $event, Organization $organization, DirectoryFilters $filters): array
    {
        $show = PublicFields::for($event, ExtraFieldDefinition::SCOPE_LODGING);

        $query = Lodging::query()
            ->with('images')
            ->where('organization_id', $organization->id)
            ->where('event_id', $event->id);

        if (($pattern = $filters->likePattern()) !== null) {
            $query->where(static function ($inner) use ($pattern): void {
                $inner->whereRaw("name ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("address ILIKE ? ESCAPE '\\'", [$pattern]);
            });
        }

        $page = $query->orderBy('position')->orderBy('name')->orderBy('id')->paginate(DirectoryFilters::PER_PAGE, page: $filters->page);

        return [
            'items' => $page->getCollection()->map(fn (Lodging $lodging): array => $this->card($lodging, $event, $organization, $show))->values()->all(),
            'total' => $page->total(),
            'currentPage' => $page->currentPage(),
            'lastPage' => $page->lastPage(),
        ];
    }

    /**
     * @param  array<string, true>  $show
     * @return array<string, mixed>
     */
    private function card(Lodging $lodging, Event $event, Organization $organization, array $show): array
    {
        $parameters = ['organization' => $organization->slug, 'event' => $event->slug, 'lodging' => $lodging->id];
        $text = static fn (string $key, ?string $value, int $max = 600): ?string => isset($show[$key]) && is_string($value) && trim($value) !== '' ? Str::limit(trim($value), $max) : null;
        $link = static fn (string $key, ?string $value): ?string => isset($show[$key]) && is_string($value) && preg_match('#^https?://#i', $value) === 1 ? $value : null;
        $stars = $lodging->stars;
        $image = isset($show['images']) ? $lodging->images->first() : null;

        return [
            'id' => $lodging->id,
            'name' => $lodging->name,
            'address' => $text('address', $lodging->address, 300),
            'description' => $text('description', $lodging->description),
            'rate' => $text('rate', $lodging->rate, 200),
            'stars' => isset($show['stars']) && is_int($stars) && $stars >= 1 && $stars <= 5 ? $stars : null,
            'bookingUrl' => $link('booking_url', $lodging->booking_url),
            'websiteUrl' => $link('website_url', $lodging->website_url),
            'mapUrl' => $link('map_url', $lodging->map_url),
            'phone' => $text('phone', $lodging->phone, 60),
            'email' => $text('email', $lodging->email, 200),
            'logoUrl' => isset($show['logo']) && is_string($lodging->logo_path) && $lodging->logo_path !== ''
                ? route('public.lodgings.logo', [...$parameters, 'v' => hash('crc32b', $lodging->logo_path)], false)
                : null,
            'imageUrl' => $image instanceof LodgingImage
                ? route('public.lodgings.image', [...$parameters, 'image' => $image->id, 'v' => hash('crc32b', $image->path)], false)
                : null,
        ];
    }
}
