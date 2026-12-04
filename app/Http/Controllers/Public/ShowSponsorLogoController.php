<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Models\Event;
use App\Models\Organization;
use App\Models\Sponsor;
use App\Support\Files\PublicProgramImage;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Logotipo de un patrocinador para el público (plan 033, DA-13):
 * `/{organization:slug}/events/{event:slug}/sponsors/{sponsor}/logo`. Solo se sirve si el evento está publicado y el
 * patrocinador es de ese evento y de esa organización y tiene logotipo; en cualquier otro caso responde 404, igual que
 * uno inexistente. El disco `media` es privado: nunca se expone su ruta, solo el contenido por esta dirección.
 */
final class ShowSponsorLogoController
{
    public function __invoke(Request $request, Organization $organization, Event $event, string $sponsor): StreamedResponse
    {
        abort_unless($event->isPublished() && Str::isUuid($sponsor), 404);

        $path = Sponsor::query()
            ->where('organization_id', $organization->id)
            ->where('event_id', $event->id)
            ->whereKey($sponsor)
            ->value('logo_path');

        abort_unless(is_string($path) && $path !== '', 404);

        return PublicProgramImage::response($path) ?? abort(404);
    }
}
