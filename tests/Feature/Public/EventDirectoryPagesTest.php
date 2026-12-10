<?php

declare(strict_types=1);

use App\Actions\Landings\CreateEventPageLanding;
use App\Actions\Landings\PublishEventLanding;
use App\Enums\LandingPage;
use App\Enums\OrganizationRole;
use App\Models\Event;
use App\Models\Lodging;
use App\Models\Organization;
use App\Models\Sponsor;
use App\Models\SponsorCategory;
use App\Models\User;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Memberships;

uses(RefreshDatabase::class);

/*
 * Plan 041, F1: páginas públicas /sponsors y /lodgings. Existen solo con su landing publicada y el evento publicado,
 * muestran únicamente campos públicos, buscan con enlaces parametrizados y paginan a 24.
 */

afterEach(function (): void {
    CurrentOrganization::forget();
});

/** @return array{0: Organization, 1: User, 2: Event} */
function dirFixture(bool $published = true): array
{
    $organization = Memberships::organization();
    $user = Memberships::attach(User::factory()->create(), $organization, OrganizationRole::OrgAdmin);
    $event = Event::factory()->published()->create(['organization_id' => $organization->id, 'locales' => ['es', 'en'], 'default_locale' => 'es']);

    if ($published) {
        dirPublish($user, $event, LandingPage::Sponsors);
        dirPublish($user, $event, LandingPage::Lodgings);
    }

    return [$organization, $user, $event];
}

function dirPublish(User $user, Event $event, LandingPage $page): void
{
    $landing = app(CreateEventPageLanding::class)->handle($user, $event, $page);
    app(PublishEventLanding::class)->handle($user, $landing);
}

function dirUrl(Organization $organization, Event $event, string $path, string $query = ''): string
{
    return "/{$organization->slug}/events/{$event->slug}/{$path}".($query === '' ? '' : "?{$query}");
}

it('CA-041-1: the sponsors page shows registered sponsors ordered by category and only public fields', function (): void {
    [$organization, , $event] = dirFixture();

    CurrentOrganization::run($organization, function () use ($event): void {
        $gold = SponsorCategory::factory()->create(['event_id' => $event->id, 'name' => 'Oro', 'position' => 1]);
        $silver = SponsorCategory::factory()->create(['event_id' => $event->id, 'name' => 'Plata', 'position' => 2]);
        Sponsor::factory()->create(['event_id' => $event->id, 'name' => 'Beta SA', 'sponsor_category_id' => $silver->id, 'website_url' => 'https://beta.example', 'contact_name' => 'Secreto Contacto', 'phone' => '555-SECRETO', 'email' => 'secreto@example.com', 'internal_notes' => 'NOTA INTERNA']);
        Sponsor::factory()->create(['event_id' => $event->id, 'name' => 'Alfa SA', 'sponsor_category_id' => $gold->id]);
    });

    $response = $this->get(dirUrl($organization, $event, 'sponsors'))->assertOk();

    $response->assertInertia(fn (Assert $page) => $page
        ->component('Events/Directory')
        ->where('kind', 'sponsors')
        ->where('directory.total', 2)
        ->where('directory.items.0.name', 'Alfa SA')
        ->where('directory.items.1.name', 'Beta SA')
        ->where('directory.items.1.websiteUrl', 'https://beta.example')
        ->has('directory.categories', 2));

    $json = json_encode($response->viewData('page')['props'], JSON_THROW_ON_ERROR);
    foreach (['Secreto Contacto', '555-SECRETO', 'secreto@example.com', 'NOTA INTERNA', 'logo_path'] as $secret) {
        expect($json)->not->toContain($secret);
    }
});

it('CA-041-2: the lodgings page shows stars, address, rate, booking, public phone and email, but never internal notes', function (): void {
    [$organization, , $event] = dirFixture();

    CurrentOrganization::run($organization, function () use ($event): void {
        Lodging::factory()->create(['event_id' => $event->id, 'name' => 'Hotel Sol', 'address' => 'Calle 1', 'rate' => '$900', 'booking_url' => 'https://reserva.example', 'stars' => 4, 'phone' => '555-1234', 'email' => 'hola@sol.example', 'internal_notes' => 'NOTA INTERNA']);
    });

    $response = $this->get(dirUrl($organization, $event, 'lodgings'))->assertOk();

    $response->assertInertia(fn (Assert $page) => $page
        ->where('kind', 'lodgings')
        ->where('directory.items.0.name', 'Hotel Sol')
        ->where('directory.items.0.stars', 4)
        ->where('directory.items.0.address', 'Calle 1')
        ->where('directory.items.0.rate', '$900')
        ->where('directory.items.0.bookingUrl', 'https://reserva.example')
        ->where('directory.items.0.phone', '555-1234')
        ->where('directory.items.0.email', 'hola@sol.example'));

    expect(json_encode($response->viewData('page')['props'], JSON_THROW_ON_ERROR))->not->toContain('NOTA INTERNA');
});

it('CA-041-3: the page answers 404 when its landing is unpublished or the event is not published', function (): void {
    [$organization, $user, $event] = dirFixture(published: false);
    $draft = app(CreateEventPageLanding::class)->handle($user, $event, LandingPage::Sponsors);

    $this->get(dirUrl($organization, $event, 'sponsors'))->assertNotFound();
    $this->get(dirUrl($organization, $event, 'lodgings'))->assertNotFound();

    app(PublishEventLanding::class)->handle($user, $draft);
    $this->get(dirUrl($organization, $event, 'sponsors'))->assertOk();

    $event->forceFill(['status' => 'draft'])->save();
    $this->get(dirUrl($organization, $event, 'sponsors'))->assertNotFound();
});

it('CA-041-4: an empty directory still answers 200 with the landing and no items', function (): void {
    [$organization, , $event] = dirFixture();

    $this->get(dirUrl($organization, $event, 'sponsors'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('directory.total', 0)->has('directory.items', 0)->where('showDirectory', true));
});

it('CA-041-8: search is parameterized, escapes wildcards and the page paginates at 24', function (): void {
    [$organization, , $event] = dirFixture();

    CurrentOrganization::run($organization, function () use ($event): void {
        foreach (range(1, 30) as $number) {
            Sponsor::factory()->create(['event_id' => $event->id, 'name' => sprintf('Empresa %02d', $number), 'position' => $number]);
        }
        Sponsor::factory()->create(['event_id' => $event->id, 'name' => '100% Verde', 'position' => 99]);
    });

    $this->get(dirUrl($organization, $event, 'sponsors'))->assertInertia(fn (Assert $page) => $page
        ->where('directory.total', 31)
        ->has('directory.items', 24)
        ->where('directory.nextUrl', "/{$organization->slug}/events/{$event->slug}/sponsors?page=2"));

    $this->get(dirUrl($organization, $event, 'sponsors', 'page=2'))->assertInertia(fn (Assert $page) => $page->has('directory.items', 7));

    // `%` es un carácter literal, no un comodín; una inyección no rompe nada.
    $this->get(dirUrl($organization, $event, 'sponsors', 'q=100%25'))->assertInertia(fn (Assert $page) => $page->where('directory.total', 1));
    $this->get(dirUrl($organization, $event, 'sponsors', 'q=%27%3B+drop+table+sponsors%3B--'))->assertInertia(fn (Assert $page) => $page->where('directory.total', 0));

    // Entrada inválida (texto larguísimo, página fuera de rango): vuelve a la página sin filtros, no falla.
    $this->get(dirUrl($organization, $event, 'sponsors', 'q='.str_repeat('a', 300)))->assertRedirect("/{$organization->slug}/events/{$event->slug}/sponsors");
});

it('CA-041-8: the category filter narrows the sponsors', function (): void {
    [$organization, , $event] = dirFixture();

    $goldId = CurrentOrganization::run($organization, function () use ($event): string {
        $gold = SponsorCategory::factory()->create(['event_id' => $event->id, 'name' => 'Oro']);
        Sponsor::factory()->create(['event_id' => $event->id, 'name' => 'Con oro', 'sponsor_category_id' => $gold->id]);
        Sponsor::factory()->create(['event_id' => $event->id, 'name' => 'Sin categoria']);

        return $gold->id;
    });

    $this->get(dirUrl($organization, $event, 'sponsors', "category={$goldId}"))
        ->assertInertia(fn (Assert $page) => $page->where('directory.total', 1)->where('directory.items.0.name', 'Con oro'));
});

it('CA-041-9: the Spanish aliases redirect 301 to the canonical routes keeping the query', function (): void {
    [$organization, , $event] = dirFixture();

    $this->get(dirUrl($organization, $event, 'patrocinadores', 'q=sol'))
        ->assertStatus(301)
        ->assertRedirect("/{$organization->slug}/events/{$event->slug}/sponsors?q=sol");
    $this->get(dirUrl($organization, $event, 'hospedajes'))
        ->assertStatus(301)
        ->assertRedirect("/{$organization->slug}/events/{$event->slug}/lodgings");
});

it('CA-041-12: another organization never sees the records of this event', function (): void {
    [$organization, , $event] = dirFixture();
    $other = Organization::factory()->create();

    CurrentOrganization::run($organization, fn () => Sponsor::factory()->create(['event_id' => $event->id, 'name' => 'Mia']));

    // La ruta con otra organización no resuelve el evento (binding acotado).
    $this->get(dirUrl($other, $event, 'sponsors'))->assertNotFound();
});

it('CA-041-13: the page carries its own title, description, canonical and alternates, and a filtered view is not indexable', function (): void {
    [$organization, , $event] = dirFixture();
    $canonical = url("/{$organization->slug}/events/{$event->slug}/sponsors");

    $this->get(dirUrl($organization, $event, 'sponsors'))->assertInertia(fn (Assert $page) => $page
        ->where('seo.title', fn (string $title): bool => in_array($title, ['Patrocinadores', 'Sponsors'], true))
        ->where('seo.canonicalUrl', $canonical)
        ->where('seo.noindex', false)
        ->has('seo.alternates', 2));

    $this->get(dirUrl($organization, $event, 'sponsors', 'q=algo'))->assertInertia(fn (Assert $page) => $page
        ->where('seo.noindex', true)
        ->where('seo.canonicalUrl', $canonical));
});
