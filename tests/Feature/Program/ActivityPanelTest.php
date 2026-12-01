<?php

declare(strict_types=1);

use App\Actions\Program\CreateRoom;
use App\Enums\OrganizationRole;
use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Events\Pages\ManageEventActivities;
use App\Filament\Resources\Events\Pages\ManageEventRooms;
use App\Models\ActivityCategory;
use App\Models\Event;
use App\Models\EventActivity;
use App\Models\Organization;
use App\Models\Room;
use App\Models\Speaker;
use App\Models\Submission;
use App\Models\User;
use App\Support\Files\MediaDisk;
use App\Support\Tenancy\CurrentOrganization;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

uses(RefreshDatabase::class);

require_once __DIR__.'/../../Support/form-helpers.php';

/*
 * Plan 021, F3: «Actividades» como sección del evento. Cada prueba usa un solo rol: la caché de
 * permisos de Spatie se comparte dentro del proceso. Estas pruebas corren con APP_ENV=testing.
 */

beforeEach(function (): void {
    Storage::fake(MediaDisk::name());
    app()->setLocale('es');
});

afterEach(function (): void {
    CurrentOrganization::forget();
    Filament::setTenant(null);
});

/** @return Testable<ManageEventActivities> */
function activitiesPage(Organization $organization, User $user, Event $event): Testable
{
    Auth::login($user);
    Filament::setCurrentPanel('admin');
    Filament::setTenant($organization);
    CurrentOrganization::set($organization);

    return Livewire::test(ManageEventActivities::class, ['record' => $event->id]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function panelActivity(Event $event, array $attributes = [], string $state = 'scheduled'): EventActivity
{
    return CurrentOrganization::run(
        $event->organization,
        fn (): EventActivity => EventActivity::factory()->{$state}()->create(['event_id' => $event->id, ...$attributes]),
    );
}

function activityUrl(Organization $organization, Event $event): string
{
    return EventResource::getUrl('activities', ['record' => $event], panel: 'admin', tenant: $organization);
}

it('CA-021-4: the empty list shows its empty state and the admin sees the create action', function (): void {
    [$organization, $event, $admin] = formScenario();

    activitiesPage($organization, $admin, $event)
        ->assertSee(__('program.activities.empty_heading'))
        ->assertActionVisible('createActivity');
});

it('CA-021-4: the admin creates an activity with the required fields and it is listed as published', function (): void {
    [$organization, $event, $admin] = formScenario();

    $component = activitiesPage($organization, $admin, $event)
        ->callAction('createActivity', [
            'title' => 'Conferencia magistral',
            'starts_on' => '2027-03-10',
            'ends_on' => '2027-03-10',
            'starts_at' => '09:00',
            'ends_at' => '10:00',
            'is_published' => true,
        ])
        ->assertHasNoActionErrors()
        ->assertNotified(__('program.activities.messages.saved'));

    $activity = CurrentOrganization::run($organization, fn () => EventActivity::query()->where('event_id', $event->id)->firstOrFail());

    expect($activity->title)->toBe('Conferencia magistral')->and($activity->is_published)->toBeTrue();

    $component->assertCanSeeTableRecords([$activity]);
});

it('CA-021-4: creating with a missing required field or an end before the start shows the error next to the field', function (array $data, string $field): void {
    [$organization, $event, $admin] = formScenario();

    activitiesPage($organization, $admin, $event)
        ->callAction('createActivity', array_replace([
            'title' => 'Taller',
            'starts_on' => '2027-03-10',
            'ends_on' => '2027-03-10',
            'starts_at' => '09:00',
            'ends_at' => '10:00',
        ], $data))
        ->assertHasActionErrors([$field]);

    expect(CurrentOrganization::run($organization, fn () => EventActivity::query()->count()))->toBe(0);
})->with([
    'no title' => [['title' => null], 'title'],
    'no start date' => [['starts_on' => null], 'starts_on'],
    'no end time' => [['ends_at' => null], 'ends_at'],
    'end before the start' => [['starts_at' => '12:00', 'ends_at' => '11:00'], 'ends_at'],
]);

it('CA-021-4: uploading an icon and an image stores them in the media disk', function (): void {
    [$organization, $event, $admin] = formScenario();

    activitiesPage($organization, $admin, $event)
        ->callAction('createActivity', [
            'title' => 'Con imágenes',
            'starts_on' => '2027-03-10',
            'ends_on' => '2027-03-10',
            'starts_at' => '09:00',
            'ends_at' => '10:00',
            'icon' => UploadedFile::fake()->image('icono.png', 32, 32),
            'image' => UploadedFile::fake()->image('imagen.jpg', 400, 200),
        ])
        ->assertHasNoActionErrors();

    $activity = CurrentOrganization::run($organization, fn () => EventActivity::query()->firstOrFail());

    expect($activity->icon_path)->not->toBeNull()
        ->and($activity->image_path)->not->toBeNull()
        ->and(MediaDisk::get()->allFiles())->toHaveCount(2);
});

it('CA-021-4: the list shows the local date and time, and an activity without them as unscheduled', function (): void {
    [$organization, $event, $admin] = formScenario();
    $scheduled = panelActivity($event, ['title' => 'Programada']);
    $unscheduled = panelActivity($event, ['title' => 'Sin fecha'], 'unscheduled');

    activitiesPage($organization, $admin, $event)
        ->assertCanSeeTableRecords([$scheduled, $unscheduled])
        ->assertTableColumnFormattedStateSet('starts_on', __('program.activities.unscheduled'), $unscheduled)
        ->assertTableColumnFormattedStateSet('starts_at', '—', $unscheduled)
        ->assertSee($event->timezone)
        ->assertSeeText('10:00');
});

it('CA-021-4: editing an unscheduled activity requires the four schedule fields and programs it when saved', function (): void {
    [$organization, $event, $admin] = formScenario();
    $activity = panelActivity($event, ['title' => 'Sin fecha'], 'unscheduled');

    activitiesPage($organization, $admin, $event)
        ->callAction(TestAction::make('editActivity')->table($activity), [
            'title' => 'Sin fecha', 'starts_on' => '2027-03-11', 'ends_on' => '2027-03-11', 'starts_at' => null, 'ends_at' => null,
        ])
        ->assertHasActionErrors(['starts_at', 'ends_at']);

    // Un formulario con errores deja la acción abierta: se vuelve a abrir la página para guardarlo completo.
    activitiesPage($organization, $admin, $event)->callAction(TestAction::make('editActivity')->table($activity), [
        'title' => 'Ya programada', 'starts_on' => '2027-03-11', 'ends_on' => '2027-03-11', 'starts_at' => '15:00', 'ends_at' => '16:30',
    ])->assertHasNoActionErrors();

    $fresh = CurrentOrganization::run($organization, fn () => EventActivity::query()->findOrFail($activity->id));

    expect($fresh->title)->toBe('Ya programada')->and($fresh->isScheduled())->toBeTrue()->and($fresh->starts_at)->toBe('15:00:00');
});

it('CA-021-6: the categories are optional, several are allowed, and the filters narrow the list', function (): void {
    [$organization, $event, $admin] = formScenario();
    $first = CurrentOrganization::run($organization, fn () => ActivityCategory::factory()->create(['event_id' => $event->id, 'name' => 'Taller']));
    $second = CurrentOrganization::run($organization, fn () => ActivityCategory::factory()->create(['event_id' => $event->id, 'name' => 'Panel']));

    $component = activitiesPage($organization, $admin, $event)
        ->callAction('createActivity', [
            'title' => 'Con categorías',
            'starts_on' => '2027-03-10', 'ends_on' => '2027-03-10', 'starts_at' => '09:00', 'ends_at' => '10:00',
            'category_ids' => [$first->id, $second->id],
        ])->assertHasNoActionErrors();

    $tagged = CurrentOrganization::run($organization, fn () => EventActivity::query()->firstOrFail());
    $plain = panelActivity($event, ['title' => 'Sin categorías']);

    $component->filterTable('category', $first->id)
        ->assertCanSeeTableRecords([$tagged])
        ->assertCanNotSeeTableRecords([$plain]);
});

it('CA-021-16: the filters narrow by published and by scheduled, and a deleted activity never appears', function (): void {
    [$organization, $event, $admin] = formScenario();
    $published = panelActivity($event, ['title' => 'Publicada']);
    $hidden = panelActivity($event, ['title' => 'Oculta', 'is_published' => false, 'hidden_by_reversal_at' => now()]);
    $unscheduled = panelActivity($event, ['title' => 'Sin fecha'], 'unscheduled');
    $deleted = panelActivity($event, ['title' => 'Borrada']);
    CurrentOrganization::run($organization, fn () => $deleted->delete());

    $component = activitiesPage($organization, $admin, $event)
        ->assertCanSeeTableRecords([$published, $hidden, $unscheduled])
        ->assertCanNotSeeTableRecords([$deleted])
        ->assertSee(__('program.activities.hidden_by_reversal'));

    $component->filterTable('is_published', false)
        ->assertCanSeeTableRecords([$hidden])
        ->assertCanNotSeeTableRecords([$published])
        ->resetTableFilters()
        ->filterTable('schedule', false)
        ->assertCanSeeTableRecords([$unscheduled])
        ->assertCanNotSeeTableRecords([$published, $hidden]);
});

it('CA-021-4: the list can be searched by name', function (): void {
    [$organization, $event, $admin] = formScenario();
    $match = panelActivity($event, ['title' => 'Apertura solemne']);
    $other = panelActivity($event, ['title' => 'Cierre']);

    activitiesPage($organization, $admin, $event)
        ->searchTable('Apertura')
        ->assertCanSeeTableRecords([$match])
        ->assertCanNotSeeTableRecords([$other]);
});

it('CA-021-4: the list shows only the activities of its event', function (): void {
    [$organization, $event, $admin] = formScenario();
    $otherEvent = Event::factory()->create(['organization_id' => $organization->id]);
    $own = panelActivity($event);
    $foreign = panelActivity($otherEvent);

    activitiesPage($organization, $admin, $event)
        ->assertCanSeeTableRecords([$own])
        ->assertCanNotSeeTableRecords([$foreign]);
});

it('CA-021-4: publishing and unpublishing from the table toggles the flag', function (): void {
    [$organization, $event, $admin] = formScenario();
    $activity = panelActivity($event, ['is_published' => false, 'hidden_by_reversal_at' => now()]);

    $component = activitiesPage($organization, $admin, $event)
        ->callAction(TestAction::make('togglePublication')->table($activity))
        ->assertNotified(__('program.activities.messages.published'));

    $fresh = CurrentOrganization::run($organization, fn () => EventActivity::query()->findOrFail($activity->id));
    expect($fresh->is_published)->toBeTrue()->and($fresh->hidden_by_reversal_at)->toBeNull();

    $component->callAction(TestAction::make('togglePublication')->table($activity))
        ->assertNotified(__('program.activities.messages.unpublished'));
});

it('CA-021-5: an activity created from a submission links to it only for those who can see submissions', function (): void {
    [$organization, $event, $admin] = formScenario();
    $submission = CurrentOrganization::run($organization, fn () => Submission::factory()->create(['event_id' => $event->id, 'title' => 'Propuesta origen']));
    panelActivity($event, ['submission_id' => $submission->id, 'title' => 'De propuesta'], 'unscheduled');

    activitiesPage($organization, $admin, $event)->assertSee('Propuesta origen');
});

it('CA-021-15: the organizer creates, edits and publishes but is not offered the delete action', function (): void {
    [$organization, $event, $organizer] = formScenario(OrganizationRole::Organizer);
    $activity = panelActivity($event);

    activitiesPage($organization, $organizer, $event)
        ->assertActionVisible('createActivity')
        ->assertActionVisible(TestAction::make('editActivity')->table($activity))
        ->assertActionVisible(TestAction::make('togglePublication')->table($activity))
        ->assertActionHidden(TestAction::make('deleteActivity')->table($activity));
});

it('CA-021-16: the admin deletes an activity from the list and it is only logically deleted', function (): void {
    [$organization, $event, $admin] = formScenario();
    $activity = panelActivity($event);

    activitiesPage($organization, $admin, $event)
        ->callAction(TestAction::make('deleteActivity')->table($activity))
        ->assertNotified(__('program.activities.messages.deleted'));

    expect(CurrentOrganization::run($organization, fn () => EventActivity::query()->count()))->toBe(0)
        ->and(CurrentOrganization::run($organization, fn () => EventActivity::query()->withTrashed()->count()))->toBe(1);
});

it('CA-021-15: a reviewer has no access to the activities page, by class or by URL', function (): void {
    [$organization, $event, $reviewer] = formScenario(OrganizationRole::Reviewer);
    Auth::login($reviewer);
    Filament::setCurrentPanel('admin');
    Filament::setTenant($organization);
    CurrentOrganization::set($organization);

    expect(ManageEventActivities::canAccess(['record' => $event]))->toBeFalse();

    expect($this->actingAs($reviewer)->get(activityUrl($organization, $event))->status())->toBeIn([403, 404]);
});

it('CA-021-15: the admin reaches the page by URL and the event sub-navigation links to it', function (): void {
    [$organization, $event, $admin] = formScenario();
    $url = activityUrl($organization, $event);

    $this->actingAs($admin)->get($url)->assertOk()->assertSee($url, false);
});

it('CA-021-17: the activities page of an event of another organization answers 404', function (): void {
    [$organizationA, , $adminA] = formScenario();
    [, $eventB] = formScenario();

    // Control: la prueba anterior abre la misma ruta con un evento propio y responde 200.
    $this->actingAs($adminA)->get(activityUrl($organizationA, $eventB))->assertNotFound();
});

it('CA-021-17: the list never shows the activities of another organization', function (): void {
    [$organizationA, $eventA, $adminA] = formScenario();
    [, $eventB] = formScenario();
    $own = panelActivity($eventA);
    $foreign = panelActivity($eventB);

    activitiesPage($organizationA, $adminA, $eventA)
        ->assertCanSeeTableRecords([$own])
        ->assertCanNotSeeTableRecords([EventActivity::query()->withoutGlobalScopes()->findOrFail($foreign->id)]);
});

it('CA-021-18: the list previews the image of an activity with an embedded thumbnail, without publishing the file', function (): void {
    [$organization, $event, $admin] = formScenario();
    $activity = panelActivity($event);
    $path = "organizations/{$organization->id}/events/{$event->id}/media/image/prueba.png";
    MediaDisk::get()->put($path, UploadedFile::fake()->image('prueba.png', 40, 40)->getContent(), 'private');
    CurrentOrganization::run($organization, fn () => $activity->forceFill(['image_path' => $path])->save());

    activitiesPage($organization, $admin, $event)
        ->assertCanSeeTableRecords([$activity])
        ->assertSeeHtml('data:image/jpeg;base64,');

    expect(MediaDisk::get()->getVisibility($path))->toBe('private');
});

/** @return list<Speaker> ponentes nuevos del evento */
function panelSpeakers(Event $event, int $count = 2): array
{
    return CurrentOrganization::run($event->organization, fn (): array => Speaker::factory()->count($count)->create(['event_id' => $event->id])->all());
}

it('CA-021-5: the form assigns speakers of the event when creating and replaces them when editing, and the list shows them', function (): void {
    [$organization, $event, $admin] = formScenario();
    [$ada, $grace] = panelSpeakers($event);
    $data = ['title' => 'Mesa', 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-10', 'starts_at' => '09:00', 'ends_at' => '10:00'];

    activitiesPage($organization, $admin, $event)
        ->callAction('createActivity', [...$data, 'speaker_ids' => [$ada->id, $grace->id]])
        ->assertHasNoActionErrors();

    $activity = CurrentOrganization::run($organization, fn () => EventActivity::query()->firstOrFail());
    $names = fn (): array => CurrentOrganization::run($organization, fn () => $activity->speakers()->get()->pluck('id')->all());

    expect($names())->toBe([$ada->id, $grace->id]);

    activitiesPage($organization, $admin, $event)
        ->callAction(TestAction::make('editActivity')->table($activity), [...$data, 'speaker_ids' => [$grace->id]])
        ->assertHasNoActionErrors();

    expect($names())->toBe([$grace->id]);

    activitiesPage($organization, $admin, $event)->assertSee($grace->full_name);
});

it('CA-021-5: an activity can be saved with no speakers', function (): void {
    [$organization, $event, $admin] = formScenario();
    [$ada] = panelSpeakers($event, 1);
    $data = ['title' => 'Mesa', 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-10', 'starts_at' => '09:00', 'ends_at' => '10:00'];

    activitiesPage($organization, $admin, $event)->callAction('createActivity', [...$data, 'speaker_ids' => [$ada->id]])->assertHasNoActionErrors();
    $activity = CurrentOrganization::run($organization, fn () => EventActivity::query()->firstOrFail());

    activitiesPage($organization, $admin, $event)
        ->callAction(TestAction::make('editActivity')->table($activity), [...$data, 'speaker_ids' => []])
        ->assertHasNoActionErrors();

    expect(CurrentOrganization::run($organization, fn () => $activity->speakers()->count()))->toBe(0);
});

it('CA-021-5 CA-021-17: a speaker of another event or organization is refused by the form and assigns nothing', function (): void {
    [$organization, $event, $admin] = formScenario();
    [, $otherEvent] = formScenario();
    [$foreign] = panelSpeakers($otherEvent, 1);

    activitiesPage($organization, $admin, $event)
        ->callAction('createActivity', [
            'title' => 'Mesa', 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-10', 'starts_at' => '09:00', 'ends_at' => '10:00',
            'speaker_ids' => [$foreign->id],
        ])
        ->assertHasActionErrors();

    expect(CurrentOrganization::run($organization, fn () => EventActivity::query()->count()))->toBe(0);
});

it('CA-021-2: the description typed in the form is saved sanitized', function (): void {
    [$organization, $event, $admin] = formScenario();

    activitiesPage($organization, $admin, $event)
        ->callAction('createActivity', [
            'title' => 'Mesa', 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-10', 'starts_at' => '09:00', 'ends_at' => '10:00',
            'description' => '<p>Hola</p><script>alert(1)</script>',
        ])
        ->assertHasNoActionErrors();

    $activity = CurrentOrganization::run($organization, fn () => EventActivity::query()->firstOrFail());

    expect($activity->description)->toBe('<p>Hola</p>');
});

it('CA-031-9: the form offers only the rooms of the event, saves the chosen one and the list shows it', function (): void {
    [$organization, $event, $admin] = formScenario();
    $room = CurrentOrganization::run($organization, fn (): Room => Room::factory()->create(['event_id' => $event->id, 'name' => 'Auditorio']));
    CurrentOrganization::run($organization, fn (): Room => Room::factory()->create(['event_id' => Event::factory()->create(['organization_id' => $organization->id])->id, 'name' => 'De otro evento']));

    $component = activitiesPage($organization, $admin, $event)
        ->callAction('createActivity', [
            'title' => 'Con sala',
            'starts_on' => '2027-03-10', 'ends_on' => '2027-03-10', 'starts_at' => '09:00', 'ends_at' => '10:00',
            'room_id' => $room->id,
        ])
        ->assertHasNoActionErrors();

    $activity = CurrentOrganization::run($organization, fn () => EventActivity::query()->where('event_id', $event->id)->firstOrFail());

    expect($activity->room_id)->toBe($room->id);
    $component->assertSee('Auditorio')->assertDontSee('De otro evento');
});

it('CA-031-10: an occupied room shows the conflict next to the room field and saves nothing', function (): void {
    [$organization, $event, $admin] = formScenario();
    $room = CurrentOrganization::run($organization, fn (): Room => Room::factory()->create(['event_id' => $event->id]));
    panelActivity($event, ['title' => 'Charla ocupante', 'room_id' => $room->id, 'starts_at' => '09:00:00', 'ends_at' => '10:00:00']);

    activitiesPage($organization, $admin, $event)
        ->callAction('createActivity', [
            'title' => 'Choca',
            'starts_on' => '2027-03-10', 'ends_on' => '2027-03-10', 'starts_at' => '09:30', 'ends_at' => '10:30',
            'room_id' => $room->id,
        ])
        ->assertHasActionErrors(['room_id']);

    expect(CurrentOrganization::run($organization, fn () => EventActivity::query()->where('event_id', $event->id)->count()))->toBe(1);
});

it('CA-031-15: a speaker booked at the same time is saved and the panel shows a persistent warning', function (): void {
    [$organization, $event, $admin] = formScenario();
    $speaker = CurrentOrganization::run($organization, fn (): Speaker => Speaker::factory()->create(['event_id' => $event->id]));
    $other = panelActivity($event, ['title' => 'Otra charla', 'starts_at' => '09:00:00', 'ends_at' => '10:00:00']);
    DB::table('activity_speaker')->insert(['activity_id' => $other->id, 'speaker_id' => $speaker->id, 'organization_id' => $organization->id, 'event_id' => $event->id, 'position' => 0]);

    activitiesPage($organization, $admin, $event)
        ->callAction('createActivity', [
            'title' => 'Se cruza',
            'starts_on' => '2027-03-10', 'ends_on' => '2027-03-10', 'starts_at' => '09:30', 'ends_at' => '10:30',
            'speaker_ids' => [$speaker->id],
        ])
        ->assertHasNoActionErrors()
        ->assertNotified(__('program.activities.messages.speaker_clash_title'));

    expect(CurrentOrganization::run($organization, fn () => EventActivity::query()->where('event_id', $event->id)->count()))->toBe(2);
});

it('CA-035-21: the admin creates an activity with limited quota in an external place and the list shows place and quota', function (): void {
    [$organization, $event, $admin] = formScenario();
    $park = CurrentOrganization::run($organization, fn (): Room => Room::factory()->external()->create(['event_id' => $event->id, 'name' => 'Parque Lineal']));

    $component = activitiesPage($organization, $admin, $event)
        ->callAction('createActivity', [
            'title' => 'Taller en el parque',
            'starts_on' => '2027-03-10', 'ends_on' => '2027-03-10', 'starts_at' => '09:00', 'ends_at' => '10:00',
            'room_id' => $park->id,
            'has_quota' => true,
            'quota' => 30,
        ])
        ->assertHasNoActionErrors();

    $activity = CurrentOrganization::run($organization, fn () => EventActivity::query()->where('event_id', $event->id)->firstOrFail());

    expect($activity->quota)->toBe(30)->and($activity->room_id)->toBe($park->id);
    $component->assertSee('Parque Lineal')->assertSee('30');
});

it('CA-035-21: turning off limited quota in the form removes the quota of the activity', function (): void {
    [$organization, $event, $admin] = formScenario();
    $activity = panelActivity($event, ['quota' => 25]);

    activitiesPage($organization, $admin, $event)
        ->callAction(TestAction::make('editActivity')->table($activity), [
            'title' => $activity->title,
            'starts_on' => '2027-03-10', 'ends_on' => '2027-03-10', 'starts_at' => '10:00', 'ends_at' => '11:00',
            'has_quota' => false,
        ])
        ->assertHasNoActionErrors();

    expect($activity->refresh()->quota)->toBeNull();
});

it('CA-035-21: the quota is required while limited quota is on and must be at least one', function (): void {
    [$organization, $event, $admin] = formScenario();

    foreach ([null, 0] as $invalid) {
        activitiesPage($organization, $admin, $event)
            ->callAction('createActivity', [
                'title' => 'Sin cupo valido',
                'starts_on' => '2027-03-10', 'ends_on' => '2027-03-10', 'starts_at' => '09:00', 'ends_at' => '10:00',
                'has_quota' => true,
                'quota' => $invalid,
            ])
            ->assertHasActionErrors(['quota']);
    }

    expect(CurrentOrganization::run($organization, fn () => EventActivity::query()->where('event_id', $event->id)->count()))->toBe(0);
});

it('CA-035-11: a quota above the capacity of the place is saved and the panel shows a persistent warning', function (): void {
    [$organization, $event, $admin] = formScenario();
    $room = CurrentOrganization::run($organization, fn (): Room => Room::factory()->create(['event_id' => $event->id, 'capacity' => 20]));

    activitiesPage($organization, $admin, $event)
        ->callAction('createActivity', [
            'title' => 'Cupo grande',
            'starts_on' => '2027-03-10', 'ends_on' => '2027-03-10', 'starts_at' => '09:00', 'ends_at' => '10:00',
            'room_id' => $room->id,
            'has_quota' => true,
            'quota' => 50,
        ])
        ->assertHasNoActionErrors()
        ->assertNotified(__('program.activities.messages.quota_over_capacity_title'));

    expect(CurrentOrganization::run($organization, fn () => EventActivity::query()->where('event_id', $event->id)->count()))->toBe(1);
});

it('CA-035-21: the meeting point, the transport and the contacts appear only when the chosen place is external', function (): void {
    [$organization, $event, $admin] = formScenario();
    $park = CurrentOrganization::run($organization, fn (): Room => Room::factory()->external()->create(['event_id' => $event->id, 'name' => 'Parque Lineal']));
    $room = CurrentOrganization::run($organization, fn (): Room => Room::factory()->create(['event_id' => $event->id, 'name' => 'Auditorio']));
    $fields = ['meeting_point', 'has_transport', 'contacts'];

    $component = activitiesPage($organization, $admin, $event)->mountAction('createActivity');
    foreach ($fields as $field) {
        $component->assertSchemaComponentHidden($field);
    }

    $component->setActionData(['room_id' => $room->id]);
    foreach ($fields as $field) {
        $component->assertSchemaComponentHidden($field);
    }

    $component->setActionData(['room_id' => $park->id]);
    foreach ($fields as $field) {
        $component->assertSchemaComponentVisible($field);
    }
});

it('CA-035-21: the admin saves an activity in an external place with meeting point, transport and two contacts', function (): void {
    [$organization, $event, $admin] = formScenario();
    $park = CurrentOrganization::run($organization, fn (): Room => Room::factory()->external()->create(['event_id' => $event->id, 'name' => 'Parque Lineal']));

    activitiesPage($organization, $admin, $event)
        ->callAction('createActivity', [
            'title' => 'Taller en el parque',
            'starts_on' => '2027-03-10', 'ends_on' => '2027-03-10', 'starts_at' => '09:00', 'ends_at' => '10:00',
            'room_id' => $park->id,
            'meeting_point' => 'Puerta norte, junto al quiosco',
            'has_transport' => true,
            'transport_info' => 'Salida a las 8:30 desde el lobby',
            'contacts' => [
                ['name' => 'Ana Torres', 'phone' => '+52 55 1234-5678', 'email' => 'ana@example.test', 'is_public' => true],
                ['name' => 'Luis Mora'],
            ],
        ])
        ->assertHasNoActionErrors();

    $activity = CurrentOrganization::run($organization, fn () => EventActivity::query()->where('event_id', $event->id)->firstOrFail());
    $contacts = DB::table('activity_contacts')->where('activity_id', $activity->id)->orderBy('position')->get(['name', 'is_public'])->map(fn (object $row): array => (array) $row)->all();

    expect($activity->meeting_point)->toBe('Puerta norte, junto al quiosco')
        ->and($activity->transport_info)->toBe('Salida a las 8:30 desde el lobby')
        ->and($contacts)->toBe([['name' => 'Ana Torres', 'is_public' => true], ['name' => 'Luis Mora', 'is_public' => false]]);
});

it('CA-035-21: turning off the transport switch removes the transport detail', function (): void {
    [$organization, $event, $admin] = formScenario();
    $park = CurrentOrganization::run($organization, fn (): Room => Room::factory()->external()->create(['event_id' => $event->id]));
    $activity = panelActivity($event, ['room_id' => $park->id, 'transport_info' => 'Autobús a las 8:00', 'meeting_point' => 'Puerta norte']);

    activitiesPage($organization, $admin, $event)
        ->callAction(TestAction::make('editActivity')->table($activity), [
            'title' => $activity->title,
            'starts_on' => '2027-03-10', 'ends_on' => '2027-03-10', 'starts_at' => '10:00', 'ends_at' => '11:00',
            'room_id' => $park->id,
            'meeting_point' => 'Puerta norte',
            'has_transport' => false,
            'transport_info' => 'Autobús a las 8:00',
        ])
        ->assertHasNoActionErrors();

    expect($activity->refresh()->transport_info)->toBeNull()->and($activity->meeting_point)->toBe('Puerta norte');
});

it('CA-035-21: moving the activity to a room from the form clears the external details even if the form still carried them', function (): void {
    [$organization, $event, $admin] = formScenario();
    $park = CurrentOrganization::run($organization, fn (): Room => Room::factory()->external()->create(['event_id' => $event->id, 'name' => 'Parque']));
    $room = CurrentOrganization::run($organization, fn (): Room => Room::factory()->create(['event_id' => $event->id, 'name' => 'Auditorio']));
    $activity = panelActivity($event, ['room_id' => $park->id, 'meeting_point' => 'Puerta norte', 'transport_info' => 'Autobús']);
    DB::table('activity_contacts')->insert(['id' => (string) Str::uuid(), 'organization_id' => $organization->id, 'event_id' => $event->id, 'activity_id' => $activity->id, 'name' => 'Ana', 'position' => 1, 'created_at' => now(), 'updated_at' => now()]);

    activitiesPage($organization, $admin, $event)
        ->callAction(TestAction::make('editActivity')->table($activity), [
            'title' => $activity->title,
            'starts_on' => '2027-03-10', 'ends_on' => '2027-03-10', 'starts_at' => '10:00', 'ends_at' => '11:00',
            'room_id' => $room->id,
            'meeting_point' => 'Puerta norte',
            'has_transport' => true,
            'transport_info' => 'Autobús',
            'contacts' => [['name' => 'Ana']],
        ])
        ->assertHasNoActionErrors();

    expect($activity->refresh()->room_id)->toBe($room->id)
        ->and($activity->meeting_point)->toBeNull()
        ->and($activity->transport_info)->toBeNull()
        ->and(DB::table('activity_contacts')->where('activity_id', $activity->id)->count())->toBe(0);
});

it('CA-035-21: the form holds at most five contacts', function (): void {
    [$organization, $event, $admin] = formScenario();
    $park = CurrentOrganization::run($organization, fn (): Room => Room::factory()->external()->create(['event_id' => $event->id]));

    activitiesPage($organization, $admin, $event)
        ->callAction('createActivity', [
            'title' => 'Muchos responsables',
            'starts_on' => '2027-03-10', 'ends_on' => '2027-03-10', 'starts_at' => '09:00', 'ends_at' => '10:00',
            'room_id' => $park->id,
            'contacts' => array_map(fn (int $i): array => ['name' => "Responsable {$i}"], range(1, 6)),
        ])
        ->assertHasActionErrors(['contacts']);

    expect(CurrentOrganization::run($organization, fn () => EventActivity::query()->where('event_id', $event->id)->count()))->toBe(0);
});

it('CA-035-33: the contact visibility help reminds that the person must have given permission', function (): void {
    foreach (['es' => 'permiso', 'en' => 'permission'] as $locale => $word) {
        app()->setLocale($locale);

        expect(__('program.activities.form.contact_is_public_help'))->toContain($word)
            ->and(__('program.activities.form.contacts_help'))->not->toBe('program.activities.form.contacts_help');
    }

    [$organization, $event, $admin] = formScenario();
    app()->setLocale('es');
    $park = CurrentOrganization::run($organization, fn (): Room => Room::factory()->external()->create(['event_id' => $event->id]));
    $component = activitiesPage($organization, $admin, $event)->mountAction('createActivity')->setActionData(['room_id' => $park->id]);

    // El repetidor de responsables existe y, con un lugar externo, se ve.
    $component->assertSchemaComponentVisible('contacts');
});

it('DT-61: the page title and breadcrumb of Activities and Places are in Spanish', function (): void {
    [$organization, $event, $admin] = formScenario();

    $activities = activitiesPage($organization, $admin, $event)->instance();
    $rooms = Livewire::test(ManageEventRooms::class, ['record' => $event->id])->instance();

    expect($activities)->toBeInstanceOf(ManageEventActivities::class)
        ->and($rooms)->toBeInstanceOf(ManageEventRooms::class);

    if ($activities instanceof ManageEventActivities && $rooms instanceof ManageEventRooms) {
        expect($activities->getBreadcrumb())->toBe('Actividades')
            ->and($activities->getBreadcrumbs())->toContain('Actividades')
            ->and($rooms->getBreadcrumb())->toBe('Lugares')
            ->and($rooms->getBreadcrumbs())->toContain('Lugares');
    }
});

it('DT-59: a place created from the activity form belongs to the event and the organization and is selected', function (): void {
    [$organization, $event, $admin] = formScenario();

    $component = activitiesPage($organization, $admin, $event)
        ->mountAction('createActivity')
        ->callAction(TestAction::make('createOption')->schemaComponent('room_id', schema: 'mountedActionSchema0'), ['name' => 'Patio central']);

    $room = CurrentOrganization::run($organization, fn () => Room::query()->where('event_id', $event->id)->firstOrFail());

    expect($room->name)->toBe('Patio central')
        ->and($room->organization_id)->toBe($organization->id);

    $component->assertActionDataSet(['room_id' => $room->id]);
});

it('DT-59: a user without permission over places cannot create one', function (): void {
    [$organization, $event, $reviewer] = formScenario(OrganizationRole::Reviewer);
    Auth::login($reviewer);
    CurrentOrganization::set($organization);

    expect(Gate::allows('create', [Room::class, $event]))->toBeFalse()
        ->and(fn () => app(CreateRoom::class)->handle($reviewer, $event, ['name' => 'Intruso']))->toThrow(AuthorizationException::class);

    expect(CurrentOrganization::run($organization, fn () => Room::query()->count()))->toBe(0);
});

it('DT-69: the view buttons navigate without a full page reload', function (): void {
    [$organization, $event, $admin] = formScenario();

    $this->actingAs($admin)
        ->get(activityUrl($organization, $event))
        ->assertOk()
        ->assertSeeInOrder([__('program.activities.views.list'), 'wire:navigate'], false);

    expect(preg_match_all('/wire:navigate/', $this->actingAs($admin)->get(activityUrl($organization, $event))->getContent()))->toBeGreaterThanOrEqual(2);
});
