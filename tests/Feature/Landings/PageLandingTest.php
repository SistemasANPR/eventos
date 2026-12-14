<?php

declare(strict_types=1);

use App\Actions\Landings\CreateEventLanding;
use App\Actions\Landings\CreateEventPageLanding;
use App\Actions\Landings\PublishEventLanding;
use App\Actions\Landings\SaveLandingDraft;
use App\Enums\LandingPage;
use App\Enums\OrganizationRole;
use App\Models\CallForSubmissions;
use App\Models\Event;
use App\Models\EventLanding;
use App\Models\Organization;
use App\Models\User;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\Memberships;

uses(RefreshDatabase::class);

/*
 * Plan 041, F0: la landing de una página pública (patrocinadores u hospedajes) es una fila de `event_landings` con `page`.
 * No se confunde con la del evento ni con la de una convocatoria, no lleva encabezado ni pie y pasa por las mismas reglas de bloques.
 */

afterEach(function (): void {
    CurrentOrganization::forget();
});

/** @return array{0: Organization, 1: User, 2: Event} */
function pageFixture(): array
{
    $organization = Memberships::organization();
    $user = Memberships::attach(User::factory()->create(), $organization, OrganizationRole::OrgAdmin);
    $event = Event::factory()->published()->create(['organization_id' => $organization->id, 'locales' => ['es', 'en'], 'default_locale' => 'es']);

    return [$organization, $user, $event];
}

it('CA-041-6: creating a page landing is idempotent, starts as an unpublished draft with the page cover and does not touch the event landing', function (): void {
    [$organization, $user, $event] = pageFixture();

    $eventLanding = app(CreateEventLanding::class)->handle($user, $event);
    $first = app(CreateEventPageLanding::class)->handle($user, $event, LandingPage::Sponsors);
    $again = app(CreateEventPageLanding::class)->handle($user, $event, LandingPage::Sponsors);
    $lodgings = app(CreateEventPageLanding::class)->handle($user, $event, LandingPage::Lodgings);

    expect($again->id)->toBe($first->id)
        ->and($lodgings->id)->not->toBe($first->id)
        ->and($first->page)->toBe('sponsors')
        ->and($first->call_id)->toBeNull()
        ->and($first->isForPage())->toBeTrue()
        ->and($first->landingPage())->toBe(LandingPage::Sponsors)
        ->and($first->published_blocks)->toBeNull()
        ->and($first->draft_blocks)->toHaveCount(1)
        ->and($first->draft_blocks[0]['type'])->toBe('hero')
        ->and($first->draft_blocks[0]['title']['es'])->toBe('Patrocinadores')
        ->and($first->draft_blocks[0]['title']['en'])->toBe('Sponsors');

    CurrentOrganization::run($organization, function () use ($event, $eventLanding, $first): void {
        // La relación del evento y la lectura pública de su landing ignoran las páginas.
        expect($event->landing()->first()?->id)->toBe($eventLanding->id)
            ->and(EventLanding::currentPublished($event))->toBeNull()
            ->and(EventLanding::currentPublishedForPage($event, LandingPage::Sponsors))->toBeNull()
            ->and(EventLanding::query()->where('event_id', $event->id)->count())->toBe(3)
            ->and($first->isForCall())->toBeFalse();
    });
});

it('CA-041-6: without events.manage nobody creates a page landing', function (?OrganizationRole $role): void {
    [$organization, , $event] = pageFixture();
    $outsider = Memberships::attach(User::factory()->create(), $organization, $role);

    expect(fn () => app(CreateEventPageLanding::class)->handle($outsider, $event, LandingPage::Sponsors))->toThrow(AuthorizationException::class);

    expect(CurrentOrganization::run($organization, fn (): int => EventLanding::query()->count()))->toBe(0);
})->with([
    'reviewer' => [OrganizationRole::Reviewer],
    'no role' => [null],
]);

it('CA-041-12: a user of another organization cannot create or edit the page landing', function (): void {
    [, $user, $event] = pageFixture();
    $landing = app(CreateEventPageLanding::class)->handle($user, $event, LandingPage::Lodgings);
    $stranger = Memberships::attach(User::factory()->create(), Memberships::organization(), OrganizationRole::OrgAdmin);

    expect(fn () => app(CreateEventPageLanding::class)->handle($stranger, $event, LandingPage::Sponsors))->toThrow(AuthorizationException::class)
        ->and(fn () => app(SaveLandingDraft::class)->handle($stranger, $landing, $landing->draft_blocks, $landing->version))->toThrow(AuthorizationException::class)
        ->and(fn () => app(PublishEventLanding::class)->handle($stranger, $landing))->toThrow(AuthorizationException::class);
});

it('CA-041-7: a page landing saves and publishes sanitized blocks within the limits and rejects the fixed header, footer and call sections', function (): void {
    [$organization, $user, $event] = pageFixture();
    $landing = app(CreateEventPageLanding::class)->handle($user, $event, LandingPage::Sponsors);

    $blocks = [
        ...$landing->draft_blocks,
        ['type' => 'rich_text', 'html' => ['es' => '<p>Gracias <script>alert(1)</script>a todos</p>']],
    ];

    $saved = app(PublishEventLanding::class)->handle($user, $landing, $blocks, $landing->version);

    expect($saved->isPublished())->toBeTrue()
        ->and(json_encode($saved->published_blocks))->not->toContain('script')
        ->and($saved->published_blocks)->toHaveCount(2)
        ->and(CurrentOrganization::run($organization, fn (): ?EventLanding => EventLanding::currentPublishedForPage($event, LandingPage::Sponsors))?->id)->toBe($landing->id);

    foreach (['site_header', 'site_footer', 'call_hero'] as $type) {
        $invalid = [...$saved->draft_blocks, ['type' => $type]];

        expect(fn () => app(SaveLandingDraft::class)->handle($user, $saved, $invalid, $saved->version))->toThrow(ValidationException::class);
    }

    $tooMany = array_fill(0, 201, ['type' => 'spacer', 'size' => 'sm']);

    expect(fn () => app(SaveLandingDraft::class)->handle($user, $saved, $tooMany, $saved->version))->toThrow(ValidationException::class);
});

it('the database refuses an unknown page', function (): void {
    [$organization, , $event] = pageFixture();

    expect(fn () => DB::table('event_landings')->insert([
        'id' => (string) Str::uuid(),
        'organization_id' => $organization->id,
        'event_id' => $event->id,
        'page' => 'speakers',
        'draft_blocks' => '[]',
        'version' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('the database refuses a second landing for the same page of an event', function (): void {
    [$organization, $user, $event] = pageFixture();
    app(CreateEventPageLanding::class)->handle($user, $event, LandingPage::Sponsors);

    expect(fn () => DB::table('event_landings')->insert([
        'id' => (string) Str::uuid(),
        'organization_id' => $organization->id,
        'event_id' => $event->id,
        'page' => 'sponsors',
        'draft_blocks' => '[]',
        'version' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('the database refuses a page landing that also belongs to a call', function (): void {
    [$organization, , $event] = pageFixture();
    $call = CallForSubmissions::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);

    expect(fn () => DB::table('event_landings')->insert([
        'id' => (string) Str::uuid(),
        'organization_id' => $organization->id,
        'event_id' => $event->id,
        'call_id' => $call->id,
        'page' => 'lodgings',
        'draft_blocks' => '[]',
        'version' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('the migration rolls back: page landings are removed and the event landing keeps working', function (): void {
    [$organization, $user, $event] = pageFixture();
    app(CreateEventLanding::class)->handle($user, $event, true);
    app(CreateEventPageLanding::class)->handle($user, $event, LandingPage::Sponsors);
    $migration = require base_path('database/migrations/2026_12_10_200000_add_page_to_event_landings.php');

    $migration->down();

    expect(DB::table('event_landings')->where('event_id', $event->id)->count())->toBe(1)
        ->and(Schema::hasColumn('event_landings', 'page'))->toBeFalse();

    $migration->up();

    expect(Schema::hasColumn('event_landings', 'page'))->toBeTrue()
        ->and(CurrentOrganization::run($organization, fn (): ?EventLanding => EventLanding::currentPublished($event))?->isPublished())->toBeTrue();
});
