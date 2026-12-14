<?php

declare(strict_types=1);

namespace App\Filament\Resources\Events\Pages;

use App\Actions\Lodgings\CreateLodging;
use App\Actions\Lodgings\DeleteLodging;
use App\Actions\Lodgings\UpdateLodging;
use App\Filament\Resources\Events\EventResource;
use App\Filament\Support\ActionErrors;
use App\Filament\Support\ExtraFieldsInput;
use App\Models\Event;
use App\Models\ExtraFieldDefinition;
use App\Models\Lodging;
use App\Models\LodgingImage;
use App\Support\Extras\ExtraFields;
use App\Support\Extras\FormFields;
use App\Support\Files\MediaThumbnail;
use App\Support\Lodgings\LodgingAmenities;
use App\Support\Lodgings\LodgingRules;
use App\Support\Tenancy\CurrentOrganization;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRelatedRecords;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Hospedaje del evento (plan 030, F2): lista, alta, edición y eliminación. El evento sale de la ruta, así que
 * uno de otra organización responde 404. Quién entra y quién cambia lo decide `LodgingPolicy`
 * (`lodgings.manage`; eliminar, `lodgings.delete`). Delgado: las reglas viven en las Actions.
 */
class ManageEventLodgings extends ManageRelatedRecords
{
    protected static string $resource = EventResource::class;

    protected static string $relationship = 'lodgings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    public static function getNavigationLabel(): string
    {
        return __('lodgings.navigation');
    }

    /** La sección se llama como su entrada de menú, no «Administrar Hospedajes Evento». */
    public function getTitle(): string
    {
        return static::getNavigationLabel();
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('images')->withCount('images'))
            ->columns([
                TextColumn::make('position')->label(__('lodgings.columns.position'))->sortable()->visible(fn (): bool => $this->shows('position')),
                // Miniatura de la primera imagen y cuántas tiene: el disco es privado, la miniatura va incrustada.
                ImageColumn::make('cover')
                    ->label(__('lodgings.columns.images'))
                    ->state(fn (Lodging $record): ?string => MediaThumbnail::dataUri($record->images->first()?->path))
                    ->imageSize(40)
                    ->visible(fn (): bool => $this->shows('images')),
                TextColumn::make('images_count')->label(__('lodgings.columns.images_count'))->badge()->toggleable(isToggledHiddenByDefault: true)->visible(fn (): bool => $this->shows('images')),
                TextColumn::make('name')->label(__('lodgings.columns.name'))->searchable()->weight('medium'),
                TextColumn::make('address')->label(__('lodgings.columns.address'))->toggleable()->visible(fn (): bool => $this->shows('address')),
                TextColumn::make('stars')->label(__('lodgings.columns.stars'))->formatStateUsing(fn (?int $state): ?string => $state === null ? null : ExtraFields::stars($state))->placeholder('—')->toggleable()->visible(fn (): bool => $this->shows('stars')),
                TextColumn::make('phone')->label(__('lodgings.columns.phone'))->toggleable(isToggledHiddenByDefault: true)->visible(fn (): bool => $this->shows('phone')),
                TextColumn::make('email')->label(__('lodgings.columns.email'))->toggleable(isToggledHiddenByDefault: true)->visible(fn (): bool => $this->shows('email')),
                TextColumn::make('rate')->label(__('lodgings.columns.rate'))->toggleable()->visible(fn (): bool => $this->shows('rate')),
                TextColumn::make('booking_url')->label(__('lodgings.columns.booking_url'))->url(fn (Lodging $record): ?string => $record->booking_url, shouldOpenInNewTab: true)->limit(40)->toggleable()->visible(fn (): bool => $this->shows('booking_url')),
            ])
            ->defaultSort('position')
            ->paginationPageOptions([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->recordActions([$this->editAction(), $this->deleteAction()])
            ->emptyStateHeading(__('lodgings.empty_heading'))
            ->emptyStateDescription(__('lodgings.empty_description'));
    }

    /** @return array<int, Action> */
    /** Botón «Editar página»: abre el editor de la landing de la página pública (plan 041). El editor vuelve a comprobar el permiso en el servidor. */
    private function pageAction(): Action
    {
        return Action::make('editPage')
            ->label(__('landings.pages.edit_page'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->outlined()
            ->url(fn (): string => EventResource::getUrl('page-landing', ['record' => $this->event(), 'page' => 'lodgings']))
            ->visible(fn (): bool => Gate::allows('viewLanding', $this->event()));
    }

    /** Botón «Ver página»: abre la página pública del directorio en una pestaña nueva. */
    private function viewPageAction(): Action
    {
        return Action::make('viewPage')
            ->label(__('landings.pages.view_page'))
            ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
            ->color('gray')
            ->outlined()
            ->url(fn (): string => route('events.lodgings.index', ['organization' => CurrentOrganization::get()->slug, 'event' => $this->event()->slug]), shouldOpenInNewTab: true);
    }

    protected function getHeaderActions(): array
    {
        return [$this->viewPageAction(), $this->pageAction(), $this->formAction(), $this->createAction()];
    }

    /**
     * Los campos del formulario, en el orden y con las etiquetas que definió el evento (plan 030, DA-8): los fijos de aquí
     * y las preguntas propias; los ocultos no salen.
     *
     * @return array<int, mixed>
     */
    private function components(): array
    {
        return ExtraFieldsInput::arrange($this->event(), ExtraFieldDefinition::SCOPE_LODGING, [
            'name' => TextInput::make('name')->label(__('lodgings.fields.name'))->required()->maxLength(160),
            'address' => TextInput::make('address')->label(__('lodgings.fields.address'))->maxLength(255),
            'description' => Textarea::make('description')->label(__('lodgings.fields.description'))->rows(3)->maxLength(2000),
            'booking_url' => TextInput::make('booking_url')->label(__('lodgings.fields.booking_url'))->helperText(__('lodgings.fields.booking_url_help'))->url()->maxLength(2048),
            'rate' => TextInput::make('rate')->label(__('lodgings.fields.rate'))->maxLength(160),
            // Plan 040, F2: logotipo, sitio web, teléfono, correo y categoría (estrellas).
            'logo' => [
                FileUpload::make('logo')
                    ->label(__('lodgings.fields.logo'))
                    ->helperText(__('lodgings.fields.logo_help'))
                    ->image()
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->maxSize(2 * 1024)
                    ->storeFiles(false),
                Toggle::make('remove_logo')
                    ->label(__('lodgings.fields.remove_logo'))
                    ->visible(fn (?Model $record): bool => $record instanceof Lodging && $record->logo_path !== null),
            ],
            'website_url' => TextInput::make('website_url')->label(__('lodgings.fields.website_url'))->helperText(__('lodgings.fields.website_url_help'))->url()->maxLength(2048),
            'phone' => TextInput::make('phone')->label(__('lodgings.fields.phone'))->tel()->maxLength(40),
            'email' => TextInput::make('email')->label(__('lodgings.fields.email'))->email()->maxLength(254),
            'stars' => Select::make('stars')->label(__('lodgings.fields.stars'))->helperText(__('lodgings.fields.stars_help'))->options(ExtraFieldsInput::ratingOptions())->native(false),
            // Las imágenes actuales se muestran con su miniatura y se marcan para quitarlas una a una.
            'images' => [
                // No se guardan en el disco del formulario: las sube `StoreProgramImage`, que decide por el contenido.
                FileUpload::make('images')
                    ->label(__('lodgings.fields.images'))
                    ->helperText(__('lodgings.fields.images_help', ['max' => LodgingRules::MAX_IMAGES]))
                    ->image()
                    ->multiple()
                    ->maxFiles(LodgingRules::MAX_IMAGES)
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->maxSize(2 * 1024)
                    ->storeFiles(false),
                CheckboxList::make('remove_images')
                    ->label(__('lodgings.fields.remove_images'))
                    ->options(fn (?Model $record): array => $record instanceof Lodging ? self::currentImages($record) : [])
                    ->allowHtml()
                    ->columns(5)
                    ->visible(fn (?Model $record): bool => $record instanceof Lodging && $record->images()->exists()),
            ],
            // Plan 040, F4: campos recomendados (nacen ocultos; el equipo los activa en el editor del formulario).
            'distance' => TextInput::make('distance')->label(__('lodgings.fields.distance'))->helperText(__('lodgings.fields.distance_help'))->maxLength(120),
            'booking_contact' => TextInput::make('booking_contact')->label(__('lodgings.fields.booking_contact'))->helperText(__('lodgings.fields.booking_contact_help'))->maxLength(254),
            'rate_valid_until' => DatePicker::make('rate_valid_until')->label(__('lodgings.fields.rate_valid_until'))->native(false)->format('Y-m-d'),
            'amenities' => CheckboxList::make('amenities')->label(__('lodgings.fields.amenities'))->options(LodgingAmenities::options())->columns(3),
            'map_url' => TextInput::make('map_url')->label(__('lodgings.fields.map_url'))->helperText(__('lodgings.fields.map_url_help'))->url()->maxLength(2048),
            'cancellation_policy' => Textarea::make('cancellation_policy')->label(__('lodgings.fields.cancellation_policy'))->rows(3)->maxLength(2000),
            'social_links' => Textarea::make('social_links')->label(__('lodgings.fields.social_links'))->helperText(__('lodgings.fields.social_links_help'))->rows(3)->maxLength(1000),
            'internal_notes' => Textarea::make('internal_notes')->label(__('lodgings.fields.internal_notes'))->helperText(__('lodgings.fields.internal_help'))->rows(3)->maxLength(2000),
            'position' => TextInput::make('position')->label(__('lodgings.fields.position'))->helperText(__('lodgings.fields.position_help'))->numeric()->integer()->minValue(0)->maxValue(9999),
        ]);
    }

    /** Si el formulario del evento muestra ese campo fijo (uno oculto tampoco se lista). */
    private function shows(string $key): bool
    {
        return FormFields::fixed($this->event(), ExtraFieldDefinition::SCOPE_LODGING)[$key]['visible'] ?? true;
    }

    /** Botón «Editar formulario»: lleva al editor de los campos y las preguntas del formulario de hospedajes. */
    private function formAction(): Action
    {
        return Action::make('editForm')
            ->label(__('form_questions.editor.button'))
            ->icon(Heroicon::OutlinedClipboardDocumentList)
            ->color('gray')
            ->outlined()
            ->url(fn (): string => EventResource::getUrl('lodging-form', ['record' => $this->event()]))
            ->visible(fn (): bool => Gate::allows('manage', [ExtraFieldDefinition::class, $this->event(), ExtraFieldDefinition::SCOPE_LODGING]));
    }

    /**
     * Imágenes del hospedaje como opciones de casilla: su miniatura incrustada (`data:`, hecha en el servidor).
     *
     * @return array<string, string>
     */
    private static function currentImages(Lodging $lodging): array
    {
        return $lodging->images->mapWithKeys(fn (LodgingImage $image): array => [
            $image->id => (new HtmlString(
                '<img src="'.e((string) MediaThumbnail::dataUri($image->path, 160)).'" alt="" style="height:4rem;width:auto;border-radius:0.375rem">',
            ))->toHtml(),
        ])->all();
    }

    /**
     * El formulario trae las imágenes subidas (sin guardar) como archivos temporales: se pasan tal cual a la
     * Action, que las guarda por su contenido. Sin archivos nuevos no se envía la clave y la galería no cambia.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function input(array $data): array
    {
        $logo = $data['logo'] ?? null;
        unset($data['logo']);

        foreach (is_array($logo) ? $logo : [$logo] as $file) {
            if ($file instanceof UploadedFile) {
                $data['logo'] = $file;
                break;
            }
        }

        if (($data['remove_logo'] ?? false) !== true) {
            unset($data['remove_logo']);
        }

        $images = $data['images'] ?? [];
        unset($data['images']);

        $files = array_values(array_filter(is_array($images) ? $images : [$images], fn (mixed $file): bool => $file instanceof UploadedFile));

        if ($files !== []) {
            $data['images'] = $files;
        }

        if (! is_array($data['remove_images'] ?? null) || $data['remove_images'] === []) {
            unset($data['remove_images']);
        }

        return ExtraFieldsInput::input($data);
    }

    private function createAction(): Action
    {
        return Action::make('createLodging')
            ->label(__('lodgings.create'))
            ->icon(Heroicon::OutlinedPlus)
            ->modalWidth('2xl')
            ->schema(fn (): array => $this->components())
            ->visible(fn (): bool => Gate::allows('create', [Lodging::class, $this->event()]))
            ->action(function (array $data, Schema $schema): void {
                $this->run(
                    fn () => app(CreateLodging::class)->handle(ActionErrors::actor(), $this->event(), self::input($data)),
                    __('lodgings.saved'),
                    $schema,
                );
            });
    }

    private function editAction(): Action
    {
        return Action::make('editLodging')
            ->label(__('lodgings.edit'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->modalWidth('2xl')
            ->schema(fn (): array => $this->components())
            ->fillForm(fn (Model $record): array => [
                ...$this->lodging($record)->only(['name', 'address', 'description', 'booking_url', 'rate', 'website_url', 'phone', 'email', 'stars', 'distance', 'booking_contact', 'rate_valid_until', 'amenities', 'map_url', 'cancellation_policy', 'social_links', 'internal_notes', 'position']),
                ...ExtraFieldsInput::fill($this->lodging($record)),
            ])
            ->visible(fn (Model $record): bool => Gate::allows('update', $record))
            ->action(function (Model $record, array $data, Schema $schema): void {
                $this->run(
                    fn () => app(UpdateLodging::class)->handle(ActionErrors::actor(), $this->lodging($record), self::input($data)),
                    __('lodgings.saved'),
                    $schema,
                );
            });
    }

    private function deleteAction(): Action
    {
        return Action::make('deleteLodging')
            ->label(__('lodgings.delete'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription(__('lodgings.delete_confirm'))
            ->visible(fn (Model $record): bool => Gate::allows('delete', $record))
            ->action(fn (Model $record) => $this->run(
                fn () => app(DeleteLodging::class)->handle(ActionErrors::actor(), $this->lodging($record)),
                __('lodgings.deleted'),
            ));
    }

    private function lodging(Model $record): Lodging
    {
        return $record instanceof Lodging ? $record : throw new LogicException('La fila no es un hospedaje.');
    }

    private function event(): Event
    {
        $owner = $this->getOwnerRecord();

        return $owner instanceof Event ? $owner : throw new LogicException('El hospedaje necesita un evento.');
    }

    /**
     * Ejecuta la Action y lleva sus errores de validación a los campos del formulario. Una falta de
     * autorización y cualquier otro fallo se propagan: no se disfrazan de éxito.
     *
     * @param  callable(): mixed  $operation
     */
    private function run(callable $operation, string $successTitle, ?Schema $schema = null): void
    {
        try {
            $operation();
        } catch (ValidationException $exception) {
            if ($schema === null) {
                Notification::make()->title(__('lodgings.failed'))->body(ActionErrors::summary($exception))->danger()->send();

                return;
            }

            throw ActionErrors::forForm($exception, $schema->getStatePath());
        }

        Notification::make()->title($successTitle)->success()->send();
    }
}
