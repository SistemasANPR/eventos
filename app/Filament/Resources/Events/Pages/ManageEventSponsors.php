<?php

declare(strict_types=1);

namespace App\Filament\Resources\Events\Pages;

use App\Actions\Sponsors\CreateSponsor;
use App\Actions\Sponsors\DeleteSponsor;
use App\Actions\Sponsors\UpdateSponsor;
use App\Filament\Resources\Events\EventResource;
use App\Filament\Support\ActionErrors;
use App\Filament\Support\ExtraFieldsInput;
use App\Models\Event;
use App\Models\ExtraFieldDefinition;
use App\Models\Sponsor;
use App\Models\SponsorCategory;
use App\Models\SponsorImage;
use App\Support\Extras\FormFields;
use App\Support\Files\MediaThumbnail;
use App\Support\Sponsors\SponsorRules;
use App\Support\Tenancy\CurrentOrganization;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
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
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Patrocinadores del evento (plan 030, F2): lista, alta, edición y eliminación. El evento sale de la ruta, así
 * que uno de otra organización responde 404. Quién entra y quién cambia lo decide `SponsorPolicy`
 * (`sponsors.manage`; eliminar, `sponsors.delete`). Delgado: las reglas viven en las Actions.
 */
class ManageEventSponsors extends ManageRelatedRecords
{
    protected static string $resource = EventResource::class;

    protected static string $relationship = 'sponsors';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    public static function getNavigationLabel(): string
    {
        return __('sponsors.navigation');
    }

    /** La sección se llama como su entrada de menú, no «Administrar Patrocinadores Evento». */
    public function getTitle(): string
    {
        return static::getNavigationLabel();
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('category'))
            ->columns([
                TextColumn::make('position')->label(__('sponsors.columns.position'))->sortable()->visible(fn (): bool => $this->shows('position')),
                ImageColumn::make('logo_path')
                    ->label(__('sponsors.columns.logo'))
                    ->state(fn (Sponsor $record): ?string => MediaThumbnail::dataUri($record->logo_path))
                    ->imageSize(40)
                    ->visible(fn (): bool => $this->shows('logo')),
                TextColumn::make('name')->label(__('sponsors.columns.name'))->searchable()->weight('medium'),
                TextColumn::make('category.name')->label(__('sponsors.columns.level'))->badge()->placeholder('—')->toggleable()->visible(fn (): bool => $this->shows('sponsor_category_id')),
                TextColumn::make('website_url')->label(__('sponsors.columns.website_url'))->url(fn (Sponsor $record): ?string => $record->website_url, shouldOpenInNewTab: true)->limit(40)->toggleable()->visible(fn (): bool => $this->shows('website_url')),
            ])
            ->filters([
                SelectFilter::make('level')
                    ->label(__('sponsors.columns.level'))
                    ->options(fn (): array => $this->categoryOptions())
                    ->query(fn (Builder $query, array $data): Builder => is_string($data['value'] ?? null) && $data['value'] !== ''
                        ? $query->where('sponsor_category_id', $data['value'])
                        : $query),
            ])
            ->defaultSort('position')
            ->paginationPageOptions([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->recordActions([$this->editAction(), $this->deleteAction()])
            ->emptyStateHeading(__('sponsors.empty_heading'))
            ->emptyStateDescription(__('sponsors.empty_description'));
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
            ->url(fn (): string => EventResource::getUrl('page-landing', ['record' => $this->event(), 'page' => 'sponsors']))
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
            ->url(fn (): string => route('events.sponsors.index', ['organization' => CurrentOrganization::get()->slug, 'event' => $this->event()->slug]), shouldOpenInNewTab: true);
    }

    protected function getHeaderActions(): array
    {
        return [$this->viewPageAction(), $this->pageAction(), $this->categoriesAction(), $this->formAction(), $this->createAction()];
    }

    /** Botón «Categorías» (con su conteo) que lleva al catálogo de niveles del evento. */
    private function categoriesAction(): Action
    {
        return Action::make('categories')
            ->label(__('sponsors.categories.button'))
            ->icon(Heroicon::OutlinedTag)
            ->color('gray')
            ->outlined()
            ->badge(fn (): int => SponsorCategory::query()->where('event_id', $this->event()->id)->count())
            ->url(fn (): string => EventResource::getUrl('sponsor-categories', ['record' => $this->event()]))
            ->visible(fn (): bool => Gate::allows('viewAny', SponsorCategory::class));
    }

    /** Si el formulario del evento muestra ese campo fijo (uno oculto tampoco se lista). */
    private function shows(string $key): bool
    {
        return FormFields::fixed($this->event(), ExtraFieldDefinition::SCOPE_SPONSOR)[$key]['visible'] ?? true;
    }

    /** Botón «Editar formulario»: lleva al editor de los campos y las preguntas del formulario de patrocinadores. */
    private function formAction(): Action
    {
        return Action::make('editForm')
            ->label(__('form_questions.editor.button'))
            ->icon(Heroicon::OutlinedClipboardDocumentList)
            ->color('gray')
            ->outlined()
            ->url(fn (): string => EventResource::getUrl('sponsor-form', ['record' => $this->event()]))
            ->visible(fn (): bool => Gate::allows('manage', [ExtraFieldDefinition::class, $this->event(), ExtraFieldDefinition::SCOPE_SPONSOR]));
    }

    /**
     * Niveles del evento para el selector y el filtro, en su orden.
     *
     * @return array<string, string>
     */
    private function categoryOptions(): array
    {
        return SponsorCategory::query()->where('event_id', $this->event()->id)->orderBy('position')->pluck('name', 'id')->all();
    }

    /**
     * Los campos del formulario, en el orden y con las etiquetas que definió el evento (plan 030, DA-8): los fijos de aquí
     * y las preguntas propias; los ocultos no salen.
     *
     * @return array<int, mixed>
     */
    private function components(): array
    {
        return ExtraFieldsInput::arrange($this->event(), ExtraFieldDefinition::SCOPE_SPONSOR, [
            'name' => TextInput::make('name')->label(__('sponsors.fields.name'))->required()->maxLength(160),
            'sponsor_category_id' => Select::make('sponsor_category_id')
                ->label(__('sponsors.fields.level'))
                ->helperText(__('sponsors.fields.level_help'))
                ->options(fn (): array => $this->categoryOptions())
                ->placeholder(__('sponsors.fields.level_none')),
            'website_url' => TextInput::make('website_url')->label(__('sponsors.fields.website_url'))->helperText(__('sponsors.fields.website_url_help'))->url()->maxLength(2048),
            // No se guarda en el disco del formulario: la sube `StoreProgramImage`, que decide por el contenido.
            'logo' => [
                FileUpload::make('logo')
                    ->label(__('sponsors.fields.logo'))
                    ->helperText(__('sponsors.fields.logo_help'))
                    ->image()
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->maxSize(2 * 1024)
                    ->storeFiles(false),
                Toggle::make('remove_logo')
                    ->label(__('sponsors.fields.remove_logo'))
                    ->visible(fn (?Model $record): bool => $record instanceof Sponsor && $record->logo_path !== null),
            ],
            'description' => Textarea::make('description')->label(__('sponsors.fields.description'))->rows(3)->maxLength(2000),
            'contact_name' => TextInput::make('contact_name')->label(__('sponsors.fields.contact_name'))->helperText(__('sponsors.fields.internal_help'))->maxLength(160),
            'phone' => TextInput::make('phone')->label(__('sponsors.fields.phone'))->helperText(__('sponsors.fields.internal_help'))->tel()->maxLength(40),
            'email' => TextInput::make('email')->label(__('sponsors.fields.email'))->helperText(__('sponsors.fields.internal_help'))->email()->maxLength(254),
            // Galería: como la del hospedaje, se suben sin guardar y la Action las guarda por su contenido.
            'images' => [
                FileUpload::make('images')
                    ->label(__('sponsors.fields.images'))
                    ->helperText(__('sponsors.fields.images_help'))
                    ->image()
                    ->multiple()
                    ->maxFiles(SponsorRules::MAX_IMAGES)
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->maxSize(2 * 1024)
                    ->storeFiles(false),
                CheckboxList::make('remove_images')
                    ->label(__('sponsors.fields.remove_images'))
                    ->options(fn (?Model $record): array => $record instanceof Sponsor ? self::currentImages($record) : [])
                    ->allowHtml()
                    ->columns(5)
                    ->visible(fn (?Model $record): bool => $record instanceof Sponsor && $record->images()->exists()),
            ],
            // Plan 040, F4: campos recomendados (nacen ocultos; el equipo los activa en el editor del formulario).
            'social_links' => Textarea::make('social_links')->label(__('sponsors.fields.social_links'))->helperText(__('sponsors.fields.social_links_help'))->rows(3)->maxLength(1000),
            'video_url' => TextInput::make('video_url')->label(__('sponsors.fields.video_url'))->helperText(__('sponsors.fields.video_url_help'))->url()->maxLength(2048),
            'logo_dark' => [
                FileUpload::make('logo_dark')
                    ->label(__('sponsors.fields.logo_dark'))
                    ->helperText(__('sponsors.fields.logo_dark_help'))
                    ->image()
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->maxSize(2 * 1024)
                    ->storeFiles(false),
                Toggle::make('remove_logo_dark')
                    ->label(__('sponsors.fields.remove_logo_dark'))
                    ->visible(fn (?Model $record): bool => $record instanceof Sponsor && $record->logo_dark_path !== null),
            ],
            'brochure' => [
                FileUpload::make('brochure')
                    ->label(__('sponsors.fields.brochure'))
                    ->helperText(__('sponsors.fields.brochure_help'))
                    ->acceptedFileTypes(['application/pdf'])
                    ->maxSize(2 * 1024)
                    ->storeFiles(false),
                Toggle::make('remove_brochure')
                    ->label(__('sponsors.fields.remove_brochure'))
                    ->visible(fn (?Model $record): bool => $record instanceof Sponsor && $record->brochure_path !== null),
            ],
            'image_consent' => Toggle::make('image_consent')->label(__('sponsors.fields.image_consent'))->helperText(__('sponsors.fields.image_consent_help')),
            'internal_notes' => Textarea::make('internal_notes')->label(__('sponsors.fields.internal_notes'))->helperText(__('sponsors.fields.internal_help'))->rows(3)->maxLength(2000),
            'position' => TextInput::make('position')->label(__('sponsors.fields.position'))->helperText(__('sponsors.fields.position_help'))->numeric()->integer()->minValue(0)->maxValue(9999),
        ]);
    }

    private function createAction(): Action
    {
        return Action::make('createSponsor')
            ->label(__('sponsors.create'))
            ->icon(Heroicon::OutlinedPlus)
            ->modalWidth('2xl')
            ->schema(fn (): array => $this->components())
            ->visible(fn (): bool => Gate::allows('create', [Sponsor::class, $this->event()]))
            ->action(function (array $data, Schema $schema): void {
                $this->run(
                    fn () => app(CreateSponsor::class)->handle(ActionErrors::actor(), $this->event(), self::input($data)),
                    __('sponsors.saved'),
                    $schema,
                );
            });
    }

    private function editAction(): Action
    {
        return Action::make('editSponsor')
            ->label(__('sponsors.edit'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->modalWidth('2xl')
            ->schema(fn (): array => $this->components())
            ->fillForm(fn (Model $record): array => [
                ...$this->sponsor($record)->only(['name', 'sponsor_category_id', 'website_url', 'description', 'contact_name', 'phone', 'email', 'social_links', 'video_url', 'image_consent', 'internal_notes', 'position']),
                ...ExtraFieldsInput::fill($this->sponsor($record)),
            ])
            ->visible(fn (Model $record): bool => Gate::allows('update', $record))
            ->action(function (Model $record, array $data, Schema $schema): void {
                $this->run(
                    fn () => app(UpdateSponsor::class)->handle(ActionErrors::actor(), $this->sponsor($record), self::input($data)),
                    __('sponsors.saved'),
                    $schema,
                );
            });
    }

    private function deleteAction(): Action
    {
        return Action::make('deleteSponsor')
            ->label(__('sponsors.delete'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription(__('sponsors.delete_confirm'))
            ->visible(fn (Model $record): bool => Gate::allows('delete', $record))
            ->action(fn (Model $record) => $this->run(
                fn () => app(DeleteSponsor::class)->handle(ActionErrors::actor(), $this->sponsor($record)),
                __('sponsors.deleted'),
            ));
    }

    /**
     * El formulario trae el logotipo subido (sin guardar) como archivo temporal: se pasa tal cual a la Action,
     * que lo guarda por su contenido. Sin archivo nuevo no se envía la clave y el logotipo no cambia.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function input(array $data): array
    {
        // Archivos únicos: el logotipo, su versión oscura y el folleto.
        foreach (['logo', 'logo_dark', 'brochure'] as $field) {
            $upload = $data[$field] ?? null;
            unset($data[$field]);

            foreach (is_array($upload) ? $upload : [$upload] as $file) {
                if ($file instanceof UploadedFile) {
                    $data[$field] = $file;
                    break;
                }
            }

            if (($data["remove_{$field}"] ?? false) !== true) {
                unset($data["remove_{$field}"]);
            }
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

    /**
     * Imágenes de la galería como opciones de casilla: su miniatura incrustada (`data:`, hecha en el servidor).
     *
     * @return array<string, string>
     */
    private static function currentImages(Sponsor $sponsor): array
    {
        return $sponsor->images->mapWithKeys(fn (SponsorImage $image): array => [
            $image->id => (new HtmlString(
                '<img src="'.e((string) MediaThumbnail::dataUri($image->path, 160)).'" alt="" style="height:4rem;width:auto;border-radius:0.375rem">',
            ))->toHtml(),
        ])->all();
    }

    private function sponsor(Model $record): Sponsor
    {
        return $record instanceof Sponsor ? $record : throw new LogicException('La fila no es un patrocinador.');
    }

    private function event(): Event
    {
        $owner = $this->getOwnerRecord();

        return $owner instanceof Event ? $owner : throw new LogicException('Los patrocinadores necesitan un evento.');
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
                Notification::make()->title(__('sponsors.failed'))->body(ActionErrors::summary($exception))->danger()->send();

                return;
            }

            throw ActionErrors::forForm($exception, $schema->getStatePath());
        }

        Notification::make()->title($successTitle)->success()->send();
    }
}
