<?php

declare(strict_types=1);

namespace App\Actions\Extras;

use App\Models\Event;
use App\Models\ExtraFieldDefinition;
use App\Models\Organization;
use App\Models\User;
use App\Support\Extras\ExtraFields;
use App\Support\Extras\FormFields;
use App\Support\Forms\FormDefinitionRules;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Guarda el formulario de hospedajes o de patrocinadores de un evento (plan 030, DA-7 y DA-8, CA-030-18 a CA-030-24): la
 * lista ordenada de sus campos. La lista que llega trae dos clases de elemento:
 *
 * - **Campo fijo** (lleva `key`, una de `FormFields::fixedKeys`): etiqueta y ayuda por idioma (`labels`, `helps`; el texto
 *   igual al de siempre no se guarda: el campo sigue al idioma), si es obligatorio (`required`) y si se muestra
 *   (`visible`). El nombre se muestra y se exige siempre; el orden nunca es obligatorio; el tipo no cambia. Los campos
 *   fijos nunca se borran: lo que no llega conserva sus ajustes.
 * - **Pregunta propia** (sin `key`): título (`label`, idioma base; más `labels` de los demás idiomas), `help`/`helps`, tipo
 *   (`ExtraFieldDefinition::TYPES`), obligatoria y visible; las de elección llevan sus opciones (hasta
 *   `FormDefinitionRules::MAX_OPTIONS`) y las de número pueden llevar mínimo y máximo. Hasta `ExtraFields::MAX`.
 *   Con el `id` de una existente conserva su identidad (y sus respuestas); las que ya no vienen se eliminan y, con ellas,
 *   sus respuestas en todos los registros del evento y sus fotos o PDF (se borran del disco DESPUÉS de confirmar la
 *   transacción). Cambiar su tipo también descarta sus respuestas; quitar una opción la descarta de las respuestas.
 *
 * El orden de la lista es el orden del formulario (posición 1, 2…). Una lista sin campos fijos (solo preguntas propias)
 * las pone después de los fijos. Se ejecuta en la organización DEL EVENTO, en una transacción, y audita con identificadores
 * y conteos.
 *
 * @throws AuthorizationException si quien guarda no administra el módulo en la organización del evento
 * @throws ValidationException si el módulo, algún campo, título o tipo no son válidos o hay demasiadas preguntas
 */
final class SaveExtraFieldDefinitions
{
    /**
     * @param  list<array<string, mixed>>  $items  los campos, en su orden
     * @return list<ExtraFieldDefinition> las preguntas propias guardadas, en su orden
     */
    public function handle(User $actor, Event $event, string $scope, array $items): array
    {
        $organization = Organization::query()->findOrFail($event->organization_id);

        return CurrentOrganization::run($organization, function () use ($actor, $event, $scope, $items): array {
            $actor->unsetRelation('roles')->unsetRelation('permissions');
            Gate::forUser($actor)->authorize('manage', [ExtraFieldDefinition::class, $event, $scope]);

            $items = $this->validated($event, $scope, $items);
            $paths = [];

            $saved = DB::transaction(function () use ($actor, $event, $scope, $items, &$paths): array {
                // Se bloquea el evento para que dos guardados simultáneos no se pisen.
                Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

                $rows = ExtraFieldDefinition::query()->where('event_id', $event->id)->where('scope', $scope)->get();
                $existing = $rows->whereNull('fixed_key')->keyBy('id');
                $existingFixed = $rows->whereNotNull('fixed_key')->keyBy('fixed_key');
                $hasFixed = collect($items)->contains(fn (array $item): bool => $item['key'] !== null);
                $offset = $hasFixed ? 0 : FormFields::fixedSpan($event, $scope);
                $kept = [];
                $cleared = [];
                $saved = [];

                foreach ($items as $index => $item) {
                    $position = $offset + $index + 1;

                    if ($item['key'] !== null) {
                        $this->saveFixed($event, $scope, $existingFixed->get($item['key']), $item, $position);

                        continue;
                    }

                    $id = $item['id'];
                    $definition = $id !== null && ! isset($kept[$id]) ? $existing->get($id) : null;

                    if ($definition === null) {
                        $definition = new ExtraFieldDefinition;
                        $definition->event_id = $event->id;
                        $definition->scope = $scope;
                    } else {
                        $kept[$definition->id] = true;

                        // Otro tipo no puede reutilizar lo que se respondió con el anterior.
                        if ($definition->type !== $item['type']) {
                            $cleared[] = $definition->id;
                        }
                    }

                    $definition->forceFill([
                        'label' => $item['label'],
                        'type' => $item['type'],
                        'required' => $item['required'],
                        'visible' => $item['visible'],
                        'config' => $item['config'],
                        'texts' => $item['texts'],
                        'position' => $position,
                    ])->save();
                    $kept[$definition->id] = true;
                    $saved[] = $definition;
                }

                $removed = $existing->keys()->reject(fn (string $id): bool => isset($kept[$id]))->values()->all();

                foreach ($removed as $id) {
                    $existing->get($id)?->delete();
                }

                $cleared = [...$cleared, ...$removed];
                $answers = $this->reconcileAnswers($event, $scope, $cleared, $saved, $paths);

                activity()
                    ->causedBy($actor)
                    ->performedOn($event)
                    ->event('extra_fields_saved')
                    ->withProperties([
                        'organization_id' => $event->organization_id,
                        'event_id' => $event->id,
                        'scope' => $scope,
                        'questions' => count($saved),
                        'removed' => count($removed),
                        'answers_cleared' => $answers,
                    ])
                    ->log('extra_fields_saved');

                return $saved;
            });

            ExtraFields::discard($event, $paths);

            return $saved;
        });
    }

    /**
     * Ajustes de un campo fijo: se crea su fila la primera vez que se guardan.
     *
     * @param  array<string, mixed>  $item
     */
    private function saveFixed(Event $event, string $scope, ?ExtraFieldDefinition $row, array $item, int $position): void
    {
        $row ??= new ExtraFieldDefinition;
        $row->event_id = $event->id;
        $row->scope = $scope;
        $row->forceFill([
            'fixed_key' => $item['key'],
            'label' => null,
            'type' => $item['type'],
            'required' => $item['required'],
            'visible' => $item['visible'],
            'config' => null,
            'texts' => $item['texts'],
            'position' => $position,
        ])->save();
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array{key: ?string, id: ?string, label: ?string, type: string, required: bool, visible: bool, config: ?array<string, mixed>, texts: ?array<string, array<string, string>>}>
     *
     * @throws ValidationException
     */
    private function validated(Event $event, string $scope, array $items): array
    {
        $items = array_values($items);
        $rules = [
            'scope' => ['required', 'in:'.implode(',', ExtraFieldDefinition::SCOPES)],
            'questions' => ['array', 'max:'.(ExtraFields::MAX + count(FormFields::fixedKeys($scope)))],
            'questions.*' => ['array'],
        ];
        $attributes = [
            'questions' => __('form_questions.questions'),
            'questions.*.label' => __('form_questions.label'),
            'questions.*.type' => __('form_questions.type'),
            'questions.*.config.min' => __('form_questions.min'),
            'questions.*.config.max' => __('form_questions.max'),
            'questions.*.config.options' => __('form_questions.options'),
            'questions.*.config.options.*.label' => __('form_questions.option'),
        ];
        $fixedKeys = FormFields::fixedKeys($scope);
        $seenFixed = [];

        foreach ($items as $index => $item) {
            $key = is_array($item) && is_string($item['key'] ?? null) ? $item['key'] : null;

            // Un identificador de campo fijo de otro módulo o repetido no es una pregunta: se rechaza.
            if ($key !== null && (! in_array($key, $fixedKeys, true) || isset($seenFixed[$key]))) {
                throw ValidationException::withMessages(["questions.{$index}.key" => __('form_questions.errors.field_invalid')]);
            }

            if ($key !== null) {
                $seenFixed[$key] = true;
            }

            $rules["questions.{$index}.key"] = ['nullable', 'string', 'max:40'];
            $rules["questions.{$index}.labels"] = ['nullable', 'array'];
            $rules["questions.{$index}.labels.*"] = ['nullable', 'string', 'max:120'];
            $rules["questions.{$index}.helps"] = ['nullable', 'array'];
            $rules["questions.{$index}.helps.*"] = ['nullable', 'string', 'max:500'];
            $rules["questions.{$index}.required"] = ['nullable', 'boolean'];
            $rules["questions.{$index}.visible"] = ['nullable', 'boolean'];

            if ($key !== null) {
                continue;
            }

            $rules["questions.{$index}.id"] = ['nullable', 'string', 'uuid'];
            $rules["questions.{$index}.label"] = ['required', 'string', 'max:120'];
            $rules["questions.{$index}.type"] = ['required', 'string', 'in:'.implode(',', ExtraFieldDefinition::TYPES)];
            $rules["questions.{$index}.config"] = ['nullable', 'array'];
            $rules["questions.{$index}.config.min"] = ['nullable', 'numeric'];
            $rules["questions.{$index}.config.max"] = ['nullable', 'numeric'];
            $rules["questions.{$index}.config.options"] = ['nullable', 'array', 'max:'.FormDefinitionRules::MAX_OPTIONS];
            $rules["questions.{$index}.config.options.*"] = ['array'];
            $rules["questions.{$index}.config.options.*.value"] = ['nullable', 'string', 'max:64'];
            $rules["questions.{$index}.config.options.*.label"] = ['required', 'string', 'max:200'];
        }

        if (count(array_filter($items, static fn (mixed $item): bool => is_array($item) && ! is_string($item['key'] ?? null))) > ExtraFields::MAX) {
            throw ValidationException::withMessages(['questions' => __('form_questions.errors.too_many', ['max' => ExtraFields::MAX])]);
        }

        $items = array_map(static function (mixed $item): mixed {
            if (is_array($item) && is_string($item['label'] ?? null)) {
                $item['label'] = trim($item['label']);
            }

            return $item;
        }, $items);

        $validated = Validator::make(['scope' => $scope, 'questions' => $items], $rules, [], $attributes)->validate();

        $result = [];

        foreach ($validated['questions'] ?? [] as $index => $item) {
            $key = is_string($item['key'] ?? null) ? $item['key'] : null;

            if ($key !== null) {
                $result[] = $this->fixedItem($event, $scope, $key, $item);

                continue;
            }

            $result[] = [
                'key' => null,
                'id' => is_string($item['id'] ?? null) && Str::isUuid($item['id']) ? $item['id'] : null,
                'label' => $item['label'],
                'type' => $item['type'],
                'required' => filter_var($item['required'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'visible' => ! array_key_exists('visible', $item) || $item['visible'] === null || filter_var($item['visible'], FILTER_VALIDATE_BOOLEAN),
                'config' => $this->config($item, $index),
                'texts' => $this->texts($event, $item, null),
            ];
        }

        return $result;
    }

    /**
     * Ajustes de un campo fijo con las reglas de su clase: el nombre se muestra y se exige siempre; el orden nunca es obligatorio.
     *
     * @param  array<string, mixed>  $item
     * @return array{key: ?string, id: ?string, label: ?string, type: string, required: bool, visible: bool, config: ?array<string, mixed>, texts: ?array<string, array<string, string>>}
     */
    private function fixedItem(Event $event, string $scope, string $key, array $item): array
    {
        $locked = $key === FormFields::LOCKED_KEY;
        $type = FormFields::spec($scope, $key)['type'];

        return [
            'key' => $key,
            'id' => null,
            'label' => null,
            'type' => $type,
            'required' => $locked || ($key !== FormFields::NEVER_REQUIRED_KEY && filter_var($item['required'] ?? false, FILTER_VALIDATE_BOOLEAN)),
            'visible' => $locked || ! array_key_exists('visible', $item) || $item['visible'] === null || filter_var($item['visible'], FILTER_VALIDATE_BOOLEAN),
            'config' => null,
            'texts' => $this->texts($event, $item, [$scope, $key]),
        ];
    }

    /**
     * Etiquetas y ayudas por idioma del evento. De una pregunta propia, la etiqueta del idioma base va en `label` y aquí solo
     * las de los demás idiomas; de un campo fijo no se guarda el texto igual al de siempre (el campo sigue al idioma).
     *
     * @param  array<string, mixed>  $item
     * @param  array{0: string, 1: string}|null  $fixed  módulo y clave del campo fijo
     * @return array<string, array<string, string>>|null
     */
    private function texts(Event $event, array $item, ?array $fixed): ?array
    {
        $locales = $event->offeredLocales();
        $texts = ['label' => [], 'help' => []];

        foreach (is_array($item['labels'] ?? null) ? $item['labels'] : [] as $locale => $text) {
            if (! in_array($locale, $locales, true) || ! is_string($text) || trim($text) === '') {
                continue;
            }

            $text = trim($text);

            // Pregunta propia: el idioma base va en `label`. Campo fijo: el texto de siempre no es un cambio.
            if ($fixed === null && $locale === $event->default_locale) {
                continue;
            }

            if ($fixed !== null && $text === FormFields::defaultLabel($fixed[0], FormFields::spec($fixed[0], $fixed[1])['label'], $locale)) {
                continue;
            }

            $texts['label'][$locale] = $text;
        }

        foreach (is_array($item['helps'] ?? null) ? $item['helps'] : [] as $locale => $text) {
            if (! in_array($locale, $locales, true) || ! is_string($text) || trim($text) === '') {
                continue;
            }

            $text = trim($text);

            if ($fixed !== null && $text === FormFields::defaultHelp($fixed[0], FormFields::spec($fixed[0], $fixed[1])['help'] ?? '', $locale)) {
                continue;
            }

            $texts['help'][$locale] = $text;
        }

        $texts = array_filter($texts, static fn (array $values): bool => $values !== []);

        return $texts === [] ? null : $texts;
    }

    /**
     * La configuración que le corresponde al tipo (y solo esa): mínimo y máximo de un número, opciones de una elección.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     *
     * @throws ValidationException
     */
    private function config(array $item, int $index): ?array
    {
        $config = is_array($item['config'] ?? null) ? $item['config'] : [];

        if ($item['type'] === ExtraFieldDefinition::TYPE_NUMBER) {
            $min = is_numeric($config['min'] ?? null) ? $config['min'] + 0 : null;
            $max = is_numeric($config['max'] ?? null) ? $config['max'] + 0 : null;

            if ($min !== null && $max !== null && $min > $max) {
                throw ValidationException::withMessages(["questions.{$index}.config.max" => __('form_questions.errors.min_over_max')]);
            }

            return $min === null && $max === null ? null : array_filter(['min' => $min, 'max' => $max], static fn (mixed $value): bool => $value !== null);
        }

        if ($item['type'] !== ExtraFieldDefinition::TYPE_SINGLE_CHOICE && $item['type'] !== ExtraFieldDefinition::TYPE_MULTIPLE_CHOICE) {
            return null;
        }

        $options = [];
        $seen = [];

        foreach (is_array($config['options'] ?? null) ? array_values($config['options']) : [] as $option) {
            $value = is_string($option['value'] ?? null) && $option['value'] !== '' && ! isset($seen[$option['value']]) ? $option['value'] : 'o_'.Str::lower(Str::random(10));
            $seen[$value] = true;
            $options[] = ['value' => $value, 'label' => trim((string) $option['label'])];
        }

        if ($options === []) {
            throw ValidationException::withMessages(["questions.{$index}.config.options" => __('form_questions.errors.options_required')]);
        }

        return ['options' => $options];
    }

    /**
     * Pone al día las respuestas de los registros del evento y módulo con las preguntas ya guardadas: quita las de las
     * preguntas eliminadas o de tipo cambiado (`$cleared`, con sus archivos, que anota en `$paths`) y las opciones que ya
     * no existen en las preguntas de elección.
     *
     * @param  list<string>  $cleared  identificadores de preguntas cuyas respuestas se descartan
     * @param  list<ExtraFieldDefinition>  $saved  preguntas propias vigentes tras el guardado
     * @param  list<string>  $paths  (por referencia) archivos que quedan sin uso
     * @return int respuestas descartadas
     */
    private function reconcileAnswers(Event $event, string $scope, array $cleared, array $saved, array &$paths): int
    {
        $choices = [];

        foreach ($saved as $definition) {
            if ($definition->hasOptions()) {
                $choices[$definition->id] = $definition;
            }
        }

        if ($cleared === [] && $choices === []) {
            return 0;
        }

        $count = 0;

        foreach (ExtraFields::records($event, $scope) as $record) {
            $values = is_array($record->extra_fields) ? $record->extra_fields : [];
            $dropped = array_intersect_key($values, array_flip($cleared));
            $remaining = array_diff_key($values, $dropped);

            foreach ($choices as $id => $definition) {
                if (! array_key_exists($id, $remaining)) {
                    continue;
                }

                $valid = array_keys($definition->options());
                $kept = is_array($remaining[$id]) ? array_values(array_intersect($remaining[$id], $valid)) : (in_array($remaining[$id], $valid, true) ? $remaining[$id] : null);

                if ($kept === [] || $kept === null) {
                    unset($remaining[$id]);
                } else {
                    $remaining[$id] = $kept;
                }
            }

            if ($remaining === $values) {
                continue;
            }

            $count += count($values) - count($remaining);
            $paths = [...$paths, ...ExtraFields::paths($dropped)];
            $record->forceFill(['extra_fields' => $remaining === [] ? null : $remaining])->save();
        }

        return $count;
    }
}
