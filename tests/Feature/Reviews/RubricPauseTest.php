<?php

declare(strict_types=1);

use App\Actions\Reviews\PauseRubric;
use App\Actions\Reviews\PublishRubric;
use App\Actions\Reviews\ResumeRubric;
use App\Actions\Reviews\SaveRubric;
use App\Actions\Reviews\SubmitReview;
use App\Enums\OrganizationRole;
use App\Enums\ReviewAssignmentStatus;
use App\Enums\RubricStatus;
use App\Exceptions\Domain\NoPublishedRubric;
use App\Exceptions\Domain\RubricPaused;
use App\Models\Event;
use App\Models\EventAssignment;
use App\Models\Organization;
use App\Models\Review;
use App\Models\ReviewAnswer;
use App\Models\ReviewAssignment;
use App\Models\Rubric;
use App\Models\RubricCriterion;
use App\Models\Submission;
use App\Models\SubmissionType;
use App\Models\User;
use App\Support\Reviews\BlindReview;
use App\Support\Reviews\PublishedRubrics;
use App\Support\Reviews\ReviewCoverage;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Memberships;

uses(RefreshDatabase::class);

/*
 * Plan 042, bloque A: pausar y reanudar una rúbrica publicada (F1 y F2).
 */

afterEach(function (): void {
    CurrentOrganization::forget();
});

/**
 * Una organización con un evento, una propuesta, la versión 1 publicada de su tipo (un criterio de calificación
 * de 1 a 5 y uno de texto), un organizador y un evaluador con su asignación pendiente.
 *
 * @return array{organization: Organization, event: Event, submission: Submission, rubric: Rubric, scale: RubricCriterion, comment: RubricCriterion, organizer: User, reviewer: User, assignment: ReviewAssignment}
 */
function pauseScenario(): array
{
    $organization = Memberships::organization();
    $event = Event::factory()->create(['organization_id' => $organization->id]);
    $submission = Submission::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);
    $rubric = pauseRubric($organization, $event, $submission->submission_type_id, 1, RubricStatus::Published);
    [$scale, $comment] = pauseCriteria($organization, $rubric);

    $organizer = Memberships::attach(User::factory()->create(), $organization, OrganizationRole::Organizer);
    $reviewer = Memberships::attach(User::factory()->create(), $organization, OrganizationRole::Reviewer);
    EventAssignment::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'user_id' => $reviewer->id]);
    $assignment = ReviewAssignment::factory()->create([
        'organization_id' => $organization->id,
        'event_id' => $event->id,
        'submission_id' => $submission->id,
        'reviewer_id' => $reviewer->id,
    ]);

    return compact('organization', 'event', 'submission', 'rubric', 'scale', 'comment', 'organizer', 'reviewer', 'assignment');
}

/** @param  array<string, mixed>  $attributes */
function pauseRubric(Organization $organization, Event $event, string $typeId, int $version, RubricStatus $status, array $attributes = []): Rubric
{
    return Rubric::factory()->create([
        'organization_id' => $organization->id,
        'event_id' => $event->id,
        'submission_type_id' => $typeId,
        'version' => $version,
        'status' => $status,
        ...$attributes,
    ]);
}

/** @return array{0: RubricCriterion, 1: RubricCriterion} */
function pauseCriteria(Organization $organization, Rubric $rubric): array
{
    $criterion = fn (int $position, array $attributes) => RubricCriterion::factory()->create([
        'organization_id' => $organization->id,
        'rubric_id' => $rubric->id,
        'position' => $position,
        ...$attributes,
    ]);

    return [
        $criterion(1, ['label' => ['es' => 'Relevancia']]),
        $criterion(2, ['label' => ['es' => 'Comentario'], 'kind' => 'text']),
    ];
}

/**
 * @param  array<string, mixed>  $scenario
 * @return array<string, int|string>
 */
function pauseAnswers(array $scenario, int $scale = 4): array
{
    return [$scenario['scale']->id => $scale, $scenario['comment']->id => 'Comentario del evaluador'];
}

/** @param  array<string, mixed>  $scenario */
function pauseStatus(array $scenario, ?Rubric $rubric = null): RubricStatus
{
    $id = ($rubric ?? $scenario['rubric'])->id;

    return CurrentOrganization::run($scenario['organization'], fn (): RubricStatus => Rubric::query()->findOrFail($id)->status);
}

it('CA-042-23: the database accepts paused and rejects any other status', function (): void {
    $scenario = pauseScenario();
    $rubric = $scenario['rubric'];

    DB::table('rubrics')->where('id', $rubric->id)->update(['status' => 'paused']);
    expect(DB::table('rubrics')->where('id', $rubric->id)->value('status'))->toBe('paused');

    expect(fn () => DB::table('rubrics')->where('id', $rubric->id)->update(['status' => 'archived']))
        ->toThrow(QueryException::class);
});

it('CA-042-1: pausing a published rubric keeps its version and criteria and is audited', function (): void {
    $scenario = pauseScenario();

    $paused = app(PauseRubric::class)->handle($scenario['organizer'], $scenario['rubric']);

    expect($paused->status)->toBe(RubricStatus::Paused)
        ->and($paused->version)->toBe(1)
        ->and(pauseStatus($scenario))->toBe(RubricStatus::Paused)
        ->and(CurrentOrganization::run($scenario['organization'], fn (): int => RubricCriterion::query()->where('rubric_id', $scenario['rubric']->id)->count()))->toBe(2);

    $log = Activity::query()->where('event', 'rubric_paused')->sole();
    expect($log->causer_id)->toBe($scenario['organizer']->id)
        ->and($log->properties->get('old'))->toBe(['status' => 'published'])
        ->and($log->properties->get('new'))->toBe(['status' => 'paused'])
        ->and($log->properties->get('version'))->toBe(1);
});

it('CA-042-2: resuming a paused rubric publishes it again with the same version and is audited', function (): void {
    $scenario = pauseScenario();
    app(PauseRubric::class)->handle($scenario['organizer'], $scenario['rubric']);

    $resumed = app(ResumeRubric::class)->handle($scenario['organizer'], $scenario['rubric']);

    expect($resumed->status)->toBe(RubricStatus::Published)
        ->and($resumed->version)->toBe(1);

    $log = Activity::query()->where('event', 'rubric_resumed')->sole();
    expect($log->properties->get('old'))->toBe(['status' => 'paused'])
        ->and($log->properties->get('new'))->toBe(['status' => 'published']);
});

it('CA-042-3: a draft rubric cannot be paused', function (): void {
    $scenario = pauseScenario();
    $draft = pauseRubric($scenario['organization'], $scenario['event'], $scenario['submission']->submission_type_id, 2, RubricStatus::Draft);

    expect(fn () => app(PauseRubric::class)->handle($scenario['organizer'], $draft))->toThrow(ValidationException::class)
        ->and(pauseStatus($scenario, $draft))->toBe(RubricStatus::Draft)
        ->and(Activity::query()->where('event', 'rubric_paused')->count())->toBe(0);
});

it('CA-042-4: pausing a paused rubric or resuming a published one is rejected without a second audit entry', function (): void {
    $scenario = pauseScenario();

    expect(fn () => app(ResumeRubric::class)->handle($scenario['organizer'], $scenario['rubric']))->toThrow(ValidationException::class);

    app(PauseRubric::class)->handle($scenario['organizer'], $scenario['rubric']);

    expect(fn () => app(PauseRubric::class)->handle($scenario['organizer'], $scenario['rubric']))->toThrow(ValidationException::class)
        ->and(Activity::query()->where('event', 'rubric_paused')->count())->toBe(1)
        ->and(Activity::query()->where('event', 'rubric_resumed')->count())->toBe(0);
});

it('CA-042-5: the second of two pause requests on the same rubric is rejected and only one entry is audited', function (): void {
    $scenario = pauseScenario();
    // Dos instancias con el mismo registro desactualizado, como dos peticiones que leyeron antes de que la otra escribiera.
    $stale = Rubric::query()->withoutGlobalScopes()->findOrFail($scenario['rubric']->id);

    app(PauseRubric::class)->handle($scenario['organizer'], $scenario['rubric']);

    expect(fn () => app(PauseRubric::class)->handle($scenario['organizer'], $stale))->toThrow(ValidationException::class)
        ->and(Activity::query()->where('event', 'rubric_paused')->count())->toBe(1);
});

it('CA-042-6: submitting a review against a paused rubric throws RubricPaused and stores nothing', function (): void {
    $scenario = pauseScenario();
    app(PauseRubric::class)->handle($scenario['organizer'], $scenario['rubric']);

    try {
        app(SubmitReview::class)->handle($scenario['reviewer'], $scenario['assignment'], pauseAnswers($scenario));
        $this->fail('Debía rechazarse por la pausa.');
    } catch (RubricPaused $exception) {
        expect($exception->getMessage())->toContain(RubricPaused::CODE);
    }

    CurrentOrganization::run($scenario['organization'], function () use ($scenario): void {
        expect(Review::query()->count())->toBe(0)
            ->and(ReviewAnswer::query()->count())->toBe(0)
            ->and(ReviewAssignment::query()->findOrFail($scenario['assignment']->id)->status)->toBe(ReviewAssignmentStatus::Pending);
    });
});

it('CA-042-7: saving a draft against a paused rubric is rejected the same way', function (): void {
    $scenario = pauseScenario();
    app(PauseRubric::class)->handle($scenario['organizer'], $scenario['rubric']);

    expect(fn () => app(SubmitReview::class)->handle($scenario['reviewer'], $scenario['assignment'], pauseAnswers($scenario), true))
        ->toThrow(RubricPaused::class);
});

it('CA-042-9: after resuming, the reviewer grades again and the draft saved before the pause is still there', function (): void {
    $scenario = pauseScenario();
    app(SubmitReview::class)->handle($scenario['reviewer'], $scenario['assignment'], pauseAnswers($scenario, 3), true);

    app(PauseRubric::class)->handle($scenario['organizer'], $scenario['rubric']);
    app(ResumeRubric::class)->handle($scenario['organizer'], $scenario['rubric']);

    CurrentOrganization::run($scenario['organization'], function () use ($scenario): void {
        expect(ReviewAnswer::query()->where('rubric_criterion_id', $scenario['scale']->id)->value('value_int'))->toBe(3);
    });

    $review = app(SubmitReview::class)->handle($scenario['reviewer'], $scenario['assignment'], pauseAnswers($scenario, 5));

    expect($review->revision)->toBe(1)
        ->and($review->submitted_at)->not->toBeNull();
});

it('CA-042-10: pausing one type does not stop grading proposals of another type of the same event', function (): void {
    $scenario = pauseScenario();
    $otherType = SubmissionType::factory()->create(['organization_id' => $scenario['organization']->id, 'event_id' => $scenario['event']->id]);
    $otherSubmission = Submission::factory()->create([
        'organization_id' => $scenario['organization']->id,
        'event_id' => $scenario['event']->id,
        'submission_type_id' => $otherType->id,
        // Un evento tiene un solo aviso por versión: la segunda propuesta reutiliza el de la primera.
        'privacy_notice_version_id' => $scenario['submission']->privacy_notice_version_id,
    ]);
    $otherRubric = pauseRubric($scenario['organization'], $scenario['event'], $otherType->id, 1, RubricStatus::Published);
    [$otherScale, $otherComment] = pauseCriteria($scenario['organization'], $otherRubric);
    $otherAssignment = ReviewAssignment::factory()->create([
        'organization_id' => $scenario['organization']->id,
        'event_id' => $scenario['event']->id,
        'submission_id' => $otherSubmission->id,
        'reviewer_id' => $scenario['reviewer']->id,
    ]);

    app(PauseRubric::class)->handle($scenario['organizer'], $scenario['rubric']);

    $review = app(SubmitReview::class)->handle($scenario['reviewer'], $otherAssignment, [$otherScale->id => 4, $otherComment->id => 'Bien']);

    expect($review->rubric_id)->toBe($otherRubric->id);
});

it('CA-042-12: pausing and resuming leaves the recorded reviews untouched', function (): void {
    $scenario = pauseScenario();
    $review = app(SubmitReview::class)->handle($scenario['reviewer'], $scenario['assignment'], pauseAnswers($scenario, 4));
    $before = CurrentOrganization::run($scenario['organization'], fn (): array => [
        Review::query()->get(['id', 'rubric_id', 'revision', 'submitted_at'])->toArray(),
        ReviewAnswer::query()->orderBy('id')->get(['rubric_criterion_id', 'value_int', 'value_text'])->toArray(),
    ]);

    app(PauseRubric::class)->handle($scenario['organizer'], $scenario['rubric']);
    $during = CurrentOrganization::run($scenario['organization'], fn (): array => [
        Review::query()->get(['id', 'rubric_id', 'revision', 'submitted_at'])->toArray(),
        ReviewAnswer::query()->orderBy('id')->get(['rubric_criterion_id', 'value_int', 'value_text'])->toArray(),
    ]);
    app(ResumeRubric::class)->handle($scenario['organizer'], $scenario['rubric']);
    $after = CurrentOrganization::run($scenario['organization'], fn (): array => [
        Review::query()->get(['id', 'rubric_id', 'revision', 'submitted_at'])->toArray(),
        ReviewAnswer::query()->orderBy('id')->get(['rubric_criterion_id', 'value_int', 'value_text'])->toArray(),
    ]);

    expect($during)->toBe($before)
        ->and($after)->toBe($before)
        ->and($review->rubric_id)->toBe($scenario['rubric']->id);
});

it('CA-042-13: with version 1 published and version 2 paused, grading is paused and never done with version 1', function (): void {
    $scenario = pauseScenario();
    $v2 = pauseRubric($scenario['organization'], $scenario['event'], $scenario['submission']->submission_type_id, 2, RubricStatus::Published);
    pauseCriteria($scenario['organization'], $v2);
    app(PauseRubric::class)->handle($scenario['organizer'], $v2);

    expect(fn () => app(SubmitReview::class)->handle($scenario['reviewer'], $scenario['assignment'], pauseAnswers($scenario)))
        ->toThrow(RubricPaused::class);

    CurrentOrganization::run($scenario['organization'], function () use ($scenario, $v2): void {
        expect(PublishedRubrics::latestFor($scenario['event']->id, $scenario['submission']->submission_type_id)?->id)->toBe($v2->id)
            ->and(Review::query()->count())->toBe(0);
    });
});

it('CA-042-14: a paused version keeps its own blind-review mode instead of falling back to an older one', function (): void {
    $scenario = pauseScenario();
    $v2 = pauseRubric($scenario['organization'], $scenario['event'], $scenario['submission']->submission_type_id, 2, RubricStatus::Paused, ['blind_review' => true]);

    CurrentOrganization::run($scenario['organization'], function () use ($scenario, $v2): void {
        expect($scenario['rubric']->blind_review)->toBeFalse()
            ->and($v2->blind_review)->toBeTrue()
            ->and(BlindReview::appliesTo($scenario['submission']))->toBeTrue();
    });
});

it('CA-042-15: the coverage minimum comes from the paused version, not from an older published one', function (): void {
    $scenario = pauseScenario();
    pauseRubric($scenario['organization'], $scenario['event'], $scenario['submission']->submission_type_id, 2, RubricStatus::Paused, ['min_reviewers' => 3]);

    CurrentOrganization::run($scenario['organization'], function () use ($scenario): void {
        expect(ReviewCoverage::for($scenario['event'])->minimumFor($scenario['submission']->submission_type_id))->toBe(3);
    });
});

it('CA-042-16: publishing a newer version while another is paused makes the newer one current and leaves the paused one alone', function (): void {
    $scenario = pauseScenario();
    $typeId = $scenario['submission']->submission_type_id;
    $v2 = pauseRubric($scenario['organization'], $scenario['event'], $typeId, 2, RubricStatus::Published);
    pauseCriteria($scenario['organization'], $v2);
    app(PauseRubric::class)->handle($scenario['organizer'], $v2);

    $v3 = pauseRubric($scenario['organization'], $scenario['event'], $typeId, 3, RubricStatus::Draft);
    [$scale3, $comment3] = pauseCriteria($scenario['organization'], $v3);
    app(PublishRubric::class)->handle($scenario['organizer'], $v3);

    $review = app(SubmitReview::class)->handle($scenario['reviewer'], $scenario['assignment'], [$scale3->id => 4, $comment3->id => 'Bien']);

    expect($review->rubric_id)->toBe($v3->id)
        ->and(pauseStatus($scenario, $v2))->toBe(RubricStatus::Paused);
});

it('CA-042-17: a type without any published or paused rubric still reports that there is no published rubric', function (): void {
    $scenario = pauseScenario();
    CurrentOrganization::run($scenario['organization'], fn () => Rubric::query()->whereKey($scenario['rubric']->id)->update(['status' => RubricStatus::Draft]));

    expect(fn () => app(SubmitReview::class)->handle($scenario['reviewer'], $scenario['assignment'], pauseAnswers($scenario)))
        ->toThrow(NoPublishedRubric::class);
});

it('CA-042-18: a paused rubric without reviews is edited in place and stays paused; with reviews it versions into a new draft', function (): void {
    $scenario = pauseScenario();
    app(PauseRubric::class)->handle($scenario['organizer'], $scenario['rubric']);
    $data = [
        'submission_type_id' => $scenario['submission']->submission_type_id,
        'blind_review' => false,
        'min_reviewers' => 3,
        'discrepancy_threshold' => 2,
        'criteria' => [['label' => ['es' => 'Relevancia'], 'kind' => 'scale', 'scale_min' => 1, 'scale_max' => 5, 'weight' => 1]],
    ];

    $edited = app(SaveRubric::class)->handle($scenario['organizer'], $scenario['event'], $data, $scenario['rubric']);

    expect($edited->id)->toBe($scenario['rubric']->id)
        ->and($edited->min_reviewers)->toBe(3)
        ->and(pauseStatus($scenario))->toBe(RubricStatus::Paused);

    // Con una evaluación registrada (la envió antes de la pausa), la edición crea la versión siguiente en borrador.
    app(ResumeRubric::class)->handle($scenario['organizer'], $scenario['rubric']);
    $criterion = CurrentOrganization::run($scenario['organization'], fn (): RubricCriterion => RubricCriterion::query()->where('rubric_id', $scenario['rubric']->id)->orderBy('position')->firstOrFail());
    app(SubmitReview::class)->handle($scenario['reviewer'], $scenario['assignment'], [$criterion->id => 4]);
    app(PauseRubric::class)->handle($scenario['organizer'], $scenario['rubric']);

    $versioned = app(SaveRubric::class)->handle($scenario['organizer'], $scenario['event'], $data, $scenario['rubric']);

    expect($versioned->id)->not->toBe($scenario['rubric']->id)
        ->and($versioned->version)->toBe(2)
        ->and($versioned->status)->toBe(RubricStatus::Draft)
        ->and(pauseStatus($scenario))->toBe(RubricStatus::Paused);
});

it('CA-042-19: only rubrics.manage may pause or resume; a reviewer and a stranger are denied and nothing changes', function (): void {
    $scenario = pauseScenario();
    $stranger = User::factory()->create();

    foreach ([$scenario['reviewer'], $stranger] as $denied) {
        expect(fn () => app(PauseRubric::class)->handle($denied, $scenario['rubric']))->toThrow(AuthorizationException::class);
    }

    expect(pauseStatus($scenario))->toBe(RubricStatus::Published);

    app(PauseRubric::class)->handle($scenario['organizer'], $scenario['rubric']);

    foreach ([$scenario['reviewer'], $stranger] as $denied) {
        expect(fn () => app(ResumeRubric::class)->handle($denied, $scenario['rubric']))->toThrow(AuthorizationException::class);
    }

    expect(pauseStatus($scenario))->toBe(RubricStatus::Paused)
        ->and(Activity::query()->where('event', 'rubric_resumed')->count())->toBe(0);
});

it('CA-042-20: a user of organization A cannot pause or resume a rubric of organization B', function (): void {
    $scenario = pauseScenario();
    $rubricOfB = Rubric::factory()->published()->create();

    expect(fn () => app(PauseRubric::class)->handle($scenario['organizer'], $rubricOfB))->toThrow(AuthorizationException::class)
        ->and($rubricOfB->fresh()->status)->toBe(RubricStatus::Published);

    CurrentOrganization::run($scenario['organization'], function () use ($rubricOfB): void {
        expect(Rubric::query()->whereKey($rubricOfB->id)->exists())->toBeFalse();
    });
});
