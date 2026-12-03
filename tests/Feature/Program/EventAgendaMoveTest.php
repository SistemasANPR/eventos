<?php

declare(strict_types=1);

use App\Enums\OrganizationRole;
use App\Livewire\Program\EventAgenda;
use App\Models\Event;
use App\Models\EventActivity;
use App\Models\Organization;
use App\Models\Room;
use App\Models\User;
use App\Support\Tenancy\CurrentOrganization;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

require_once __DIR__.'/../../Support/form-helpers.php';

/*
 * Plan 031, F5: mover desde la agenda. El arrastre y «Mover…» llaman al mismo servidor (`drop` y `confirmMove`), que usa
 * `MoveActivity` con datos reales: CA-031-21 a 24, 26 y 30. El arrastre con el ratón se comprueba a mano en el navegador.
 */

beforeEach(function (): void {
    app()->setLocale('es');
});

afterEach(function (): void {
    CurrentOrganization::forget();
    Filament::setTenant(null);
});

/** @return Testable<EventAgenda> */
function movePage(Organization $organization, User $user, Event $event): Testable
{
    Auth::login($user);
    Filament::setCurrentPanel('admin');
    Filament::setTenant($organization);
    CurrentOrganization::set($organization);

    return Livewire::test(EventAgenda::class, ['eventId' => $event->id]);
}

function agendaRoom(Organization $organization, Event $event, string $name, bool $external = false): Room
{
    return CurrentOrganization::run($organization, function () use ($event, $name, $external): Room {
        $factory = Room::factory();

        return ($external ? $factory->external() : $factory)->create(['event_id' => $event->id, 'name' => $name]);
    });
}

/** @param  array<string, mixed>  $attributes */
function agendaActivity(Organization $organization, Event $event, array $attributes = []): EventActivity
{
    return CurrentOrganization::run($organization, fn (): EventActivity => EventActivity::factory()->create([
        'event_id' => $event->id,
        'room_id' => null,
        'starts_on' => '2027-03-10',
        'ends_on' => '2027-03-10',
        'starts_at' => '10:00:00',
        'ends_at' => '11:00:00',
        ...$attributes,
    ]));
}

/** @return array<string, null> los cuatro datos de horario en nulo: una actividad sin programar */
function unscheduled(): array
{
    return ['starts_on' => null, 'ends_on' => null, 'starts_at' => null, 'ends_at' => null];
}

it('CA-031-21: dropping an unscheduled activity on a free cell schedules it there for 60 minutes', function (): void {
    [$organization, $event, $admin] = formScenario();
    $room = agendaRoom($organization, $event, 'Auditorio');
    $activity = agendaActivity($organization, $event, unscheduled());

    movePage($organization, $admin, $event)
        ->call('drop', $activity->id, '2027-03-11', '09:30', $room->id)
        ->assertSet('noticeType', 'success');

    $row = DB::table('event_activities')->where('id', $activity->id)->first();
    expect($row->room_id)->toBe($room->id)->and($row->starts_on)->toBe('2027-03-11')
        ->and(substr($row->starts_at, 0, 5))->toBe('09:30')->and(substr($row->ends_at, 0, 5))->toBe('10:30');
});

it('CA-031-21: dropping on an occupied cell shows the clash message and the activity stays unscheduled', function (): void {
    [$organization, $event, $admin] = formScenario();
    $room = agendaRoom($organization, $event, 'Auditorio');
    agendaActivity($organization, $event, ['room_id' => $room->id, 'title' => 'Apertura', 'starts_at' => '09:00:00', 'ends_at' => '10:00:00']);
    $activity = agendaActivity($organization, $event, unscheduled());

    movePage($organization, $admin, $event)
        ->call('drop', $activity->id, '2027-03-10', '09:30', $room->id)
        ->assertSet('noticeType', 'error')
        ->assertSee('Apertura');

    expect(DB::table('event_activities')->where('id', $activity->id)->value('starts_on'))->toBeNull();
});

it('CA-031-22: dropping a scheduled activity elsewhere keeps its duration, and "no place" clears the room', function (): void {
    [$organization, $event, $admin] = formScenario();
    $room = agendaRoom($organization, $event, 'Auditorio');
    $activity = agendaActivity($organization, $event, ['room_id' => $room->id, 'starts_at' => '10:00:00', 'ends_at' => '11:30:00']);

    movePage($organization, $admin, $event)->call('drop', $activity->id, '2027-03-12', '15:00', 'none');

    $row = DB::table('event_activities')->where('id', $activity->id)->first();
    expect($row->room_id)->toBeNull()->and($row->starts_on)->toBe('2027-03-12')
        ->and(substr($row->starts_at, 0, 5))->toBe('15:00')->and(substr($row->ends_at, 0, 5))->toBe('16:30');
});

it('CA-031-22: an activity or a room of another event or organization answers as nonexistent', function (): void {
    $this->withoutExceptionHandling();
    [$organization, $event, $admin] = formScenario();
    $activity = agendaActivity($organization, $event);
    $foreignEvent = Event::factory()->create();
    $foreignActivity = agendaActivity($foreignEvent->organization, $foreignEvent);
    $foreignRoom = agendaRoom($foreignEvent->organization, $foreignEvent, 'Ajena');
    $page = movePage($organization, $admin, $event);

    expect(fn () => $page->call('drop', $foreignActivity->id, '2027-03-10', '12:00', 'none'))->toThrow(ModelNotFoundException::class);

    $page->call('drop', $activity->id, '2027-03-10', '12:00', $foreignRoom->id)->assertSet('noticeType', 'error');
    expect(DB::table('event_activities')->where('id', $activity->id)->value('starts_at'))->toStartWith('10:00');
});

it('CA-031-22: the client only proposes a start: a malformed time is refused and nothing changes', function (): void {
    [$organization, $event, $admin] = formScenario();
    $activity = agendaActivity($organization, $event);

    movePage($organization, $admin, $event)
        ->call('drop', $activity->id, '2027-03-10', '99:99', 'none')
        ->assertSet('noticeType', 'error');

    expect(DB::table('event_activities')->where('id', $activity->id)->value('starts_at'))->toStartWith('10:00');
});

it('CA-031-23: a multi-day activity or one crossing midnight is not draggable but has its Move button', function (): void {
    [$organization, $event, $admin] = formScenario();
    $room = agendaRoom($organization, $event, 'Auditorio');
    $multi = agendaActivity($organization, $event, ['room_id' => $room->id, 'ends_on' => '2027-03-12', 'title' => 'Congreso largo']);
    $night = agendaActivity($organization, $event, ['room_id' => $room->id, 'starts_at' => '22:00:00', 'ends_on' => '2027-03-11', 'ends_at' => '02:00:00', 'title' => 'Fiesta']);
    $plain = agendaActivity($organization, $event, ['room_id' => $room->id, 'starts_at' => '12:00:00', 'ends_at' => '13:00:00', 'title' => 'Charla']);

    $html = movePage($organization, $admin, $event)->html();

    expect($html)->toContain('data-drag-id="'.$plain->id.'"')
        ->and($html)->not->toContain('data-drag-id="'.$multi->id.'"')
        ->and($html)->not->toContain('data-drag-id="'.$night->id.'"')
        ->and($html)->toContain("openMove('{$multi->id}')")
        ->and($html)->toContain("openMove('{$night->id}')");
});

it('CA-031-26: Move… opens with the current values and confirming runs the same rules and messages', function (): void {
    [$organization, $event, $admin] = formScenario();
    $room = agendaRoom($organization, $event, 'Auditorio');
    $other = agendaRoom($organization, $event, 'Sala Reforma');
    agendaActivity($organization, $event, ['room_id' => $other->id, 'title' => 'Ocupante', 'starts_at' => '14:00:00', 'ends_at' => '15:00:00']);
    $activity = agendaActivity($organization, $event, ['room_id' => $room->id]);

    $page = movePage($organization, $admin, $event)
        ->call('openMove', $activity->id)
        ->assertSet('moveActivityId', $activity->id)
        ->assertSet('moveDate', '2027-03-10')
        ->assertSet('moveTime', '10:00')
        ->assertSet('moveRoom', $room->id)
        ->assertSee('Sala Reforma');

    $page->set('moveRoom', $other->id)->set('moveTime', '14:30')->call('confirmMove')
        ->assertSet('noticeType', 'error')
        ->assertSet('moveActivityId', $activity->id)
        ->assertSee('Ocupante');

    $page->set('moveTime', '15:00')->call('confirmMove')
        ->assertSet('noticeType', 'success')
        ->assertSet('moveActivityId', '');

    $row = DB::table('event_activities')->where('id', $activity->id)->first();
    expect($row->room_id)->toBe($other->id)->and(substr($row->starts_at, 0, 5))->toBe('15:00');
});

it('CA-031-26: dropping on the outside-venue column opens Move… with the day, the time and an external place', function (): void {
    [$organization, $event, $admin] = formScenario();
    $park = agendaRoom($organization, $event, 'Parque Lineal', external: true);
    $activity = agendaActivity($organization, $event);

    movePage($organization, $admin, $event)
        ->call('drop', $activity->id, '2027-03-11', '16:00', 'external')
        ->assertSet('moveActivityId', $activity->id)
        ->assertSet('moveDate', '2027-03-11')
        ->assertSet('moveTime', '16:00')
        ->assertSet('moveRoom', $park->id);

    expect(DB::table('event_activities')->where('id', $activity->id)->value('starts_on'))->toBe('2027-03-10');
});

it('CA-031-26: Move… on a pending activity starts from the day being shown and can be cancelled', function (): void {
    [$organization, $event, $admin] = formScenario();
    agendaActivity($organization, $event, ['title' => 'Programada']);
    $pending = agendaActivity($organization, $event, unscheduled());

    movePage($organization, $admin, $event)
        ->call('openMove', $pending->id)
        ->assertSet('moveDate', '2027-03-10')
        ->assertSet('moveTime', '09:00')
        ->call('closeMove')
        ->assertSet('moveActivityId', '');
});

it('CA-031-24: a reviewer cannot move an activity even calling the component directly', function (): void {
    $this->withoutExceptionHandling();
    [$organization, $event, $admin] = formScenario();
    $activity = agendaActivity($organization, $event);
    $page = movePage($organization, $admin, $event);
    [, , $reviewer] = formScenario(OrganizationRole::Reviewer);

    Auth::login($reviewer);
    expect(fn () => $page->call('drop', $activity->id, '2027-03-10', '12:00', 'none'))->toThrow(AuthorizationException::class);
    expect(DB::table('event_activities')->where('id', $activity->id)->value('starts_at'))->toStartWith('10:00');
});

it('CA-031-27: moving from the agenda is audited with who moved it', function (): void {
    [$organization, $event, $admin] = formScenario();
    $activity = agendaActivity($organization, $event);

    movePage($organization, $admin, $event)->call('drop', $activity->id, '2027-03-10', '12:00', 'none');

    $entry = Activity::query()->where('event', 'activity_moved')->first();
    expect($entry?->causer_id)->toBe($admin->id)->and($entry->properties['after']['starts_at'])->toBe('12:00');
});

it('CA-031-30: the page offers a Move… control with an accessible name and a dialog with labelled fields', function (): void {
    [$organization, $event, $admin] = formScenario();
    $activity = agendaActivity($organization, $event, ['title' => 'Charla de apertura']);

    $page = movePage($organization, $admin, $event)->assertSeeHtml('aria-label="Mover «Charla de apertura» a otro día, hora o lugar"');
    $page->call('openMove', $activity->id)
        ->assertSeeHtml('role="dialog"')->assertSeeHtml('aria-modal="true"')
        ->assertSee(__('program.agenda.move_day'))->assertSee(__('program.agenda.move_time'))->assertSee(__('program.agenda.move_place'));
});

it('CA-031-21: the clash message shown to the user does not carry the internal error code', function (): void {
    [$organization, $event, $admin] = formScenario();
    $room = agendaRoom($organization, $event, 'Auditorio');
    agendaActivity($organization, $event, ['room_id' => $room->id, 'title' => 'Apertura', 'starts_at' => '09:00:00', 'ends_at' => '10:00:00']);
    $activity = agendaActivity($organization, $event, unscheduled());

    $page = movePage($organization, $admin, $event)->call('drop', $activity->id, '2027-03-10', '09:30', $room->id);

    expect($page->get('noticeMessage'))->toContain('Apertura')->and($page->get('noticeMessage'))->not()->toContain('ACTIVITY_ROOM_CONFLICT');
});

it('CA-031-21: changing the day clears the result of the last move', function (): void {
    [$organization, $event, $admin] = formScenario();
    $room = agendaRoom($organization, $event, 'Auditorio');
    $activity = agendaActivity($organization, $event, unscheduled());

    movePage($organization, $admin, $event)
        ->call('drop', $activity->id, '2027-03-11', '09:30', $room->id)
        ->assertSet('noticeType', 'success')
        ->call('selectDay', '2027-03-11')
        ->assertSet('noticeType', null)
        ->assertSet('noticeMessage', null);
});

it('CA-031-30: a card has a single keyboard stop (its Move… button) and overlapping cards get a wider column', function (): void {
    [$organization, $event, $admin] = formScenario();
    $room = agendaRoom($organization, $event, 'Auditorio');
    agendaActivity($organization, $event, ['room_id' => $room->id, 'title' => 'Uno', 'starts_at' => '10:00:00', 'ends_at' => '11:00:00']);
    agendaActivity($organization, $event, ['room_id' => $room->id, 'title' => 'Dos', 'starts_at' => '10:30:00', 'ends_at' => '11:30:00']);

    $page = movePage($organization, $admin, $event)->assertSeeHtml('minmax(calc(var(--agenda-col) * 2), 2fr)');

    expect($page->html())->not()->toMatch('/<article[^>]*data-agenda-cell[^>]*tabindex/s');
});
