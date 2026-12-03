<?php

declare(strict_types=1);

use App\Actions\Program\MoveActivity;
use App\Enums\OrganizationRole;
use App\Exceptions\Domain\ActivityRoomConflict;
use App\Models\Event;
use App\Models\EventActivity;
use App\Models\Room;
use App\Models\Speaker;
use App\Models\User;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity as ActivityLog;
use Tests\Support\Memberships;

uses(RefreshDatabase::class);

/*
 * Plan 031, F5: MoveActivity (CA-031-21, 22, 26 y 27). Fecha y hora son locales del evento; el fin lo calcula el servidor
 * con la duración que ya tenía la actividad (60 minutos si estaba sin programar).
 */

afterEach(function (): void {
    CurrentOrganization::forget();
});

/** @return array{0: Event, 1: User} */
function moveScenario(): array
{
    $organization = Memberships::organization();
    $admin = Memberships::attach(User::factory()->create(), $organization, OrganizationRole::OrgAdmin);

    return [Event::factory()->create(['organization_id' => $organization->id]), $admin];
}

function moveRoom(Event $event, string $name = 'Sala A', bool $external = false): Room
{
    return CurrentOrganization::run($event->organization, function () use ($event, $name, $external): Room {
        $factory = Room::factory();

        return ($external ? $factory->external() : $factory)->create(['event_id' => $event->id, 'name' => $name]);
    });
}

/** @param  array<string, mixed>  $attributes */
function moveActivity(Event $event, ?Room $room, string $from, string $to, array $attributes = []): EventActivity
{
    return CurrentOrganization::run($event->organization, fn (): EventActivity => EventActivity::factory()->create([
        'event_id' => $event->id,
        'room_id' => $room?->id,
        'starts_on' => '2027-03-10',
        'ends_on' => '2027-03-10',
        'starts_at' => $from,
        'ends_at' => $to,
        ...$attributes,
    ]));
}

function moveUnscheduled(Event $event): EventActivity
{
    return CurrentOrganization::run($event->organization, fn (): EventActivity => EventActivity::factory()->create([
        'event_id' => $event->id,
        'room_id' => null,
        'starts_on' => null,
        'ends_on' => null,
        'starts_at' => null,
        'ends_at' => null,
    ]));
}

it('CA-031-21: an unscheduled activity dropped on a free cell is scheduled for 60 minutes in that room', function (): void {
    [$event, $admin] = moveScenario();
    $room = moveRoom($event);
    $activity = moveUnscheduled($event);

    $moved = app(MoveActivity::class)->handle($admin, $activity, '2027-03-11', '09:30', $room->id);

    $row = DB::table('event_activities')->where('id', $activity->id)->first();
    expect($moved->room_id)->toBe($room->id)
        ->and($row->starts_on)->toBe('2027-03-11')
        ->and($row->ends_on)->toBe('2027-03-11')
        ->and(substr($row->starts_at, 0, 5))->toBe('09:30')
        ->and(substr($row->ends_at, 0, 5))->toBe('10:30');
});

it('CA-031-21: an occupied cell in that room is refused with the clash message and nothing is written', function (): void {
    [$event, $admin] = moveScenario();
    $room = moveRoom($event);
    moveActivity($event, $room, '09:00:00', '10:00:00', ['title' => 'Apertura']);
    $activity = moveUnscheduled($event);

    expect(fn () => app(MoveActivity::class)->handle($admin, $activity, '2027-03-10', '09:30', $room->id))
        ->toThrow(ActivityRoomConflict::class, 'Apertura');

    expect(DB::table('event_activities')->where('id', $activity->id)->value('starts_on'))->toBeNull();
});

it('CA-031-22: moving keeps the duration and the end is computed by the server', function (): void {
    [$event, $admin] = moveScenario();
    $room = moveRoom($event);
    $other = moveRoom($event, 'Sala B');
    $activity = moveActivity($event, $room, '10:00:00', '11:30:00');

    app(MoveActivity::class)->handle($admin, $activity, '2027-03-12', '14:15', $other->id);

    $row = DB::table('event_activities')->where('id', $activity->id)->first();
    expect($row->room_id)->toBe($other->id)
        ->and($row->starts_on)->toBe('2027-03-12')
        ->and($row->ends_on)->toBe('2027-03-12')
        ->and(substr($row->starts_at, 0, 5))->toBe('14:15')
        ->and(substr($row->ends_at, 0, 5))->toBe('15:45');
});

it('CA-031-22: a multi-day activity keeps its whole duration, and a move that crosses midnight lands on the next day', function (): void {
    [$event, $admin] = moveScenario();
    $activity = moveActivity($event, null, '22:00:00', '02:00:00', ['ends_on' => '2027-03-11']);

    app(MoveActivity::class)->handle($admin, $activity, '2027-03-14', '23:00', null);

    $row = DB::table('event_activities')->where('id', $activity->id)->first();
    expect($row->starts_on)->toBe('2027-03-14')
        ->and($row->ends_on)->toBe('2027-03-15')
        ->and(substr($row->starts_at, 0, 5))->toBe('23:00')
        ->and(substr($row->ends_at, 0, 5))->toBe('03:00');
});

it('CA-031-22: a room or an activity of another event or organization is refused as nonexistent', function (): void {
    [$event, $admin] = moveScenario();
    $activity = moveActivity($event, null, '10:00:00', '11:00:00');
    $otherEvent = Event::factory()->create(['organization_id' => $event->organization_id]);
    $foreign = Event::factory()->create();

    foreach ([moveRoom($otherEvent, 'De otro evento'), moveRoom($foreign, 'De otra organizacion')] as $room) {
        expect(fn () => app(MoveActivity::class)->handle($admin, $activity, '2027-03-10', '10:00', $room->id))
            ->toThrow(ValidationException::class);
    }

    $foreignActivity = moveActivity($foreign, null, '10:00:00', '11:00:00');

    expect(fn () => app(MoveActivity::class)->handle($admin, $foreignActivity, '2027-03-10', '12:00', null))
        ->toThrow(AuthorizationException::class);

    expect(DB::table('event_activities')->where('id', $activity->id)->value('room_id'))->toBeNull();
});

it('CA-031-22: a malformed day or time is a validation error', function (): void {
    [$event, $admin] = moveScenario();
    $activity = moveActivity($event, null, '10:00:00', '11:00:00');

    foreach ([['2027-02-30', '10:00'], ['hoy', '10:00'], ['2027-03-10', '25:00'], ['2027-03-10', 'tarde']] as [$date, $time]) {
        expect(fn () => app(MoveActivity::class)->handle($admin, $activity, $date, $time, null))
            ->toThrow(ValidationException::class);
    }
});

it('CA-031-26: a clash with another activity in the same room is refused; touching intervals are accepted; an external place allows overlap', function (): void {
    [$event, $admin] = moveScenario();
    $room = moveRoom($event);
    moveActivity($event, $room, '10:00:00', '11:00:00', ['title' => 'Ocupante']);
    $activity = moveActivity($event, null, '12:00:00', '13:00:00');

    expect(fn () => app(MoveActivity::class)->handle($admin, $activity, '2027-03-10', '10:30', $room->id))
        ->toThrow(ActivityRoomConflict::class, 'Ocupante');

    app(MoveActivity::class)->handle($admin, $activity, '2027-03-10', '11:00', $room->id);
    expect(DB::table('event_activities')->where('id', $activity->id)->value('room_id'))->toBe($room->id);

    $park = moveRoom($event, 'Parque', external: true);
    moveActivity($event, $park, '10:00:00', '11:00:00');
    $second = moveActivity($event, null, '15:00:00', '16:00:00');

    app(MoveActivity::class)->handle($admin, $second, '2027-03-10', '10:00', $park->id);
    expect(DB::table('event_activities')->where('id', $second->id)->value('room_id'))->toBe($park->id);
});

it('CA-031-26: a speaker clash saves the move and returns the warning', function (): void {
    [$event, $admin] = moveScenario();
    $speaker = CurrentOrganization::run($event->organization, fn () => Speaker::factory()->create(['event_id' => $event->id]));
    $first = moveActivity($event, null, '10:00:00', '11:00:00', ['title' => 'Primera']);
    $second = moveActivity($event, null, '13:00:00', '14:00:00');

    foreach ([$first, $second] as $activity) {
        DB::table('activity_speaker')->insert([
            'activity_id' => $activity->id, 'speaker_id' => $speaker->id,
            'organization_id' => $activity->organization_id, 'event_id' => $activity->event_id, 'position' => 0,
        ]);
    }

    $moved = app(MoveActivity::class)->handle($admin, $second, '2027-03-10', '10:30', null);

    expect(DB::table('event_activities')->where('id', $second->id)->value('starts_at'))->toStartWith('10:30')
        ->and($moved->scheduleWarnings)->toHaveCount(1)
        ->and($moved->scheduleWarnings[0]['activity'])->toBe('Primera');
});

it('CA-031-24: only who manages activities can move one', function (): void {
    [$event] = moveScenario();
    $activity = moveActivity($event, null, '10:00:00', '11:00:00');
    $reviewer = Memberships::attach(User::factory()->create(), $event->organization, OrganizationRole::Reviewer);
    $outsider = User::factory()->create();

    foreach ([$reviewer, $outsider] as $user) {
        expect(fn () => app(MoveActivity::class)->handle($user, $activity, '2027-03-10', '12:00', null))
            ->toThrow(AuthorizationException::class);
    }

    expect(DB::table('event_activities')->where('id', $activity->id)->value('starts_at'))->toStartWith('10:00');
});

it('CA-031-17: the event is locked inside the transaction before the room is checked', function (): void {
    [$event, $admin] = moveScenario();
    $activity = moveActivity($event, null, '10:00:00', '11:00:00');
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = strtolower($query->sql);
    });

    app(MoveActivity::class)->handle($admin, $activity, '2027-03-10', '12:00', null);

    $lock = collect($queries)->search(fn (string $sql): bool => str_contains($sql, 'from "events"') && str_contains($sql, 'for update'));
    $write = collect($queries)->search(fn (string $sql): bool => str_starts_with($sql, 'update "event_activities"'));

    expect($lock)->not->toBeFalse()->and($write)->not->toBeFalse()->and($lock)->toBeLessThan($write);
});

it('CA-031-27: an accepted move is audited with before and after of day, time and room and no personal data', function (): void {
    [$event, $admin] = moveScenario();
    $room = moveRoom($event);
    $activity = moveActivity($event, null, '10:00:00', '11:00:00');

    app(MoveActivity::class)->handle($admin, $activity, '2027-03-11', '16:00', $room->id);

    $entry = ActivityLog::query()->where('event', 'activity_moved')->latest('id')->first();

    expect($entry)->not->toBeNull()
        ->and($entry->causer_id)->toBe($admin->id)
        ->and($entry->subject_id)->toBe($activity->id)
        ->and($entry->properties['before'])->toMatchArray(['starts_on' => '2027-03-10', 'starts_at' => '10:00', 'room_id' => null])
        ->and($entry->properties['after'])->toMatchArray(['starts_on' => '2027-03-11', 'starts_at' => '16:00', 'room_id' => $room->id])
        ->and(json_encode($entry->properties))->not->toContain($admin->email);
});

it('CA-031-27: a refused move leaves no audit entry', function (): void {
    [$event, $admin] = moveScenario();
    $room = moveRoom($event);
    moveActivity($event, $room, '10:00:00', '11:00:00');
    $activity = moveActivity($event, null, '12:00:00', '13:00:00');

    try {
        app(MoveActivity::class)->handle($admin, $activity, '2027-03-10', '10:00', $room->id);
    } catch (ActivityRoomConflict) {
    }

    expect(ActivityLog::query()->where('event', 'activity_moved')->count())->toBe(0);
});

it('CA-031-22: moving to a room that is not external clears the external place data', function (): void {
    [$event, $admin] = moveScenario();
    $park = moveRoom($event, 'Parque', external: true);
    $room = moveRoom($event);
    $activity = moveActivity($event, $park, '10:00:00', '11:00:00', ['meeting_point' => 'Entrada', 'transport_info' => 'Autobus']);

    app(MoveActivity::class)->handle($admin, $activity, '2027-03-10', '10:00', $room->id);

    $row = DB::table('event_activities')->where('id', $activity->id)->first();
    expect($row->meeting_point)->toBeNull()->and($row->transport_info)->toBeNull();
});

it('CA-031-22: an activity that does not exist cannot be moved', function (): void {
    [, $admin] = moveScenario();
    $ghost = new EventActivity;
    $ghost->forceFill(['id' => (string) Str::uuid(), 'organization_id' => (string) Str::uuid()]);

    expect(fn () => app(MoveActivity::class)->handle($admin, $ghost, '2027-03-10', '10:00', null))
        ->toThrow(ModelNotFoundException::class);
});
