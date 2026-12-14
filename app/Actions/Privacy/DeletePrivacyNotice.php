<?php

declare(strict_types=1);

namespace App\Actions\Privacy;

use App\Enums\CallStatus;
use App\Models\CallForSubmissions;
use App\Models\Organization;
use App\Models\PrivacyNotice;
use App\Models\Submission;
use App\Models\User;
use App\Support\Auth\AuthorizesInOrganization;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Elimina una versión del aviso de privacidad de un evento (plan 039). Solo `org_admin` (`privacy_notices.delete`).
 *
 * - Un borrador se elimina siempre.
 * - Una versión publicada es evidencia de lo que se mostró: solo se elimina si NINGUNA propuesta la aceptó (la base
 *   lo garantiza además con la clave foránea de `submissions.privacy_notice_version_id`).
 * - La única versión publicada de un evento con convocatorias abiertas, pausadas o cerradas no se elimina: dejaría el
 *   formulario público sin aviso. Se publica una versión nueva en su lugar.
 *
 * Auditoría con identificadores y versión, sin el texto del aviso.
 *
 * @throws AuthorizationException si quien elimina no tiene `privacy_notices.delete` en la organización del aviso
 * @throws ValidationException (campo `notice`) si la versión la aceptaron propuestas o es la única publicada en uso
 */
final class DeletePrivacyNotice
{
    use AuthorizesInOrganization;

    public function handle(User $actor, PrivacyNotice $notice): void
    {
        $organization = Organization::query()->findOrFail($notice->organization_id);

        CurrentOrganization::run($organization, function () use ($actor, $notice): void {
            $this->authorizeActor($actor, 'delete', $notice);

            DB::transaction(function () use ($actor, $notice): void {
                // Mismo bloqueo que al crear versiones: evita borrar mientras otro publica o acepta.
                $fresh = PrivacyNotice::query()->whereKey($notice->id)->lockForUpdate()->firstOrFail();

                if ($fresh->isPublished()) {
                    $accepted = Submission::query()->withTrashed()->where('privacy_notice_version_id', $fresh->id)->count();

                    if ($accepted > 0) {
                        throw ValidationException::withMessages(['notice' => __('privacy.delete.accepted', ['count' => $accepted])]);
                    }

                    if ($this->isOnlyPublishedAndInUse($fresh)) {
                        throw ValidationException::withMessages(['notice' => __('privacy.delete.in_use')]);
                    }
                }

                $fresh->delete();

                activity()
                    ->causedBy($actor)
                    ->performedOn($fresh)
                    ->event('privacy_notice_deleted')
                    ->withProperties([
                        'organization_id' => $fresh->organization_id,
                        'event_id' => $fresh->event_id,
                        'version' => $fresh->version,
                        'was_published' => $fresh->isPublished(),
                    ])
                    ->log('privacy_notice_deleted');
            });
        });
    }

    private function isOnlyPublishedAndInUse(PrivacyNotice $notice): bool
    {
        $otherPublished = PrivacyNotice::query()
            ->where('event_id', $notice->event_id)
            ->whereNotNull('published_at')
            ->whereKeyNot($notice->id)
            ->exists();

        if ($otherPublished) {
            return false;
        }

        return CallForSubmissions::query()
            ->where('event_id', $notice->event_id)
            ->where('status', '!=', CallStatus::Draft->value)
            ->exists();
    }
}
