<?php

declare(strict_types=1);

namespace App\Support\Landings;

use App\Http\Requests\Calls\StoreCallForSubmissionsRequest;
use App\Models\CallForSubmissions;
use App\Models\Event;
use App\Models\SubmissionType;
use Carbon\CarbonImmutable;

/**
 * Ajustes generales de una convocatoria para la pestaña «Ajustes» del editor (la forma de `CallSettings` en
 * `resources/js/types/landing.ts`). Las fechas viajan en la hora local del evento con el formato de un campo
 * `datetime-local`; el servidor las vuelve a validar y las guarda en UTC.
 */
final class CallSettingsProps
{
    /** @return array<string, mixed> */
    public static function from(Event $event, CallForSubmissions $call): array
    {
        return [
            'submissionTypeId' => $call->submission_type_id,
            'typeOptions' => self::typeOptions($event, $call->submission_type_id),
            'eventLocales' => $event->offeredLocales(),
            'locales' => array_values($call->locales),
            'title' => (object) $call->getTranslations('title'),
            'description' => (object) $call->getTranslations('description'),
            'opensAt' => self::local($call->opens_at, $event),
            'closesAt' => self::local($call->closes_at, $event),
            'resultsAt' => $call->results_at === null ? null : self::local($call->results_at, $event),
            'showBackLink' => $call->show_back_link,
            'extraLinks' => array_values($call->extra_links ?? []),
            'maxExtraLinks' => StoreCallForSubmissionsRequest::MAX_EXTRA_LINKS,
            'timezone' => $event->timezone,
        ];
    }

    /**
     * Categorías activas del evento en su orden, más la que la convocatoria ya tiene aunque esté archivada.
     *
     * @return list<array{id: string, label: string}>
     */
    private static function typeOptions(Event $event, string $currentId): array
    {
        return SubmissionType::query()
            ->where('event_id', $event->id)
            ->where(fn ($query) => $query->whereNull('archived_at')->orWhere('id', $currentId))
            ->orderBy('position')
            ->get()
            ->map(fn (SubmissionType $type): array => ['id' => $type->id, 'label' => $type->label($event->default_locale)])
            ->all();
    }

    private static function local(\DateTimeInterface $instant, Event $event): string
    {
        return CarbonImmutable::instance($instant)->setTimezone($event->timezone)->format('Y-m-d\TH:i');
    }
}
