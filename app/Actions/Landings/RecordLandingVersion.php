<?php

declare(strict_types=1);

namespace App\Actions\Landings;

use App\Models\EventLanding;
use App\Models\LandingVersion;
use App\Models\User;
use App\Support\Landings\LandingBlocks;

/**
 * Guarda una foto de los bloques de la landing en su historial (plan 038, F5, DA-13) y poda lo que pase de las últimas
 * `LandingVersion::KEEP` por landing. Es un paso interno de `SaveLandingDraft`, `PublishEventLanding` y `RestoreLandingVersion`: quien
 * la llama ya autorizó, ya tiene la organización en contexto y la llama dentro de su transacción.
 *
 * No repite lo que ya es la última foto (guardar dos veces lo mismo no llena el historial) y la poda es del más antiguo al más
 * reciente. Devuelve `null` si no hubo nada nuevo que guardar.
 */
final class RecordLandingVersion
{
    /**
     * @param  list<array<string, mixed>>  $blocks  bloques ya validados
     * @param  'published'|'draft'|'restore'  $kind
     */
    public function handle(?User $actor, EventLanding $landing, array $blocks, string $kind): ?LandingVersion
    {
        $latest = LandingVersion::query()->where('event_landing_id', $landing->id)->latest('created_at')->latest('id')->first();

        if ($latest !== null && $latest->kind === $kind && LandingBlocks::same($latest->blocks, $blocks)) {
            return null;
        }

        $version = new LandingVersion;
        $version->forceFill([
            'organization_id' => $landing->organization_id,
            'event_id' => $landing->event_id,
            'event_landing_id' => $landing->id,
            'landing_version' => $landing->version,
            'kind' => $kind,
            'blocks' => $blocks,
            'created_by' => $actor?->id,
        ])->save();

        $this->prune($landing);

        return $version;
    }

    private function prune(EventLanding $landing): void
    {
        $keep = LandingVersion::query()
            ->where('event_landing_id', $landing->id)
            ->latest('created_at')->latest('id')
            ->limit(LandingVersion::KEEP)
            ->pluck('id');

        LandingVersion::query()->where('event_landing_id', $landing->id)->whereNotIn('id', $keep)->delete();
    }
}
