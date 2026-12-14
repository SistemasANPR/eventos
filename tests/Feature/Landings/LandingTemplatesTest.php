<?php

declare(strict_types=1);

use App\Actions\Landings\ApplyLandingTemplate;
use App\Actions\Landings\CreateEventLanding;
use App\Actions\Landings\DeleteLandingTemplate;
use App\Actions\Landings\SaveLandingTemplate;
use App\Enums\OrganizationRole;
use App\Models\Event;
use App\Models\EventLanding;
use App\Models\LandingImage;
use App\Models\LandingTemplate;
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
function templateFixture(OrganizationRole $role = OrganizationRole::OrgAdmin): array
{
    $organization = Memberships::organization();
    $user = Memberships::attach(User::factory()->create(), $organization, $role);
    $event = Event::factory()->create(['organization_id' => $organization->id, 'locales' => ['es', 'en'], 'default_locale' => 'es']);
    $landing = app(CreateEventLanding::class)->handle($user, $event);

    return [$user, $event, $landing];
}

/** @return list<array<string, mixed>> un contenedor con una columna que lleva un encabezado y un icono */
function templateSection(): array
{
    return [[
        'type' => 'columns',
        'columns' => [['blocks' => [
            ['type' => 'heading', 'text' => ['es' => 'Hola', 'en' => 'Hello'], 'level' => 'h2'],
            ['type' => 'icon', 'icon' => 'pin', 'label' => ['es' => 'Sede']],
        ]]],
    ]];
}

it('CA-038-44: a section is saved as a template for the organization with the blocks already validated', function (): void {
    [$user, $event] = templateFixture();

    $template = app(SaveLandingTemplate::class)->handle($user, $event, '  Sección   de bienvenida ', LandingTemplate::SCOPE_SECTION, templateSection());

    expect($template->name)->toBe('Sección de bienvenida')
        ->and($template->scope)->toBe('section')
        ->and($template->organization_id)->toBe($event->organization_id)
        ->and($template->created_by)->toBe($user->id)
        ->and($template->blocks)->toHaveCount(1)
        ->and($template->blocks[0]['type'])->toBe('columns')
        ->and($template->blocks[0]['columns'][0]['blocks'][0]['text'])->toBe(['es' => 'Hola', 'en' => 'Hello']);
});

it('CA-038-44: the template never keeps images, and the site header and footer are left out of a whole landing', function (): void {
    [$user, $event, $landing] = templateFixture();
    $image = CurrentOrganization::run($event->organization, fn (): LandingImage => LandingImage::factory()->create(['event_landing_id' => $landing->id]));

    $blocks = [
        ...$landing->draft_blocks,
        ['type' => 'image_gallery', 'images' => [['image' => ['id' => $image->id], 'alt' => ['es' => 'Foto']]]],
        ['type' => 'image', 'image' => ['id' => $image->id], 'alt' => ['es' => 'Foto']],
        ['type' => 'columns', 'columns' => [['blocks' => [['type' => 'image', 'image' => ['id' => $image->id], 'alt' => ['es' => 'Foto']]]]]],
    ];

    $template = app(SaveLandingTemplate::class)->handle($user, $event, 'Landing completa', LandingTemplate::SCOPE_LANDING, $blocks);
    $types = array_column($template->blocks, 'type');

    expect($types)->not->toContain('site_header')->and($types)->not->toContain('site_footer')
        ->and(json_encode($template->blocks))->not->toContain($image->id);

    $gallery = collect($template->blocks)->firstWhere('type', 'image_gallery');
    $image = collect($template->blocks)->firstWhere('type', 'image');

    expect($gallery['images'])->toBe([])->and($image['image'])->toBeNull();
});

it('CA-038-44: the name, the content and the limits are validated', function (): void {
    [$user, $event] = templateFixture();
    $save = fn (string $name, string $scope, mixed $blocks): LandingTemplate => app(SaveLandingTemplate::class)->handle($user, $event, $name, $scope, $blocks);

    expect(fn () => $save('   ', 'section', templateSection()))->toThrow(ValidationException::class)
        ->and(fn () => $save(str_repeat('a', 81), 'section', templateSection()))->toThrow(ValidationException::class)
        ->and(fn () => $save('Ok', 'everything', templateSection()))->toThrow(ValidationException::class)
        ->and(fn () => $save('Ok', 'section', []))->toThrow(ValidationException::class)
        ->and(fn () => $save('Ok', 'section', [...templateSection(), ...templateSection()]))->toThrow(ValidationException::class)
        ->and(fn () => $save('Ok', 'section', [['type' => 'script']]))->toThrow(ValidationException::class)
        ->and(fn () => $save('Ok', 'section', [['type' => 'heading']]))->toThrow(ValidationException::class)
        // Un bloque ligado a datos de este evento no viaja a otro: patrocinadores de categorías elegidas.
        ->and(fn () => $save('Ok', 'section', [['type' => 'sponsors', 'mode' => 'custom']]))->toThrow(ValidationException::class);

    expect(CurrentOrganization::run($event->organization, fn (): int => LandingTemplate::query()->count()))->toBe(0);
});

it('CA-038-44: an organization keeps at most 50 templates', function (): void {
    [$user, $event] = templateFixture();
    CurrentOrganization::run($event->organization, fn () => LandingTemplate::factory()->count(LandingTemplate::MAX_PER_ORGANIZATION)->create());

    expect(fn () => app(SaveLandingTemplate::class)->handle($user, $event, 'Una más', 'section', templateSection()))->toThrow(ValidationException::class);

    expect(CurrentOrganization::run($event->organization, fn (): int => LandingTemplate::query()->count()))->toBe(LandingTemplate::MAX_PER_ORGANIZATION);
});

it('CA-038-44: inserting a template gives new identifiers every time and does not touch the draft or what is published', function (): void {
    [$user, $event, $landing] = templateFixture();
    $template = app(SaveLandingTemplate::class)->handle($user, $event, 'Bienvenida', 'section', templateSection());
    $before = [$landing->fresh()->draft_blocks, $landing->fresh()->published_blocks, $landing->fresh()->version];

    $first = app(ApplyLandingTemplate::class)->handle($user, $event, $template->id);
    $second = app(ApplyLandingTemplate::class)->handle($user, $event, $template->id);

    $ids = fn (array $blocks): array => [
        $blocks[0]['id'],
        $blocks[0]['columns'][0]['id'],
        $blocks[0]['columns'][0]['blocks'][0]['id'],
        $blocks[0]['columns'][0]['blocks'][1]['id'],
    ];

    expect($first[0]['type'])->toBe('columns')
        ->and($first[0]['columns'][0]['blocks'][0]['type'])->toBe('heading')
        ->and($first[0]['columns'][0]['blocks'][0]['text'])->toBe(['es' => 'Hola', 'en' => 'Hello'])
        ->and($ids($first))->each->toStartWith('new-')
        ->and(array_intersect($ids($first), $ids($second)))->toBe([])
        ->and(count(array_unique($ids($first))))->toBe(4);

    $after = $landing->fresh();

    expect([$after->draft_blocks, $after->published_blocks, $after->version])->toBe($before);
});

it('CA-038-44: deleting a template removes it, and the save and delete are logged without the content', function (): void {
    [$user, $event] = templateFixture();
    $template = app(SaveLandingTemplate::class)->handle($user, $event, 'Para borrar', 'section', templateSection());

    app(DeleteLandingTemplate::class)->handle($user, $event, $template->id);

    expect(CurrentOrganization::run($event->organization, fn (): int => LandingTemplate::query()->count()))->toBe(0);

    $logs = Activity::query()->whereIn('event', ['landing_template_saved', 'landing_template_deleted'])->get();

    $logged = (string) json_encode($logs->map->properties);

    expect($logs->pluck('event')->sort()->values()->all())->toBe(['landing_template_deleted', 'landing_template_saved']);
    expect($logged)->not->toContain('Hola');
    expect($logged)->not->toContain('blocks');
    expect($logged)->not->toContain('Para borrar');
});

it('CA-038-44: a template of another organization is not visible: apply and delete answer not found', function (): void {
    [$user, $event] = templateFixture();
    [$otherUser, $otherEvent] = templateFixture();
    $foreign = app(SaveLandingTemplate::class)->handle($otherUser, $otherEvent, 'Ajena', 'section', templateSection());

    expect(fn () => app(ApplyLandingTemplate::class)->handle($user, $event, $foreign->id))->toThrow(ModelNotFoundException::class)
        ->and(fn () => app(DeleteLandingTemplate::class)->handle($user, $event, $foreign->id))->toThrow(ModelNotFoundException::class)
        ->and(fn () => app(DeleteLandingTemplate::class)->handle($user, $event, (string) Str::uuid()))->toThrow(ModelNotFoundException::class);

    expect(CurrentOrganization::run($otherEvent->organization, fn (): int => LandingTemplate::query()->count()))->toBe(1)
        ->and(CurrentOrganization::run($event->organization, fn (): int => LandingTemplate::query()->count()))->toBe(0);
});

it('CA-038-44: only org_admin and organizer manage templates; a reviewer, a member without role and an admin of another organization cannot', function (): void {
    [$admin, $event] = templateFixture();
    $organizer = Memberships::attach(User::factory()->create(), $event->organization, OrganizationRole::Organizer);
    $reviewer = Memberships::attach(User::factory()->create(), $event->organization, OrganizationRole::Reviewer);
    $nobody = Memberships::attach(User::factory()->create(), $event->organization, null);
    [$outsider] = templateFixture();
    $template = app(SaveLandingTemplate::class)->handle($admin, $event, 'De la organización', 'section', templateSection());

    $can = fn (User $user): bool => CurrentOrganization::run(
        $event->organization,
        fn (): bool => Gate::forUser($user->unsetRelation('roles')->unsetRelation('permissions'))->allows('manageLandingTemplates', $event),
    );

    expect($can($admin))->toBeTrue()->and($can($organizer))->toBeTrue()
        ->and($can($reviewer))->toBeFalse()->and($can($nobody))->toBeFalse()->and($can($outsider))->toBeFalse();

    foreach ([$reviewer, $nobody, $outsider] as $denied) {
        expect(fn () => app(SaveLandingTemplate::class)->handle($denied, $event, 'X', 'section', templateSection()))->toThrow(AuthorizationException::class)
            ->and(fn () => app(ApplyLandingTemplate::class)->handle($denied, $event, $template->id))->toThrow(AuthorizationException::class)
            ->and(fn () => app(DeleteLandingTemplate::class)->handle($denied, $event, $template->id))->toThrow(AuthorizationException::class);
    }

    expect(CurrentOrganization::run($event->organization, fn (): int => LandingTemplate::query()->count()))->toBe(1);
});
