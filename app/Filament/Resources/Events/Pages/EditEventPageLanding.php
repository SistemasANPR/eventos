<?php

declare(strict_types=1);

namespace App\Filament\Resources\Events\Pages;

use App\Actions\Landings\CreateEventPageLanding;
use App\Actions\Landings\ResolveLandingBlocks;
use App\Actions\Landings\SetPageDirectoryVisibility;
use App\Enums\LandingPage;
use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Events\Tables\EventsTable;
use App\Filament\Support\ActionErrors;
use App\Models\EventLanding;
use App\Support\Landings\LandingEditorProps;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Locked;

/**
 * Editor visual de la landing de una página pública del evento, la de patrocinadores o la de hospedajes (plan 041): la misma
 * pantalla y el mismo editor que el de la landing del evento, sobre la landing de esa página (`event_landings.page`). Hereda el
 * guardado, la publicación, el descarte y la subida de imágenes de `EditEventLanding`. No lleva encabezado ni pie propios (son los
 * del evento). Quién entra lo decide `EventPolicy::viewLanding` (`events.manage`); una página que no existe responde 404.
 */
class EditEventPageLanding extends EditEventLanding
{
    /** Página de la ruta: no la puede cambiar el cliente entre llamadas. */
    #[Locked]
    public string $pageKey = '';

    public function mount(int|string $record, string $page = ''): void
    {
        $this->pageKey = $page;

        // Antes de crear nada: sin permiso, 403; una página que no existe, 404.
        $this->record = $this->resolveRecord($record);
        $this->authorizeAccess();
        $this->landingPage();

        parent::mount($record);
    }

    public function getTitle(): string|Htmlable
    {
        return __('landings.editor.page_title', [
            'page' => __('landings.pages.'.$this->landingPage()->value.'.title'),
            'name' => EventsTable::displayName($this->event()),
        ]);
    }

    protected function ensureLanding(): void
    {
        app(CreateEventPageLanding::class)->handle(ActionErrors::actor(), $this->event(), $this->landingPage());
    }

    /** @return array<string, mixed> */
    protected function editorProps(): array
    {
        return [
            ...LandingEditorProps::from($this->event(), $this->organization(), $this->landing(), app(ResolveLandingBlocks::class), null, $this->landingPage()),
            // El encabezado y el pie se editan en la landing del evento: el lienzo lo dice y enlaza allí.
            'eventEditorUrl' => EventResource::getUrl('landing', ['record' => $this->event()]),
        ];
    }

    protected function landing(): EventLanding
    {
        return EventLanding::query()->where('event_id', $this->event()->id)->where('page', $this->landingPage()->value)->firstOrFail();
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('toggleDirectory')
                ->label(fn (): string => $this->landing()->show_directory ? __('landings.pages.hide_directory') : __('landings.pages.show_directory'))
                ->icon(Heroicon::OutlinedListBullet)
                ->color('gray')
                ->action(function (): void {
                    $landing = $this->landing();
                    app(SetPageDirectoryVisibility::class)->handle(ActionErrors::actor(), $landing, ! $landing->show_directory);

                    Notification::make()->title(__('landings.pages.directory_saved'))->success()->send();
                    $this->redirect(EventResource::getUrl('page-landing', ['record' => $this->event(), 'page' => $this->landingPage()->value]));
                }),
        ];
    }

    private function landingPage(): LandingPage
    {
        return LandingPage::tryFrom($this->pageKey) ?? abort(404);
    }
}
