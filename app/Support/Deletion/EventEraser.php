<?php

declare(strict_types=1);

namespace App\Support\Deletion;

use App\Models\ActivityCategory;
use App\Models\ActivityContact;
use App\Models\CallForSubmissions;
use App\Models\DecisionBatch;
use App\Models\Event;
use App\Models\EventActivity;
use App\Models\EventAssignment;
use App\Models\EventLanding;
use App\Models\ExtraFieldDefinition;
use App\Models\FormDefinition;
use App\Models\LandingImage;
use App\Models\Lodging;
use App\Models\MailTemplate;
use App\Models\PrivacyNotice;
use App\Models\ReviewScopeRule;
use App\Models\Room;
use App\Models\Rubric;
use App\Models\Speaker;
use App\Models\SpeakerCategory;
use App\Models\Sponsor;
use App\Models\SponsorCategory;
use App\Models\Submission;
use App\Models\SubmissionFile;
use App\Models\SubmissionType;
use App\Models\Track;
use App\Support\Tenancy\TenantStoragePath;
use Illuminate\Database\Eloquent\Builder;

/**
 * Borra de forma definitiva un evento con todo su contenido (plan 037, DA-2): convocatorias y propuestas (con todo lo
 * de ellas), landings, programa (actividades, salas, ponentes y sus categorías), hospedaje, patrocinadores, preguntas de
 * sus formularios, formularios, rúbricas, ejes, categorías de propuesta, plantillas, lotes de decisión, asignaciones del
 * equipo y avisos de privacidad en borrador. Las claves foráneas son restrictivas: el orden va de lo más dependiente al
 * evento. {@see TABLES} enumera todas las tablas con `event_id`; una prueba comprueba que ninguna falte.
 *
 * Un aviso de privacidad PUBLICADO es evidencia inmutable (disparador de la base): el evento que lo tiene no se
 * puede eliminar (`ForbiddenByPublishedNotice`).
 */
final class EventEraser
{
    /**
     * Tablas con columna `event_id` que este borrado vacía. Orden informativo; el real está en `erase()`.
     *
     * @var list<string>
     */
    public const TABLES = [
        'activity_activity_category', 'activity_categories', 'activity_contacts', 'activity_speaker', 'call_for_submissions',
        'decision_batches', 'event_activities', 'event_assignments', 'event_landings', 'extra_field_definitions',
        'form_definitions', 'landing_images', 'lodging_images', 'lodgings', 'mail_templates', 'privacy_notices',
        'review_assignment_scopes', 'review_assignments', 'rooms', 'rubrics', 'speaker_categories', 'speaker_speaker_category',
        'speakers', 'sponsor_categories', 'sponsors', 'submission_files',
        'submission_status_changes', 'submission_types', 'submissions', 'tracks',
    ];

    public function __construct(private readonly SubmissionEraser $submissions) {}

    /** ¿Tiene el evento avisos de privacidad publicados (evidencia que no se puede borrar)? */
    public static function publishedNotices(Event $event): int
    {
        return PrivacyNotice::query()->where('event_id', $event->id)->whereNotNull('published_at')->count();
    }

    public function erase(Event $event): ErasureResult
    {
        $id = $event->id;

        // 1. Propuestas (todas las del evento, de convocatoria o por invitación) y lo que cuelga de ellas.
        $result = $this->submissions->erase(static fn (): Builder => Submission::query()->withTrashed()->where('event_id', $id));

        $result->files->addPrivate(Purge::including(SubmissionFile::query())->where('event_id', $id)->pluck('storage_path'));
        $result->add('files', Purge::rows(SubmissionFile::query()->where('event_id', $id)));

        // 2. Landings (del evento y de sus convocatorias) y reglas de reparto.
        $result->add('landing_images', Purge::rows(LandingImage::query()->where('event_id', $id)));
        $result->add('landings', Purge::rows(EventLanding::query()->where('event_id', $id)));
        $result->add('review_scopes', Purge::rows(ReviewScopeRule::query()->where('event_id', $id)));

        // 3. Convocatorias.
        $result->add('calls', Purge::rows(CallForSubmissions::query()->where('event_id', $id)));

        // 4. Programa. Los pivotes (actividad–categoría, actividad–ponente, ponente–categoría) salen en cascada con sus padres.
        Purge::rows(ActivityContact::query()->where('event_id', $id));
        $result->add('activities', Purge::rows(EventActivity::query()->where('event_id', $id)));
        $result->add('rooms', Purge::rows(Room::query()->where('event_id', $id)));
        $result->add('activity_categories', Purge::rows(ActivityCategory::query()->where('event_id', $id)));
        $result->add('speakers', Purge::rows(Speaker::query()->where('event_id', $id)));
        $result->add('speaker_categories', Purge::rows(SpeakerCategory::query()->where('event_id', $id)));

        // 5. Hospedaje y patrocinadores (las imágenes del hospedaje salen en cascada; sus archivos, con la carpeta del evento).
        $result->add('lodgings', Purge::rows(Lodging::query()->where('event_id', $id)));
        $result->add('sponsors', Purge::rows(Sponsor::query()->where('event_id', $id)));
        $result->add('sponsor_categories', Purge::rows(SponsorCategory::query()->where('event_id', $id)));
        Purge::rows(ExtraFieldDefinition::query()->where('event_id', $id));

        // 6. Evaluación y formularios: rúbricas (sus criterios salen en cascada), ejes, formularios y categorías de propuesta.
        $result->add('rubrics', Purge::rows(Rubric::query()->where('event_id', $id)));
        $result->add('tracks', Purge::rows(Track::query()->where('event_id', $id)));
        $result->add('forms', Purge::rows(FormDefinition::query()->where('event_id', $id)));
        $result->add('submission_types', Purge::rows(SubmissionType::query()->where('event_id', $id)));

        // 7. Resto del evento.
        Purge::rows(MailTemplate::query()->where('event_id', $id));
        $result->add('decision_batches', Purge::rows(DecisionBatch::query()->where('event_id', $id)));
        Purge::rows(EventAssignment::query()->where('event_id', $id));
        Purge::rows(PrivacyNotice::query()->where('event_id', $id)->whereNull('published_at'));

        $result->add('events', Purge::rows(Event::query()->whereKey($id)));

        // Todo lo que el evento guardó en disco vive bajo su carpeta: imágenes (media) y archivos de propuestas (privado).
        $result->files->addMediaDirectory(TenantStoragePath::for("events/{$id}/media"));
        $result->files->addPrivateDirectory(TenantStoragePath::for("events/{$id}/files"));

        return $result;
    }
}
