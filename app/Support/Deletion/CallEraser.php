<?php

declare(strict_types=1);

namespace App\Support\Deletion;

use App\Models\CallForSubmissions;
use App\Models\EventLanding;
use App\Models\LandingImage;
use App\Models\LandingVersion;
use App\Models\ReviewScopeRule;
use App\Models\Submission;
use App\Models\SubmissionFile;
use Illuminate\Database\Eloquent\Builder;

/**
 * Borra de forma definitiva una convocatoria con lo suyo (plan 037, DA-2): sus propuestas (y todo lo de ellas), los
 * archivos subidos a su formulario que quedaron sin propuesta, su landing con sus imágenes, y las reglas de reparto de
 * evaluadores que la nombran. NO borra lo que es del evento y se comparte (formularios, categorías, ejes, rúbricas).
 */
final class CallEraser
{
    public function __construct(private readonly SubmissionEraser $submissions) {}

    public function erase(CallForSubmissions $call): ErasureResult
    {
        $result = $this->submissions->erase(
            static fn (): Builder => Submission::query()->withTrashed()->where('call_for_submissions_id', $call->id),
        );

        // Subidas que no llegaron a ser parte de una propuesta: aquí ya no tienen dueño.
        $result->files->addPrivate(Purge::including(SubmissionFile::query())->where('call_id', $call->id)->pluck('storage_path'));
        $result->add('files', Purge::rows(SubmissionFile::query()->where('call_id', $call->id)));

        $landings = static fn (): Builder => Purge::including(EventLanding::query())->where('call_id', $call->id)->select('id');
        $result->files->addMedia(Purge::including(LandingImage::query())->whereIn('event_landing_id', $landings())->pluck('path'));
        $result->add('landing_images', Purge::rows(LandingImage::query()->whereIn('event_landing_id', $landings())));
        $result->add('landing_versions', Purge::rows(LandingVersion::query()->whereIn('event_landing_id', $landings())));
        $result->add('landings', Purge::rows(EventLanding::query()->where('call_id', $call->id)));

        $result->add('review_scopes', Purge::rows(ReviewScopeRule::query()->where('call_id', $call->id)));
        $result->add('calls', Purge::rows(CallForSubmissions::query()->whereKey($call->id)));

        return $result;
    }
}
