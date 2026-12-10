<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Enums\LandingPage;
use App\Models\Event;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Las ligas en español `…/events/{evento}/patrocinadores` y `…/hospedajes` llevan a las canónicas (`…/sponsors` y `…/lodgings`) con
 * un 301 y conservan la búsqueda y el idioma (plan 041, CA-041-9). Las rutas del proyecto van en inglés (ADR-0006); estas existen
 * solo para que la liga que se comparte en español funcione. El evento ya lo resolvió la ruta, acotado a su organización.
 */
final class RedirectDirectoryAliasController
{
    public function __invoke(Request $request, Organization $organization, Event $event, string $directory): RedirectResponse
    {
        $target = LandingPage::from($directory);

        return redirect()->to(route($target->routeName(), ['organization' => $organization->slug, 'event' => $event->slug, ...$request->query()], false), 301);
    }
}
