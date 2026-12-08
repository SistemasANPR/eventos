<?php

declare(strict_types=1);

use App\Actions\Calls\DeleteCall;
use App\Actions\Events\DeleteEvent;
use App\Actions\Submissions\DeleteSubmission;
use App\Actions\Submissions\DeleteSubmissions;
use App\Enums\OrganizationRole;
use App\Models\CallForSubmissions;
use App\Models\Event;
use App\Models\EventLanding;
use App\Models\LandingImage;
use App\Models\Lodging;
use App\Models\LodgingImage;
use App\Models\Organization;
use App\Models\PrivacyNotice;
use App\Models\ReviewAssignment;
use App\Models\Room;
use App\Models\Speaker;
use App\Models\Sponsor;
use App\Models\Submission;
use App\Models\SubmissionAccessToken;
use App\Models\SubmissionFile;
use App\Models\SubmissionParticipant;
use App\Models\SubmissionStatusChange;
use App\Models\User;
use App\Support\Deletion\DeletionConfirmation;
use App\Support\Deletion\DeletionSummary;
use App\Support\Deletion\EventEraser;
use App\Support\Files\MediaDisk;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Memberships;

uses(RefreshDatabase::class);

require_once __DIR__.'/../../Support/form-helpers.php';

beforeEach(function (): void {
    Storage::fake(config('filesystems.private_uploads_disk'));
    Storage::fake(MediaDisk::name());
});

afterEach(function (): void {
    CurrentOrganization::forget();
});

/** Disco privado de propuestas. */
function privateDisk(): Filesystem
{
    return Storage::disk(config('filesystems.private_uploads_disk'));
}

/**
 * Una propuesta completa de un evento: participante con foto, un archivo, una asignación de evaluador, un cambio de
 * estado y un enlace de acceso. Los dos archivos existen en el disco privado.
 *
 * @return array{submission: Submission, files: list<SubmissionFile>}
 */
function fullSubmission(Organization $organization, Event $event, CallForSubmissions $call, string $title = 'Parques inclusivos'): array
{
    $notice = PrivacyNotice::query()->withoutGlobalScopes()->where('event_id', $event->id)->first()
        ?? PrivacyNotice::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);

    $submission = Submission::factory()->create([
        'organization_id' => $organization->id,
        'event_id' => $event->id,
        'privacy_notice_version_id' => $notice->id,
        'call_for_submissions_id' => $call->id,
        'submission_type_id' => $call->submission_type_id,
        'title' => $title,
    ]);

    $files = [];

    foreach (['f_archivo', 'participant_photo_0'] as $key) {
        $file = SubmissionFile::factory()->attachedTo($submission->id)->create([
            'organization_id' => $organization->id,
            'call_id' => $call->id,
            'form_field_key' => $key,
        ]);
        privateDisk()->put($file->storage_path, 'contenido');
        $files[] = $file;
    }

    SubmissionParticipant::factory()->create([
        'organization_id' => $organization->id,
        'submission_id' => $submission->id,
        'full_name' => 'Ana Autora',
        'email' => 'ana@example.test',
    ]);
    DB::table('submission_participants')->where('submission_id', $submission->id)->update(['photo_file_id' => $files[1]->id]);

    ReviewAssignment::factory()->create([
        'organization_id' => $organization->id,
        'event_id' => $event->id,
        'submission_id' => $submission->id,
    ]);
    SubmissionStatusChange::factory()->create([
        'organization_id' => $organization->id,
        'submission_id' => $submission->id,
        'event_id' => $event->id,
    ]);
    SubmissionAccessToken::factory()->create([
        'organization_id' => $organization->id,
        'submission_id' => $submission->id,
    ]);

    return ['submission' => $submission, 'files' => $files];
}

/** @return array<string, int> filas que tiene una propuesta en cada tabla */
function submissionRows(string $submissionId): array
{
    return [
        'submissions' => DB::table('submissions')->where('id', $submissionId)->count(),
        'participants' => DB::table('submission_participants')->where('submission_id', $submissionId)->count(),
        'files' => DB::table('submission_files')->where('submission_id', $submissionId)->count(),
        'assignments' => DB::table('review_assignments')->where('submission_id', $submissionId)->count(),
        'status_changes' => DB::table('submission_status_changes')->where('submission_id', $submissionId)->count(),
        'tokens' => DB::table('submission_access_tokens')->where('submission_id', $submissionId)->count(),
    ];
}

it('CA-037-1: DeleteSubmission removes the submission with everything under it and its files', function (): void {
    [$organization, $event, , $admin] = formScenario();
    $call = CallForSubmissions::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);
    ['submission' => $submission, 'files' => $files] = fullSubmission($organization, $event, $call);
    $other = fullSubmission($organization, $event, $call, 'Otra propuesta');

    expect(submissionRows($submission->id)['participants'])->toBe(1);

    $counts = app(DeleteSubmission::class)->handle($admin, $submission, 'Parques inclusivos');

    expect(array_sum(submissionRows($submission->id)))->toBe(0)
        ->and($counts['submissions'])->toBe(1)
        ->and($counts['participants'])->toBe(1)
        ->and($counts['files'])->toBe(2);

    foreach ($files as $file) {
        privateDisk()->assertMissing($file->storage_path);
    }

    // Lo de otra propuesta no se toca.
    expect(submissionRows($other['submission']->id)['submissions'])->toBe(1);
    privateDisk()->assertExists($other['files'][0]->storage_path);
});

it('CA-037-2: a wrong confirmation deletes nothing, and a long title is confirmed with the word ELIMINAR', function (): void {
    [$organization, $event, , $admin] = formScenario();
    $call = CallForSubmissions::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);
    $long = str_repeat('Título larguísimo ', 6);
    ['submission' => $submission, 'files' => $files] = fullSubmission($organization, $event, $call, $long);

    expect(DeletionConfirmation::forSubmission($submission))->toBe(['ELIMINAR']);

    foreach ([null, '', 'eliminar', $long, 'otra cosa'] as $wrong) {
        expect(fn () => app(DeleteSubmission::class)->handle($admin, $submission, $wrong))->toThrow(ValidationException::class);
    }

    expect(submissionRows($submission->id)['submissions'])->toBe(1);
    privateDisk()->assertExists($files[0]->storage_path);

    app(DeleteSubmission::class)->handle($admin, $submission, ' ELIMINAR ');

    expect(submissionRows($submission->id)['submissions'])->toBe(0);
});

it('CA-037-3: only an org_admin may delete: the organizer, a reviewer and an admin of another organization may not', function (): void {
    [$organization, $event, $organizer] = formScenario(OrganizationRole::Organizer);
    $call = CallForSubmissions::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);
    ['submission' => $submission] = fullSubmission($organization, $event, $call);

    $reviewer = Memberships::attach(User::factory()->create(), $organization, OrganizationRole::Reviewer);
    $foreignOrganization = Memberships::organization();
    $foreignAdmin = Memberships::attach(User::factory()->create(), $foreignOrganization, OrganizationRole::OrgAdmin);

    foreach ([$organizer, $reviewer, $foreignAdmin] as $actor) {
        expect(fn () => app(DeleteSubmission::class)->handle($actor, $submission, 'Parques inclusivos'))->toThrow(AuthorizationException::class)
            ->and(fn () => app(DeleteCall::class)->handle($actor, $call, DeletionConfirmation::forCall($call)[0]))->toThrow(AuthorizationException::class)
            ->and(fn () => app(DeleteEvent::class)->handle($actor, $event, DeletionConfirmation::forEvent($event)[0]))->toThrow(AuthorizationException::class);
    }

    expect(submissionRows($submission->id)['submissions'])->toBe(1)
        ->and(DB::table('events')->where('id', $event->id)->count())->toBe(1);
});

it('CA-037-4: DeleteSubmissions deletes the chosen submissions in one go and ignores ids that are not of the organization', function (): void {
    [$organization, $event, , $admin] = formScenario();
    $call = CallForSubmissions::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);
    $a = fullSubmission($organization, $event, $call, 'A');
    $b = fullSubmission($organization, $event, $call, 'B');
    $c = fullSubmission($organization, $event, $call, 'C');

    $foreign = Submission::factory()->create();

    expect(fn () => app(DeleteSubmissions::class)->handle($admin, $organization, [$a['submission']->id], 'nope'))->toThrow(ValidationException::class);

    $counts = app(DeleteSubmissions::class)->handle($admin, $organization, [$a['submission']->id, $b['submission']->id, $foreign->id], DeletionConfirmation::WORD);

    expect($counts['submissions'])->toBe(2)
        ->and(submissionRows($a['submission']->id)['submissions'])->toBe(0)
        ->and(submissionRows($b['submission']->id)['submissions'])->toBe(0)
        ->and(submissionRows($c['submission']->id)['submissions'])->toBe(1)
        ->and(DB::table('submissions')->where('id', $foreign->id)->count())->toBe(1);

    expect(fn () => app(DeleteSubmissions::class)->handle($admin, $organization, array_map(fn () => (string) Str::uuid(), range(1, 201)), DeletionConfirmation::WORD))
        ->toThrow(ValidationException::class);
});

it('CA-037-5: DeleteCall removes the call, its submissions, its landing and its files, and keeps what the event shares', function (): void {
    [$organization, $event, , $admin] = formScenario();
    $call = CallForSubmissions::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);
    $otherCall = CallForSubmissions::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);
    $mine = fullSubmission($organization, $event, $call);
    $theirs = fullSubmission($organization, $event, $otherCall);

    $landing = EventLanding::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'call_id' => $call->id]);
    $image = LandingImage::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'event_landing_id' => $landing->id]);
    MediaDisk::get()->put($image->path, 'imagen');

    expect(CurrentOrganization::run($organization, fn () => DeletionSummary::forCall($call))['submissions'])->toBe(1);

    $counts = app(DeleteCall::class)->handle($admin, $call, DeletionConfirmation::forCall($call)[0]);

    expect(DB::table('call_for_submissions')->where('id', $call->id)->count())->toBe(0)
        ->and(array_sum(submissionRows($mine['submission']->id)))->toBe(0)
        ->and(DB::table('event_landings')->where('call_id', $call->id)->count())->toBe(0)
        ->and(DB::table('landing_images')->where('event_landing_id', $landing->id)->count())->toBe(0)
        ->and($counts['submissions'])->toBe(1)
        ->and($counts['calls'])->toBe(1);

    privateDisk()->assertMissing($mine['files'][0]->storage_path);
    MediaDisk::get()->assertMissing($image->path);

    // La otra convocatoria, sus propuestas y lo compartido del evento siguen.
    expect(DB::table('call_for_submissions')->where('id', $otherCall->id)->count())->toBe(1)
        ->and(submissionRows($theirs['submission']->id)['submissions'])->toBe(1)
        ->and(DB::table('events')->where('id', $event->id)->count())->toBe(1);
    privateDisk()->assertExists($theirs['files'][0]->storage_path);

});

/**
 * Un evento con de todo: convocatoria con propuesta completa, landing, ponente con foto, hospedaje con imagen,
 * patrocinador, sala y un aviso de privacidad en borrador.
 *
 * @return array{call: CallForSubmissions, submission: array{submission: Submission, files: list<SubmissionFile>}, media: list<string>}
 */
function fullEvent(Organization $organization, Event $event): array
{
    $call = CallForSubmissions::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);
    $submission = fullSubmission($organization, $event, $call);

    $landing = EventLanding::query()->withoutGlobalScopes()->where('event_id', $event->id)->whereNull('call_id')->first()
        ?? EventLanding::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);
    $image = LandingImage::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'event_landing_id' => $landing->id]);

    $base = "organizations/{$organization->id}/events/{$event->id}/media";
    $speakerPhoto = "{$base}/speakers/foto.jpg";
    $lodgingPath = "{$base}/lodgings/hotel.jpg";
    $logo = "{$base}/sponsors/logo.png";

    $speaker = Speaker::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);
    DB::table('speakers')->where('id', $speaker->id)->update(['photo_path' => $speakerPhoto]);

    $lodging = Lodging::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);
    LodgingImage::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'lodging_id' => $lodging->id, 'path' => $lodgingPath]);

    $sponsor = Sponsor::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);
    DB::table('sponsors')->where('id', $sponsor->id)->update(['logo_path' => $logo]);

    Room::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);
    $media = [$image->path, $speakerPhoto, $lodgingPath, $logo];

    foreach ($media as $path) {
        MediaDisk::get()->put($path, 'imagen');
    }

    return ['call' => $call, 'submission' => $submission, 'media' => $media];
}

it('CA-037-6, CA-037-7: DeleteEvent empties every table of the event, deletes its files and leaves an audit entry without personal data', function (): void {
    [$organization, $event, , $admin] = formScenario();
    ['submission' => $submission, 'media' => $media] = fullEvent($organization, $event);
    $other = Event::factory()->create(['organization_id' => $organization->id]);
    $untouched = fullEvent($organization, $other);

    expect(CurrentOrganization::run($organization, fn () => DeletionSummary::forEvent($event))['calls'])->toBeGreaterThanOrEqual(1);

    $counts = app(DeleteEvent::class)->handle($admin, $event, DeletionConfirmation::forEvent($event)[0]);

    expect(DB::table('events')->where('id', $event->id)->count())->toBe(0)
        ->and($counts['events'])->toBe(1)
        ->and($counts['submissions'])->toBeGreaterThanOrEqual(1);

    foreach (EventEraser::TABLES as $table) {
        expect(DB::table($table)->where('event_id', $event->id)->count())->toBe(0, "La tabla {$table} conserva filas del evento.");
    }

    foreach ($submission['files'] as $file) {
        privateDisk()->assertMissing($file->storage_path);
    }

    foreach ($media as $path) {
        MediaDisk::get()->assertMissing($path);
    }

    // El otro evento de la organización queda entero, con sus archivos.
    expect(DB::table('events')->where('id', $other->id)->count())->toBe(1)
        ->and(DB::table('submissions')->where('event_id', $other->id)->count())->toBeGreaterThanOrEqual(1);
    privateDisk()->assertExists($untouched['submission']['files'][0]->storage_path);
    MediaDisk::get()->assertExists($untouched['media'][1]);

    // Auditoría: quién, cuándo, qué evento y cuánto; nada de nombres, correos ni títulos.
    $entry = Activity::query()->where('event', 'event_deleted')->sole();
    $properties = json_encode($entry->properties);

    expect($entry->causer_id)->toBe($admin->id)
        ->and($entry->properties['event_id'])->toBe($event->id)
        ->and($properties)->not->toContain('ana@example.test')
        ->and($properties)->not->toContain('Ana Autora')
        ->and($properties)->not->toContain('Parques inclusivos')
        ->and($properties)->not->toContain('Congreso');
});

it('CA-037-8: an event with a published privacy notice is deleted together with it once its submissions are gone (plan 039)', function (): void {
    [$organization, $event, , $admin] = formScenario();
    fullEvent($organization, $event);
    PrivacyNotice::factory()->published()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'version' => 2]);

    app(DeleteEvent::class)->handle($admin, $event, DeletionConfirmation::forEvent($event)[0]);

    expect(DB::table('events')->where('id', $event->id)->count())->toBe(0)
        ->and(DB::table('privacy_notices')->where('event_id', $event->id)->count())->toBe(0)
        ->and(DB::table('submissions')->where('event_id', $event->id)->count())->toBe(0);
});

it('CA-037-9: a failure half way deletes nothing: the database is rolled back and the files stay', function (): void {
    [$organization, $event, , $admin] = formScenario();
    ['submission' => $submission, 'media' => $media] = fullEvent($organization, $event);

    // El último paso falla (la fila del evento): todo lo anterior debe revertirse.
    DB::unprepared(<<<'SQL'
        CREATE OR REPLACE FUNCTION fail_event_delete() RETURNS trigger LANGUAGE plpgsql AS $$
        BEGIN RAISE EXCEPTION 'falla simulada'; END; $$
        SQL);
    DB::unprepared('CREATE TRIGGER fail_event_delete BEFORE DELETE ON events FOR EACH ROW EXECUTE FUNCTION fail_event_delete()');

    expect(fn () => app(DeleteEvent::class)->handle($admin, $event, DeletionConfirmation::forEvent($event)[0]))->toThrow(QueryException::class);

    expect(DB::table('events')->where('id', $event->id)->count())->toBe(1)
        ->and(DB::table('submissions')->where('event_id', $event->id)->count())->toBeGreaterThanOrEqual(1)
        ->and(DB::table('submission_participants')->where('submission_id', $submission['submission']->id)->count())->toBe(1);

    privateDisk()->assertExists($submission['files'][0]->storage_path);
    MediaDisk::get()->assertExists($media[1]);

    expect(Activity::query()->where('event', 'event_deleted')->count())->toBe(0);
});

it('CA-037-10: files that are already gone from the disk do not stop the deletion', function (): void {
    [$organization, $event, , $admin] = formScenario();
    $call = CallForSubmissions::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);
    ['submission' => $submission, 'files' => $files] = fullSubmission($organization, $event, $call);

    foreach ($files as $file) {
        privateDisk()->delete($file->storage_path);
    }

    app(DeleteSubmission::class)->handle($admin, $submission, 'Parques inclusivos');

    expect(submissionRows($submission->id)['submissions'])->toBe(0);
});

it('CA-037-11: the deletion of an event covers every table that has an event_id column', function (): void {
    $tables = array_map(
        fn (object $row): string => $row->table_name,
        DB::select("select distinct table_name from information_schema.columns where column_name = 'event_id' and table_schema = 'public' and table_name <> 'events'"),
    );

    sort($tables);
    $listed = EventEraser::TABLES;
    sort($listed);

    expect(array_values(array_diff($tables, $listed)))->toBe([], 'Una tabla con event_id no está en EventEraser::TABLES ni se borra con el evento.')
        ->and(array_values(array_diff($listed, $tables)))->toBe([], 'EventEraser::TABLES nombra una tabla que no tiene event_id.');
});

it('CA-037-12: a submission created from an activity or a speaker leaves them without the reference instead of deleting them', function (): void {
    [$organization, $event, , $admin] = formScenario();
    $call = CallForSubmissions::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);
    ['submission' => $submission] = fullSubmission($organization, $event, $call);

    $speaker = Speaker::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);
    DB::table('speakers')->where('id', $speaker->id)->update(['created_by_submission_id' => $submission->id]);

    app(DeleteSubmission::class)->handle($admin, $submission, 'Parques inclusivos');

    expect(DB::table('speakers')->where('id', $speaker->id)->value('created_by_submission_id'))->toBeNull();
});
