<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Models\Event;
use App\Models\ExtraFieldDefinition;
use App\Models\Lodging;
use App\Models\Sponsor;
use App\Support\Extras\ExtraFields;
use App\Support\Extras\FormFields;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;

/**
 * Preguntas del formulario de hospedajes y de patrocinadores (plan 030, DA-7): los campos que define el evento
 * (`ExtraFieldDefinition`) se agregan al formulario de cada registro, después de los campos fijos y en el orden de las
 * preguntas, un campo por pregunta según su tipo. Cada registro responde las suyas: el formulario de alta empieza vacío.
 * Las fotos y los PDF no se guardan en el disco del formulario: los sube la Action por su contenido. Al editar, un archivo
 * ya guardado se conserva si no se sube otro, y puede quitarse con su casilla.
 */
final class ExtraFieldsInput
{
    /**
     * Los campos del formulario del módulo, en el orden que definió el evento (plan 030, DA-8): cada campo fijo (que
     * arma la pantalla, por su clave) con la etiqueta, la ayuda y la obligatoriedad de sus ajustes, y cada pregunta propia
     * según su tipo. Los campos ocultos no salen. Las fotos y los PDF los exige la Action, no el formulario.
     *
     * @param  array<string, Component|list<Component>>  $fixed  los campos fijos de la pantalla, por clave (`FormFields::fixedKeys`); si un campo trae otros con él (la casilla de quitar el logotipo), el primero es el campo y los demás lo acompañan
     * @return list<Component>
     */
    public static function arrange(Event $event, string $scope, array $fixed): array
    {
        $components = [];

        foreach (FormFields::resolve($event, $scope) as $field) {
            if (! $field['visible']) {
                continue;
            }

            if ($field['kind'] === 'custom') {
                array_push($components, ...self::customComponents($field));

                continue;
            }

            $entry = $fixed[$field['key']] ?? null;
            $parts = is_array($entry) ? array_values($entry) : ($entry === null ? [] : [$entry]);
            $component = $parts[0] ?? null;

            if (! $component instanceof Component) {
                continue;
            }

            if ($component instanceof Field) {
                $component->label($field['label']);

                if ($field['help'] !== null) {
                    $component->helperText($field['help']);
                }

                if ($field['required'] && ! $component instanceof FileUpload) {
                    $component->required();
                }
            }

            array_push($components, ...$parts);
        }

        return $components;
    }

    /**
     * Los campos de una pregunta propia (uno, y la casilla de quitar el archivo en las de foto o PDF).
     *
     * @param  array{id: ?string, label: string, help: ?string, required: bool, definition: ?ExtraFieldDefinition}  $field
     * @return list<CheckboxList|DatePicker|FileUpload|Select|Textarea|TextInput|Toggle>
     */
    private static function customComponents(array $field): array
    {
        $definition = $field['definition'];

        if (! $definition instanceof ExtraFieldDefinition) {
            return [];
        }

        $id = $definition->id;
        $name = "extra_fields.{$id}";
        $components = [];

        if ($definition->isFile()) {
            $isPhoto = $definition->type === ExtraFieldDefinition::TYPE_PHOTO;
            $help = $field['help'];
            // No se guarda en el disco del formulario: la sube la Action, que decide por el contenido.
            $upload = FileUpload::make($name)
                ->label($field['label'])
                ->helperText(fn (?Model $record): string => self::hasFile($record, $id)
                    ? __('form_questions.file_current')
                    : ($help ?? __($isPhoto ? 'form_questions.photo_help' : 'form_questions.file_help')))
                ->maxSize(2 * 1024)
                ->storeFiles(false);
            $components[] = $isPhoto
                ? $upload->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                : $upload->acceptedFileTypes(['application/pdf']);
            $components[] = Toggle::make("extra_remove.{$id}")
                ->label(__('form_questions.remove_file', ['label' => $field['label']]))
                ->visible(fn (?Model $record): bool => self::hasFile($record, $id) && ! $definition->required);

            return $components;
        }

        $input = match ($definition->type) {
            ExtraFieldDefinition::TYPE_LONG_TEXT => Textarea::make($name)->rows(3)->maxLength(ExtraFields::MAX_LONG_TEXT),
            ExtraFieldDefinition::TYPE_NUMBER => TextInput::make($name)->numeric()
                ->minValue(is_numeric($definition->config['min'] ?? null) ? $definition->config['min'] : null)
                ->maxValue(is_numeric($definition->config['max'] ?? null) ? $definition->config['max'] : null),
            ExtraFieldDefinition::TYPE_DATE => DatePicker::make($name),
            ExtraFieldDefinition::TYPE_CHECKBOX => Toggle::make($name)->accepted($definition->required),
            ExtraFieldDefinition::TYPE_SINGLE_CHOICE => Select::make($name)->options($definition->options())->native(false),
            ExtraFieldDefinition::TYPE_MULTIPLE_CHOICE => CheckboxList::make($name)->options($definition->options()),
            // Calificación: lista con las estrellas y su número en texto, para que se lea igual con lector de pantalla.
            ExtraFieldDefinition::TYPE_RATING => Select::make($name)->options(self::ratingOptions())->native(false),
            default => TextInput::make($name)->maxLength(ExtraFields::MAX_SHORT_TEXT),
        };
        $input->label($field['label']);

        if ($field['help'] !== null) {
            $input->helperText($field['help']);
        }

        // La casilla obligatoria se exige con `accepted`; las demás, con `required`. Los archivos los exige la Action.
        if ($definition->required && $definition->type !== ExtraFieldDefinition::TYPE_CHECKBOX) {
            $input->required();
        }

        $components[] = $input;

        return $components;
    }

    /**
     * Respuestas guardadas, como estado inicial del formulario al editar (solo en la edición: el alta empieza vacía).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function fill(Model $record): array
    {
        return ['extra_fields' => ExtraFields::fill($record instanceof Lodging || $record instanceof Sponsor ? $record->extra_fields : null)];
    }

    /**
     * Estado del formulario → entrada de la Action: mapa pregunta => valor o archivo subido (temporal), y los archivos que
     * se quitan. Sin preguntas en el formulario no se envía nada y las respuestas guardadas no cambian.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function input(array $data): array
    {
        $raw = $data['extra_fields'] ?? null;
        $remove = $data['extra_remove'] ?? [];
        unset($data['extra_fields'], $data['extra_remove']);

        if (! is_array($raw)) {
            return $data;
        }

        $answers = [];

        foreach ($raw as $id => $value) {
            // Un campo de archivo trae una lista con el archivo temporal; una elección múltiple, una lista de valores.
            if (is_array($value) && collect($value)->contains(fn (mixed $item): bool => $item instanceof UploadedFile)) {
                $value = collect($value)->first(fn (mixed $item): bool => $item instanceof UploadedFile);
            }

            $answers[(string) $id] = $value;
        }

        $data['extra_fields'] = $answers;
        $data['extra_remove'] = is_array($remove) ? array_keys(array_filter($remove, static fn (mixed $on): bool => $on === true)) : [];

        return $data;
    }

    /**
     * Opciones de una calificación: de 1 a 5, cada una con sus estrellas y su número en texto.
     *
     * @return array<int, string>
     */
    public static function ratingOptions(): array
    {
        $options = [];

        foreach (range(1, 5) as $rating) {
            $options[$rating] = __('form_questions.rating_option', ['stars' => ExtraFields::stars($rating), 'n' => $rating]);
        }

        return $options;
    }

    private static function hasFile(?Model $record, string $id): bool
    {
        $values = $record instanceof Lodging || $record instanceof Sponsor ? $record->extra_fields : null;

        return is_array($values) && is_array($values[$id] ?? null);
    }
}
