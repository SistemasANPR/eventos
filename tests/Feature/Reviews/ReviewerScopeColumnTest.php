<?php

declare(strict_types=1);

use App\Enums\OrganizationRole;
use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Events\Pages\ManageEventReviewers;
use App\Models\CallForSubmissions;
use App\Models\Event;
use App\Models\EventAssignment;
use App\Models\Organization;
use App\Models\ReviewAssignment;
use App\Models\ReviewScopeRule;
use App\Models\Submission;
use App\Models\Track;
use App\Models\User;
use App\Support\Tenancy\CurrentOrganization;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Memberships;

uses(RefreshDatabase::class);

require_once __DIR__.'/../../Support/form-helpers.php';

/*
 * Plan 042, bloque B: la columna «Alcance» de la vista de evaluadores del evento. Solo lectura sobre las reglas
 * permanentes de alcance (`review_assignment_scopes`).
 */

afterEach(function (): void {
    CurrentOrganization::forget();
    Filament::setTenant(null);
});

/** @return Testable<Component> */
function scopePage(Organization $organization, User $user, Event $event): Testable
{
    Auth::login($user);
    Filament::setCurrentPanel('admin');
    Filament::setTenant($organization);
    CurrentOrganization::set($organization);

    return Livewire::test(ManageEventReviewers::class, ['record' => $event->id]);
}

function scopeReviewer(Organization $organization, Event $event): User
{
    $user = Memberships::attach(User::factory()->create(), $organization, OrganizationRole::Reviewer);
    EventAssignment::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'user_id' => $user->id]);

    return $user;
}

/** @param  array<string, string>  $name */
function scopeRule(Organization $organization, Event $event, User $reviewer, string $kind, array $name, int $position = 1): ReviewScopeRule
{
    $attributes = ['organization_id' => $organization->id, 'event_id' => $event->id, 'reviewer_id' => $reviewer->id, 'created_by' => $reviewer->id];

    if ($kind === 'track') {
        $track = Track::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'name' => $name, 'position' => $position]);

        return ReviewScopeRule::factory()->create([...$attributes, 'track_id' => $track->id]);
    }

    $call = CallForSubmissions::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'title' => $name]);

    return ReviewScopeRule::factory()->forCall()->create([...$attributes, 'call_id' => $call->id]);
}

function scopeAssign(Organization $organization, Event $event, User $reviewer): ReviewAssignment
{
    $submission = Submission::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);

    return ReviewAssignment::factory()->create([
        'organization_id' => $organization->id,
        'event_id' => $event->id,
        'submission_id' => $submission->id,
        'reviewer_id' => $reviewer->id,
    ]);
}

it('CA-042-25: each reviewer row lists the tracks and calls of its scope rules with their type and name', function (): void {
    [$organization, $event, $organizer] = formScenario(OrganizationRole::Organizer);
    $reviewer = scopeReviewer($organization, $event);
    scopeRule($organization, $event, $reviewer, 'track', ['es' => 'Salud'], 1);
    scopeRule($organization, $event, $reviewer, 'track', ['es' => 'Cultura'], 2);
    scopeRule($organization, $event, $reviewer, 'call', ['es' => 'Convocatoria general']);

    scopePage($organization, $organizer, $event)
        ->assertSee(__('review_assignments.reviewers.columns.scope'))
        ->assertSee(__('review_assignments.reviewers.scope.track', ['name' => 'Salud']))
        ->assertSee(__('review_assignments.reviewers.scope.track', ['name' => 'Cultura']))
        ->assertSee(__('review_assignments.reviewers.scope.call', ['name' => 'Convocatoria general']));
});

it('CA-042-26: a reviewer without scope rules says so and keeps the count of assigned submissions', function (): void {
    [$organization, $event, $organizer] = formScenario(OrganizationRole::Organizer);
    $reviewer = scopeReviewer($organization, $event);
    scopeAssign($organization, $event, $reviewer);

    scopePage($organization, $organizer, $event)
        ->assertSee(__('review_assignments.reviewers.scope.none'))
        ->assertSee(__('review_assignments.reviewers.progress', ['percent' => 0, 'done' => 0, 'total' => 1]));
});

it('CA-042-27: a name without a translation in the interface language falls back to the base language', function (): void {
    [$organization, $event, $organizer] = formScenario(OrganizationRole::Organizer);
    $reviewer = scopeReviewer($organization, $event);
    scopeRule($organization, $event, $reviewer, 'track', ['es' => 'Eje solo en español']);
    app()->setLocale('en');

    scopePage($organization, $organizer, $event)
        ->assertSee(__('review_assignments.reviewers.scope.track', ['name' => 'Eje solo en español']));
});

it('CA-042-28: more than three scopes show three and the count of the rest, and the full list can be expanded', function (): void {
    [$organization, $event, $organizer] = formScenario(OrganizationRole::Organizer);
    $reviewer = scopeReviewer($organization, $event);

    foreach (['Uno', 'Dos', 'Tres', 'Cuatro', 'Cinco'] as $index => $name) {
        scopeRule($organization, $event, $reviewer, 'track', ['es' => $name], $index + 1);
    }

    scopePage($organization, $organizer, $event)
        ->assertSee(__('review_assignments.reviewers.scope.track', ['name' => 'Uno']))
        ->assertSee(__('review_assignments.reviewers.scope.track', ['name' => 'Tres']))
        ->assertSee(__('filament-tables::table.columns.text.actions.expand_list', ['count' => 2]));
});

it('CA-042-29: the rules of another event of the same reviewer do not appear, and an event of another organization answers 404', function (): void {
    [$organization, $event, $organizer] = formScenario(OrganizationRole::Organizer);
    $reviewer = scopeReviewer($organization, $event);
    $otherEvent = Event::factory()->create(['organization_id' => $organization->id]);
    scopeRule($organization, $otherEvent, $reviewer, 'track', ['es' => 'Eje de otro evento']);
    $foreignEvent = Event::factory()->create();

    scopePage($organization, $organizer, $event)
        ->assertDontSee('Eje de otro evento')
        ->assertSee(__('review_assignments.reviewers.scope.none'));

    $this->actingAs($organizer)
        ->get(EventResource::getUrl('reviewers', ['record' => $foreignEvent], panel: 'admin', tenant: $organization))
        ->assertNotFound();
});

it('CA-042-30: a scope name with markup is escaped', function (): void {
    [$organization, $event, $organizer] = formScenario(OrganizationRole::Organizer);
    $reviewer = scopeReviewer($organization, $event);
    scopeRule($organization, $event, $reviewer, 'track', ['es' => '<b>Negrita</b>']);

    scopePage($organization, $organizer, $event)
        ->assertSee('<b>Negrita</b>')
        ->assertDontSee('<b>Negrita</b>', false);
});

it('CA-042-31: a user without review_assignments.manage cannot open the reviewers view', function (): void {
    [$organization, $event] = formScenario(OrganizationRole::Organizer);
    $reviewer = scopeReviewer($organization, $event);
    scopeRule($organization, $event, $reviewer, 'track', ['es' => 'Eje secreto']);

    $this->actingAs($reviewer)
        ->get(EventResource::getUrl('reviewers', ['record' => $event], panel: 'admin', tenant: $organization))
        ->assertForbidden();
});

it('CA-042-32: the queries that read the scope rules do not grow with the number of reviewers on the page', function (): void {
    [$organization, $event, $organizer] = formScenario(OrganizationRole::Organizer);
    $first = scopeReviewer($organization, $event);
    scopeRule($organization, $event, $first, 'track', ['es' => 'Eje 1'], 1);
    scopeRule($organization, $event, $first, 'call', ['es' => 'Convocatoria 1']);

    DB::enableQueryLog();
    scopePage($organization, $organizer, $event);
    $few = scopeQueries(DB::getQueryLog());

    foreach (range(2, 6) as $n) {
        $reviewer = scopeReviewer($organization, $event);
        scopeRule($organization, $event, $reviewer, 'track', ['es' => "Eje {$n}"], $n);
        scopeRule($organization, $event, $reviewer, 'call', ['es' => "Convocatoria {$n}"]);
    }

    DB::flushQueryLog();
    scopePage($organization, $organizer, $event);
    $many = scopeQueries(DB::getQueryLog());

    expect($many)->toBe($few);
});

it('CA-042-33: once a rule is removed the column stops showing it and the assignments already made stay counted', function (): void {
    [$organization, $event, $organizer] = formScenario(OrganizationRole::Organizer);
    $reviewer = scopeReviewer($organization, $event);
    $rule = scopeRule($organization, $event, $reviewer, 'track', ['es' => 'Eje temporal']);
    scopeAssign($organization, $event, $reviewer);

    scopePage($organization, $organizer, $event)->assertSee('Eje temporal');

    CurrentOrganization::run($organization, fn () => ReviewScopeRule::query()->whereKey($rule->id)->delete());

    scopePage($organization, $organizer, $event)
        ->assertDontSee('Eje temporal')
        ->assertSee(__('review_assignments.reviewers.progress', ['percent' => 0, 'done' => 0, 'total' => 1]));
});

/**
 * Cuántas consultas leyeron las reglas de alcance, los ejes o las convocatorias (el resto de la pantalla, como el
 * dispositivo conocido de la sesión, no es parte de esta columna).
 *
 * @param  list<array{query: string}>  $log
 */
function scopeQueries(array $log): int
{
    return count(array_filter($log, static fn (array $entry): bool => preg_match('/from "(review_assignment_scopes|tracks|call_for_submissions)"/', $entry['query']) === 1));
}
