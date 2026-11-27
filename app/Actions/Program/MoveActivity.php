<?php

declare(strict_types=1);

namespace App\Actions\Program;

use App\Exceptions\Domain\ActivityRoomConflict;
use App\Models\Event;
use App\Models\EventActivity;
use App\Models\Organization;
use App\Models\Room;
use App\Models\User;
use App\Support\Auth\AuthorizesInOrganization;
use App\Support\Program\ActivityWrites;
use App\Support\Program\DetectScheduleConflicts;
use App\Support\Program\ExternalDetails;
use App\Support\Tenancy\CurrentOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Mueve una actividad a otro día, hora o lugar (plan 031, F5): la usan el arrastre de la agenda y la acción «Mover…»,
 * así que las dos aplican las mismas reglas y mensajes (CA-031-26). Recibe solo el inicio (día `Y-m-d`, hora `H:i`) y el
 * lugar (nulo = «Sin sala»); el fin lo calcula el servidor con la duración que ya tenía la actividad, o 60 minutos si
 * estaba sin programar (DA-8). Fecha y hora son locales del evento, sin zona.
 *
 * Se ejecuta en la organización DE LA ACTIVIDAD. La sala ocupada rechaza el cambio entero con `ActivityRoomConflict`; un
 * ponente repetido solo avisa, en `EventActivity::$scheduleWarnings`. Comprobación y escritura van en una transacción con
 * el evento bloqueado (DA-10). Si el lugar nuevo no es externo, se borran los datos del lugar externo (plan 035). Deja
 * auditoría `activity_moved` con el antes y el después de día, hora y lugar (identificadores, sin datos personales).
 *
 * @throws AuthorizationException si quien mueve no tiene `activities.manage` en la organización de la actividad
 * @throws ValidationException si el día o la hora no son válidos o el lugar no es del evento
 * @throws ActivityRoomConflict si la sala ya está ocupada a esa hora
 */
final class MoveActivity
{
    use AuthorizesInOrganization;

    /** Duración de una actividad que estaba sin programar (plan 031, DA-8). */
    public const DEFAULT_MINUTES = 60;

    public function handle(User $actor, EventActivity $activity, string $date, string $time, ?string $roomId): EventActivity
    {
        $organization = Organization::query()->findOrFail($activity->organization_id);

        return CurrentOrganization::run($organization, function () use ($actor, $activity, $date, $time, $roomId): EventActivity {
            $this->authorizeActor($actor, 'update', $activity);

            $event = Event::query()->findOrFail($activity->event_id);
            $input = $this->validated($event, $date, $time, $roomId);
            $warnings = [];
            $quotaWarning = null;

            DB::transaction(function () use ($actor, $activity, $input, &$warnings, &$quotaWarning): void {
                // Primero el evento y luego la actividad (siempre en ese orden); la sala se comprueba antes de escribir.
                ActivityWrites::lockEvent($activity->event_id);
                $current = EventActivity::query()->whereKey($activity->id)->lockForUpdate()->firstOrFail();

                $before = $this->snapshot($current);
                $slot = $this->slotFor($current, $input['date'], $input['time']);
                ActivityWrites::assertRoomFree($current->event_id, $input['room_id'], $slot, $current->id);

                $attributes = [...$slot, 'room_id' => $input['room_id']];
                $external = ExternalDetails::isExternal($input['room_id']);
                $contacts = null;

                if (! $external) {
                    $attributes['meeting_point'] = null;
                    $attributes['transport_info'] = null;
                    $contacts = ExternalDetails::syncContacts($current, []);
                }

                $current->forceFill($attributes)->save();

                activity()
                    ->causedBy($actor)
                    ->performedOn($current)
                    ->event('activity_moved')
                    ->withProperties([
                        'organization_id' => $current->organization_id,
                        'event_id' => $current->event_id,
                        'before' => $before,
                        'after' => $this->snapshot($current),
                        ...($contacts !== null && $contacts['changed'] ? ['contacts' => ['before' => $contacts['before'], 'after' => $contacts['after']]] : []),
                    ])
                    ->log('activity_moved');

                $activity->setRawAttributes($current->getAttributes(), true);
                $warnings = DetectScheduleConflicts::speakerClashes($current);
                $quotaWarning = ActivityWrites::quotaWarning($current->quota, $current->room_id);
            });

            $activity->scheduleWarnings = $warnings;
            $activity->quotaWarning = $quotaWarning;

            return $activity;
        });
    }

    /**
     * @return array{date: string, time: string, room_id: string|null}
     *
     * @throws ValidationException
     */
    private function validated(Event $event, string $date, string $time, ?string $roomId): array
    {
        $validated = Validator::make(
            ['date' => $date, 'time' => $time, 'room_id' => $roomId],
            [
                'date' => ['required', 'date_format:Y-m-d'],
                'time' => ['required', 'date_format:H:i'],
                'room_id' => ['nullable', 'string', function (string $attribute, mixed $value, \Closure $fail) use ($event): void {
                    $exists = is_string($value)
                        && Str::isUuid($value)
                        && Room::query()->where('event_id', $event->id)->whereKey($value)->exists();

                    if (! $exists) {
                        $fail('program.activities.room_invalid')->translate();
                    }
                }],
            ],
        )->validate();

        return ['date' => $validated['date'], 'time' => $validated['time'], 'room_id' => $validated['room_id'] ?? null];
    }

    /**
     * El intervalo nuevo: mismo largo que el actual (o 60 minutos si no estaba programada), contado sobre fecha y hora
     * locales sin zona.
     *
     * @return array{starts_on: string, starts_at: string, ends_on: string, ends_at: string}
     */
    private function slotFor(EventActivity $current, string $date, string $time): array
    {
        $minutes = self::DEFAULT_MINUTES;

        if ($current->starts_on !== null && $current->ends_on !== null && $current->starts_at !== null && $current->ends_at !== null) {
            $minutes = DetectScheduleConflicts::absoluteMinute($current->ends_on->format('Y-m-d'), (string) $current->ends_at)
                - DetectScheduleConflicts::absoluteMinute($current->starts_on->format('Y-m-d'), (string) $current->starts_at);
        }

        $start = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$date} {$time}", 'UTC');
        $end = $start->addMinutes(max(0, $minutes));

        return [
            'starts_on' => $start->format('Y-m-d'),
            'starts_at' => $start->format('H:i:s'),
            'ends_on' => $end->format('Y-m-d'),
            'ends_at' => $end->format('H:i:s'),
        ];
    }

    /** @return array{starts_on: string|null, starts_at: string|null, ends_on: string|null, ends_at: string|null, room_id: string|null} */
    private function snapshot(EventActivity $activity): array
    {
        return [
            'starts_on' => $activity->starts_on?->format('Y-m-d'),
            'starts_at' => $activity->starts_at === null ? null : substr((string) $activity->starts_at, 0, 5),
            'ends_on' => $activity->ends_on?->format('Y-m-d'),
            'ends_at' => $activity->ends_at === null ? null : substr((string) $activity->ends_at, 0, 5),
            'room_id' => $activity->room_id,
        ];
    }
}
