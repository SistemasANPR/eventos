<?php

declare(strict_types=1);

namespace App\Actions\Calls;

use App\Models\CallForSubmissions;
use App\Models\Event;
use App\Models\Organization;
use App\Models\SubmissionType;
use App\Models\User;
use App\Support\Tenancy\CurrentOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Crea una convocatoria en borrador con valores iniciales para abrir directamente el editor visual (el editor es
 * la única pantalla de alta y edición; el organizador completa ahí los ajustes). Parte de la primera categoría
 * activa del evento, su idioma base, un título provisional y un periodo de 30 días desde hoy en la hora del
 * evento. La autorización y la validación son las de `CreateCallForSubmissions`.
 *
 * @throws ValidationException si el evento no tiene ninguna categoría activa (`submission_type_id`)
 */
final class StartCallDraft
{
    private const DEFAULT_DAYS_OPEN = 30;

    public function __construct(private readonly CreateCallForSubmissions $create) {}

    public function handle(User $actor, Event $event): CallForSubmissions
    {
        $organization = Organization::query()->findOrFail($event->organization_id);

        $typeId = CurrentOrganization::run($organization, fn (): ?string => SubmissionType::query()
            ->where('event_id', $event->id)
            ->whereNull('archived_at')
            ->orderBy('position')
            ->value('id'));

        if (! is_string($typeId)) {
            throw ValidationException::withMessages(['submission_type_id' => __('calls.start.no_type')]);
        }

        $opens = CarbonImmutable::now($event->timezone)->startOfMinute();

        return $this->create->handle($actor, $event, [
            'submission_type_id' => $typeId,
            'locales' => [$event->default_locale],
            'title' => [$event->default_locale => __('calls.start.title', [], $event->default_locale)],
            'opens_at' => $opens->format('Y-m-d H:i'),
            'closes_at' => $opens->addDays(self::DEFAULT_DAYS_OPEN)->format('Y-m-d H:i'),
        ]);
    }
}
