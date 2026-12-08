<?php

declare(strict_types=1);

use App\Actions\Privacy\DeletePrivacyNotice;
use App\Enums\OrganizationRole;
use App\Models\CallForSubmissions;
use App\Models\Event;
use App\Models\Organization;
use App\Models\PrivacyNotice;
use App\Models\Submission;
use App\Models\User;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Memberships;

uses(RefreshDatabase::class);

afterEach(function (): void {
    CurrentOrganization::forget();
});

/** @return array{0: Organization, 1: Event, 2: User} */
function deleteNoticeScenario(): array
{
    $organization = Memberships::organization();
    $admin = Memberships::attach(User::factory()->create(), $organization, OrganizationRole::OrgAdmin);
    $event = Event::factory()->create(['organization_id' => $organization->id, 'locales' => ['es'], 'default_locale' => 'es']);

    return [$organization, $event, $admin];
}

function noticeOf(Organization $organization, Event $event, int $version, bool $published): PrivacyNotice
{
    $factory = PrivacyNotice::factory();

    return ($published ? $factory->published() : $factory)
        ->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'version' => $version]);
}

it('CA-039-1: an admin deletes a draft', function (): void {
    [$organization, $event, $admin] = deleteNoticeScenario();
    $draft = noticeOf($organization, $event, 1, false);

    app(DeletePrivacyNotice::class)->handle($admin, $draft);

    expect(DB::table('privacy_notices')->where('id', $draft->id)->exists())->toBeFalse();
});

it('CA-039-2: an admin deletes a published version that nobody accepted', function (): void {
    [$organization, $event, $admin] = deleteNoticeScenario();
    noticeOf($organization, $event, 1, true);
    $second = noticeOf($organization, $event, 2, true);

    app(DeletePrivacyNotice::class)->handle($admin, $second);

    expect(DB::table('privacy_notices')->where('id', $second->id)->exists())->toBeFalse()
        ->and(DB::table('privacy_notices')->where('event_id', $event->id)->count())->toBe(1);
});

it('CA-039-3: a published version accepted by a submission is not deleted', function (): void {
    [$organization, $event, $admin] = deleteNoticeScenario();
    $notice = noticeOf($organization, $event, 1, true);
    $call = CallForSubmissions::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);
    Submission::factory()->create([
        'organization_id' => $organization->id,
        'event_id' => $event->id,
        'privacy_notice_version_id' => $notice->id,
        'call_for_submissions_id' => $call->id,
        'submission_type_id' => $call->submission_type_id,
    ]);

    expect(fn () => app(DeletePrivacyNotice::class)->handle($admin, $notice))->toThrow(ValidationException::class);
    expect(DB::table('privacy_notices')->where('id', $notice->id)->exists())->toBeTrue();
});

it('CA-039-4: the only published version of an event with a call in use is not deleted', function (): void {
    [$organization, $event, $admin] = deleteNoticeScenario();
    $notice = noticeOf($organization, $event, 1, true);
    CallForSubmissions::factory()->published()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);

    expect(fn () => app(DeletePrivacyNotice::class)->handle($admin, $notice))->toThrow(ValidationException::class);
    expect(DB::table('privacy_notices')->where('id', $notice->id)->exists())->toBeTrue();
});

it('CA-039-4: the only published version can go when the event has only draft calls or none', function (): void {
    [$organization, $event, $admin] = deleteNoticeScenario();
    $notice = noticeOf($organization, $event, 1, true);
    CallForSubmissions::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id]);

    app(DeletePrivacyNotice::class)->handle($admin, $notice);

    expect(DB::table('privacy_notices')->where('event_id', $event->id)->count())->toBe(0);
});

it('CA-039-5: only an org_admin of the organization may delete', function (): void {
    [$organization, $event] = deleteNoticeScenario();
    $draft = noticeOf($organization, $event, 1, false);
    $organizer = Memberships::attach(User::factory()->create(), $organization, OrganizationRole::Organizer);
    $foreignAdmin = Memberships::attach(User::factory()->create(), Memberships::organization(), OrganizationRole::OrgAdmin);

    foreach ([$organizer, $foreignAdmin] as $actor) {
        expect(fn () => app(DeletePrivacyNotice::class)->handle($actor, $draft))->toThrow(AuthorizationException::class);
    }

    expect(DB::table('privacy_notices')->where('id', $draft->id)->exists())->toBeTrue();
});

it('CA-039-7: the deletion is audited without the text of the notice', function (): void {
    [$organization, $event, $admin] = deleteNoticeScenario();
    $draft = noticeOf($organization, $event, 1, false);

    app(DeletePrivacyNotice::class)->handle($admin, $draft);

    $entry = Activity::query()->where('event', 'privacy_notice_deleted')->sole();

    expect($entry->causer_id)->toBe($admin->id)
        ->and($entry->properties['event_id'])->toBe($event->id)
        ->and($entry->properties['version'])->toBe(1)
        ->and(json_encode($entry->properties))->not->toContain('Aviso');
});
