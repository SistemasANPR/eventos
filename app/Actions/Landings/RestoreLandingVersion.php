<?php

declare(strict_types=1);

namespace App\Actions\Landings;

use App\Exceptions\Domain\LandingVersionConflict;
use App\Models\Event;
use App\Models\EventLanding;
use App\Models\LandingImage;
use App\Models\LandingVersion;
use App\Models\Organization;
use App\Models\User;
use App\Support\Auth\AuthorizesInOrganization;
use App\Support\Landings\LandingBlocks;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Restaura una versión del historial como **borrador** (plan 038, F5, DA-13, CA-038-45): la versión publicada no se toca; el
 * organizador revisa y publica cuando quiera. Antes de reemplazar el borrador se guarda una foto de él (tipo `restore`), así que
 * restaurar nunca pierde lo que había.
 *
 * Los bloques de la versión se validan otra vez con las reglas vigentes (nada del historial se confía) y conservan sus
 * identificadores. Si una imagen de la versión ya no existe en la landing, la restauración se rechaza entera: no se deja un borrador
 * a medias. Es idempotente: restaurar lo que ya es el borrador no cambia nada. Registra `landing_version_restored` (identificadores,
 * sin contenido).
 *
 * @throws AuthorizationException si quien restaura no tiene `events.manage` en la organización del evento
 * @throws ValidationException si la versión ya no es válida o usa una imagen que ya no existe
 * @throws LandingVersionConflict si la landing cambió desde la versión que trae el editor
 */
final class RestoreLandingVersion
{
    use AuthorizesInOrganization;

    public function __construct(private readonly RecordLandingVersion $record) {}

    public function handle(User $actor, EventLanding $landing, string $versionId, int $expectedVersion): EventLanding
    {
        $organization = Organization::query()->findOrFail($landing->organization_id);

        return CurrentOrganization::run($organization, function () use ($actor, $landing, $versionId, $expectedVersion): EventLanding {
            $event = Event::query()->findOrFail($landing->event_id);
            $this->authorizeActor($actor, 'restoreLandingVersion', $event);

            return DB::transaction(function () use ($actor, $event, $landing, $versionId, $expectedVersion): EventLanding {
                $current = EventLanding::query()->whereKey($landing->id)->lockForUpdate()->firstOrFail();

                if ($current->version !== $expectedVersion) {
                    throw new LandingVersionConflict;
                }

                // Una versión de otra landing, evento u organización no se ve: 404 por el filtro y la condición de landing.
                $snapshot = LandingVersion::query()->where('event_landing_id', $current->id)->whereKey($versionId)->firstOrFail();

                $clean = LandingBlocks::validate($event, $snapshot->blocks, LandingBlocks::ids($snapshot->blocks), $current->isForCall(), $current->isForPage());
                $this->assertImagesExist($current, $clean);

                if (LandingBlocks::same($current->draft_blocks, $clean)) {
                    return $current;
                }

                $this->record->handle($actor, $current, $current->draft_blocks, LandingVersion::KIND_RESTORE);

                $current->forceFill(['draft_blocks' => $clean, 'version' => $current->version + 1])->save();

                activity()
                    ->causedBy($actor)
                    ->performedOn($current)
                    ->event('landing_version_restored')
                    ->withProperties([
                        'organization_id' => $current->organization_id,
                        'event_id' => $current->event_id,
                        'landing_id' => $current->id,
                        'restored_version_id' => $snapshot->id,
                        'version' => $current->version,
                    ])
                    ->log('landing_version_restored');

                return $current;
            });
        });
    }

    /**
     * @param  list<array<string, mixed>>  $clean
     *
     * @throws ValidationException
     */
    private function assertImagesExist(EventLanding $landing, array $clean): void
    {
        $ids = LandingBlocks::imageIds($clean);

        if ($ids !== [] && LandingImage::query()->where('event_landing_id', $landing->id)->whereIn('id', $ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['blocks' => __('landings.errors.version_image_missing')]);
        }
    }
}
