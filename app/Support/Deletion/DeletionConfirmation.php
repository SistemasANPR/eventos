<?php

declare(strict_types=1);

namespace App\Support\Deletion;

use App\Models\CallForSubmissions;
use App\Models\Event;
use App\Models\Submission;
use Illuminate\Validation\ValidationException;

/**
 * Confirmación fuerte de un borrado (plan 037, DA-3): quien elimina escribe el nombre del evento, el título de la
 * convocatoria o el título de la propuesta. Si ese texto es muy largo se pide la palabra `ELIMINAR`. La comprobación
 * la hace la Action (no solo la pantalla): una llamada sin la confirmación correcta no borra nada.
 */
final class DeletionConfirmation
{
    public const WORD = 'ELIMINAR';

    /** Desde esta longitud el título es incómodo de escribir: se pide la palabra. */
    public const MAX_TYPED_LENGTH = 60;

    /**
     * Textos que sirven de confirmación; el primero es el que muestra la pantalla.
     *
     * @return list<string>
     */
    public static function forEvent(Event $event): array
    {
        return self::fromTranslations($event->getTranslations('name'), $event->default_locale);
    }

    /** @return list<string> */
    public static function forCall(CallForSubmissions $call): array
    {
        $locales = $call->locales;

        return self::fromTranslations($call->getTranslations('title'), is_string($locales[0] ?? null) ? $locales[0] : 'es');
    }

    /** @return list<string> */
    public static function forSubmission(Submission $submission): array
    {
        return self::fromTranslations(['_' => $submission->title], '_');
    }

    /**
     * La palabra que se pide para varias propuestas a la vez.
     *
     * @return list<string>
     */
    public static function forMany(): array
    {
        return [self::WORD];
    }

    /**
     * @param  list<string>  $accepted
     *
     * @throws ValidationException (campo `confirmation`) si el texto no coincide
     */
    public static function check(array $accepted, mixed $given): void
    {
        $text = is_string($given) ? trim($given) : '';

        foreach ($accepted as $candidate) {
            if ($text !== '' && hash_equals($candidate, $text)) {
                return;
            }
        }

        throw ValidationException::withMessages([
            'confirmation' => __('deletion.errors.confirmation', ['expected' => $accepted[0] ?? self::WORD]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $translations
     * @return list<string>
     */
    private static function fromTranslations(array $translations, string $primaryLocale): array
    {
        $texts = [];
        $primary = $translations[$primaryLocale] ?? null;

        if (is_string($primary) && trim($primary) !== '') {
            $texts[] = trim($primary);
        }

        foreach ($translations as $text) {
            if (is_string($text) && trim($text) !== '' && ! in_array(trim($text), $texts, true)) {
                $texts[] = trim($text);
            }
        }

        // Un título muy largo (o vacío) se confirma con la palabra; el nombre normal, escribiéndolo.
        if ($texts === [] || mb_strlen($texts[0]) > self::MAX_TYPED_LENGTH) {
            return [self::WORD];
        }

        return array_values(array_filter($texts, static fn (string $text): bool => mb_strlen($text) <= self::MAX_TYPED_LENGTH));
    }
}
