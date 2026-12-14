<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Models\Event;
use App\Models\Lodging;
use App\Models\LodgingImage;
use App\Models\Organization;
use App\Support\Files\PublicProgramImage;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Logotipo o imagen de un hospedaje para el público (plan 041):
 * `/{organization:slug}/events/{event:slug}/lodgings/{lodging}/logo` y `…/lodgings/{lodging}/images/{image}`. Solo se sirven si el
 * evento está publicado y el hospedaje (y su imagen) son de ese evento y de esa organización; en cualquier otro caso responde 404,
 * igual que uno inexistente. El disco `media` es privado: nunca se expone su ruta, solo el contenido por esta dirección.
 */
final class ShowLodgingImageController
{
    public function logo(Request $request, Organization $organization, Event $event, string $lodging): StreamedResponse
    {
        abort_unless($event->isPublished() && Str::isUuid($lodging), 404);

        $path = Lodging::query()
            ->where('organization_id', $organization->id)
            ->where('event_id', $event->id)
            ->whereKey($lodging)
            ->value('logo_path');

        abort_unless(is_string($path) && $path !== '', 404);

        return PublicProgramImage::response($path) ?? abort(404);
    }

    public function image(Request $request, Organization $organization, Event $event, string $lodging, string $image): StreamedResponse
    {
        abort_unless($event->isPublished() && Str::isUuid($lodging) && Str::isUuid($image), 404);

        $path = LodgingImage::query()
            ->where('organization_id', $organization->id)
            ->where('event_id', $event->id)
            ->where('lodging_id', $lodging)
            ->whereKey($image)
            ->value('path');

        abort_unless(is_string($path) && $path !== '', 404);

        return PublicProgramImage::response($path) ?? abort(404);
    }
}
