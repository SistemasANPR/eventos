<?php

declare(strict_types=1);

namespace App\Actions\Directory;

use App\Models\Event;
use App\Models\ExtraFieldDefinition;
use App\Models\Organization;
use App\Models\Sponsor;
use App\Models\SponsorCategory;
use App\Support\Directory\DirectoryFilters;
use App\Support\Directory\PublicFields;
use Illuminate\Support\Str;

/**
 * Los patrocinadores de un evento para su página pública (plan 041, CA-041-1, 4, 5 y 8): paginados (24 por página), ordenados por la
 * categoría y por su orden, con búsqueda por nombre y filtro por categoría. Solo salen los campos PÚBLICOS que el equipo dejó visibles
 * (`PublicFields`); la ruta del disco privado nunca sale, solo la dirección pública del logotipo. Todo se acota a la organización y al evento.
 */
final class ListPublicSponsors
{
    /**
     * @return array{items: list<array<string, mixed>>, categories: list<array{id: string, name: string}>, total: int, currentPage: int, lastPage: int}
     */
    public function handle(Event $event, Organization $organization, DirectoryFilters $filters): array
    {
        $show = PublicFields::for($event, ExtraFieldDefinition::SCOPE_SPONSOR);

        $categories = SponsorCategory::query()
            ->where('organization_id', $organization->id)
            ->where('event_id', $event->id)
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'name']);

        $query = Sponsor::query()
            ->where('organization_id', $organization->id)
            ->where('event_id', $event->id);

        if (($pattern = $filters->likePattern()) !== null) {
            $query->whereRaw("name ILIKE ? ESCAPE '\'", [$pattern]);
        }

        if ($filters->category !== null) {
            $query->where('sponsor_category_id', $filters->category);
        }

        $page = $query
            ->orderByRaw('(select position from sponsor_categories where sponsor_categories.id = sponsors.sponsor_category_id) asc nulls last')
            ->orderBy('position')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(DirectoryFilters::PER_PAGE, page: $filters->page);

        $names = $categories->pluck('name', 'id');

        return [
            'items' => $page->getCollection()->map(fn (Sponsor $sponsor): array => $this->card($sponsor, $event, $organization, $show, $names->all()))->values()->all(),
            'categories' => isset($show['sponsor_category_id'])
                ? $categories->map(static fn (SponsorCategory $category): array => ['id' => $category->id, 'name' => $category->name])->values()->all()
                : [],
            'total' => $page->total(),
            'currentPage' => $page->currentPage(),
            'lastPage' => $page->lastPage(),
        ];
    }

    /**
     * @param  array<string, true>  $show
     * @param  array<string, string>  $categoryNames
     * @return array<string, mixed>
     */
    private function card(Sponsor $sponsor, Event $event, Organization $organization, array $show, array $categoryNames): array
    {
        $url = $sponsor->website_url;
        $description = $sponsor->description;

        return [
            'id' => $sponsor->id,
            'name' => $sponsor->name,
            'category' => isset($show['sponsor_category_id']) && $sponsor->sponsor_category_id !== null ? ($categoryNames[$sponsor->sponsor_category_id] ?? null) : null,
            'categoryId' => isset($show['sponsor_category_id']) ? $sponsor->sponsor_category_id : null,
            'description' => isset($show['description']) && is_string($description) && trim($description) !== '' ? Str::limit(trim($description), 600) : null,
            'websiteUrl' => isset($show['website_url']) && is_string($url) && preg_match('#^https?://#i', $url) === 1 ? $url : null,
            'logoUrl' => isset($show['logo']) && is_string($sponsor->logo_path) && $sponsor->logo_path !== ''
                ? route('public.sponsors.logo', [
                    'organization' => $organization->slug,
                    'event' => $event->slug,
                    'sponsor' => $sponsor->id,
                    'v' => hash('crc32b', $sponsor->logo_path),
                ], false)
                : null,
        ];
    }
}
