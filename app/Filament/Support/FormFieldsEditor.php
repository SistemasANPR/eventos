<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Models\Event;
use App\Models\ExtraFieldDefinition;
use App\Support\Extras\ExtraFields;
use App\Support\Extras\FormFields;
use App\Support\Forms\FormDefinitionRules;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;

/**
 * Editor del formulario de hospedajes o de patrocinadores de un evento (plan 030, DA-8): una lista con TODAS las preguntas
 * del formulario (los campos fijos del módulo y las que agregó el evento), en el orden en que se muestran, donde de cada
 * una se edita su etiqueta y su ayuda por idioma, si es obligatoria, si se muestra y su lugar (arrastrar o con las flechas),
 * y debajo «Así se ve». Es solo presentación: la regla vive en `SaveExtraFieldDefinitions`. Los campos fijos no se
 * borran ni cambian de tipo; el nombre se muestra y se exige siempre; quitar una pregunta propia avisa que se borran
 * sus respuestas.
 */
final class FormFieldsEditor
{
    /**
     * Los componentes de la página.
     *
     * @param  Closure(): Event  $event
     * @return list<Component>
     */
    public static function components(string $scope, Closure $event): array
    {
        return [
            Section::make(__('form_questions.editor.fields'))
                ->description(__("form_questions.editor.fields_help_{$scope}", ['max' => ExtraFields::MAX]))
                ->schema([self::fields($scope, $event)]),
            Section::make(__('form_questions.editor.preview'))
                ->description(__('form_questions.editor.preview_help'))
                ->schema([
                    View::make('filament.form-fields.preview')
                        ->viewData(fn (Get $get): array => [
                            'fields' => self::previewFields($event(), $scope, $get('fields')),
                        ]),
                ]),
        ];
    }

    /**
     * Estado inicial del editor: un elemento por campo, en su orden.
     *
     * @return list<array<string, mixed>>
     */
    public static function state(Event $event, string $scope): array
    {
        $state = [];

        foreach (FormFields::resolve($event, $scope) as $field) {
            $item = [
                'kind' => $field['kind'],
                'key' => $field['kind'] === 'fixed' ? $field['key'] : null,
                'id' => $field['kind'] === 'custom' ? $field['id'] : null,
                'type' => $field['type'],
                'labels' => $field['labels'],
                'helps' => $field['helps'],
                'required' => $field['required'],
                'visible' => $field['visible'],
            ];

            if ($field['kind'] === 'custom') {
                $item['config'] = $field['config'] ?? [];
            }

            $state[] = $item;
        }

        return $state;
    }

    /**
     * Lo que guarda la Action: los elementos del editor, en su orden.
     *
     * @param  array<int, mixed>  $fields
     * @return list<array<string, mixed>>
     */
    public static function items(Event $event, array $fields): array
    {
        $items = [];

        foreach (array_values($fields) as $field) {
            if (! is_array($field)) {
                continue;
            }

            $labels = is_array($field['labels'] ?? null) ? $field['labels'] : [];
            $common = [
                'labels' => $labels,
                'helps' => is_array($field['helps'] ?? null) ? $field['helps'] : [],
                'required' => $field['required'] ?? false,
                'visible' => $field['visible'] ?? true,
            ];

            $items[] = ($field['kind'] ?? 'custom') === 'fixed'
                ? ['key' => $field['key'] ?? null, ...$common]
                : [
                    'id' => $field['id'] ?? null,
                    // El título de una pregunta propia es el del idioma base; los demás idiomas van en `labels`.
                    'label' => is_string($labels[$event->default_locale] ?? null) ? $labels[$event->default_locale] : '',
                    'type' => $field['type'] ?? null,
                    'config' => is_array($field['config'] ?? null) ? $field['config'] : [],
                    ...$common,
                ];
        }

        return $items;
    }

    /**
     * Errores de la Action (`questions.2.label`) → campos del editor (`fields.2.labels.es`).
     *
     * @param  array<string, list<string>>  $errors
     * @return array<string, list<string>>
     */
    public static function errors(Event $event, array $errors): array
    {
        $mapped = [];

        foreach ($errors as $key => $messages) {
            $path = preg_replace('/^questions\.(\d+)\.label$/', 'fields.$1.labels.'.$event->default_locale, $key) ?? $key;
            $path = preg_replace('/^questions\.(\d+)\./', 'fields.$1.', $path) ?? $path;
            $path = $path === 'questions' ? 'fields' : $path;
            $mapped["data.{$path}"] = $messages;
        }

        return $mapped;
    }

    /**
     * Los campos visibles de «Así se ve», con su etiqueta en el idioma base (o la de siempre) y su ayuda.
     *
     * @return list<array{label: string, help: ?string, type: string, required: bool, options: list<string>}>
     */
    public static function previewFields(Event $event, string $scope, mixed $state): array
    {
        $fields = [];
        $locale = $event->default_locale;

        foreach (is_array($state) ? array_values($state) : [] as $item) {
            if (! is_array($item) || ($item['visible'] ?? true) === false) {
                continue;
            }

            $key = is_string($item['key'] ?? null) ? $item['key'] : null;
            $fixed = $key !== null && in_array($key, FormFields::fixedKeys($scope), true);
            $spec = $fixed ? FormFields::spec($scope, $key) : null;
            $label = self::text($item['labels'] ?? null, $locale) ?? ($spec !== null ? FormFields::defaultLabel($scope, $spec['label'], $locale) : __('form_questions.untitled'));
            $help = self::text($item['helps'] ?? null, $locale) ?? ($spec !== null && isset($spec['help']) ? FormFields::defaultHelp($scope, $spec['help'], $locale) : null);
            $options = [];

            foreach (is_array($item['config']['options'] ?? null) ? $item['config']['options'] : [] as $option) {
                if (is_array($option) && is_string($option['label'] ?? null) && trim($option['label']) !== '') {
                    $options[] = trim($option['label']);
                }
            }

            $fields[] = [
                'label' => $label,
                'help' => $help,
                'type' => $spec['type'] ?? (is_string($item['type'] ?? null) ? $item['type'] : ExtraFieldDefinition::TYPE_SHORT_TEXT),
                'required' => $key === FormFields::LOCKED_KEY || ($item['required'] ?? false) === true,
                'options' => $options,
            ];
        }

        return $fields;
    }

    /** @param  Closure(): Event  $event */
    private static function fields(string $scope, Closure $event): Repeater
    {
        $isChoice = static fn (Get $get): bool => in_array($get('type'), [ExtraFieldDefinition::TYPE_SINGLE_CHOICE, ExtraFieldDefinition::TYPE_MULTIPLE_CHOICE], true);
        $isFixed = static fn (Get $get): bool => $get('kind') === 'fixed';

        return Repeater::make('fields')
            ->label(__('form_questions.questions'))
            ->hiddenLabel()
            ->addActionLabel(__('form_questions.add'))
            ->maxItems(ExtraFields::MAX + count(FormFields::fixedKeys($scope)))
            ->reorderable()
            ->reorderableWithButtons()
            ->collapsible()
            ->collapsed()
            ->default([])
            ->itemLabel(fn (array $state): string => self::itemLabel($event(), $scope, $state))
            // Los campos fijos no se quitan (se ocultan). Quitar una pregunta propia borra sus respuestas: se pide confirmación.
            ->deleteAction(fn (Action $action): Action => $action
                ->hidden(fn (array $arguments, Repeater $component): bool => ($component->getItemStateSnapshot((string) $arguments['item'])['kind'] ?? 'custom') === 'fixed')
                ->requiresConfirmation()
                ->modalHeading(__('form_questions.delete_heading'))
                ->modalSubmitActionLabel(__('form_questions.delete_confirm'))
                ->modalDescription(function (array $arguments, Repeater $component) use ($scope, $event): string {
                    $id = $component->getItemStateSnapshot((string) $arguments['item'])['id'] ?? null;

                    if (! is_string($id) || $id === '') {
                        return __('form_questions.delete_unsaved');
                    }

                    return __('form_questions.delete_warning', [
                        'count' => ExtraFields::answersCount($event(), $scope, $id),
                        'records' => __("form_questions.records_{$scope}"),
                    ]);
                }))
            ->schema([
                Hidden::make('kind'),
                Hidden::make('key'),
                Hidden::make('id'),
                Select::make('type')
                    ->label(__('form_questions.type'))
                    ->options(array_combine(ExtraFieldDefinition::TYPES, array_map(static fn (string $type): string => __("form_questions.types.{$type}"), ExtraFieldDefinition::TYPES)))
                    ->default(ExtraFieldDefinition::TYPE_SHORT_TEXT)
                    ->required()
                    ->native(false)
                    ->live()
                    // El tipo de un campo fijo o de una pregunta ya guardada no cambia: para otro tipo se agrega una pregunta nueva.
                    ->disabled(fn (Get $get): bool => $isFixed($get) || filled($get('id')))
                    ->dehydrated()
                    ->helperText(fn (Get $get): ?string => $isFixed($get)
                        ? __('form_questions.editor.type_fixed')
                        : (filled($get('id')) ? __('form_questions.type_fixed') : null)),
                ...self::texts($scope, $event),
                Toggle::make('visible')
                    ->label(__('form_questions.editor.visible'))
                    ->helperText(__('form_questions.editor.visible_help'))
                    ->default(true)
                    ->live()
                    // El nombre se muestra siempre.
                    ->disabled(fn (Get $get): bool => $get('key') === FormFields::LOCKED_KEY)
                    ->dehydrated(),
                Toggle::make('required')
                    ->label(__('form_questions.required'))
                    ->helperText(fn (Get $get): string => match (true) {
                        $get('key') === FormFields::LOCKED_KEY => __('form_questions.editor.required_always'),
                        $get('key') === FormFields::NEVER_REQUIRED_KEY => __('form_questions.editor.required_never'),
                        default => __('form_questions.required_help'),
                    })
                    ->live()
                    ->disabled(fn (Get $get): bool => in_array($get('key'), [FormFields::LOCKED_KEY, FormFields::NEVER_REQUIRED_KEY], true))
                    ->dehydrated(),
                TextInput::make('config.min')
                    ->label(__('form_questions.min'))
                    ->numeric()
                    ->visible(fn (Get $get): bool => $get('type') === ExtraFieldDefinition::TYPE_NUMBER && ! $isFixed($get)),
                TextInput::make('config.max')
                    ->label(__('form_questions.max'))
                    ->numeric()
                    ->visible(fn (Get $get): bool => $get('type') === ExtraFieldDefinition::TYPE_NUMBER && ! $isFixed($get)),
                Repeater::make('config.options')
                    ->label(__('form_questions.options'))
                    ->addActionLabel(__('form_questions.add_option'))
                    ->maxItems(FormDefinitionRules::MAX_OPTIONS)
                    ->minItems(fn (Get $get): int => $isChoice($get) && ! $isFixed($get) ? 1 : 0)
                    ->reorderableWithButtons()
                    ->default([])
                    ->live(onBlur: true)
                    ->schema([
                        Hidden::make('value'),
                        TextInput::make('label')->label(__('form_questions.option'))->required()->maxLength(200)->live(onBlur: true),
                    ])
                    ->visible(fn (Get $get): bool => $isChoice($get) && ! $isFixed($get)),
            ]);
    }

    /**
     * La etiqueta y la ayuda de cada idioma del evento. En un campo fijo el texto de siempre se ve como sugerencia y, si
     * se deja vacío, el campo conserva ese texto.
     *
     * @param  Closure(): Event  $event
     * @return list<Component>
     */
    private static function texts(string $scope, Closure $event): array
    {
        return LocalizedFields::for($event(), static function (string $locale, bool $isDefault) use ($scope): array {
            $default = static function (Get $get, bool $help) use ($scope, $locale): ?string {
                $key = $get('key');

                if (! is_string($key) || ! in_array($key, FormFields::fixedKeys($scope), true)) {
                    return null;
                }

                $spec = FormFields::spec($scope, $key);

                return $help
                    ? (isset($spec['help']) ? FormFields::defaultHelp($scope, $spec['help'], $locale) : null)
                    : FormFields::defaultLabel($scope, $spec['label'], $locale);
            };

            return [
                TextInput::make("labels.{$locale}")
                    ->label(__("form_questions.editor.label_{$locale}"))
                    ->placeholder(fn (Get $get): ?string => $default($get, false))
                    ->required(fn (Get $get): bool => $isDefault && $get('kind') !== 'fixed')
                    ->maxLength(120)
                    ->live(onBlur: true),
                Textarea::make("helps.{$locale}")
                    ->label(__("form_questions.editor.help_{$locale}"))
                    ->placeholder(fn (Get $get): ?string => $default($get, true))
                    ->rows(2)
                    ->maxLength(500)
                    ->live(onBlur: true),
            ];
        });
    }

    /** @param  array<string, mixed>  $state */
    private static function itemLabel(Event $event, string $scope, array $state): string
    {
        $key = is_string($state['key'] ?? null) ? $state['key'] : null;
        $fixed = $key !== null && in_array($key, FormFields::fixedKeys($scope), true);
        $spec = $fixed ? FormFields::spec($scope, $key) : null;
        $title = self::text($state['labels'] ?? null, $event->default_locale)
            ?? ($spec !== null ? FormFields::defaultLabel($scope, $spec['label'], $event->default_locale) : __('form_questions.untitled'));
        $type = $spec['type'] ?? (is_string($state['type'] ?? null) ? $state['type'] : null);

        return $title
            .($type !== null && in_array($type, ExtraFieldDefinition::TYPES, true) ? ' · '.__("form_questions.types.{$type}") : '')
            .($fixed ? ' · '.__('form_questions.editor.fixed_badge') : '')
            .(($state['visible'] ?? true) === false ? ' · '.__('form_questions.editor.hidden_badge') : '');
    }

    private static function text(mixed $texts, string $locale): ?string
    {
        $text = is_array($texts) && is_string($texts[$locale] ?? null) ? trim($texts[$locale]) : '';

        return $text === '' ? null : $text;
    }
}
