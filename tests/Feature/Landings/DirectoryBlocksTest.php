<?php

declare(strict_types=1);

use App\Actions\Landings\CreateEventLanding;
use App\Actions\Landings\CreateEventPageLanding;
use App\Actions\Landings\PublishEventLanding;
use App\Enums\LandingPage;
use App\Enums\OrganizationRole;
use App\Models\Event;
use App\Models\Lodging;
use App\Models\Organization;
use App\Models\Sponsor;
use App\Models\User;
use App\Support\Tenancy\CurrentOrganization;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Response;
use Illuminate\Testing\TestResponse;
use Tests\Support\Memberships;

uses(RefreshDatabase::class);

/*
 * Plan 041, F3: el bloque «Directorio de hospedajes» (y el de patrocinadores, ya existente) en cualquier landing, y los enlaces
 * automáticos del menú a las páginas publicadas que tienen registros.
 */

afterEach(function (): void {
    CurrentOrganization::forget();
});

/** @return array{0: Organization, 1: User, 2: Event} */
function dbScenario(): array
{
    $organization = Memberships::organization();
    $user = Memberships::attach(User::factory()->create(), $organization, OrganizationRole::OrgAdmin);
    $event = Event::factory()->published()->create(['organization_id' => $organization->id, 'locales' => ['es', 'en'], 'default_locale' => 'es']);

    return [$organization, $user, $event];
}

/** @param  list<array<string, mixed>>  $extraBlocks */
function dbPublishEventLanding(User $user, Event $event, array $extraBlocks = []): void
{
    $landing = app(CreateEventLanding::class)->handle($user, $event);
    app(PublishEventLanding::class)->handle($user, $landing, [...$landing->draft_blocks, ...$extraBlocks], $landing->version);
}

/**
 * El bloque de un tipo en la landing publicada del evento, tal como lo recibe la página pública.
 *
 * @param  TestResponse<Response>  $response
 * @return array<string, mixed>
 */
function dbBlock(TestResponse $response, string $type): array
{
    /** @var list<array<string, mixed>> $blocks */
    $blocks = $response->viewData('page')['props']['landing']['blocks'];

    foreach ($blocks as $block) {
        if ($block['type'] === $type) {
            return $block;
        }
    }

    throw new RuntimeException("La landing no trae un bloque {$type}.");
}

it('CA-041-11: the lodgings block lists public fields only and links to the published lodgings page', function (): void {
    [$organization, $user, $event] = dbScenario();
    CurrentOrganization::run($organization, fn () => Lodging::factory()->create(['event_id' => $event->id, 'name' => 'Hotel Sol', 'stars' => 5, 'rate' => '$900', 'internal_notes' => 'NOTA INTERNA', 'phone' => '555-1']));
    dbPublishEventLanding($user, $event, [['type' => 'lodgings', 'title' => ['es' => 'Dónde dormir']]]);

    $page = app(CreateEventPageLanding::class)->handle($user, $event, LandingPage::Lodgings);
    app(PublishEventLanding::class)->handle($user, $page);

    $response = $this->get("/{$organization->slug}/events/{$event->slug}")->assertOk();

    $lodgings = dbBlock($response, 'lodgings');

    expect($lodgings['title'])->toBe('Dónde dormir')
        ->and($lodgings['lodgings'][0]['name'])->toBe('Hotel Sol')
        ->and($lodgings['lodgings'][0]['stars'])->toBe(5)
        ->and($lodgings['pageUrl'])->toBe("/{$organization->slug}/events/{$event->slug}/lodgings")
        ->and($lodgings['lodgings'][0])->not->toHaveKeys(['phone', 'internal_notes']);
    expect(json_encode($lodgings, JSON_THROW_ON_ERROR))->not->toContain('NOTA INTERNA');
    expect(json_encode($lodgings, JSON_THROW_ON_ERROR))->not->toContain('555-1');
});

it('CA-041-11: the lodgings block shows an empty list without a page link when nothing is published', function (): void {
    [$organization, $user, $event] = dbScenario();
    dbPublishEventLanding($user, $event, [['type' => 'lodgings', 'title' => []]]);

    $lodgings = dbBlock($this->get("/{$organization->slug}/events/{$event->slug}"), 'lodgings');

    expect($lodgings['lodgings'])->toBe([])->and($lodgings['pageUrl'])->toBeNull();
});

it('CA-041-10: the header menu links to a page only when it is published and has records', function (): void {
    [$organization, $user, $event] = dbScenario();
    dbPublishEventLanding($user, $event);
    CurrentOrganization::run($organization, fn () => Sponsor::factory()->create(['event_id' => $event->id, 'name' => 'Alfa']));

    /** @var Closure(): list<array{label: string, url: string}> $links */
    $links = fn (): array => dbBlock($this->get("/{$organization->slug}/events/{$event->slug}"), 'site_header')['links'];

    // Con registros pero sin publicar la página: sin enlace.
    $sponsorsPage = app(CreateEventPageLanding::class)->handle($user, $event, LandingPage::Sponsors);
    expect(array_column($links(), 'url'))->not->toContain("/{$organization->slug}/events/{$event->slug}/sponsors");

    // Publicada y con registros: enlace; la de hospedajes (sin registros ni página) no aparece.
    app(PublishEventLanding::class)->handle($user, $sponsorsPage);
    expect(array_column($links(), 'url'))->toContain("/{$organization->slug}/events/{$event->slug}/sponsors");
    expect(array_column($links(), 'url'))->not->toContain("/{$organization->slug}/events/{$event->slug}/lodgings");
});
