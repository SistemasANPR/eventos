<?php

declare(strict_types=1);

use App\Enums\OrganizationRole;
use App\Filament\Resources\Events\Pages\ListEvents;
use App\Filament\Resources\Events\Pages\ViewEvent;
use App\Filament\Resources\Events\RelationManagers\CallsRelationManager;
use App\Filament\Resources\Submissions\SubmissionResource;
use App\Models\CallForSubmissions;
use App\Models\Event;
use App\Models\Organization;
use App\Models\Submission;
use App\Models\User;
use App\Support\Deletion\DeletionConfirmation;
use App\Support\Tenancy\CurrentOrganization;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Memberships;

uses(RefreshDatabase::class);

require_once __DIR__.'/../../Support/form-helpers.php';

beforeEach(function (): void {
    Storage::fake(config('filesystems.private_uploads_disk'));
});

afterEach(function (): void {
    CurrentOrganization::forget();
    Filament::setTenant(null);
});

/** @return array{0: Organization, 1: Event, 2: User} sesión del panel con el rol indicado */
function deletionPanel(OrganizationRole $role = OrganizationRole::OrgAdmin): array
{
    [$organization, $event, $user] = formScenario($role);

    Auth::login($user);
    Filament::setCurrentPanel('admin');
    Filament::setTenant($organization);
    CurrentOrganization::set($organization);

    return [$organization, $event, $user];
}

it('CA-037-13: the delete action of an event is for administrators only, asks for the name and shows what will be lost', function (): void {
    [$organization, $event] = deletionPanel(OrganizationRole::Organizer);

    Livewire::test(ListEvents::class)->assertActionHidden(TestAction::make('deleteEvent')->table($event));

    [$organization, $event] = deletionPanel();
    $call = CallForSubmissions::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);
    Submission::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'call_for_submissions_id' => $call->id, 'submission_type_id' => $call->submission_type_id]);

    Livewire::test(ListEvents::class)
        ->assertActionVisible(TestAction::make('deleteEvent')->table($event))
        ->mountAction(TestAction::make('deleteEvent')->table($event))
        ->assertMountedActionModalSee(['1 propuesta', 'no se puede deshacer']);
});

it('deleting an event from the list needs the exact name: a wrong one keeps it, the right one deletes it', function (): void {
    [$organization, $event] = deletionPanel();
    $call = CallForSubmissions::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);
    $submission = Submission::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'call_for_submissions_id' => $call->id, 'submission_type_id' => $call->submission_type_id]);

    $list = Livewire::test(ListEvents::class)
        ->mountAction(TestAction::make('deleteEvent')->table($event))
        ->fillForm(['confirmation' => 'otro nombre'])
        ->callMountedAction()
        ->assertHasFormErrors(['confirmation']);

    expect(DB::table('events')->where('id', $event->id)->count())->toBe(1);

    $list->fillForm(['confirmation' => DeletionConfirmation::forEvent($event)[0]])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(DB::table('events')->where('id', $event->id)->count())->toBe(0)
        ->and(DB::table('submissions')->where('id', $submission->id)->count())->toBe(0);
});

it('the call delete action is for administrators only and deletes the call with its submissions', function (): void {
    [$organization, $event] = deletionPanel(OrganizationRole::Organizer);
    $call = CallForSubmissions::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);

    Livewire::test(CallsRelationManager::class, ['ownerRecord' => $event, 'pageClass' => ViewEvent::class])
        ->assertActionHidden(TestAction::make('deleteCall')->table($call));

    [$organization, $event] = deletionPanel();
    $call = CallForSubmissions::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);
    $submission = Submission::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'call_for_submissions_id' => $call->id, 'submission_type_id' => $call->submission_type_id]);

    Livewire::test(CallsRelationManager::class, ['ownerRecord' => $event, 'pageClass' => ViewEvent::class])
        ->mountAction(TestAction::make('deleteCall')->table($call))
        ->fillForm(['confirmation' => DeletionConfirmation::forCall($call)[0]])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(DB::table('call_for_submissions')->where('id', $call->id)->count())->toBe(0)
        ->and(DB::table('submissions')->where('id', $submission->id)->count())->toBe(0)
        ->and(DB::table('events')->where('id', $event->id)->count())->toBe(1);
});

it('the detail of a submission offers the delete action to administrators and not to organizers', function (): void {
    [$organization, $event, $user] = deletionPanel();
    $call = CallForSubmissions::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);
    $submission = Submission::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'call_for_submissions_id' => $call->id, 'submission_type_id' => $call->submission_type_id]);
    $url = SubmissionResource::getUrl('view', ['event' => $event, 'record' => $submission], panel: 'admin', tenant: $organization);

    $this->actingAs($user)->get($url)->assertOk()->assertSee("mountAction('deleteSubmission'", false);

    $organizer = Memberships::attach(User::factory()->create(), $organization, OrganizationRole::Organizer);

    $this->actingAs($organizer)->get($url)->assertOk()->assertDontSee("mountAction('deleteSubmission'", false);
});
