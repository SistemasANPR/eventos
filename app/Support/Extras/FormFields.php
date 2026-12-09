<?php

declare(strict_types=1);

namespace App\Support\Extras;

use App\Models\Event;
use App\Models\ExtraFieldDefinition;
use App\Support\Lodgings\LodgingRules;
use Illuminate\Support\Facades\Lang;

/**
 * Formulario de hospedajes y de patrocinadores de un evento, como una sola lista ordenada (plan 030, DA-8): los campos
 * FIJOS de cada módulo (nombre, nivel, sitio web, logotipo, orden…) y las preguntas PROPIAS que agregó el evento
 * (`ExtraFieldDefinition` sin `fixed_key`). De cada campo se puede cambiar su etiqueta y su ayuda (por idioma del evento),
 * si es obligatorio, si se muestra y su lugar en el orden; el tipo de un campo fijo no cambia.
 *
 * Un campo fijo solo tiene fila de ajustes cuando alguien lo cambió: sin fila, conserva su etiqueta y su ayuda de
 * siempre (de `lang`), su obligatoriedad de siempre (solo el nombre es obligatorio) y su lugar de siempre, así lo ya
 * guardado no cambia de aspecto. El nombre es obligatorio y se muestra siempre; el orden nunca es obligatorio.
 *
 * Esta clase es de lectura: quien guarda es `SaveExtraFieldDefinitions`; quien usa el resultado son las pantallas
 * (`ExtraFieldsInput`, el editor) y las Actions de alta y edición (`fixed`).
 */
final class FormFields
{
    /** Tipo de cada campo fijo (los de `ExtraFieldDefinition::TYPES`; las imágenes se tratan como «foto»). */
    private const CATALOG = [
        ExtraFieldDefinition::SCOPE_SPONSOR => [
            'name' => ['type' => ExtraFieldDefinition::TYPE_SHORT_TEXT, 'label' => 'name'],
            'sponsor_category_id' => ['type' => ExtraFieldDefinition::TYPE_SINGLE_CHOICE, 'label' => 'level', 'help' => 'level_help'],
            'website_url' => ['type' => ExtraFieldDefinition::TYPE_SHORT_TEXT, 'label' => 'website_url', 'help' => 'website_url_help'],
            'logo' => ['type' => ExtraFieldDefinition::TYPE_PHOTO, 'label' => 'logo', 'help' => 'logo_help'],
            'position' => ['type' => ExtraFieldDefinition::TYPE_NUMBER, 'label' => 'position', 'help' => 'position_help'],
            // Plan 040, F1: campos por defecto. El representante, su teléfono y su correo son INTERNOS: nunca salen a la landing.
            'description' => ['type' => ExtraFieldDefinition::TYPE_LONG_TEXT, 'label' => 'description'],
            'contact_name' => ['type' => ExtraFieldDefinition::TYPE_SHORT_TEXT, 'label' => 'contact_name', 'help' => 'internal_help', 'public' => false],
            'phone' => ['type' => ExtraFieldDefinition::TYPE_SHORT_TEXT, 'label' => 'phone', 'help' => 'internal_help', 'public' => false],
            'email' => ['type' => ExtraFieldDefinition::TYPE_SHORT_TEXT, 'label' => 'email', 'help' => 'internal_help', 'public' => false],
            'images' => ['type' => ExtraFieldDefinition::TYPE_PHOTO, 'label' => 'images', 'help' => 'images_help'],
            // Plan 040, F4: campos recomendados. Nacen ocultos (`hidden`): el equipo los activa en el editor del formulario.
            'social_links' => ['type' => ExtraFieldDefinition::TYPE_LONG_TEXT, 'label' => 'social_links', 'help' => 'social_links_help', 'hidden' => true],
            'video_url' => ['type' => ExtraFieldDefinition::TYPE_SHORT_TEXT, 'label' => 'video_url', 'help' => 'video_url_help', 'hidden' => true],
            'logo_dark' => ['type' => ExtraFieldDefinition::TYPE_PHOTO, 'label' => 'logo_dark', 'help' => 'logo_dark_help', 'hidden' => true],
            'brochure' => ['type' => ExtraFieldDefinition::TYPE_FILE, 'label' => 'brochure', 'help' => 'brochure_help', 'hidden' => true],
            'image_consent' => ['type' => ExtraFieldDefinition::TYPE_CHECKBOX, 'label' => 'image_consent', 'help' => 'image_consent_help', 'hidden' => true],
            'internal_notes' => ['type' => ExtraFieldDefinition::TYPE_LONG_TEXT, 'label' => 'internal_notes', 'help' => 'internal_help', 'hidden' => true, 'public' => false],
        ],
        ExtraFieldDefinition::SCOPE_LODGING => [
            'name' => ['type' => ExtraFieldDefinition::TYPE_SHORT_TEXT, 'label' => 'name'],
            'address' => ['type' => ExtraFieldDefinition::TYPE_SHORT_TEXT, 'label' => 'address'],
            'description' => ['type' => ExtraFieldDefinition::TYPE_LONG_TEXT, 'label' => 'description'],
            'booking_url' => ['type' => ExtraFieldDefinition::TYPE_SHORT_TEXT, 'label' => 'booking_url', 'help' => 'booking_url_help'],
            'rate' => ['type' => ExtraFieldDefinition::TYPE_SHORT_TEXT, 'label' => 'rate'],
            'images' => ['type' => ExtraFieldDefinition::TYPE_PHOTO, 'label' => 'images', 'help' => 'images_help'],
            'position' => ['type' => ExtraFieldDefinition::TYPE_NUMBER, 'label' => 'position', 'help' => 'position_help'],
            // Plan 040, F2: campos por defecto. El teléfono y el correo son los del negocio, no de una persona: se muestran.
            'logo' => ['type' => ExtraFieldDefinition::TYPE_PHOTO, 'label' => 'logo', 'help' => 'logo_help'],
            'website_url' => ['type' => ExtraFieldDefinition::TYPE_SHORT_TEXT, 'label' => 'website_url', 'help' => 'website_url_help'],
            'phone' => ['type' => ExtraFieldDefinition::TYPE_SHORT_TEXT, 'label' => 'phone'],
            'email' => ['type' => ExtraFieldDefinition::TYPE_SHORT_TEXT, 'label' => 'email'],
            'stars' => ['type' => ExtraFieldDefinition::TYPE_RATING, 'label' => 'stars', 'help' => 'stars_help'],
            // Plan 040, F4: campos recomendados, ocultos hasta que el equipo los active.
            'distance' => ['type' => ExtraFieldDefinition::TYPE_SHORT_TEXT, 'label' => 'distance', 'help' => 'distance_help', 'hidden' => true],
            'booking_contact' => ['type' => ExtraFieldDefinition::TYPE_SHORT_TEXT, 'label' => 'booking_contact', 'help' => 'booking_contact_help', 'hidden' => true],
            'rate_valid_until' => ['type' => ExtraFieldDefinition::TYPE_DATE, 'label' => 'rate_valid_until', 'hidden' => true],
            'amenities' => ['type' => ExtraFieldDefinition::TYPE_MULTIPLE_CHOICE, 'label' => 'amenities', 'hidden' => true],
            'map_url' => ['type' => ExtraFieldDefinition::TYPE_SHORT_TEXT, 'label' => 'map_url', 'help' => 'map_url_help', 'hidden' => true],
            'cancellation_policy' => ['type' => ExtraFieldDefinition::TYPE_LONG_TEXT, 'label' => 'cancellation_policy', 'hidden' => true],
            'social_links' => ['type' => ExtraFieldDefinition::TYPE_LONG_TEXT, 'label' => 'social_links', 'help' => 'social_links_help', 'hidden' => true],
            'internal_notes' => ['type' => ExtraFieldDefinition::TYPE_LONG_TEXT, 'label' => 'internal_notes', 'help' => 'internal_help', 'hidden' => true, 'public' => false],
        ],
    ];

    /** Campo que se muestra siempre y es obligatorio siempre (no se oculta ni se vuelve opcional). */
    public const LOCKED_KEY = 'name';

    /** Campo que nunca es obligatorio: ordena la lista, y vacío significa «al final». */
    public const NEVER_REQUIRED_KEY = 'position';

    /**
     * Claves de los campos fijos del módulo, en su orden de siempre.
     *
     * @return list<string>
     */
    public static function fixedKeys(string $scope): array
    {
        return array_keys(self::CATALOG[$scope] ?? []);
    }

    /**
     * Todos los campos del formulario, en su orden (por posición; a igual posición, los fijos antes que las preguntas
     * propias). Cada elemento trae todo lo que necesitan las pantallas y las Actions.
     *
     * @return list<array{kind: 'fixed'|'custom', key: string, id: ?string, type: string, label: string, help: ?string, labels: array<string, string>, helps: array<string, string>, required: bool, visible: bool, position: int, locked: bool, can_require: bool, config: ?array<string, mixed>, definition: ?ExtraFieldDefinition}>
     */
    public static function resolve(Event $event, string $scope, ?string $locale = null): array
    {
        $locale = self::displayLocale($event, $locale);
        $stored = ExtraFieldDefinition::query()
            ->where('event_id', $event->id)
            ->where('scope', $scope)
            ->get();
        $settings = $stored->whereNotNull('fixed_key')->keyBy('fixed_key');
        $fields = [];
        $index = 0;

        foreach (self::CATALOG[$scope] ?? [] as $key => $spec) {
            $index++;
            /** @var ExtraFieldDefinition|null $row */
            /** @var ExtraFieldDefinition|null $row */
            $row = $settings->get($key);
            $locked = $key === self::LOCKED_KEY;
            $texts = is_array($row?->texts) ? $row->texts : [];
            $labels = self::localized($texts['label'] ?? null);
            $helps = self::localized($texts['help'] ?? null);

            $fields[] = [
                'kind' => 'fixed',
                'key' => $key,
                'id' => $row?->id,
                'type' => $spec['type'],
                'label' => $labels[$locale] ?? self::defaultLabel($scope, $spec['label'], $locale),
                'help' => $helps[$locale] ?? (isset($spec['help']) ? self::defaultHelp($scope, $spec['help'], $locale) : null),
                'labels' => $labels,
                'helps' => $helps,
                'required' => $locked || ($key !== self::NEVER_REQUIRED_KEY && ($row->required ?? false)),
                // Sin ajustes guardados, un campo recomendado (`hidden`) nace oculto y los demás visibles.
                'visible' => $locked || ($row->visible ?? ! ($spec['hidden'] ?? false)),
                'position' => $row->position ?? $index,
                'locked' => $locked,
                'can_require' => ! $locked && $key !== self::NEVER_REQUIRED_KEY,
                'config' => null,
                'definition' => $row,
            ];
        }

        foreach ($stored->whereNull('fixed_key') as $definition) {
            $texts = is_array($definition->texts) ? $definition->texts : [];
            $labels = self::localized($texts['label'] ?? null);
            $helps = self::localized($texts['help'] ?? null);
            $labels[$event->default_locale] = (string) $definition->label;

            $fields[] = [
                'kind' => 'custom',
                'key' => $definition->id,
                'id' => $definition->id,
                'type' => $definition->type,
                'label' => $labels[$locale] ?? (string) $definition->label,
                'help' => $helps[$locale] ?? ($helps[$event->default_locale] ?? null),
                'labels' => $labels,
                'helps' => $helps,
                'required' => $definition->required,
                'visible' => $definition->visible,
                'position' => $definition->position,
                'locked' => false,
                'can_require' => true,
                'config' => $definition->config,
                'definition' => $definition,
            ];
        }

        usort($fields, static fn (array $a, array $b): int => [$a['position'], $a['kind'] === 'fixed' ? 0 : 1] <=> [$b['position'], $b['kind'] === 'fixed' ? 0 : 1]);

        return $fields;
    }

    /**
     * Ajustes de los campos fijos que usan las Actions de alta y edición: por clave, si se muestra y si es obligatorio
     * (un campo oculto nunca es obligatorio) y su etiqueta en el idioma del evento (para los mensajes de error).
     *
     * @return array<string, array{visible: bool, required: bool, label: string}>
     */
    public static function fixed(Event $event, string $scope): array
    {
        $settings = [];

        foreach (self::resolve($event, $scope, $event->default_locale) as $field) {
            if ($field['kind'] === 'fixed') {
                $settings[$field['key']] = [
                    'visible' => $field['visible'],
                    'required' => $field['visible'] && $field['required'],
                    'label' => $field['label'],
                ];
            }
        }

        return $settings;
    }

    /**
     * Descripción de un campo fijo: su tipo y las claves de `lang` con su etiqueta y su ayuda de siempre.
     *
     * @return array{type: string, label: string, help?: string, public?: bool, hidden?: bool}
     */
    public static function spec(string $scope, string $key): array
    {
        return self::CATALOG[$scope][$key];
    }

    /**
     * Si el valor de un campo fijo puede mostrarse fuera del panel (landing, sitio público, API). Un campo INTERNO (el
     * representante del patrocinador y sus datos de contacto) nunca sale; quien arme una vista pública debe preguntar
     * aquí y, además, tener en cuenta que el campo esté visible en el formulario del evento (plan 040, DA-1).
     */
    public static function isPublic(string $scope, string $key): bool
    {
        return (self::CATALOG[$scope][$key]['public'] ?? true) === true;
    }

    /** Idioma con el que se muestran etiquetas y ayudas: el de la persona si el evento lo ofrece; si no, el del evento. */
    public static function displayLocale(Event $event, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return in_array($locale, $event->offeredLocales(), true) ? $locale : $event->default_locale;
    }

    /** Posición más alta que ocupa un campo fijo (con ajustes o sin ellos): las preguntas propias se agregan después. */
    public static function fixedSpan(Event $event, string $scope): int
    {
        $max = count(self::CATALOG[$scope] ?? []);

        foreach (ExtraFieldDefinition::query()->where('event_id', $event->id)->where('scope', $scope)->whereNotNull('fixed_key')->pluck('position') as $position) {
            $max = max($max, (int) $position);
        }

        return $max;
    }

    public static function defaultLabel(string $scope, string $key, string $locale): string
    {
        return (string) trans(self::langFile($scope).'.fields.'.$key, [], $locale);
    }

    public static function defaultHelp(string $scope, string $key, string $locale): ?string
    {
        $id = self::langFile($scope).'.fields.'.$key;

        return Lang::has($id, $locale) ? (string) trans($id, ['max' => LodgingRules::MAX_IMAGES], $locale) : null;
    }

    private static function langFile(string $scope): string
    {
        return $scope === ExtraFieldDefinition::SCOPE_LODGING ? 'lodgings' : 'sponsors';
    }

    /**
     * @return array<string, string>
     */
    private static function localized(mixed $values): array
    {
        $result = [];

        foreach (is_array($values) ? $values : [] as $locale => $text) {
            if (is_string($locale) && is_string($text) && trim($text) !== '') {
                $result[$locale] = trim($text);
            }
        }

        return $result;
    }
}
