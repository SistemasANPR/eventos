<?php

declare(strict_types=1);

namespace App\Support\Lodgings;

use App\Support\Extras\ContactFieldRules;
use Illuminate\Validation\Rule;

/**
 * Reglas y limpieza de los datos de un hospedaje (plan 030, CA-030-2). Las usan las Actions de alta y edición. El
 * formulario del evento (`FormFields::fixed`, plan 030 DA-8) decide qué campos se piden: uno oculto no se pide ni se
 * guarda, y uno obligatorio se exige (el nombre siempre).
 */
final class LodgingRules
{
    /** Campos de texto que se guardan recortados y, si quedan vacíos, como nulos. */
    public const TEXT_FIELDS = ['name', 'address', 'description', 'booking_url', 'rate', 'website_url', 'phone', 'email', 'distance', 'booking_contact', 'map_url', 'cancellation_policy', 'social_links', 'internal_notes'];

    /** Imágenes que admite la galería de un hospedaje (plan 030, DA-5). */
    public const MAX_IMAGES = 10;

    /** Qué claves de `$data` pertenecen a cada campo fijo (las imágenes traen también las que se quitan). */
    private const FIELD_KEYS = [
        'address' => ['address'],
        'description' => ['description'],
        'booking_url' => ['booking_url'],
        'rate' => ['rate'],
        'logo' => ['logo', 'remove_logo'],
        'website_url' => ['website_url'],
        'phone' => ['phone'],
        'email' => ['email'],
        'stars' => ['stars'],
        'distance' => ['distance'],
        'booking_contact' => ['booking_contact'],
        'rate_valid_until' => ['rate_valid_until'],
        'amenities' => ['amenities'],
        'map_url' => ['map_url'],
        'cancellation_policy' => ['cancellation_policy'],
        'social_links' => ['social_links'],
        'internal_notes' => ['internal_notes'],
        'images' => ['images', 'remove_images'],
        'position' => ['position'],
    ];

    /**
     * @param  array<string, array{visible: bool, required: bool, label: string}>  $form  ajustes del formulario del evento
     * @return array<string, list<mixed>>
     */
    public static function rules(array $form = []): array
    {
        $presence = static fn (string $key): string => ($form[$key]['required'] ?? false) === true ? 'required' : 'nullable';

        return [
            'name' => ['required', 'string', 'max:160'],
            'address' => [$presence('address'), 'string', 'max:255'],
            'description' => [$presence('description'), 'string', 'max:2000'],
            // Solo http y https: nada de `javascript:` ni otros esquemas.
            'booking_url' => [$presence('booking_url'), 'string', 'max:2048', 'url:http,https'],
            'rate' => [$presence('rate'), 'string', 'max:160'],
            'website_url' => [$presence('website_url'), 'string', 'max:2048', 'url:http,https'],
            'phone' => ContactFieldRules::phone(($form['phone']['required'] ?? false) === true),
            'email' => ContactFieldRules::email(($form['email']['required'] ?? false) === true),
            // Categoría del hotel: estrellas de 1 a 5, o vacío.
            'stars' => [$presence('stars'), 'integer', 'between:1,5'],
            'distance' => [$presence('distance'), 'string', 'max:120'],
            'booking_contact' => [$presence('booking_contact'), 'string', 'max:254'],
            'rate_valid_until' => [$presence('rate_valid_until'), 'date_format:Y-m-d'],
            'amenities' => [$presence('amenities'), 'array'],
            'amenities.*' => ['string', Rule::in(LodgingAmenities::KEYS)],
            'map_url' => [$presence('map_url'), 'string', 'max:2048', 'url:http,https'],
            'cancellation_policy' => [$presence('cancellation_policy'), 'string', 'max:2000'],
            'social_links' => [$presence('social_links'), 'string', 'max:1000'],
            'internal_notes' => [$presence('internal_notes'), 'string', 'max:2000'],
            'position' => ['nullable', 'integer', 'min:0', 'max:9999'],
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
     * Valores listos para guardar: solo las claves conocidas y el texto vacío como nulo (el nombre nunca).
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public static function forStorage(array $validated): array
    {
        $attributes = array_intersect_key($validated, array_flip([...self::TEXT_FIELDS, 'stars', 'rate_valid_until', 'amenities', 'position']));

        foreach ($attributes as $field => $value) {
            if ($field !== 'name' && $value === '') {
                $attributes[$field] = null;
            }
        }

        if (is_string($attributes['email'] ?? null)) {
            $attributes['email'] = mb_strtolower($attributes['email']);
        }

        if (array_key_exists('amenities', $attributes)) {
            // En el orden de la lista fija y sin repetidos; vacío es nulo.
            $chosen = is_array($attributes['amenities']) ? $attributes['amenities'] : [];
            $attributes['amenities'] = array_values(array_intersect(LodgingAmenities::KEYS, $chosen)) ?: null;
        }

        if (isset($attributes['stars'])) {
            $attributes['stars'] = (int) $attributes['stars'];
        }

        return $attributes;
    }
}
