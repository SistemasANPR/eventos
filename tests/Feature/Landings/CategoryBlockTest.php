<?php

declare(strict_types=1);

use App\Actions\Landings\ResolveLandingBlocks;
use App\Enums\CallStatus;
use App\Enums\OrganizationRole;
use App\Filament\Resources\Events\Pages\EditEventLanding;
use App\Models\CallForSubmissions;
use App\Models\Event;
use App\Models\EventLanding;
use App\Models\Organization;
use App\Models\SubmissionType;
use App\Models\User;
use App\Support\Landings\LandingBlockRules;
use App\Support\Landings\LandingBlocks;
use App\Support\Tenancy\CurrentOrganization;
use Filament\Facades\Filament;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use Tests\Support\SubmissionTypes;

uses(RefreshDatabase::class);

require_once __DIR__.'/../../Support/form-helpers.php';

beforeEach(function (): void {
    $this->withoutVite();
});

afterEach(function (): void {
    CurrentOrganization::forget();
    Filament::setTenant(null);
});

/** Evento público de la organización, con idiomas es y en. */
function catEvent(?Organization $organization = null): Event
{
    $organization ??= Organization::factory()->create();

    return Event::factory()->published()->create([
        'organization_id' => $organization->id,
        'name' => ['es' => 'Congreso Parques', 'en' => 'Parks Congress'],
        'slug' => 'congreso-'.Str::lower(Str::random(6)),
        'timezone' => 'America/Mexico_City',
        'locales' => ['es', 'en'],
        'default_locale' => 'es',
    ]);
}

/** Convocatoria publicada y abierta de esa categoría. */
function catCall(Event $event, SubmissionType $type, string $title, CallStatus $status = CallStatus::Published): CallForSubmissions
{
    return CurrentOrganization::run($event->organization, fn (): CallForSubmissions => CallForSubmissions::factory()->create([
        'event_id' => $event->id,
        'submission_type_id' => $type->id,
        'title' => ['es' => $title, 'en' => "{$title} (en)"],
        'locales' => ['es', 'en'],
        'status' => $status,
        'opens_at' => now()->subDay(),
        'closes_at' => now()->addDays(10),
    ]));
}

/**
 * @param  array<string, mixed>  $fields
 * @return array<string, mixed>
 */
function catBlock(SubmissionType|string $type, array $fields = []): array
{
    return ['type' => 'category', 'submissionTypeId' => $type instanceof SubmissionType ? $type->id : $type, ...$fields];
}

/**
 * @param  list<array<string, mixed>>  $blocks
 * @return array<string, string> errores por campo, o vacío si pasó
 */
function catErrors(Event $event, array $blocks): array
{
    return CurrentOrganization::run($event->organization, function () use ($event, $blocks): array {
        try {
            LandingBlocks::validate($event, $blocks);
        } catch (ValidationException $exception) {
            return array_map(fn (array $messages): string => $messages[0], $exception->errors());
        }

        return [];
    });
}

/**
 * La landing del evento con esos bloques ya publicados.
 *
 * @param  list<array<string, mixed>>  $blocks
 */
function catPublish(Event $event, array $blocks): EventLanding
{
    $blocks = array_map(fn (array $block): array => ['id' => (string) Str::uuid(), ...$block], $blocks);

    return CurrentOrganization::run($event->organization, fn (): EventLanding => EventLanding::factory()->create([
        'event_id' => $event->id,
        'draft_blocks' => $blocks,
        'published_blocks' => $blocks,
        'published_at' => now(),
    ]));
}

function catUrl(Event $event, string $query = '?lang=es'): string
{
    return "/{$event->organization->slug}/events/{$event->slug}{$query}";
}

it('CA-033-26: a category block keeps the id (lowercase) and what the organizer customizes, with defaults for the rest', function (): void {
    $event = catEvent();
    $type = SubmissionTypes::for($event, 'Póster');
    $clean = CurrentOrganization::run($event->organization, fn (): array => LandingBlocks::validate($event, [
        catBlock(strtoupper($type->id), ['title' => ['es' => 'Pósteres'], 'body' => ['es' => '<p>Texto <script>x</script></p>']]),
    ]));

    expect($clean[0]['type'])->toBe('category')
        ->and($clean[0]['submissionTypeId'])->toBe($type->id)
        ->and($clean[0]['title'])->toBe(['es' => 'Pósteres'])
        ->and($clean[0]['body'])->not->toContain('<script')
        ->and($clean[0]['tone'])->toBe('light')
        ->and($clean[0]['align'])->toBe('start')
        ->and($clean[0]['showCalls'])->toBe('show')
        ->and($clean[0]['showButton'])->toBe('show');
});

it('CA-033-26: the category is required, must be a uuid and the block admits no copy of its data', function (): void {
    $event = catEvent();
    $type = SubmissionTypes::for($event);

    expect(catErrors($event, [['type' => 'category']]))->toHaveKey('blocks.0.submissionTypeId')
        ->and(catErrors($event, [catBlock('no-es-un-uuid')]))->toHaveKey('blocks.0.submissionTypeId')
        ->and(catErrors($event, [catBlock($type, ['name' => 'copia'])]))->toHaveKey('blocks.0.name')
        ->and(catErrors($event, [catBlock($type, ['showCalls' => 'maybe'])]))->toHaveKey('blocks.0.showCalls')
        ->and(catErrors($event, [catBlock($type, ['tone' => 'neon'])]))->toHaveKey('blocks.0.tone')
        ->and(catErrors($event, [catBlock($type, ['title' => ['fr' => 'Bonjour']])]))->toHaveKey('blocks.0.title.fr')
        ->and(catErrors($event, [catBlock($type, ['body' => ['es' => str_repeat('a', LandingBlockRules::MAX_CATEGORY_BODY_CHARACTERS + 1)]])]))->toHaveKey('blocks.0.body.es')
        ->and(catErrors($event, [catBlock($type)]))->toBe([]);
});

it('CA-033-27: a category that does not exist, or is of another event or another organization, is rejected', function (): void {
    $event = catEvent();
    $otherEvent = catEvent($event->organization);
    $foreignEvent = catEvent();
    $ownType = SubmissionTypes::for($event);
    $sameOrgOtherEventType = SubmissionTypes::for($otherEvent, 'De otro evento');
    $foreignType = SubmissionTypes::for($foreignEvent, 'De otra organización');

    expect(catErrors($event, [catBlock((string) Str::uuid())]))->toHaveKey('blocks.0.submissionTypeId')
        ->and(catErrors($event, [catBlock($sameOrgOtherEventType)]))->toHaveKey('blocks.0.submissionTypeId')
        ->and(catErrors($event, [catBlock($foreignType)]))->toHaveKey('blocks.0.submissionTypeId')
        ->and(catErrors($event, [catBlock($ownType), catBlock($foreignType)]))->toHaveKey('blocks.1.submissionTypeId')
        ->and(catErrors($event, [catBlock($ownType), catBlock($foreignType)]))->not->toHaveKey('blocks.0.submissionTypeId');
});

it('CA-033-27: a landing has at most 12 category blocks', function (): void {
    $event = catEvent();
    $type = SubmissionTypes::for($event);
    $blocks = array_fill(0, LandingBlockRules::MAX_CATEGORY_BLOCKS + 1, catBlock($type));

    expect(catErrors($event, array_slice($blocks, 0, LandingBlockRules::MAX_CATEGORY_BLOCKS)))->toBe([])
        ->and(catErrors($event, $blocks))->toHaveKey('blocks');
});

it('CA-033-28: the public page shows the name and ONLY the published calls of that category, read when the page is shown', function (): void {
    $event = catEvent();
    $poster = SubmissionTypes::for($event, 'Póster');
    $session = SubmissionTypes::for($event, 'Sesión educativa');
    catCall($event, $poster, 'Registro de pósteres');
    catCall($event, $poster, 'Pósteres en borrador', CallStatus::Draft);
    catCall($event, $session, 'Registro de sesiones');
    catPublish($event, [catBlock($poster, ['title' => ['es' => 'Nuestros pósteres', 'en' => 'Our posters'], 'showButton' => 'hide'])]);

    $this->get(catUrl($event, '?lang=en'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Events/Show')
            ->where('landing.blocks.1.type', 'category')
            ->where('landing.blocks.1.name', 'Póster')
            ->where('landing.blocks.1.title', 'Our posters')
            ->where('landing.blocks.1.showCalls', true)
            ->where('landing.blocks.1.showButton', false)
            ->has('landing.blocks.1.calls', 1)
            ->where('landing.blocks.1.calls.0.title', 'Registro de pósteres (en)')
            ->where('landing.blocks.1.calls.0.state', 'open')
            // Sin identificadores internos de la categoría ni de la organización.
            ->missing('landing.blocks.1.submissionTypeId'));

    // Cambia el nombre de la categoría: la página lo muestra sin tocar la landing.
    CurrentOrganization::run($event->organization, fn () => $poster->forceFill(['name' => ['es' => 'Cartel científico']])->save());

    $this->get(catUrl($event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('landing.blocks.1.name', 'Cartel científico')
            // Sin título propio en el idioma, el título propio del idioma base; sin ninguno, el nombre de la categoría.
            ->where('landing.blocks.1.title', 'Nuestros pósteres'));
});

it('CA-033-28: without its own title the block uses the name of the category and the toggles hide the calls', function (): void {
    $event = catEvent();
    $poster = SubmissionTypes::for($event, 'Póster');
    catCall($event, $poster, 'Registro de pósteres');
    catPublish($event, [catBlock($poster, ['showCalls' => 'hide', 'showButton' => 'hide'])]);

    $this->get(catUrl($event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('landing.blocks.1.title', null)
            ->where('landing.blocks.1.name', 'Póster')
            ->where('landing.blocks.1.showCalls', false)
            ->where('landing.blocks.1.showButton', false)
            // Con todo oculto no se mandan las convocatorias.
            ->where('landing.blocks.1.calls', []));
});

it('CA-033-29: a category that no longer exists is left out of the public page without breaking it', function (): void {
    $event = catEvent();
    $poster = SubmissionTypes::for($event, 'Póster');
    $landing = catPublish($event, [catBlock($poster), ['type' => 'spacer', 'size' => 'md']]);

    // La categoría se borra (o el bloque guardado apunta a un id que ya no existe).
    CurrentOrganization::run($event->organization, fn () => SubmissionType::query()->whereKey($poster->id)->delete());

    $this->get(catUrl($event))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('landing.blocks', fn ($blocks): bool => ! in_array('category', catTypes($blocks), true) && in_array('spacer', catTypes($blocks), true)));

    expect($landing->fresh()->published_blocks)->toHaveCount(2);
});

it('CA-033-29: a block pointing at a category of ANOTHER organization or event is never shown (isolation)', function (): void {
    $event = catEvent();
    $foreign = catEvent();
    $foreignType = SubmissionTypes::for($foreign, 'Secreta');
    catCall($foreign, $foreignType, 'Convocatoria ajena');
    catPublish($event, [catBlock($foreignType)]);

    $this->get(catUrl($event))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('landing.blocks', fn ($blocks): bool => ! in_array('category', catTypes($blocks), true)));

    $this->get(catUrl($event))->assertDontSee('Secreta')->assertDontSee('Convocatoria ajena');
});

it('CA-033-30: an archived category already used by a block keeps showing; a block of a call landing also resolves it', function (): void {
    $event = catEvent();
    $poster = SubmissionTypes::for($event, 'Póster');
    $call = catCall($event, $poster, 'Registro de pósteres');
    CurrentOrganization::run($event->organization, fn () => $poster->forceFill(['archived_at' => now()])->save());
    $block = ['id' => (string) Str::uuid(), ...catBlock($poster)];

    // Landing del evento.
    catPublish($event, [catBlock($poster)]);
    $this->get(catUrl($event))->assertInertia(fn (Assert $page) => $page
        ->where('landing.blocks.1.type', 'category')
        ->where('landing.blocks.1.name', 'Póster')
        ->has('landing.blocks.1.calls', 1));

    // Con la convocatoria dueña de la landing (plan 033) el bloque se resuelve igual.
    $resolved = CurrentOrganization::run($event->organization, fn (): array => app(ResolveLandingBlocks::class)
        ->handle($event, $event->organization, [$block], 'es', static fn (string $id): ?string => null, $call));

    expect($resolved)->toHaveCount(1)
        ->and($resolved[0]['type'])->toBe('category')
        ->and($resolved[0]['name'])->toBe('Póster')
        ->and($resolved[0]['calls'])->toHaveCount(1);
});

/**
 * Los tipos de una lista de bloques públicos (Inertia entrega la lista como colección o como arreglo).
 *
 * @return list<string>
 */
function catTypes(mixed $blocks): array
{
    $list = $blocks instanceof Arrayable ? $blocks->toArray() : (array) $blocks;

    return array_values(array_map(fn (mixed $block): string => (string) (is_array($block) ? ($block['type'] ?? '') : ''), $list));
}

/**
 * Props del editor de la landing del evento.
 *
 * @return array<string, mixed>
 */
function catEditorProps(Organization $organization, Event $event, User $admin): array
{
    Auth::login($admin);
    Filament::setCurrentPanel('admin');
    Filament::setTenant($organization);
    CurrentOrganization::set($organization);

    $html = Livewire::test(EditEventLanding::class, ['record' => $event->id])->html();
    preg_match('/data-props="([^"]*)"/', $html, $matches);

    return json_decode(html_entity_decode($matches[1] ?? ''), true, flags: JSON_THROW_ON_ERROR);
}

it('CA-033-31: the editor receives the categories of the event (archived ones marked) with their published calls', function (): void {
    [$organization, $event, $admin] = formScenario(OrganizationRole::OrgAdmin);
    $poster = SubmissionTypes::for($event, 'Póster');
    $old = SubmissionTypes::for($event, 'Antigua');
    catCall($event, $poster, 'Registro de pósteres');
    CurrentOrganization::run($organization, fn () => $old->forceFill(['archived_at' => now()])->save());

    $categories = array_column(catEditorProps($organization, $event, $admin)['preview']['categories'], null, 'id');

    expect($categories[$poster->id]['name'])->toBe('Póster')
        ->and($categories[$poster->id]['archived'])->toBeFalse()
        ->and($categories[$poster->id]['calls'])->toHaveCount(1)
        ->and($categories[$poster->id]['calls'][0]['title'])->toBe('Registro de pósteres')
        ->and($categories[$old->id]['archived'])->toBeTrue()
        ->and($categories[$old->id]['calls'])->toBe([]);
});

it('CA-033-31: the editor saves and publishes a category block, and a foreign id comes back as a field error', function (): void {
    [$organization, $event, $admin] = formScenario(OrganizationRole::OrgAdmin);
    $poster = SubmissionTypes::for($event, 'Póster');
    $foreignType = SubmissionTypes::for(catEvent(), 'Ajena');
    $props = catEditorProps($organization, $event, $admin);
    $page = Livewire::test(EditEventLanding::class, ['record' => $event->id])->instance();
    assert($page instanceof EditEventLanding);

    $blocks = $props['blocks'];
    array_splice($blocks, 1, 0, [['id' => 'new-1'] + catBlock($poster, ['title' => ['es' => 'Pósteres']])]);

    $rejected = $page->saveDraft([...$blocks, ['id' => 'new-2'] + catBlock($foreignType)], $props['version']);

    expect($rejected['ok'])->toBeFalse()
        ->and($rejected['reason'])->toBe('invalid');

    $saved = $page->saveDraft($blocks, $props['version']);

    expect($saved['ok'])->toBeTrue();

    $landing = EventLanding::query()->where('event_id', $event->id)->sole();
    $category = array_values(array_filter($landing->draft_blocks, fn (array $block): bool => $block['type'] === 'category'))[0];

    expect($category['submissionTypeId'])->toBe($poster->id)
        ->and($category['title'])->toBe(['es' => 'Pósteres'])
        ->and($category)->not->toHaveKey('name');
});
