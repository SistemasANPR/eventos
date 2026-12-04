<?php

declare(strict_types=1);

namespace App\Filament\Resources\Events\Pages;

use App\Actions\Extras\SaveExtraFieldDefinitions;
use App\Filament\Resources\Events\EventResource;
use App\Filament\Support\ActionErrors;
use App\Filament\Support\FormFieldsEditor;
use App\Models\Event;
use App\Models\ExtraFieldDefinition;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Editor del formulario de hospedajes o de patrocinadores de un evento (plan 030, DA-8, F5): una página propia, no una
 * ventana, con la lista de TODAS las preguntas del formulario (los campos fijos del módulo y las que agregó el evento),
 * de cada una su etiqueta y ayuda por idioma, si es obligatoria, si se muestra y su lugar, y «Así se ve». Se llega desde
 * el botón «Editar formulario» de la lista del módulo. El evento sale de la ruta, así que uno de otra organización
 * responde 404; quién entra y quién guarda lo decide `ExtraFieldDefinitionPolicy` (`lodgings.manage` o `sponsors.manage`):
 * sin el permiso, 403. Delgada: la regla vive en `SaveExtraFieldDefinitions` y la pantalla en `FormFieldsEditor`.
 */
abstract class EditEventFormFields extends EditRecord
{
    protected static string $resource = EventResource::class;

    /** Módulo del formulario: `ExtraFieldDefinition::SCOPE_LODGING` o `SCOPE_SPONSOR`. */
    abstract protected function scope(): string;

    /** Ruta (sin el prefijo del recurso) de la lista del módulo, a la que se vuelve. */
    abstract protected function listRoute(): string;

    public function getTitle(): string|Htmlable
    {
        return __("form_questions.editor.title_{$this->scope()}");
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [
            EventResource::getUrl($this->listRoute(), ['record' => $this->event()]) => __("form_questions.editor.back_{$this->scope()}"),
            '' => __('form_questions.editor.breadcrumb'),
        ];
    }

    protected function authorizeAccess(): void
    {
        abort_unless(Gate::allows('manage', [ExtraFieldDefinition::class, $this->event(), $this->scope()]), 403);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(FormFieldsEditor::components($this->scope(), fn (): Event => $this->event()))->columns(1);
    }

    protected function fillForm(): void
    {
        $this->callHook('beforeFill');
        $this->form->fill(['fields' => FormFieldsEditor::state($this->event(), $this->scope())]);
        $this->callHook('afterFill');
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            // Guardar y volver arriba: la lista es larga y así no hay que bajar hasta el final.
            $this->getSaveFormAction()->formId('form'),
            Action::make('back')
                ->label(__("form_questions.editor.back_{$this->scope()}"))
                ->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray')
                ->url(fn (): string => EventResource::getUrl($this->listRoute(), ['record' => $this->event()])),
        ];
    }

    /** Guardar y volver van en la cabecera, no al final del formulario. */
    protected function getFormActions(): array
    {
        return [];
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return __('form_questions.editor.saved');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $event = $this->event();

        try {
            app(SaveExtraFieldDefinitions::class)->handle(
                ActionErrors::actor(),
                $event,
                $this->scope(),
                FormFieldsEditor::items($event, is_array($data['fields'] ?? null) ? $data['fields'] : []),
            );
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(FormFieldsEditor::errors($event, $exception->errors()));
        }

        // El editor vuelve a mostrar lo guardado (las preguntas nuevas ya tienen su identificador).
        $this->form->fill(['fields' => FormFieldsEditor::state($event, $this->scope())]);

        return $record;
    }

    private function event(): Event
    {
        $record = $this->getRecord();

        return $record instanceof Event ? $record : throw new LogicException('El formulario necesita un evento.');
    }
}
