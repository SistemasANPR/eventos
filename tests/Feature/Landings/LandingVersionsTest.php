<?php

declare(strict_types=1);

use App\Actions\Landings\CreateEventLanding;
use App\Actions\Landings\PublishEventLanding;
use App\Actions\Landings\RecordLandingVersion;
use App\Actions\Landings\RestoreLandingVersion;
use App\Actions\Landings\SaveLandingDraft;
use App\Enums\OrganizationRole;
use App\Exceptions\Domain\LandingVersionConflict;
use App\Models\Event;
use App\Models\EventLanding;
use App\Models\LandingImage;
use App\Models\LandingVersion;
use App\Models\User;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Memberships;

uses(RefreshDatabase::class);

afterEach(function (): void {
    CurrentOrganization::forget();
});

/**
 * @return array{0: User, 1: Event, 2: EventLanding}
 */
function versionFixture(OrganizationRole $role = OrganizationRole::OrgAdmin): array
{
    $organization = Memberships::organization();
    $user = Memberships::attach(User::factory()->create(), $organization, $role);
    $event = Event::factory()->create(['organization_id' => $organization->id, 'locales' => ['es', 'en'], 'default_locale' => 'es']);
    $landing = app(CreateEventLanding::class)->handle($user, $event);

    return [$user, $event, $landing];
}

/**
 * @param  list<array<string, mixed>>  $extra
 * @return list<array<string, mixed>>
 */
function versionBlocks(EventLanding $landing, array $extra): array
{
    return [...$landing->fresh()->draft_blocks, ...$extra];
}

function versionSave(User $user, EventLanding $landing, string $text): EventLanding
{
    $current = $landing->fresh();

    return app(SaveLandingDraft::class)->handle($user, $current, versionBlocks($current, [['type' => 'rich_text', 'html' => ['es' => "<p>{$text}</p>"]]]), $current->version);
}

/** @return list<LandingVersion> */
function versionsOf(Event $event, EventLanding $landing): array
{
    return CurrentOrganization::run($event->organization, fn (): array => LandingVersion::query()->where('event_landing_id', $landing->id)->oldest('created_at')->oldest('id')->get()->all());
}

it('CA-038-45: publishing and saving the draft leave a version with author and date; saving the same thing twice does not repeat it', function (): void {
    [$user, $event, $landing] = versionFixture();

    $saved = versionSave($user, $landing, 'Uno');
    app(SaveLandingDraft::class)->handle($user, $saved->fresh(), $saved->fresh()->draft_blocks, $saved->fresh()->version);
    $published = app(PublishEventLanding::class)->handle($user, $saved->fresh());

    $versions = versionsOf($event, $landing);

    expect($versions)->toHaveCount(2)
        ->and($versions[0]->kind)->toBe('draft')
        ->and($versions[1]->kind)->toBe('published')
        ->and($versions[1]->created_by)->toBe($user->id)
        ->and($versions[1]->created_at)->not->toBeNull()
        ->and($versions[1]->landing_version)->toBe($published->version)
        ->and($versions[1]->blocks)->toBe($published->published_blocks)
        ->and($versions[0]->organization_id)->toBe($event->organization_id)
        ->and($versions[0]->event_id)->toBe($event->id);
});

it('CA-038-45: publishing with blocks saves one version, not a draft one and a published one', function (): void {
    [$user, $event, $landing] = versionFixture();

    app(PublishEventLanding::class)->handle($user, $landing->fresh(), versionBlocks($landing, [['type' => 'rich_text', 'html' => ['es' => '<p>Nuevo</p>']]]), $landing->fresh()->version);

    expect(array_map(fn (LandingVersion $version): string => $version->kind, versionsOf($event, $landing)))->toBe(['published']);
});

it('CA-038-45: the last 30 versions of each landing are kept and the oldest are pruned', function (): void {
    [$user, $event, $landing] = versionFixture();
    $record = app(RecordLandingVersion::class);

    CurrentOrganization::run($event->organization, function () use ($record, $user, $landing): void {
        foreach (range(1, 35) as $n) {
            $record->handle($user, $landing->fresh(), [['id' => (string) Str::uuid(), 'type' => 'spacer', 'size' => 'md', 'n' => $n]], LandingVersion::KIND_DRAFT);
        }
    });

    $versions = versionsOf($event, $landing);

    expect($versions)->toHaveCount(LandingVersion::KEEP)
        ->and($versions[0]->blocks[0]['n'])->toBe(6)
        ->and($versions[29]->blocks[0]['n'])->toBe(35);
});

it('CA-038-45: restoring a version makes the draft equal to it, keeps what is published and logs it without the content', function (): void {
    [$user, $event, $landing] = versionFixture();
    $first = versionSave($user, $landing, 'Versión uno');
    app(PublishEventLanding::class)->handle($user, $first->fresh());
    $publishedBefore = $landing->fresh()->published_blocks;

    versionSave($user, $landing, 'Versión dos');
    $oldVersion = collect(versionsOf($event, $landing))->last();
    versionSave($user, $landing, 'Versión tres');
    $current = $landing->fresh();

    $restored = app(RestoreLandingVersion::class)->handle($user, $current, $oldVersion->id, $current->version);

    expect($restored->draft_blocks)->toEqual($oldVersion->blocks)
        ->and($restored->published_blocks)->toEqual($publishedBefore)
        ->and($restored->version)->toBe($current->version + 1)
        ->and($restored->hasUnpublishedChanges())->toBeTrue();

    // Antes de reemplazar el borrador se guardó una foto de él.
    $kinds = array_map(fn (LandingVersion $version): string => $version->kind, versionsOf($event, $landing));
    expect($kinds)->toContain('restore');

    $log = Activity::query()->where('event', 'landing_version_restored')->firstOrFail();
    $logged = (string) json_encode($log->properties);

    expect($log->properties['restored_version_id'])->toBe($oldVersion->id);
    expect($logged)->not->toContain('Versión uno');
    expect($logged)->not->toContain('blocks');
});

it('CA-038-45: restoring what the draft already is changes nothing, and a stale editor version is a conflict', function (): void {
    [$user, $event, $landing] = versionFixture();
    versionSave($user, $landing, 'Uno');
    $current = $landing->fresh();
    $version = versionsOf($event, $landing)[0];

    $same = app(RestoreLandingVersion::class)->handle($user, $current, $version->id, $current->version);

    expect($same->version)->toBe($current->version)
        ->and(Activity::query()->where('event', 'landing_version_restored')->count())->toBe(0);

    expect(fn () => app(RestoreLandingVersion::class)->handle($user, $current, $version->id, $current->version - 1))->toThrow(LandingVersionConflict::class);
});

it('CA-038-45: a version of another landing or organization is not found', function (): void {
    [$user, $event, $landing] = versionFixture();
    [$otherUser, $otherEvent, $otherLanding] = versionFixture();
    versionSave($otherUser, $otherLanding, 'Ajena');
    $foreign = versionsOf($otherEvent, $otherLanding)[0];
    $current = $landing->fresh();

    expect(fn () => app(RestoreLandingVersion::class)->handle($user, $current, $foreign->id, $current->version))->toThrow(ModelNotFoundException::class)
        ->and(fn () => app(RestoreLandingVersion::class)->handle($user, $current, (string) Str::uuid(), $current->version))->toThrow(ModelNotFoundException::class);

    expect($landing->fresh()->draft_blocks)->toBe($current->draft_blocks);
});

it('CA-038-45: only org_admin and organizer restore versions; a reviewer, a member without role and an outside admin cannot', function (): void {
    [$admin, $event, $landing] = versionFixture();
    $organizer = Memberships::attach(User::factory()->create(), $event->organization, OrganizationRole::Organizer);
    $reviewer = Memberships::attach(User::factory()->create(), $event->organization, OrganizationRole::Reviewer);
    $nobody = Memberships::attach(User::factory()->create(), $event->organization, null);
    [$outsider] = versionFixture();
    versionSave($admin, $landing, 'Uno');
    $version = versionsOf($event, $landing)[0];

    $can = fn (User $user): bool => CurrentOrganization::run(
        $event->organization,
        fn (): bool => Gate::forUser($user->unsetRelation('roles')->unsetRelation('permissions'))->allows('restoreLandingVersion', $event),
    );

    expect($can($admin))->toBeTrue()->and($can($organizer))->toBeTrue()
        ->and($can($reviewer))->toBeFalse()->and($can($nobody))->toBeFalse()->and($can($outsider))->toBeFalse();

    foreach ([$reviewer, $nobody, $outsider] as $denied) {
        $current = $landing->fresh();
        expect(fn () => app(RestoreLandingVersion::class)->handle($denied, $current, $version->id, $current->version))->toThrow(AuthorizationException::class);
    }
});

it('CA-038-45: an image used by a version survives a later publish, and a version whose image is gone is not restored', function (): void {
    [$user, $event, $landing] = versionFixture();
    $image = CurrentOrganization::run($event->organization, fn (): LandingImage => LandingImage::factory()->create(['event_landing_id' => $landing->id]));
    $gallery = ['type' => 'image_gallery', 'images' => [['image' => ['id' => $image->id], 'alt' => ['es' => 'Foto']]]];

    $current = $landing->fresh();
    app(PublishEventLanding::class)->handle($user, $current, versionBlocks($landing, [$gallery]), $current->version);
    $withImage = versionsOf($event, $landing)[0];

    // Se publica otra cosa sin la galería: la imagen sigue existiendo porque la versión anterior la usa.
    $current = $landing->fresh();
    app(PublishEventLanding::class)->handle($user, $current, array_values(array_filter($current->draft_blocks, fn (array $block): bool => $block['type'] !== 'image_gallery')), $current->version);

    expect(CurrentOrganization::run($event->organization, fn (): bool => LandingImage::query()->whereKey($image->id)->exists()))->toBeTrue();

    $current = $landing->fresh();
    $restored = app(RestoreLandingVersion::class)->handle($user, $current, $withImage->id, $current->version);
    expect(array_column($restored->draft_blocks, 'type'))->toContain('image_gallery');

    // Si la imagen desapareció de verdad, la restauración se rechaza entera.
    CurrentOrganization::run($event->organization, fn () => LandingImage::query()->whereKey($image->id)->firstOrFail()->delete());
    $current = $landing->fresh();
    $other = versionsOf($event, $landing)[1];

    expect(fn () => app(RestoreLandingVersion::class)->handle($user, $current, $withImage->id, $current->version))->toThrow(ValidationException::class)
        ->and($other)->not->toBeNull();
});
