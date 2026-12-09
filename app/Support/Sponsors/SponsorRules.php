<?php

declare(strict_types=1);

namespace App\Support\Sponsors;

use App\Models\SponsorCategory;
use App\Support\Extras\ContactFieldRules;
use Closure;

/**
 * Reglas y limpieza de los datos de un patrocinador (plan 030, CA-030-5, CA-030-11). Las usan las Actions de alta y edición.
 * El formulario del evento (`FormFields::fixed`, plan 030 DA-8) decide qué campos se piden: uno oculto no se pide ni se
 * guarda, y uno obligatorio se exige (el nombre siempre).
 */
final class SponsorRules
{
    public const TEXT_FIELDS = ['name', 'website_url', 'description', 'contact_name', 'phone', 'email', 'social_links', 'video_url', 'internal_notes'];

    /** Imágenes que admite la galería de un patrocinador (plan 040, F1): el mismo tope que la de un hospedaje. */
    public const MAX_IMAGES = 10;

    /** Campos que se guardan tal cual vienen en `$data` (el vacío pasa a nulo salvo el nombre). */
    private const STORED_FIELDS = ['name', 'website_url', 'sponsor_category_id', 'position', 'description', 'contact_name', 'phone', 'email', 'social_links', 'video_url', 'internal_notes', 'image_consent'];

    /** Qué claves de `$data` pertenecen a cada campo fijo (el logotipo y la galería traen también lo que se quita). */
    private const FIELD_KEYS = [
        'sponsor_category_id' => ['sponsor_category_id'],
        'website_url' => ['website_url'],
        'logo' => ['logo', 'remove_logo'],
        'position' => ['position'],
        'description' => ['description'],
        'contact_name' => ['contact_name'],
        'phone' => ['phone'],
        'email' => ['email'],
        'images' => ['images', 'remove_images'],
        'social_links' => ['social_links'],
        'video_url' => ['video_url'],
        'logo_dark' => ['logo_dark', 'remove_logo_dark'],
        'brochure' => ['brochure', 'remove_brochure'],
        'image_consent' => ['image_consent'],
        'internal_notes' => ['internal_notes'],
    ];

    /**
     * @param  string  $eventId  evento del patrocinador: su nivel (categoría) debe ser de ese mismo evento
     * @param  array<string, array{visible: bool, required: bool, label: string}>  $form  ajustes del formulario del evento
     * @return array<string, list<mixed>>
     */
    public static function rules(string $eventId, array $form = []): array
    {
        $required = static fn (string $key): bool => ($form[$key]['required'] ?? false) === true;

        return [
            'name' => ['required', 'string', 'max:160'],
            // Solo http y https: nada de `javascript:` ni otros esquemas.
            'website_url' => [$required('website_url') ? 'required' : 'nullable', 'string', 'max:2048', 'url:http,https'],
            'sponsor_category_id' => [$required('sponsor_category_id') ? 'required' : 'nullable', 'string', self::categoryOfEvent($eventId)],
            'position' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'description' => [$required('description') ? 'required' : 'nullable', 'string', 'max:2000'],
            'contact_name' => [$required('contact_name') ? 'required' : 'nullable', 'string', 'max:160'],
            'phone' => ContactFieldRules::phone($required('phone')),
            'email' => ContactFieldRules::email($required('email')),
            'social_links' => [$required('social_links') ? 'required' : 'nullable', 'string', 'max:1000'],
            'video_url' => [$required('video_url') ? 'required' : 'nullable', 'string', 'max:2048', 'url:http,https'],
            'image_consent' => [$required('image_consent') ? 'accepted' : 'nullable', 'boolean'],
            'internal_notes' => [$required('internal_notes') ? 'required' : 'nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Nombres de los campos en los mensajes de error: la etiqueta que les puso el evento.
     *
     * @param  array<string, array{visible: bool, required: bool, label: string}>  $form
     * @return array<string, string>
     */
    public static function attributes(array $form): array
    {
        return array_map(static fn (array $field): string => $field['label'], $form);
    }

    /**
     * Quita de `$data` lo que pertenece a un campo oculto del formulario: no se pide ni se guarda (y en una edición
     * conserva lo que ya tenía).
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, array{visible: bool, required: bool, label: string}>  $form
     * @return array<string, mixed>
     */
    public static function visibleOnly(array $data, array $form): array
    {
        foreach (self::FIELD_KEYS as $field => $keys) {
            if (($form[$field]['visible'] ?? true) === false) {
                $data = array_diff_key($data, array_flip($keys));
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function trimmed(array $data): array
    {
        foreach (self::TEXT_FIELDS as $field) {
            if (array_key_exists($field, $data) && is_string($data[$field])) {
                $data[$field] = trim($data[$field]);
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public static function forStorage(array $validated): array
    {
        $attributes = array_intersect_key($validated, array_flip(self::STORED_FIELDS));

        foreach ($attributes as $field => $value) {
            if ($field !== 'name' && $value === '') {
                $attributes[$field] = null;
            }
        }

        // El correo se guarda en minúsculas: así `PersonRecords` lo localiza por su correo normalizado.
        if (is_string($attributes['email'] ?? null)) {
            $attributes['email'] = mb_strtolower($attributes['email']);
        }

        return $attributes;
    }

    /** La categoría existe y es de este evento (la consulta ya pasa por el filtro de organización del modelo). */
    private static function categoryOfEvent(string $eventId): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($eventId): void {
            if (! is_string($value) || $value === '') {
                return;
            }

            $exists = preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1
                && SponsorCategory::query()->where('event_id', $eventId)->whereKey($value)->exists();

            if (! $exists) {
                $fail('sponsors.category_invalid')->translate();
            }
        };
    }
}
