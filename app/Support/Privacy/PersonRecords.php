<?php

declare(strict_types=1);

namespace App\Support\Privacy;

use App\Models\ActivityContact;
use App\Models\Contact;
use App\Models\Speaker;
use App\Models\Sponsor;
use App\Models\SubmissionParticipant;
use App\Models\User;
use App\Support\Tenancy\CurrentOrganization;

/**
 * Dónde está una persona dentro de LA organización en contexto: sus identificadores en cada módulo del
 * inventario (`docs/privacidad.md` §2). Se localiza por su correo normalizado, y por el vínculo con su
 * `Contact`. Solo contiene identificadores, nunca los datos: es lo que usan `ExportPersonData`,
 * `AnonymizePerson` y `ReapplyAnonymizations`.
 *
 * Exige la organización en contexto: sin ella las consultas fallan (ADR-0003). Lo ya anonimizado no
 * se vuelve a encontrar, porque su correo dejó de ser el de la persona.
 */
final class PersonRecords
{
    /** Menos dígitos no identifican a nadie: no se usan para localizar responsables (coincide con la regla de `ExternalDetails`). */
    private const MIN_PHONE_DIGITS = 7;

    /**
     * @param  list<string>  $emails  correos normalizados de las filas encontradas (incluye el buscado)
     * @param  list<string>  $contactIds
     * @param  list<string>  $participantIds
     * @param  list<string>  $speakerIds
     * @param  list<string>  $activityContactIds  responsables de actividades (plan 035) con alguno de sus correos
     * @param  list<string>  $sponsorIds  patrocinadores (plan 040) cuyo correo de contacto es alguno de los suyos
     * @param  list<string>  $submissionIds  propuestas donde participa
     * @param  list<string>  $primarySubmissionIds  propuestas donde es el participante principal (autor que las envió)
     */
    private function __construct(
        public readonly string $email,
        public readonly array $emails,
        public readonly array $contactIds,
        public readonly array $participantIds,
        public readonly array $speakerIds,
        public readonly array $activityContactIds,
        public readonly array $sponsorIds,
        public readonly array $submissionIds,
        public readonly array $primarySubmissionIds,
        public readonly ?string $userId,
    ) {}

    public static function find(string $email): self
    {
        $email = PersonIdentity::normalize($email);

        $contactIds = Contact::query()->whereRaw('lower(email) = ?', [$email])->pluck('id')->all();

        $participants = SubmissionParticipant::query()
            ->where(fn ($query) => $query->whereRaw('lower(email) = ?', [$email])->orWhereIn('contact_id', $contactIds))
            ->get(['id', 'contact_id', 'submission_id', 'is_primary', 'email', 'phone']);

        $speakers = Speaker::withTrashed()
            ->where(fn ($query) => $query->whereRaw('lower(email) = ?', [$email])->orWhereIn('contact_id', $contactIds))
            ->get(['id', 'contact_id', 'email']);

        $contactIds = array_values(array_unique([
            ...$contactIds,
            ...$participants->pluck('contact_id')->all(),
            ...$speakers->pluck('contact_id')->filter()->all(),
        ]));

        $emails = collect([$email])
            ->merge(Contact::query()->whereKey($contactIds)->pluck('email'))
            ->merge($participants->pluck('email'))
            ->merge($speakers->pluck('email')->filter())
            ->map(fn (string $value): string => PersonIdentity::normalize($value))
            ->unique()
            ->values()
            ->all();

        // Los responsables de una actividad no tienen vínculo con un `Contact` (plan 035, DA-11): se localizan por alguno
        // de los correos de la persona o por el teléfono que ella registró, comparado solo en dígitos y exacto (DT-55).
        $phones = $participants->pluck('phone')->filter()
            ->map(fn (string $phone): string => PersonIdentity::normalizePhone($phone))
            ->filter(fn (string $digits): bool => strlen($digits) >= self::MIN_PHONE_DIGITS)
            ->unique()
            ->values()
            ->all();

        $activityContactIds = ActivityContact::query()
            ->where(function ($query) use ($emails, $phones): void {
                $query->whereRaw('lower(email) in ('.implode(',', array_fill(0, count($emails), '?')).')', $emails);

                if ($phones !== []) {
                    $query->orWhereRaw("regexp_replace(phone, '[^0-9]', '', 'g') in (".implode(',', array_fill(0, count($phones), '?')).')', $phones);
                }
            })
            ->pluck('id')
            ->all();

        // El representante de un patrocinador (plan 040) se localiza solo por correo: el teléfono es de la empresa.
        $sponsorIds = Sponsor::query()
            ->whereRaw('lower(email) in ('.implode(',', array_fill(0, count($emails), '?')).')', $emails)
            ->pluck('id')
            ->all();

        $user = User::query()
            ->membersOf(CurrentOrganization::get())
            ->whereRaw('lower(email) = ?', [$email])
            ->first();

        return new self(
            email: $email,
            emails: $emails,
            contactIds: $contactIds,
            participantIds: $participants->pluck('id')->all(),
            speakerIds: $speakers->pluck('id')->all(),
            activityContactIds: $activityContactIds,
            sponsorIds: $sponsorIds,
            submissionIds: $participants->pluck('submission_id')->unique()->values()->all(),
            primarySubmissionIds: $participants->where('is_primary', true)->pluck('submission_id')->unique()->values()->all(),
            userId: $user?->id,
        );
    }

    public function isEmpty(): bool
    {
        return $this->contactIds === []
            && $this->participantIds === []
            && $this->speakerIds === []
            && $this->activityContactIds === []
            && $this->sponsorIds === []
            && $this->userId === null;
    }
}
