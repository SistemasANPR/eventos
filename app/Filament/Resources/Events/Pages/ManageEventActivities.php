<?php

declare(strict_types=1);

namespace App\Filament\Resources\Events\Pages;

use App\Actions\Program\CreateActivity;
use App\Actions\Program\CreateRoom;
use App\Actions\Program\DeleteActivity;
use App\Actions\Program\SetActivityPublication;
use App\Actions\Program\UpdateActivity;
use App\Enums\ProgramCategoryKind;
use App\Enums\RoomKind;
use App\Exceptions\Domain\ActivityRoomConflict;
use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Events\ProgramCategoryShortcuts;
use App\Filament\Resources\Submissions\SubmissionResource;
use App\Filament\Support\ActionErrors;
use App\Livewire\Program\EventAgenda;
use App\Models\ActivityContact;
use App\Models\Event;
use App\Models\EventActivity;
use App\Models\Room;
use App\Models\Speaker;
use App\Support\Events\EventTime;
use App\Support\Files\MediaDisk;
use App\Support\Files\MediaThumbnail;
use App\Support\Program\ActivityWrites;
use App\Support\Program\Agenda\AgendaClash;
use App\Support\Program\Agenda\AgendaClashType;
use App\Support\Program\Agenda\BuildsAgenda;
use App\Support\Program\ExternalDetails;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRelatedRecords;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Image;
use Filament\Schemas\Components\Livewire as LivewireComponent;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use LogicException;

/**
 * Actividades del programa del evento (plan 021, F3): lista, alta, edición, publicación y
 * eliminación. El evento sale de la ruta, así que un evento de otra organización responde 404. Quién
 * entra y quién cambia lo deciden `EventActivityPolicy` (`activities.manage`; eliminar,
 * `activities.delete`). Delgado: las reglas viven en las Actions. Fecha y hora son las LOCALES del
 * evento (DA-12); una actividad sin ellas muestra «Sin programar». Las imágenes se previsualizan con
 * una miniatura incrustada hecha en el servidor (`MediaThumbnail`, igual que la foto del ponente): el
 * disco es privado y la ruta pública solo sirve lo publicado, así que el panel no depende de ella.
 */
class ManageEventActivities extends ManageRelatedRecords
{
    protected static string $resource = EventResource::class;

    protected static string $relationship = 'activities';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    /**
     * Vista de la pantalla (plan 031, DA-1): `lista` (por defecto) o `agenda`. Vive en la dirección (`?vista=agenda`), así que se
     * recuerda y se puede compartir; cualquier otro valor, o la agenda para quien no puede gestionar actividades, cae en la lista.
     */
    #[Url(as: 'vista', except: 'lista')]
    public string $vista = 'lista';

    /**
     * Choques de las actividades del evento, pedidos una sola vez por petición (plan 031, CA-031-20).
     *
     * @var array<string, list<AgendaClash>>|null
     */
    private ?array $clashIndex = null;

    public static function getNavigationLabel(): string
    {
        return __('program.activities.navigation');
    }

    /** La sección se llama como su entrada de menú, no «Administrar Actividades Evento». */
    public function getTitle(): string
    {
        return static::getNavigationLabel();
    }

    /** La miga de pan usa el mismo nombre traducido, no el de la relación en inglés (DT-61). */
    public function getBreadcrumb(): string
    {
        return static::getNavigationLabel();
    }

    /**
     * Con la agenda, el contenido es el componente de la cuadrícula en vez de la tabla; con la lista, el de siempre.
     * La agenda exige poder gestionar actividades (la misma Policy que la página): quien no puede, ve la lista.
     */
    #[Unexposed]
    public function content(Schema $schema): Schema
    {
        if (! $this->isAgendaView()) {
            return parent::content($schema);
        }

        return $schema->components([
            LivewireComponent::make(EventAgenda::class, fn (): array => ['eventId' => $this->event()->id]),
        ]);
    }

    private function isAgendaView(): bool
    {
        return $this->vista === 'agenda' && Gate::allows('create', [EventActivity::class, $this->event()]);
    }

    public function table(Table $table): Table
    {
        $event = $this->event();

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['submission', 'categories', 'speakers', 'room', 'contacts']))
            ->columns([
                ImageColumn::make('thumbnail')
                    ->label(__('program.activities.columns.image'))
                    ->state(fn (EventActivity $record): ?string => self::mediaUrl($record, $record->image_path !== null ? 'image' : 'icon'))
                    ->square()
                    ->imageSize(40),
                TextColumn::make('title')
                    ->label(__('program.activities.columns.title'))
                    ->weight('medium')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('starts_on')
                    ->label(__('program.activities.columns.date'))
                    ->state(fn (EventActivity $record): string => self::dateLabel($record))
                    ->badge(fn (EventActivity $record): bool => ! $record->isScheduled())
                    ->color(fn (EventActivity $record): string => $record->isScheduled() ? 'gray' : 'warning')
                    ->sortable(),
                TextColumn::make('starts_at')
                    ->label(__('program.activities.columns.time').' ('.$event->timezone.')')
                    ->state(fn (EventActivity $record): string => self::timeLabel($record, $event))
                    ->sortable(),
                TextColumn::make('room.name')
                    ->label(__('program.activities.columns.room'))
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('quota')
                    ->label(__('program.activities.columns.quota'))
                    ->placeholder('—')
                    ->toggleable(),
                // Sin `toggleable()`: una actividad que choca no se oculta por error del selector de columnas (CA-031-20).
                TextColumn::make('clashes')
                    ->label(__('program.activities.columns.clashes'))
                    ->state(fn (EventActivity $record): array => array_keys($this->clashBadges($record)))
                    ->badge()
                    ->color(fn (string $state, EventActivity $record): string => $this->clashBadges($record)[$state] ?? 'gray')
                    ->listWithLineBreaks()
                    ->wrap(),
                TextColumn::make('categories.name')
                    ->label(__('program.activities.columns.categories'))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('speakers')
                    ->label(__('program.activities.columns.speakers'))
                    ->state(fn (EventActivity $record): array => $record->speakers->map(fn (Speaker $speaker): string => $speaker->full_name)->all())
                    ->listWithLineBreaks()
                    ->limitList(3)
                    ->toggleable(),
                IconColumn::make('is_published')
                    ->label(__('program.activities.columns.published'))
                    ->boolean(),
                TextColumn::make('hidden_by_reversal_at')
                    ->label('')
                    ->state(fn (EventActivity $record): ?string => $record->hidden_by_reversal_at === null ? null : __('program.activities.hidden_by_reversal'))
                    ->badge()
                    ->color('danger'),
                TextColumn::make('submission.title')
                    ->label(__('program.activities.columns.origin'))
                    ->state(fn (EventActivity $record): ?string => self::originTitle($record))
                    ->url(fn (EventActivity $record): ?string => self::originTitle($record) === null || $record->submission === null
                        ? null
                        : SubmissionResource::getUrl('view', ['event' => $record->event_id, 'record' => $record->submission]))
                    ->limit(40),
            ])
            ->groups([$this->dayGroup()])
            ->defaultGroup('starts_on')
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('starts_on')->orderBy('starts_at')->orderBy('ends_at')->orderBy('title'))
            ->filters([
                SelectFilter::make('category')
                    ->label(__('program.activities.filters.category'))
                    ->options(fn (): array => $event->activityCategories()->orderBy('position')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => $this->filterByCategory($query, $data['value'] ?? null)),
                TernaryFilter::make('is_published')
                    ->label(__('program.activities.filters.published'))
                    ->trueLabel(__('program.activities.filters.published_yes'))
                    ->falseLabel(__('program.activities.filters.published_no')),
                TernaryFilter::make('schedule')
                    ->label(__('program.activities.filters.schedule'))
                    ->trueLabel(__('program.activities.filters.scheduled'))
                    ->falseLabel(__('program.activities.filters.unscheduled'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('starts_on'),
                        false: fn (Builder $query): Builder => $query->whereNull('starts_on'),
                        blank: fn (Builder $query): Builder => $query,
                    ),
            ])
            // El orden y la búsqueda se recuerdan al ir a la agenda y volver (DT-69). Los filtros no: el de categoría es de un evento y se arrastraría a otro.
            ->persistSortInSession()
            ->persistSearchInSession()
            ->paginationPageOptions([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->recordActions([$this->editAction(), $this->publicationAction(), $this->deleteAction()])
            ->emptyStateHeading(__('program.activities.empty_heading'))
            ->emptyStateDescription(__('program.activities.empty_description'));
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            $this->viewAction('viewList', 'list'),
            $this->viewAction('viewAgenda', 'agenda'),
            ProgramCategoryShortcuts::button($this->event(), ProgramCategoryKind::Activity),
            $this->roomsAction(),
            $this->createAction(),
        ];
    }

    /** Enlace para cambiar de vista: solo cambia `vista` en la dirección; la agenda se ofrece a quien puede gestionar actividades. */
    private function viewAction(string $name, string $view): Action
    {
        $active = ($this->isAgendaView() ? 'agenda' : 'list') === $view;

        return Action::make($name)
            ->label(__("program.activities.views.{$view}"))
            ->icon($view === 'agenda' ? Heroicon::OutlinedCalendarDays : Heroicon::OutlinedListBullet)
            ->color($active ? 'primary' : 'gray')
            ->outlined(! $active)
            // `wire:navigate` cambia de vista sin recargar la página completa (DT-69).
            ->extraAttributes($active ? ['aria-current' => 'page', 'wire:navigate' => true] : ['wire:navigate' => true])
            ->url(fn (): string => EventResource::getUrl('activities', ['record' => $this->event(), ...($view === 'agenda' ? ['vista' => 'agenda'] : [])]))
            ->visible(fn (): bool => $view !== 'agenda' || Gate::allows('create', [EventActivity::class, $this->event()]));
    }

    /** Lleva a la lista de salas del evento (con su conteo); solo presenta, la Policy decide quién entra. */
    private function roomsAction(): Action
    {
        $event = $this->event();

        return Action::make('rooms')
            ->label(__('program.rooms.button'))
            ->icon(Heroicon::OutlinedBuildingOffice2)
            ->color('gray')
            ->outlined()
            ->badge(fn (): int => Room::query()->where('event_id', $event->id)->count())
            ->url(fn (): string => EventResource::getUrl('rooms', ['record' => $event]))
            ->visible(fn (): bool => Gate::allows('viewAny', Room::class));
    }

    private function createAction(): Action
    {
        return Action::make('createActivity')
            ->label(__('program.activities.actions.create'))
            ->icon(Heroicon::OutlinedPlus)
            ->slideOver()
            ->schema(fn (): array => $this->fields(null))
            ->visible(fn (): bool => Gate::allows('create', [EventActivity::class, $this->event()]))
            ->action(fn (array $data, Schema $schema) => $this->run(
                fn () => app(CreateActivity::class)->handle(ActionErrors::actor(), $this->event(), $this->payload($data)),
                __('program.activities.messages.saved'),
                $data,
                $schema,
            ));
    }

    private function editAction(): Action
    {
        return Action::make('editActivity')
            ->label(__('program.activities.actions.edit'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->slideOver()
            ->schema(fn (Model $record): array => $this->fields($this->activity($record)))
            ->fillForm(fn (Model $record): array => $this->formState($this->activity($record)))
            ->visible(fn (Model $record): bool => Gate::allows('update', $record))
            ->action(fn (Model $record, array $data, Schema $schema) => $this->run(
                fn () => app(UpdateActivity::class)->handle(ActionErrors::actor(), $this->activity($record), $this->payload($data)),
                __('program.activities.messages.saved'),
                $data,
                $schema,
            ));
    }

    private function publicationAction(): Action
    {
        return Action::make('togglePublication')
            ->label(fn (Model $record): string => __($this->activity($record)->is_published ? 'program.activities.actions.unpublish' : 'program.activities.actions.publish'))
            ->icon(fn (Model $record): Heroicon => $this->activity($record)->is_published ? Heroicon::OutlinedEyeSlash : Heroicon::OutlinedGlobeAlt)
            ->visible(fn (Model $record): bool => Gate::allows('update', $record))
            ->action(function (Model $record): void {
                $activity = $this->activity($record);
                $publish = ! $activity->is_published;

                app(SetActivityPublication::class)->handle(ActionErrors::actor(), $activity, $publish);

                Notification::make()
                    ->title(__($publish ? 'program.activities.messages.published' : 'program.activities.messages.unpublished'))
                    ->success()
                    ->send();
            });
    }

    private function deleteAction(): Action
    {
        return Action::make('deleteActivity')
            ->label(__('program.activities.actions.delete'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription(__('program.activities.actions.delete_confirm'))
            ->visible(fn (Model $record): bool => Gate::allows('delete', $record))
            ->action(function (Model $record): void {
                app(DeleteActivity::class)->handle(ActionErrors::actor(), $this->activity($record));

                Notification::make()->title(__('program.activities.messages.deleted'))->success()->send();
            });
    }

    /**
     * Campos del alta y la edición. En la edición muestran el archivo actual (por la ruta autenticada)
     * y dejan quitarlo; un archivo nuevo lo reemplaza. Fecha y hora siempre obligatorias (DA-4).
     *
     * @return list<mixed>
     */
    private function fields(?EventActivity $activity): array
    {
        return [
            TextInput::make('title')
                ->label(__('program.activities.form.title'))
                ->required()
                ->maxLength(200),
            Text::make(fn (): string => __('program.activities.form.unscheduled_help'))
                ->visible($activity !== null && ! $activity->isScheduled()),
            Text::make(__('program.activities.timezone_hint', ['timezone' => $this->event()->timezone])),
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                DatePicker::make('starts_on')->label(__('program.activities.form.starts_on'))->required()->format('Y-m-d'),
                DatePicker::make('ends_on')->label(__('program.activities.form.ends_on'))->required()->format('Y-m-d'),
                TimePicker::make('starts_at')->label(__('program.activities.form.starts_at'))->required()->seconds(false)->displayFormat($this->event()->time_format->displayTime()),
                TimePicker::make('ends_at')->label(__('program.activities.form.ends_at'))->required()->seconds(false)->displayFormat($this->event()->time_format->displayTime()),
            ]),
            Select::make('room_id')
                ->label(__('program.activities.form.room'))
                ->placeholder(__('program.activities.form.room_none'))
                ->options(fn (): array => $this->placeOptions())
                ->createOptionForm(fn (): ?array => Gate::allows('create', [Room::class, $this->event()])
                    ? [
                        TextInput::make('name')->label(__('program.rooms.name'))->required()->maxLength(100),
                        Select::make('kind')
                            ->label(__('program.rooms.kind'))
                            ->options(collect(RoomKind::cases())->mapWithKeys(fn (RoomKind $kind): array => [$kind->value => __('program.rooms.kinds.'.$kind->value)])->all())
                            ->default(RoomKind::Room->value)
                            ->selectablePlaceholder(false)
                            ->required(),
                    ]
                    : null)
                ->createOptionModalHeading(__('program.rooms.create'))
                ->createOptionUsing(fn (array $data): string => $this->createPlace($data))
                ->live(),
            ...$this->externalFields(),
            Toggle::make('has_quota')
                ->label(__('program.activities.form.has_quota'))
                ->live(),
            TextInput::make('quota')
                ->label(__('program.activities.form.quota'))
                ->helperText(__('program.activities.form.quota_help'))
                ->numeric()
                ->integer()
                ->minValue(1)
                ->maxValue(ActivityWrites::MAX_QUOTA)
                ->required(fn (Get $get): bool => (bool) $get('has_quota'))
                ->visible(fn (Get $get): bool => (bool) $get('has_quota')),
            ...$this->fileFields($activity, 'icon', 256),
            ...$this->fileFields($activity, 'image', 5120),
            TextInput::make('summary')
                ->label(__('program.activities.form.summary'))
                ->maxLength(200),
            RichEditor::make('description')
                ->label(__('program.activities.form.description'))
                ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']]),
            Select::make('speaker_ids')
                ->label(__('program.activities.form.speakers'))
                ->multiple()
                ->preload()
                ->searchable()
                ->options(fn (): array => $this->speakerOptions()),
            ProgramCategoryShortcuts::withInlineCreate(
                Select::make('category_ids')
                    ->label(__('program.activities.form.categories'))
                    ->multiple()
                    ->preload()
                    ->options(fn (): array => $this->event()->activityCategories()->orderBy('position')->pluck('name', 'id')->all()),
                $this->event(),
                ProgramCategoryKind::Activity,
            ),
            Toggle::make('is_published')
                ->label(__('program.activities.form.is_published'))
                ->default(true),
        ];
    }

    /**
     * Subida de un archivo (`icon` o `image`): el archivo llega sin guardar (`storeFiles(false)`) y la
     * Action lo valida por contenido y lo guarda. El tipo y el tope se repiten aquí solo para avisar antes.
     *
     * @return list<mixed>
     */
    private function fileFields(?EventActivity $activity, string $field, int $maxKilobytes): array
    {
        $path = $activity?->{"{$field}_path"};
        $fields = [];

        if ($activity !== null && is_string($path)) {
            $fields[] = Image::make(self::mediaUrl($activity, $field) ?? '', __("program.activities.form.{$field}").': '.__('program.activities.form.current_file'))
                ->imageHeight($field === 'icon' ? '3rem' : '8rem');
            $fields[] = Checkbox::make("remove_{$field}")->label(__("program.activities.form.remove_{$field}"));
        }

        $fields[] = FileUpload::make($field)
            ->label(__("program.activities.form.{$field}"))
            ->helperText(__("program.activities.form.{$field}_help"))
            ->disk(MediaDisk::name())
            ->visibility('private')
            ->storeFiles(false)
            ->image()
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->maxSize($maxKilobytes);

        return $fields;
    }

    /** @return array<string, mixed> */
    private function formState(EventActivity $activity): array
    {
        return [
            'title' => $activity->title,
            'starts_on' => $activity->starts_on?->toDateString(),
            'ends_on' => $activity->ends_on?->toDateString(),
            'starts_at' => $activity->starts_at === null ? null : substr($activity->starts_at, 0, 5),
            'ends_at' => $activity->ends_at === null ? null : substr($activity->ends_at, 0, 5),
            'room_id' => $activity->room_id,
            'meeting_point' => $activity->meeting_point,
            'has_transport' => $activity->transport_info !== null,
            'transport_info' => $activity->transport_info,
            'contacts' => $activity->contacts->map(fn (ActivityContact $contact): array => [
                'name' => $contact->name,
                'phone' => $contact->phone,
                'email' => $contact->email,
                'is_public' => $contact->is_public,
            ])->all(),
            'has_quota' => $activity->quota !== null,
            'quota' => $activity->quota,
            'summary' => $activity->summary,
            'description' => $activity->description,
            'category_ids' => $activity->categories->pluck('id')->all(),
            'speaker_ids' => $activity->speakers->pluck('id')->all(),
            'is_published' => $activity->is_published,
        ];
    }

    /**
     * Datos del formulario para la Action: solo archivos nuevos como archivos (una ruta enviada por el
     * cliente no se acepta) y sin valores vacíos de los campos opcionales de archivo.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function payload(array $data): array
    {
        // «Con cupo limitado» apagado deja la actividad sin cupo (plan 035, CA-035-21); el interruptor no es un dato de la Action.
        if (! ($data['has_quota'] ?? false)) {
            $data['quota'] = null;
        }

        unset($data['has_quota']);

        // Punto de reunión, transporte y responsables solo viajan con un lugar externo; con una sala o sin lugar no se envían
        // (la Action borra los que la actividad tuviera). «Incluye transporte» apagado deja la actividad sin transporte.
        if (! $this->isExternalPlace($data['room_id'] ?? null)) {
            unset($data['meeting_point'], $data['transport_info'], $data['contacts'], $data['has_transport']);
        } else {
            if (! ($data['has_transport'] ?? false)) {
                $data['transport_info'] = null;
            }

            $data['contacts'] = array_values($data['contacts'] ?? []);
            unset($data['has_transport']);
        }

        foreach (['icon', 'image'] as $field) {
            if (! ($data[$field] ?? null) instanceof UploadedFile) {
                unset($data[$field]);
            }
        }

        return $data;
    }

    /**
     * Ejecuta la Action de negocio. Un error de validación se pinta junto a su campo; los archivos
     * temporales de Livewire se borran al terminar, con éxito o sin él.
     *
     * @param  callable(): mixed  $operation
     * @param  array<string, mixed>  $data
     */
    private function run(callable $operation, string $successTitle, array $data, Schema $schema): void
    {
        try {
            $result = $operation();
        } catch (ActivityRoomConflict $conflict) {
            // La sala ocupada se muestra junto al selector y no se guarda nada (plan 031, CA-031-10).
            throw ActionErrors::forForm(ValidationException::withMessages(['room_id' => [$conflict->userMessage()]]), $schema->getStatePath());
        } catch (ValidationException $exception) {
            // Un error por ponente elegido se muestra junto al selector, que es un solo campo.
            $errors = [];

            foreach ($exception->errors() as $field => $messages) {
                $key = str_starts_with($field, 'speaker_ids.') ? 'speaker_ids' : $field;
                $errors[$key] = [...($errors[$key] ?? []), ...$messages];
            }

            throw ActionErrors::forForm(ValidationException::withMessages($errors), $schema->getStatePath());
        } finally {
            foreach (['icon', 'image'] as $field) {
                if (($data[$field] ?? null) instanceof TemporaryUploadedFile) {
                    $data[$field]->delete();
                }
            }
        }

        Notification::make()->title($successTitle)->success()->send();

        // Un ponente en dos actividades que se cruzan se guarda igual; se avisa para que lo revisen (CA-031-15).
        if ($result instanceof EventActivity && $result->quotaWarning !== null) {
            Notification::make()
                ->title(__('program.activities.messages.quota_over_capacity_title'))
                ->body(__('program.activities.quota_over_capacity', $result->quotaWarning))
                ->warning()
                ->persistent()
                ->send();
        }

        if ($result instanceof EventActivity && $result->scheduleWarnings !== []) {
            Notification::make()
                ->title(__('program.activities.messages.speaker_clash_title'))
                ->body(implode("\n", array_map(
                    fn (array $warning): string => __('program.activities.speaker_clash', ['speaker' => $warning['speaker'], 'activity' => $warning['activity']]),
                    $result->scheduleWarnings,
                )))
                ->warning()
                ->persistent()
                ->send();
        }
    }

    /**
     * @param  Builder<EventActivity>  $query
     * @return Builder<EventActivity>
     */
    private function filterByCategory(Builder $query, mixed $value): Builder
    {
        if (blank($value)) {
            return $query;
        }

        // Un valor que no sea una categoría de este evento no coincide con nada (y evita un identificador mal formado en la consulta).
        if (! is_string($value) || ! Str::isUuid($value)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas('categories', fn (Builder $categories): Builder => $categories
            ->where('activity_categories.event_id', $this->event()->id)
            ->whereKey($value));
    }

    /**
     * Agrupa la lista por día de inicio (plan 031, DA-12): una actividad de varios días queda bajo el
     * día en que empieza, y las que no tienen fecha forman el último grupo («Sin programar»; en
     * PostgreSQL los nulos van al final en orden ascendente). Dentro de cada día manda el orden por
     * defecto: hora de inicio, hora de fin y título.
     */
    private function dayGroup(): Group
    {
        return Group::make('starts_on')
            ->label(__('program.activities.group_by_day'))
            ->titlePrefixedWithLabel(false)
            ->getKeyFromRecordUsing(fn (EventActivity $record): ?string => $record->starts_on?->toDateString())
            ->getTitleFromRecordUsing(fn (EventActivity $record): string => self::dayHeading($record))
            ->scopeQueryByKeyUsing(fn (Builder $query, ?string $key): Builder => $key === null
                ? $query->whereNull('starts_on')
                : $query->whereDate('starts_on', $key));
    }

    private static function dayHeading(EventActivity $activity): string
    {
        return $activity->starts_on === null
            ? __('program.activities.unscheduled')
            : $activity->starts_on->locale(app()->getLocale())->isoFormat('dddd, LL');
    }

    private static function dateLabel(EventActivity $activity): string
    {
        if ($activity->starts_on === null || $activity->ends_on === null) {
            return __('program.activities.unscheduled');
        }

        $start = $activity->starts_on->locale(app()->getLocale())->isoFormat('ll');

        return $activity->starts_on->equalTo($activity->ends_on)
            ? $start
            : $start.' – '.$activity->ends_on->locale(app()->getLocale())->isoFormat('ll');
    }

    private static function timeLabel(EventActivity $activity, Event $event): string
    {
        if ($activity->starts_at === null || $activity->ends_at === null) {
            return '—';
        }

        $time = EventTime::for($event);

        return $time->localTime($activity->starts_at).' – '.$time->localTime($activity->ends_at);
    }

    /** Título de la propuesta de origen, solo si quien mira puede verla (`SubmissionPolicy`). */
    private static function originTitle(EventActivity $activity): ?string
    {
        $submission = $activity->submission;

        return $submission !== null && Gate::allows('view', $submission) ? $submission->title : null;
    }

    /** Miniatura incrustada del archivo de la actividad (como la del ponente); nula si no tiene ese archivo. */
    private static function mediaUrl(EventActivity $activity, string $type): ?string
    {
        return MediaThumbnail::dataUri($type === 'icon' ? $activity->icon_path : $activity->image_path, $type === 'icon' ? 96 : 160);
    }

    /**
     * Datos de una actividad en un lugar externo (plan 035, DA-4): aparecen solo cuando el lugar elegido es externo.
     * Punto de reunión, transporte con su detalle y hasta cinco responsables, cada uno con su marca «visible al
     * público» apagada por defecto y el recordatorio de que la persona debe haber dado su permiso (CA-035-33).
     *
     * @return list<mixed>
     */
    private function externalFields(): array
    {
        $external = fn (Get $get): bool => $this->isExternalPlace($get('room_id'));

        return [
            TextInput::make('meeting_point')
                ->label(__('program.activities.form.meeting_point'))
                ->helperText(__('program.activities.form.meeting_point_help'))
                ->maxLength(ExternalDetails::TEXT_LIMIT)
                ->visible($external),
            Toggle::make('has_transport')
                ->label(__('program.activities.form.has_transport'))
                ->live()
                ->visible($external),
            TextInput::make('transport_info')
                ->label(__('program.activities.form.transport_info'))
                ->helperText(__('program.activities.form.transport_info_help'))
                ->maxLength(ExternalDetails::TEXT_LIMIT)
                ->required(fn (Get $get): bool => (bool) $get('has_transport'))
                ->visible(fn (Get $get): bool => $external($get) && (bool) $get('has_transport')),
            Repeater::make('contacts')
                ->label(__('program.activities.form.contacts'))
                ->helperText(__('program.activities.form.contacts_help'))
                ->schema([
                    TextInput::make('name')->label(__('program.activities.form.contact_name'))->required()->maxLength(120),
                    TextInput::make('phone')->label(__('program.activities.form.contact_phone'))->tel()->maxLength(40),
                    TextInput::make('email')->label(__('program.activities.form.contact_email'))->email()->maxLength(254),
                    Toggle::make('is_public')
                        ->label(__('program.activities.form.contact_is_public'))
                        ->helperText(__('program.activities.form.contact_is_public_help'))
                        ->default(false),
                ])
                ->maxItems(ExternalDetails::MAX_CONTACTS)
                ->defaultItems(0)
                ->addActionLabel(__('program.activities.form.contacts_add'))
                ->visible($external),
        ];
    }

    /** Si el lugar elegido es externo; un valor ausente o que no es de este evento no lo es. */
    private function isExternalPlace(mixed $roomId): bool
    {
        return is_string($roomId)
            && Str::isUuid($roomId)
            && Room::query()->where('event_id', $this->event()->id)->whereKey($roomId)->value('kind') === RoomKind::External;
    }

    /**
     * Los lugares del evento para el selector, agrupados por tipo: salas y lugares externos (plan 035, DA-1).
     *
     * @return array<string, array<string, string>>
     */
    private function placeOptions(): array
    {
        $groups = [];

        foreach ($this->event()->rooms()->orderBy('position')->get() as $room) {
            $groups[__('program.rooms.kinds.'.$room->kind->value)][$room->id] = $room->name;
        }

        return $groups;
    }

    /**
     * Alta de un lugar desde el selector de la actividad (DT-59): la Action de lugares autoriza, valida y lo deja en
     * este evento y su organización. Un nombre repetido o inválido avisa y deja abierto el selector, sin crear nada.
     *
     * @param  array<string, mixed>  $data
     */
    private function createPlace(array $data): string
    {
        try {
            $room = app(CreateRoom::class)->handle(ActionErrors::actor(), $this->event(), $data);
        } catch (ValidationException $exception) {
            Notification::make()->title(__('program.rooms.failed'))->body(ActionErrors::summary($exception))->danger()->send();

            throw new Halt;
        }

        return (string) $room->getKey();
    }

    /** @return array<string, string> ponentes DEL EVENTO (id => nombre), por apellido */
    private function speakerOptions(): array
    {
        return $this->event()->speakers()
            ->orderBy('last_name')->orderBy('first_name')
            ->get()
            ->mapWithKeys(fn (Speaker $speaker): array => [$speaker->id => $speaker->full_name])
            ->all();
    }

    private function activity(Model $record): EventActivity
    {
        return $record instanceof EventActivity ? $record : throw new LogicException('La fila no es una actividad.');
    }

    /**
     * Las insignias de choque de una actividad: texto => color (sala ocupada, rojo; ponente repetido, ámbar). Los choques
     * de todo el evento se piden UNA vez por petición. Un fallo de `BuildsAgenda` se propaga: no se oculta como «sin choques».
     *
     * @return array<string, string>
     */
    private function clashBadges(EventActivity $activity): array
    {
        $this->clashIndex ??= app(BuildsAgenda::class)->clashes($this->event());

        $badges = [];

        foreach ($this->clashIndex[$activity->id] ?? [] as $clash) {
            $isRoom = $clash->type === AgendaClashType::Room;
            $text = $isRoom
                ? __('program.activities.clash.room', ['title' => $clash->withTitle])
                : __('program.activities.clash.speaker', ['speaker' => $clash->speaker ?? '', 'title' => $clash->withTitle]);

            $badges[$text] = $isRoom ? 'danger' : 'warning';
        }

        return $badges;
    }

    private function event(): Event
    {
        $owner = $this->getOwnerRecord();

        return $owner instanceof Event ? $owner : throw new LogicException('Las actividades necesitan un evento.');
    }
}
