<?php

declare(strict_types=1);

use App\Actions\Landings\ResolveLandingBlocks;
use App\Enums\CallStatus;
use App\Enums\LandingBlockType;
use App\Enums\OrganizationRole;
use App\Filament\Resources\Events\Pages\EditEventLanding;
use App\Models\CallForSubmissions;
use App\Models\Event;
use App\Models\EventLanding;
use App\Models\Organization;
use App\Models\SubmissionType;
use App\Support\Landings\LandingBlocks;
use App\Support\Landings\LandingColumns;
use App\Support\Tenancy\CurrentOrganization;
use Filament\Facades\Filament;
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

function colEvent(?Organization $organization = null): Event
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

/**
 * @param  list<array<string, mixed>>  $left
 * @param  list<array<string, mixed>>  $right
 * @param  array<string, mixed>  $fields
 * @return array<string, mixed>
 */
function colBlock(array $left = [], array $right = [], array $fields = []): array
{
    return ['type' => 'columns', 'columns' => [['blocks' => $left], ['blocks' => $right]], ...$fields];
}

/** @return array<string, mixed> */
function colText(string $text = 'Hola'): array
{
    return ['type' => 'rich_text', 'html' => ['es' => "<p>{$text}</p>"]];
}

/**
 * @param  list<array<string, mixed>>  $blocks
 * @return array<string, string>
 */
function colErrors(Event $event, array $blocks, bool $forCall = false): array
{
    return CurrentOrganization::run($event->organization, function () use ($event, $blocks, $forCall): array {
        try {
            LandingBlocks::validate($event, $blocks, [], $forCall);
        } catch (ValidationException $exception) {
            return array_map(fn (array $messages): string => $messages[0], $exception->errors());
        }

        return [];
    });
}

/**
 * @param  list<array<string, mixed>>  $blocks
 * @param  list<string>  $currentIds
 * @return list<array<string, mixed>>
 */
function colClean(Event $event, array $blocks, array $currentIds = [], bool $forCall = false): array
{
    return CurrentOrganization::run($event->organization, fn (): array => LandingBlocks::validate($event, $blocks, $currentIds, $forCall));
}

/**
 * @param  list<array<string, mixed>>  $blocks
 */
function colPublish(Event $event, array $blocks): EventLanding
{
    return CurrentOrganization::run($event->organization, fn (): EventLanding => EventLanding::factory()->create([
        'event_id' => $event->id,
        'draft_blocks' => $blocks,
        'published_blocks' => $blocks,
        'published_at' => now(),
    ]));
}

function colUrl(Event $event, string $query = '?lang=es'): string
{
    return "/{$event->organization->slug}/events/{$event->slug}{$query}";
}

it('CA-033-33: the blocks that fit in a column are one whitelist, and the editor copy of it says the same', function (): void {
    $nestable = array_map(
        static fn (LandingBlockType $type): string => $type->value,
        array_values(array_filter(LandingBlockType::cases(), static fn (LandingBlockType $type): bool => $type->isNestable())),
    );

    // Ni la portada, ni el encabezado y el pie, ni otro «Dos columnas».
    expect($nestable)->not->toContain('hero', 'call_hero', 'site_header', 'site_footer', 'columns')
        ->and($nestable)->toContain('rich_text', 'event_info', 'calls', 'tracks', 'category', 'faq', 'image_gallery', 'spacer');

    // La copia del editor (`NESTABLE_BLOCK_TYPES`) no puede irse de la lista del servidor.
    $source = (string) file_get_contents(base_path('resources/js/lib/landing-blocks.ts'));
    preg_match('/export const NESTABLE_BLOCK_TYPES[^=]*=\s*\[(.*?)\];/s', $source, $matches);
    preg_match_all("/'([a-z_]+)'/", $matches[1] ?? '', $names);

    expect($names[1])->toEqualCanonicalizing($nestable);
});

it('CA-033-33: a column admits the call sections only in the landing of a call', function (): void {
    expect(LandingColumns::accepts(LandingBlockType::CallDates, false))->toBeFalse()
        ->and(LandingColumns::accepts(LandingBlockType::CallDates, true))->toBeTrue()
        ->and(LandingColumns::accepts(LandingBlockType::RichText, false))->toBeTrue()
        ->and(LandingColumns::accepts(LandingBlockType::Columns, true))->toBeFalse()
        ->and(LandingColumns::accepts(LandingBlockType::CallHero, true))->toBeFalse();
});

it('CA-033-34: a columns block keeps its look with defaults, and each nested block is a normal block with a server id', function (): void {
    $event = colEvent();
    $clean = colClean($event, [
        colBlock([colText('A'), ['type' => 'spacer', 'size' => 'lg']], [colText('B')], ['ratio' => '33-67', 'valign' => 'center']),
        colBlock(),
    ]);

    expect($clean[0]['ratio'])->toBe('33-67')
        ->and($clean[0]['valign'])->toBe('center')
        ->and($clean[0]['gap'])->toBe('md')
        ->and($clean[1]['ratio'])->toBe('50-50')
        ->and($clean[0]['columns'][0]['blocks'])->toHaveCount(2)
        ->and($clean[0]['columns'][0]['blocks'][1]['size'])->toBe('lg')
        ->and($clean[0]['columns'][1]['blocks'][0]['html'])->toBe(['es' => '<p>B</p>'])
        ->and($clean[1]['columns'])->toBe([['blocks' => []], ['blocks' => []]]);

    $ids = LandingBlocks::ids($clean);

    expect($ids)->toHaveCount(5)
        ->and(array_unique($ids))->toHaveCount(5)
        ->and(array_filter($ids, fn (string $id): bool => ! Str::isUuid($id)))->toBe([]);
});

it('CA-033-34: a look the block does not offer is rejected', function (): void {
    $event = colEvent();

    expect(colErrors($event, [colBlock([], [], ['ratio' => '10-90'])]))->toHaveKey('blocks.0.ratio')
        ->and(colErrors($event, [colBlock([], [], ['valign' => 'bottom'])]))->toHaveKey('blocks.0.valign')
        ->and(colErrors($event, [colBlock([], [], ['gap' => 'xl'])]))->toHaveKey('blocks.0.gap');
});

it('CA-033-35: a nested block keeps its identity between saves; an id invented by the client is replaced', function (): void {
    $event = colEvent();
    $known = (string) Str::uuid();
    $forged = (string) Str::uuid();

    $clean = colClean($event, [colBlock([['id' => $known] + colText(), ['id' => $forged] + colText('otro')])], [$known]);

    expect($clean[0]['columns'][0]['blocks'][0]['id'])->toBe($known)
        ->and($clean[0]['columns'][0]['blocks'][1]['id'])->not->toBe($forged);
});

it('CA-033-36: a column rejects what does not fit in it: cover, header, footer and another columns block (depth 1)', function (): void {
    $event = colEvent();
    $hero = ['type' => 'hero', 'title' => ['es' => 'Portada']];

    expect(colErrors($event, [colBlock([$hero])]))->toHaveKey('blocks.0.columns.0.blocks.0.type')
        ->and(colErrors($event, [colBlock([], [['type' => 'site_header', 'brand' => ['es' => 'X']]])]))->toHaveKey('blocks.0.columns.1.blocks.0.type')
        ->and(colErrors($event, [colBlock([colBlock()])]))->toHaveKey('blocks.0.columns.0.blocks.0.type')
        ->and(colErrors($event, [colBlock([['type' => 'iframe']])]))->toHaveKey('blocks.0.columns.0.blocks.0.type')
        // Una sección de convocatoria solo en la landing de una convocatoria.
        ->and(colErrors($event, [colBlock([['type' => 'call_axes']])]))->toHaveKey('blocks.0.columns.0.blocks.0.type')
        ->and(colErrors($event, [colBlock([['type' => 'call_axes']])], true))->toBe([])
        ->and(colErrors($event, [colBlock([['type' => 'call_hero']])], true))->toHaveKey('blocks.0.columns.0.blocks.0.type');
});

it('CA-033-41: the container takes from 1 to 4 columns, each one a hole for blocks (two by default in the editor)', function (): void {
    $event = colEvent();
    $columns = fn (int $count): array => ['type' => 'columns', 'columns' => array_fill(0, $count, ['blocks' => [colText()]])];

    expect(colErrors($event, [$columns(0)]))->toHaveKey('blocks.0.columns')
        ->and(colErrors($event, [$columns(5)]))->toHaveKey('blocks.0.columns')
        ->and(colErrors($event, [['type' => 'columns']]))->toHaveKey('blocks.0.columns')
        ->and(colErrors($event, [$columns(1)]))->toBe([])
        ->and(colErrors($event, [$columns(3)]))->toBe([])
        ->and(colErrors($event, [$columns(4)]))->toBe([]);

    $clean = colClean($event, [$columns(4)]);

    expect($clean[0]['columns'])->toHaveCount(4)
        ->and($clean[0]['columns'][3]['blocks'][0]['html'])->toBe(['es' => '<p>Hola</p>'])
        ->and(LandingBlocks::ids($clean))->toHaveCount(5);
});

it('CA-033-41: the public page and the editor draft keep the number of columns, and the blocks of every column are resolved', function (): void {
    $event = colEvent();
    $block = fn (array $fields): array => ['id' => (string) Str::uuid(), ...$fields];
    $columns = $block(['type' => 'columns', 'ratio' => '50-50', 'valign' => 'start', 'gap' => 'md', 'columns' => [
        ['blocks' => [$block(colText('Uno'))]],
        ['blocks' => []],
        ['blocks' => [$block(colText('Tres'))]],
    ]]);
    colPublish($event, [$columns]);

    $this->get(colUrl($event))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('landing.blocks.1.columns', 3)
        ->where('landing.blocks.1.columns.0.blocks.0.html', '<p>Uno</p>')
        ->where('landing.blocks.1.columns.1.blocks', [])
        ->where('landing.blocks.1.columns.2.blocks.0.html', '<p>Tres</p>'));

    $draft = LandingBlocks::forEditor([$columns], ['es', 'en'], static fn (string $id): ?string => null);

    expect($draft[0]['columns'])->toHaveCount(3)
        ->and($draft[0]['columns'][2]['blocks'][0]['html'])->toBe(['es' => '<p>Tres</p>', 'en' => ''])
        // Sin columnas guardadas, el editor recibe las dos de por defecto.
        ->and(LandingBlocks::forEditor([['id' => (string) Str::uuid(), 'type' => 'columns']], ['es'], static fn (string $id): ?string => null)[0]['columns'])->toHaveCount(2);
});

it('CA-033-36: a column takes only the keys id and blocks, and at most six blocks each', function (): void {
    $event = colEvent();

    expect(colErrors($event, [['type' => 'columns', 'columns' => [['blocks' => [], 'html' => 'x'], ['blocks' => []]]]]))->toHaveKey('blocks.0.columns.0.html')
        ->and(colErrors($event, [['type' => 'columns', 'columns' => [['blocks' => 'no'], ['blocks' => []]]]]))->toHaveKey('blocks.0.columns.0.blocks')
        ->and(colErrors($event, [colBlock(array_fill(0, 7, ['type' => 'spacer']))]))->toHaveKey('blocks.0.columns.0.blocks')
        ->and(colErrors($event, [colBlock(array_fill(0, 6, ['type' => 'spacer']), array_fill(0, 6, ['type' => 'spacer']))]))->toBe([]);
});

it('CA-033-37: the blocks inside the columns count against the 30 blocks of the landing', function (): void {
    $event = colEvent();

    // 27 de nivel superior + «Dos columnas» + 3 dentro = 31.
    $blocks = [...array_fill(0, 27, ['type' => 'spacer']), colBlock(array_fill(0, 3, ['type' => 'spacer']))];

    expect(colErrors($event, $blocks)['blocks'])->toContain('30')
        ->and(colErrors($event, [...array_fill(0, 27, ['type' => 'spacer']), colBlock(array_fill(0, 2, ['type' => 'spacer']))]))->toBe([]);
});

it('CA-033-37: a nested category counts against the 12 of the landing and must belong to THIS event', function (): void {
    $event = colEvent();
    $type = SubmissionTypes::for($event, 'Póster');
    $foreign = SubmissionTypes::for(colEvent(), 'Ajena');
    $category = fn (SubmissionType $of): array => ['type' => 'category', 'submissionTypeId' => $of->id];

    expect(colErrors($event, [colBlock([$category($type)])]))->toBe([])
        ->and(colErrors($event, [colBlock([$category($foreign)])]))->toHaveKey('blocks.0.columns.0.blocks.0.submissionTypeId')
        ->and(colErrors($event, [
            colBlock(array_fill(0, 6, $category($type)), array_fill(0, 6, $category($type))),
            colBlock([$category($type)]),
        ])['blocks'])->toContain('12');
});

it('CA-033-38: a landing saved with the simple columns of before is read as blocks: a text becomes rich text, an image a one-image gallery', function (): void {
    $event = colEvent();
    $image = (string) Str::uuid();
    $legacy = [
        'id' => (string) Str::uuid(),
        'type' => 'columns',
        'columns' => [
            ['kind' => 'text', 'html' => ['es' => '<p>Izquierda</p>']],
            ['kind' => 'image', 'image' => ['id' => $image], 'alt' => ['es' => 'Foto']],
        ],
    ];

    $normalized = LandingColumns::normalize($legacy);

    expect($normalized['columns'][0]['blocks'][0]['type'])->toBe('rich_text')
        ->and($normalized['columns'][0]['blocks'][0]['html'])->toBe(['es' => '<p>Izquierda</p>'])
        ->and($normalized['columns'][1]['blocks'][0]['type'])->toBe('image_gallery')
        ->and($normalized['columns'][1]['blocks'][0]['images'])->toBe([['image' => ['id' => $image], 'alt' => ['es' => 'Foto']]]);

    // Para el editor, para las imágenes en uso y para la página pública, sin tocar la base de datos.
    $draft = LandingBlocks::forEditor([$legacy], ['es', 'en'], static fn (string $id): string => "/img/{$id}");

    expect($draft[0]['ratio'])->toBe('50-50')
        ->and($draft[0]['columns'])->toHaveCount(2)
        ->and($draft[0]['columns'][0]['blocks'][0]['html'])->toBe(['es' => '<p>Izquierda</p>', 'en' => ''])
        ->and($draft[0]['columns'][1]['blocks'][0]['images'][0]['image'])->toBe(['id' => $image, 'url' => "/img/{$image}"])
        ->and(LandingBlocks::imageIds([$legacy]))->toBe([$image]);
});

it('CA-033-38: the public page reads the simple columns of before, and a legacy empty column leaves no blocks', function (): void {
    $event = colEvent();
    $legacy = [
        'id' => (string) Str::uuid(),
        'type' => 'columns',
        'columns' => [['kind' => 'text', 'html' => ['es' => '<p>Texto de antes</p>']], ['kind' => 'text', 'html' => null]],
    ];
    colPublish($event, [$legacy]);

    $this->get(colUrl($event))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('landing.blocks.1.type', 'columns')
        ->where('landing.blocks.1.ratio', '50-50')
        ->where('landing.blocks.1.columns.0.blocks.0.type', 'rich_text')
        ->where('landing.blocks.1.columns.0.blocks.0.html', '<p>Texto de antes</p>')
        ->where('landing.blocks.1.columns.1.blocks', []));
});

it('CA-033-38: saving a legacy block (the old shape from an old editor tab) stores it in the new shape', function (): void {
    $event = colEvent();
    $clean = colClean($event, [['type' => 'columns', 'columns' => [
        ['kind' => 'text', 'html' => ['es' => '<p>A</p>']],
        ['kind' => 'text', 'html' => ['es' => '<p>B</p>']],
    ]]]);

    expect($clean[0]['columns'][0]['blocks'][0]['type'])->toBe('rich_text')
        ->and($clean[0]['columns'][1]['blocks'][0]['html'])->toBe(['es' => '<p>B</p>'])
        ->and($clean[0]['columns'][0])->not->toHaveKey('kind');
});

it('CA-033-39: the public page shows each nested block already resolved, and live data is read when the page is shown', function (): void {
    $event = colEvent();
    $type = SubmissionTypes::for($event, 'Póster');
    CurrentOrganization::run($event->organization, fn () => CallForSubmissions::factory()->create([
        'event_id' => $event->id,
        'submission_type_id' => $type->id,
        'title' => ['es' => 'Registro de pósteres', 'en' => 'Poster registration'],
        'locales' => ['es', 'en'],
        'status' => CallStatus::Published,
        'opens_at' => now()->subDay(),
        'closes_at' => now()->addDays(10),
    ]));

    colPublish($event, [[
        ...colBlock(
            [['id' => (string) Str::uuid(), ...colText('Hola')], ['id' => (string) Str::uuid(), 'type' => 'category', 'submissionTypeId' => $type->id]],
            [['id' => (string) Str::uuid(), 'type' => 'spacer', 'size' => 'sm']],
            ['ratio' => '67-33', 'valign' => 'center', 'gap' => 'lg'],
        ),
        'id' => (string) Str::uuid(),
    ]]);

    $this->get(colUrl($event))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('landing.blocks.1.type', 'columns')
        ->where('landing.blocks.1.ratio', '67-33')
        ->where('landing.blocks.1.valign', 'center')
        ->where('landing.blocks.1.gap', 'lg')
        ->where('landing.blocks.1.columns.0.blocks.0.html', '<p>Hola</p>')
        ->where('landing.blocks.1.columns.0.blocks.1.type', 'category')
        ->where('landing.blocks.1.columns.0.blocks.1.name', 'Póster')
        ->has('landing.blocks.1.columns.0.blocks.1.calls', 1)
        ->where('landing.blocks.1.columns.1.blocks.0.size', 'sm')
        // Sin la categoría ni identificadores internos en la página.
        ->missing('landing.blocks.1.columns.0.blocks.1.submissionTypeId'));
});

it('CA-033-39: a nested block that cannot be shown is left out without breaking the page: gone category, call section without call, cover', function (): void {
    $event = colEvent();
    $gone = (string) Str::uuid();
    $block = fn (array $fields): array => ['id' => (string) Str::uuid(), ...$fields];

    // Guardado «a mano» (la validación lo habría rechazado): la página no se rompe.
    colPublish($event, [$block(colBlock(
        [$block(['type' => 'category', 'submissionTypeId' => $gone]), $block(['type' => 'call_axes']), $block(colText('Se ve'))],
        [$block(['type' => 'hero', 'title' => ['es' => 'No cabe']])],
    ))]);

    $this->get(colUrl($event))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('landing.blocks.1.columns.0.blocks', 1)
        ->where('landing.blocks.1.columns.0.blocks.0.html', '<p>Se ve</p>')
        ->where('landing.blocks.1.columns.1.blocks', []));
});

it('CA-033-39: a nested category of ANOTHER organization is never shown (isolation)', function (): void {
    $event = colEvent();
    $foreign = SubmissionTypes::for(colEvent(), 'Ajena');

    colPublish($event, [[...colBlock([['id' => (string) Str::uuid(), 'type' => 'category', 'submissionTypeId' => $foreign->id]]), 'id' => (string) Str::uuid()]]);

    $this->get(colUrl($event))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('landing.blocks.1.columns.0.blocks', []));
});

it('CA-033-39: with the call as owner of the landing, the call sections inside a column are resolved', function (): void {
    $event = colEvent();
    $type = SubmissionTypes::for($event, 'Póster');
    $call = CurrentOrganization::run($event->organization, fn (): CallForSubmissions => CallForSubmissions::factory()->create([
        'event_id' => $event->id,
        'submission_type_id' => $type->id,
        'locales' => ['es'],
        'status' => CallStatus::Published,
        'opens_at' => now()->subDay(),
        'closes_at' => now()->addDays(10),
    ]));
    $columns = [...colBlock([['id' => (string) Str::uuid(), 'type' => 'call_axes']]), 'id' => (string) Str::uuid()];

    $resolved = CurrentOrganization::run($event->organization, fn (): array => app(ResolveLandingBlocks::class)
        ->handle($event, $event->organization, [$columns], 'es', static fn (string $id): ?string => null, $call));
    $withoutCall = CurrentOrganization::run($event->organization, fn (): array => app(ResolveLandingBlocks::class)
        ->handle($event, $event->organization, [$columns], 'es', static fn (string $id): ?string => null));

    expect($resolved[0]['columns'][0]['blocks'])->toHaveCount(1)
        ->and($resolved[0]['columns'][0]['blocks'][0]['type'])->toBe('call_axes')
        ->and($withoutCall[0]['columns'][0]['blocks'])->toBe([]);
});

it('CA-033-40: the editor receives the columns as two drafts with their blocks, and saves a block added to a column', function (): void {
    [$organization, $event, $admin] = formScenario(OrganizationRole::OrgAdmin);
    Auth::login($admin);
    Filament::setCurrentPanel('admin');
    Filament::setTenant($organization);
    CurrentOrganization::set($organization);

    $component = Livewire::test(EditEventLanding::class, ['record' => $event->id]);
    $html = $component->html();
    preg_match('/data-props="([^"]*)"/', $html, $matches);
    $props = json_decode(html_entity_decode($matches[1] ?? ''), true, flags: JSON_THROW_ON_ERROR);
    $page = $component->instance();
    assert($page instanceof EditEventLanding);

    $blocks = $props['blocks'];
    array_splice($blocks, 1, 0, [['id' => 'new-1'] + colBlock([['id' => 'new-2'] + colText('Dentro')], [], ['ratio' => '33-67'])]);

    expect($page->saveDraft($blocks, $props['version'])['ok'])->toBeTrue();

    $landing = EventLanding::query()->where('event_id', $event->id)->sole();
    $columns = array_values(array_filter($landing->draft_blocks, fn (array $block): bool => $block['type'] === 'columns'))[0];

    expect($columns['ratio'])->toBe('33-67')
        ->and($columns['columns'][0]['blocks'][0]['html'])->toBe(['es' => '<p>Dentro</p>']);

    // Al volver a abrir el editor, cada bloque trae su id definitivo y las columnas sus claves de cliente.
    $reopened = Livewire::test(EditEventLanding::class, ['record' => $event->id])->html();
    preg_match('/data-props="([^"]*)"/', $reopened, $again);
    $draft = json_decode(html_entity_decode($again[1] ?? ''), true, flags: JSON_THROW_ON_ERROR);
    $draftColumns = array_values(array_filter($draft['blocks'], fn (array $block): bool => $block['type'] === 'columns'))[0];

    expect($draftColumns['columns'])->toHaveCount(2)
        ->and($draftColumns['columns'][0]['blocks'][0]['id'])->toBe($columns['columns'][0]['blocks'][0]['id'])
        ->and($draftColumns['columns'][0]['blocks'][0]['html'])->toHaveKeys(['es', 'en'])
        ->and($draftColumns['columns'][0])->toHaveKey('id');
});

it('CA-033-40: a nested field error comes back with the path of the block inside the column', function (): void {
    [$organization, $event, $admin] = formScenario(OrganizationRole::OrgAdmin);
    Auth::login($admin);
    Filament::setCurrentPanel('admin');
    Filament::setTenant($organization);
    CurrentOrganization::set($organization);

    $component = Livewire::test(EditEventLanding::class, ['record' => $event->id]);
    preg_match('/data-props="([^"]*)"/', $component->html(), $matches);
    $props = json_decode(html_entity_decode($matches[1] ?? ''), true, flags: JSON_THROW_ON_ERROR);
    $page = $component->instance();
    assert($page instanceof EditEventLanding);

    $blocks = $props['blocks'];
    array_splice($blocks, 1, 0, [['id' => 'new-1'] + colBlock([], [['id' => 'new-2', 'type' => 'rich_text', 'html' => ['es' => '']]])]);

    $result = $page->saveDraft($blocks, $props['version']);

    expect($result['ok'])->toBeFalse()
        ->and($result['errors'])->toHaveKey('blocks.1.columns.1.blocks.0.html.es');
});
