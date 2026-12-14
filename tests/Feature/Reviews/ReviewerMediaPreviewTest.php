<?php

declare(strict_types=1);

use App\Enums\OrganizationRole;
use App\Enums\ReviewAssignmentStatus;
use App\Models\Event;
use App\Models\EventAssignment;
use App\Models\Organization;
use App\Models\ReviewAssignment;
use App\Models\Rubric;
use App\Models\Submission;
use App\Models\SubmissionFile;
use App\Models\SubmissionParticipant;
use App\Models\User;
use App\Support\Tenancy\CurrentOrganization;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Memberships;
use Tests\Support\TwoFactor;

uses(RefreshDatabase::class);

/*
 * Plan 042, bloque C: el evaluador ve dentro de su detalle las imágenes de la propuesta y, sin revisión ciega, la
 * fotografía de los participantes. Con revisión ciega nunca recibe al postulante ni lo que lo delata.
 */

beforeEach(function (): void {
    $this->withoutVite();
    config(['two_factor.required' => true]);
    Storage::fake(config('filesystems.private_uploads_disk'));
});

afterEach(function (): void {
    CurrentOrganization::forget();
    Filament::setTenant(null);
});

/**
 * Una propuesta con un campo de imágenes que no delata al autor, otro que sí, uno de PDF, un participante con su
 * fotografía y un evaluador con su asignación. Los archivos existen en el disco.
 *
 * @return array{organization: Organization, submission: Submission, reviewer: User, assignment: ReviewAssignment, figure: SubmissionFile, logo: SubmissionFile, slides: SubmissionFile, photo: SubmissionFile}
 */
function mediaScenario(bool $blind): array
{
    $organization = Memberships::organization();
    $event = Event::factory()->create(['organization_id' => $organization->id]);
    $submission = Submission::factory()->create([
        'organization_id' => $organization->id,
        'event_id' => $event->id,
        'form_snapshot' => ['fields' => [
            ['key' => 'figures', 'type' => 'file', 'label' => ['es' => 'Figuras']],
            ['key' => 'logo', 'type' => 'file', 'label' => ['es' => 'Logotipo'], 'identifiesAuthor' => true],
            ['key' => 'slides', 'type' => 'file', 'label' => ['es' => 'Ponencia']],
        ]],
    ]);
    Rubric::factory()->published()->create([
        'organization_id' => $organization->id, 'event_id' => $event->id, 'submission_type_id' => $submission->submission_type_id, 'blind_review' => $blind,
    ]);
    $user = Memberships::attach(User::factory()->create(), $organization, OrganizationRole::Reviewer);
    TwoFactor::enable($user);
    EventAssignment::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'user_id' => $user->id]);
    $reviewer = $user->fresh();
    $assignment = ReviewAssignment::factory()->create([
        'organization_id' => $organization->id, 'event_id' => $event->id, 'submission_id' => $submission->id,
        'reviewer_id' => $reviewer->id, 'status' => ReviewAssignmentStatus::Pending,
    ]);

    CurrentOrganization::run($organization, function () use ($organization, $submission): void {
        SubmissionParticipant::factory()->create(['organization_id' => $organization->id, 'submission_id' => $submission->id, 'full_name' => 'Zxqautor Quillfeather']);
    });

    // Se suben en este orden: figura (archivo 1), logotipo (2), ponencia (3) y fotografía (4).
    $make = fn (string $field, string $name, string $mime, int $minutesAgo, bool $onDisk = true): SubmissionFile => CurrentOrganization::run($organization, function () use ($organization, $submission, $field, $name, $mime, $minutesAgo, $onDisk): SubmissionFile {
        $file = SubmissionFile::factory()->attachedTo($submission->id)->create([
            'organization_id' => $organization->id,
            'call_id' => $submission->call_for_submissions_id,
            'form_field_key' => $field,
            'original_name' => $name,
            'storage_path' => "organizations/{$organization->id}/events/{$submission->event_id}/files/".Str::uuid().'.'.pathinfo($name, PATHINFO_EXTENSION),
            'mime_type' => $mime,
            'uploaded_at' => now()->subMinutes($minutesAgo),
        ]);

        if ($onDisk) {
            Storage::disk(config('filesystems.private_uploads_disk'))->put($file->storage_path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', true));
        }

        return $file;
    });
    $figure = $make('figures', 'zxqautor-figura.png', 'image/png', 40);
    $logo = $make('logo', 'zxqautor-logo.png', 'image/png', 30);
    $slides = $make('slides', 'zxqautor-ponencia.pdf', 'application/pdf', 20);
    $photo = $make('participant_photo_0', 'zxqautor-foto.png', 'image/png', 10);
    CurrentOrganization::run($organization, fn () => SubmissionParticipant::query()->where('submission_id', $submission->id)->update(['photo_file_id' => $photo->id]));

    return compact('organization', 'submission', 'reviewer', 'assignment', 'figure', 'logo', 'slides', 'photo');
}

function mediaPreviewUrl(Organization $organization, SubmissionFile $file): string
{
    return route('reviewer-submission-files.preview', ['organization' => $organization->slug, 'file' => $file->id]);
}

/** @param  array{organization: Organization, assignment: ReviewAssignment}  $scenario */
function mediaPageUrl(array $scenario): string
{
    return "/reviewer/{$scenario['organization']->slug}/assigned-submissions/{$scenario['assignment']->id}";
}

it('CA-042-34: an image of a field that does not identify the author is shown inside the page with its neutral name', function (): void {
    $scenario = mediaScenario(false);

    $html = $this->actingAs($scenario['reviewer'])->get(mediaPageUrl($scenario))->assertOk()->getContent();

    expect($html)->toContain('src="'.mediaPreviewUrl($scenario['organization'], $scenario['figure']).'"')
        ->and($html)->toContain('alt="archivo-1.png"')
        ->and(strtolower((string) $html))->not->toContain('zxqautor-figura');
});

it('CA-042-35: a PDF is a download link with its neutral name and size, without a preview', function (): void {
    $scenario = mediaScenario(false);

    $html = $this->actingAs($scenario['reviewer'])->get(mediaPageUrl($scenario))->assertOk()->getContent();

    expect($html)->toContain("/reviewer/{$scenario['organization']->slug}/submission-files/{$scenario['slides']->id}\"")
        ->and($html)->toContain('archivo-3.pdf')
        ->and($html)->not->toContain(mediaPreviewUrl($scenario['organization'], $scenario['slides']));
});

it('CA-042-36: with blind review an image of an identifying field is not on the page and its preview is denied', function (): void {
    $scenario = mediaScenario(true);

    $html = $this->actingAs($scenario['reviewer'])->get(mediaPageUrl($scenario))->assertOk()->getContent();

    expect($html)->not->toContain($scenario['logo']->id)
        ->and($html)->not->toContain('Logotipo');

    $this->actingAs($scenario['reviewer'])->get(mediaPreviewUrl($scenario['organization'], $scenario['logo']))->assertForbidden();
});

it('CA-042-37: with blind review an image of a field that does not identify the author is still shown', function (): void {
    $scenario = mediaScenario(true);

    $html = $this->actingAs($scenario['reviewer'])->get(mediaPageUrl($scenario))->assertOk()->getContent();

    expect($html)->toContain('src="'.mediaPreviewUrl($scenario['organization'], $scenario['figure']).'"');

    $this->actingAs($scenario['reviewer'])->get(mediaPreviewUrl($scenario['organization'], $scenario['figure']))->assertOk();
});

it('CA-042-38: with blind review neither the photo nor the data of the participants reach the reviewer, and the photo preview is denied', function (): void {
    $scenario = mediaScenario(true);

    $html = $this->actingAs($scenario['reviewer'])->get(mediaPageUrl($scenario))->assertOk()->getContent();

    expect($html)->not->toContain($scenario['photo']->id)
        ->and(strtolower((string) $html))->not->toContain('zxqautor');

    $this->actingAs($scenario['reviewer'])->get(mediaPreviewUrl($scenario['organization'], $scenario['photo']))->assertForbidden();
});

it('CA-042-39: without blind review the photo of the participant is shown, or its initials when the file is gone', function (): void {
    $scenario = mediaScenario(false);

    $html = $this->actingAs($scenario['reviewer'])->get(mediaPageUrl($scenario))->assertOk()->getContent();

    expect($html)->toContain('src="'.mediaPreviewUrl($scenario['organization'], $scenario['photo']).'"');

    Storage::disk(config('filesystems.private_uploads_disk'))->delete($scenario['photo']->storage_path);

    $missing = $this->actingAs($scenario['reviewer'])->get(mediaPageUrl($scenario))->assertOk()->getContent();

    expect($missing)->not->toContain(mediaPreviewUrl($scenario['organization'], $scenario['photo']))
        ->and($missing)->toContain(__('submission_panel.detail.file_unavailable'));
});

it('CA-042-40: a reviewer without that assignment, or with it cancelled, is denied the preview and the denial is audited', function (): void {
    $scenario = mediaScenario(false);
    $stranger = Memberships::attach(User::factory()->create(), $scenario['organization'], OrganizationRole::Reviewer);
    TwoFactor::enable($stranger);

    $this->actingAs($stranger->fresh())->get(mediaPreviewUrl($scenario['organization'], $scenario['figure']))->assertForbidden();

    CurrentOrganization::run($scenario['organization'], fn () => ReviewAssignment::query()->whereKey($scenario['assignment']->id)->update(['status' => ReviewAssignmentStatus::Cancelled]));

    $this->actingAs($scenario['reviewer'])->get(mediaPreviewUrl($scenario['organization'], $scenario['figure']))->assertForbidden();

    expect(Activity::query()->where('event', 'submission_file_download_denied')->count())->toBe(2)
        ->and(Activity::query()->where('event', 'submission_file_previewed')->count())->toBe(0);
});

it('CA-042-41: a file of another organization, or of a submission the reviewer is not assigned to, is not previewed', function (): void {
    $scenario = mediaScenario(false);
    $other = mediaScenario(false);

    // De otra organización: no existe bajo la organización de la ruta.
    $this->actingAs($scenario['reviewer'])->get(mediaPreviewUrl($scenario['organization'], $other['figure']))->assertNotFound();

    // Del mismo evento pero de una propuesta que no tiene asignada.
    $unassigned = CurrentOrganization::run($scenario['organization'], function () use ($scenario): SubmissionFile {
        $submission = Submission::factory()->create(['organization_id' => $scenario['organization']->id, 'event_id' => $scenario['submission']->event_id, 'privacy_notice_version_id' => $scenario['submission']->privacy_notice_version_id]);
        $file = SubmissionFile::factory()->attachedTo($submission->id)->create([
            'organization_id' => $scenario['organization']->id,
            'call_id' => $submission->call_for_submissions_id,
            'mime_type' => 'image/png',
        ]);
        Storage::disk(config('filesystems.private_uploads_disk'))->put($file->storage_path, 'x');

        return $file;
    });

    $this->actingAs($scenario['reviewer'])->get(mediaPreviewUrl($scenario['organization'], $unassigned))->assertForbidden();
});

it('CA-042-42: the preview of a file that is not a JPG or PNG answers 404', function (): void {
    $scenario = mediaScenario(false);

    $this->actingAs($scenario['reviewer'])->get(mediaPreviewUrl($scenario['organization'], $scenario['slides']))->assertNotFound();
});

it('CA-042-43: a valid preview is served privately with the stored type, no sniffing, a generated name, and is audited', function (): void {
    $scenario = mediaScenario(false);

    $response = $this->actingAs($scenario['reviewer'])->get(mediaPreviewUrl($scenario['organization'], $scenario['figure']));

    $response->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Type', 'image/png');
    $disposition = (string) $response->headers->get('Content-Disposition');

    expect((string) $response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
        ->and($disposition)->toStartWith('inline')
        ->and(strtolower($disposition))->not->toContain('zxqautor')
        ->and(Activity::query()->where('event', 'submission_file_previewed')->count())->toBe(1);
});

it('CA-042-44: an image that is no longer on the disk shows its neutral name as unavailable, without a broken image', function (): void {
    $scenario = mediaScenario(false);
    Storage::disk(config('filesystems.private_uploads_disk'))->delete($scenario['figure']->storage_path);

    $html = $this->actingAs($scenario['reviewer'])->get(mediaPageUrl($scenario))->assertOk()->getContent();

    expect($html)->not->toContain(mediaPreviewUrl($scenario['organization'], $scenario['figure']))
        ->and($html)->toContain('archivo-1.png')
        ->and($html)->toContain(__('submission_panel.detail.file_unavailable'));
});
