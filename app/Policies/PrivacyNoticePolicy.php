<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Event;
use App\Models\PrivacyNotice;
use App\Models\User;
use App\Support\Tenancy\CurrentOrganization;

/**
 * Quién puede qué con el aviso de privacidad (plan 003, CA-003-18): todo con
 * `privacy_notices.manage`, solo `org_admin` en la matriz. Exige membresía
 * activa en la organización en contexto y que el evento o aviso sea de ella.
 *
 * `delete` (plan 039): solo `privacy_notices.delete` (`org_admin`); las reglas de qué versión
 * se puede eliminar viven en la Action `DeletePrivacyNotice`.
 */
final class PrivacyNoticePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user);
    }

    public function view(User $user, PrivacyNotice $notice): bool
    {
        return $this->allows($user, $notice->organization_id);
    }

    public function create(User $user, Event $event): bool
    {
        return $this->allows($user, $event->organization_id);
    }

    public function update(User $user, PrivacyNotice $notice): bool
    {
        return $this->allows($user, $notice->organization_id);
    }

    public function publish(User $user, PrivacyNotice $notice): bool
    {
        return $this->allows($user, $notice->organization_id);
    }

    public function delete(User $user, PrivacyNotice $notice): bool
    {
        return $this->allows($user, $notice->organization_id, 'privacy_notices.delete');
    }

    private function allows(User $user, ?string $organizationId = null, string $permission = 'privacy_notices.manage'): bool
    {
        if (! CurrentOrganization::has()) {
            return false;
        }

        $organization = CurrentOrganization::get();

        if ($organizationId !== null && $organizationId !== $organization->id) {
            return false;
        }

        return $user->hasActiveMembershipIn($organization) && $user->checkPermissionTo($permission);
    }
}
