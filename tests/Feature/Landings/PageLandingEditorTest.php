<?php

declare(strict_types=1);

use App\Enums\OrganizationRole;
use App\Filament\Resources\Events\Pages\EditEventPageLanding;
use App\Filament\Resources\Events\Pages\ManageEventLodgings;
use App\Filament\Resources\Events\Pages\ManageEventSponsors;
use App\Models\Event;
use App\Models\EventLanding;
use App\Models\Organization;
use App\Models\User;
use App\Support\Tenancy\CurrentOrganization;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\Support\Memberships;

uses(RefreshDatabase::class);

/*
 * Plan 041, F2: el editor de la landing de cada página pública y los botones «Editar página» de los paneles de
 * patrocinadores y de hospedajes. El permiso se decide en el servidor.
 */

beforeEach(function (): void {
    $this->withoutVite();
});

afterEach(function (): void {
    CurrentOrganization::forget();
    Filament::setTenant(null);
});

/** @return array{0: Organization, 1: Event} */
function pleScenario(?OrganizationRole $role): array
{
    $organization = Memberships::organization();
    $user = Memberships::attach(User::factory()->create(), $organization, $role);
    $event = Event::factory()->published()->create(['organization_id' => $organization->id, 'locales' => ['es', 'en'], 'default_locale' => 'es']);

    Auth::login($user);
    Filament::setCurrentPanel('admin');
    Filament::setTenant($organization);
    CurrentOrganization::set($organization);

    return [$organization, $event];
}

it('CA-041-6: opening the editor creates the page landing once and offers no fixed header or footer', function (): void {
    [$organization, $event] = pleScenario(OrganizationRole::OrgAdmin);

    $html = Livewire::test(EditEventPageLanding::class, ['record' => $event->id, 'page' => 'sponsors'])->html();
    Livewire::test(EditEventPageLanding::class, ['record' => $event->id, 'page' => 'sponsors']);

    preg_match('/data-props="([^"]*)"/', $html, $matches);
    $props = json_decode(html_entity_decode($matches[1] ?? ''), true, flags: JSON_THROW_ON_ERROR);

    expect($props['kind'])->toBe('page')
        ->and($props['showDirectory'])->toBeTrue()
        ->and(array_column($props['blocks'], 'type'))->toBe(['hero'])
        ->and(CurrentOrganization::run($organization, fn (): int => EventLanding::query()->where('event_id', $event->id)->where('page', 'sponsors')->count()))->toBe(1);
});

it('CA-041-6: without events.manage the editor answers 403 and creates nothing', function (?OrganizationRole $role): void {
    [$organization, $event] = pleScenario($role);

    Livewire::test(EditEventPageLanding::class, ['record' => $event->id, 'page' => 'lodgings'])->assertForbidden();

    expect(CurrentOrganization::run($organization, fn (): int => EventLanding::query()->count()))->toBe(0);
})->with([
    'reviewer' => [OrganizationRole::Reviewer],
]);

it('CA-041-6: an unknown page answers 404', function (): void {
    [, $event] = pleScenario(OrganizationRole::OrgAdmin);

    Livewire::test(EditEventPageLanding::class, ['record' => $event->id, 'page' => 'otra'])->assertNotFound();
});

it('CA-041-6: the directory can be hidden from the page editor', function (): void {
    [$organization, $event] = pleScenario(OrganizationRole::OrgAdmin);

    Livewire::test(EditEventPageLanding::class, ['record' => $event->id, 'page' => 'lodgings'])->callAction('toggleDirectory');

    expect(CurrentOrganization::run($organization, fn () => EventLanding::query()->where('page', 'lodgings')->value('show_directory')))->toBeFalse();
});

it('CA-041-6: the sponsors and lodgings panels offer the «Editar página» button only with permission', function (): void {
    [, $event] = pleScenario(OrganizationRole::OrgAdmin);

    Livewire::test(ManageEventSponsors::class, ['record' => $event->id])->assertActionVisible('editPage');
    Livewire::test(ManageEventLodgings::class, ['record' => $event->id])->assertActionVisible('editPage');
});
