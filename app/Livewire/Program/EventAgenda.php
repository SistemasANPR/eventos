<?php

declare(strict_types=1);

namespace App\Livewire\Program;

use App\Actions\Program\MoveActivity;
use App\Exceptions\Domain\ActivityRoomConflict;
use App\Models\Event;
use App\Models\EventActivity;
use App\Support\Events\EventTime;
use App\Support\Program\Agenda\AgendaColumn;
use App\Support\Program\Agenda\AgendaColumnKind;
use App\Support\Program\Agenda\AgendaDay;
use App\Support\Program\Agenda\AgendaPlace;
use App\Support\Program\Agenda\BuildsAgenda;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Throwable;

/**
 * Agenda de un evento (plan 031, F4 y F5): la cuadrícula día × lugar del panel; se lee y se mueve (arrastrando o con «Mover…»). Se monta con
 * `@livewire(EventAgenda::class, ['eventId' => $event->id])` desde `ManageEventActivities`.
 *
 * - **Autorización en el servidor (CA-031-24):** `boot()` corre en CADA petición del componente (al montar y en cada
 *   acción posterior), así que quien no tenga `activities.manage` en la organización recibe 403 aunque llame al
 *   componente directo. El evento se consulta por el modelo, que filtra por organización: uno ajeno responde 404.
 * - **El servidor decide:** el navegador solo pide un día; `BuildsAgenda` arma lo que se dibuja. Un día mal formado se
 *   ignora y un fallo de lectura se muestra como error y se reporta, nunca como una agenda vacía (CA-031-25).
 */
class EventAgenda extends Component
{
    #[Locked]
    public string $eventId = '';

    #[Url(as: 'dia')]
    public ?string $date = null;

    /** Resultado del último movimiento: `success`, `warning` o `error`, con su texto y las líneas de detalle. */
    public ?string $noticeType = null;

    public ?string $noticeMessage = null;

    /** @var list<string> */
    public array $noticeLines = [];

    /** Datos del modal «Mover…» (plan 031, CA-031-26); `moveActivityId` vacío = cerrado. El cliente no lo puede cambiar. */
    #[Locked]
    public string $moveActivityId = '';

    public string $moveDate = '';

    public string $moveTime = '';

    public string $moveRoom = '';

    private ?Event $event = null;

    public function boot(): void
    {
        Gate::authorize('viewAny', EventActivity::class);
    }

    public function mount(string $eventId): void
    {
        $this->eventId = $eventId;
        $this->event();
    }

    /** Cambia el día mostrado sin recargar la página; un valor que no sea una fecha se ignora al dibujar. */
    public function selectDay(string $day): void
    {
        $this->clearNotice();
        $this->date = $day;
    }

    /**
     * Suelta una actividad en la cuadrícula (arrastre, CA-031-21 y 22): `$roomKey` es el id de la sala, `none` (sin
     * lugar) o `external`, que no dice cuál lugar externo y por eso abre «Mover…» con el día y la hora ya puestos.
     * El servidor decide todo: el cliente solo propone día, hora y columna.
     */
    public function drop(string $activityId, string $date, string $time, string $roomKey): void
    {
        $this->clearNotice();

        if ($roomKey === 'external') {
            $this->openMove($activityId, $date, $time, 'external');

            return;
        }

        $this->move($activityId, $date, $time, $roomKey === 'none' ? null : $roomKey);
    }

    /** Abre «Mover…» para una actividad; sin día, hora o lugar usa los que ya tiene o el día que se está viendo. */
    public function openMove(string $activityId, ?string $date = null, ?string $time = null, ?string $roomKey = null): void
    {
        $activity = $this->activityOfEvent($activityId);
        $agenda = app(BuildsAgenda::class)->day($this->event(), $this->requestedDay());

        $this->clearNotice();
        $this->moveActivityId = $activity->id;
        $this->moveDate = $date ?? ($activity->starts_on?->format('Y-m-d') ?? $agenda->date);
        $this->moveTime = $time ?? ($activity->starts_at === null ? '09:00' : substr((string) $activity->starts_at, 0, 5));
        $this->moveRoom = match ($roomKey) {
            null => (string) $activity->room_id,
            'none' => '',
            'external' => collect($agenda->places)->first(static fn (AgendaPlace $place): bool => $place->external)->id ?? '',
            default => $roomKey,
        };
    }

    /** Confirma «Mover…»: la misma `MoveActivity` y las mismas reglas que el arrastre (CA-031-26). */
    public function confirmMove(): void
    {
        $this->clearNotice();

        if ($this->moveActivityId === '') {
            return;
        }

        if ($this->move($this->moveActivityId, $this->moveDate, $this->moveTime, $this->moveRoom === '' ? null : $this->moveRoom)) {
            $this->closeMove();
        }
    }

    public function closeMove(): void
    {
        $this->moveActivityId = '';
        $this->moveDate = '';
        $this->moveTime = '';
        $this->moveRoom = '';
    }

    public function render(): View
    {
        $event = $this->event();

        try {
            $agenda = app(BuildsAgenda::class)->day($event, $this->requestedDay());
        } catch (Throwable $exception) {
            report($exception);

            return view('livewire.program.event-agenda', ['event' => $event, 'agenda' => null, 'failed' => true]);
        }

        return view('livewire.program.event-agenda', ['event' => $event, 'agenda' => $agenda, 'failed' => false]);
    }

    /** Hora local (`H:i` o `H:i:s` del evento) de un minuto del día, con el formato de 12 h o 24 h del evento. */
    public function timeLabel(int $minute): string
    {
        $minute = max(0, min($minute, 24 * 60));
        $time = sprintf('%02d:%02d', intdiv($minute, 60) % 24, $minute % 60);

        return EventTime::for($this->event())->localTime($time);
    }

    /** Texto corto del botón de un día: «mié 10 mar». */
    public function dayLabel(string $day): string
    {
        return $this->parse($day)->locale(app()->getLocale())->translatedFormat('D j M');
    }

    /** Texto completo de un día para lectores de pantalla: «miércoles, 10 de marzo de 2027». */
    public function dayName(string $day): string
    {
        return $this->parse($day)->locale(app()->getLocale())->isoFormat('dddd, LL');
    }

    /** Nombre de la cabecera de una columna: el de la sala o el texto fijo de «Fuera de sede» y «Sin lugar». */
    public function columnLabel(AgendaColumn $column): string
    {
        return match ($column->kind) {
            AgendaColumnKind::Room => (string) $column->label,
            AgendaColumnKind::External => __('program.agenda.column_external'),
            AgendaColumnKind::None => __('program.agenda.column_none'),
        };
    }

    /** Filas de la cuadrícula entre dos minutos, como número para el CSS (sin separador de miles ni coma decimal). */
    public function rows(AgendaDay $agenda, int|float $minutes): string
    {
        $value = round($minutes / max(1, $agenda->stepMinutes), 2);

        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') ?: '0';
    }

    /** Mueve con `MoveActivity` y deja el resultado en el aviso. Verdadero si se movió. Autorización y 404 se propagan. */
    private function move(string $activityId, string $date, string $time, ?string $roomId): bool
    {
        $activity = $this->activityOfEvent($activityId);
        $user = Auth::user();
        abort_if($user === null, 403);

        try {
            $moved = app(MoveActivity::class)->handle($user, $activity, $date, $time, $roomId);
        } catch (ActivityRoomConflict $exception) {
            $this->notify('error', $exception->userMessage());

            return false;
        } catch (ValidationException $exception) {
            $this->notify('error', (string) collect($exception->errors())->flatten()->first());

            return false;
        }

        $lines = array_map(
            static fn (array $warning): string => __('program.activities.speaker_clash', ['speaker' => $warning['speaker'], 'activity' => $warning['activity']]),
            $moved->scheduleWarnings,
        );

        if ($moved->quotaWarning !== null) {
            $lines[] = __('program.activities.quota_over_capacity', $moved->quotaWarning);
        }

        $this->notify($lines === [] ? 'success' : 'warning', __('program.agenda.moved', ['title' => $moved->title]), $lines);

        return true;
    }

    /** La actividad pedida por el cliente, acotada a este evento y a la organización (otra responde 404). */
    private function activityOfEvent(string $activityId): EventActivity
    {
        return EventActivity::query()->where('event_id', $this->eventId)->findOrFail($activityId);
    }

    /** @param  list<string>  $lines */
    private function notify(string $type, string $message, array $lines = []): void
    {
        $this->noticeType = $type;
        $this->noticeMessage = $message;
        $this->noticeLines = $lines;
    }

    private function clearNotice(): void
    {
        $this->noticeType = null;
        $this->noticeMessage = null;
        $this->noticeLines = [];
    }

    /** El día pedido si tiene forma de fecha válida (`Y-m-d`); si no, nulo y `BuildsAgenda` elige el primero. */
    private function requestedDay(): ?string
    {
        if (! is_string($this->date) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $this->date, $parts) !== 1) {
            return null;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $this->date : null;
    }

    private function parse(string $day): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $day, $this->event()->timezone)->startOfDay();
    }

    private function event(): Event
    {
        return $this->event ??= Event::query()->findOrFail($this->eventId);
    }
}
