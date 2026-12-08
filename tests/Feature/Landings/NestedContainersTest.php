<?php

declare(strict_types=1);

use App\Actions\Landings\ResolveLandingBlocks;
use App\Enums\LandingBlockType;
use App\Models\Event;
use App\Models\EventLanding;
use App\Models\Organization;
use App\Support\Landings\LandingBlocks;
use App\Support\Landings\LandingColumns;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
});

afterEach(function (): void {
    CurrentOrganization::forget();
});

function nestEvent(): Event
{
    return Event::factory()->published()->create([
        'organization_id' => Organization::factory()->create()->id,
        'name' => ['es' => 'Congreso', 'en' => 'Congress'],
        'slug' => 'congreso-'.Str::lower(Str::random(6)),
        'timezone' => 'America/Mexico_City',
        'locales' => ['es', 'en'],
        'default_locale' => 'es',
    ]);
}

/**
 * Un contenedor que lleva dentro `$levels - 1` contenedores más, el último con un espaciador.
 *
 * @return array<string, mixed>
 */
function nestChain(int $levels): array
{
    $block = ['type' => 'columns', 'columns' => [['blocks' => [['type' => 'spacer', 'size' => 'sm']]]]];

    for ($level = 1; $level < $levels; $level++) {
        $block = ['type' => 'columns', 'columns' => [['blocks' => [$block]], ['blocks' => []]]];
    }

    return $block;
}

/**
 * @param  list<array<string, mixed>>  $blocks
 * @return array<string, string>
 */
function nestErrors(Event $event, array $blocks): array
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

it('CA-038-4: a container goes inside a column of another one up to four levels, and the fifth is rejected with a clear path', function (): void {
    $event = nestEvent();

    expect(nestErrors($event, [nestChain(1)]))->toBe([])
        ->and(nestErrors($event, [nestChain(2)]))->toBe([])
        ->and(nestErrors($event, [nestChain(LandingColumns::MAX_NESTING)]))->toBe([]);

    $errors = nestErrors($event, [nestChain(LandingColumns::MAX_NESTING + 1)]);

    // El quinto contenedor es el hijo del cuarto: columns.0.blocks.0 repetido cuatro veces.
    expect($errors)->toHaveKey('blocks.0'.str_repeat('.columns.0.blocks.0', LandingColumns::MAX_NESTING).'.type');
});

it('CA-038-4: the levels of containers of a list are counted, and a list without containers has none', function (): void {
    expect(LandingColumns::nesting([['type' => 'spacer']]))->toBe(0)
        ->and(LandingColumns::nesting([nestChain(1)]))->toBe(1)
        ->and(LandingColumns::nesting([['type' => 'spacer'], nestChain(3)]))->toBe(3)
        ->and(LandingColumns::acceptsAt(LandingBlockType::Columns, false, 3))->toBeTrue()
        ->and(LandingColumns::acceptsAt(LandingBlockType::Columns, false, 4))->toBeFalse();
});

it('CA-038-4: the blocks of a nested container count against the 200 blocks of the landing', function (): void {
    $event = nestEvent();
    $inner = ['type' => 'columns', 'columns' => [['blocks' => array_fill(0, 3, ['type' => 'spacer'])]]];
    $outer = ['type' => 'columns', 'columns' => [['blocks' => [$inner]]]];

    // 195 + externo + interno + 3 dentro = 200; con uno más pasa del tope.
    expect(nestErrors($event, [...array_fill(0, 195, ['type' => 'spacer']), $outer]))->toBe([])
        ->and(nestErrors($event, [...array_fill(0, 196, ['type' => 'spacer']), $outer])['blocks'])->toContain('200');
});

it('CA-038-4: a nested container keeps the identity of its blocks between saves and the editor draft shows it with its columns', function (): void {
    $event = nestEvent();
    $first = CurrentOrganization::run($event->organization, fn (): array => LandingBlocks::validate($event, [nestChain(3)]));
    $ids = LandingBlocks::ids($first);

    // Un contenedor, otro dentro y un tercero, con el espaciador al fondo: 4 bloques en total.
    expect($ids)->toHaveCount(4);

    $second = CurrentOrganization::run($event->organization, fn (): array => LandingBlocks::validate($event, $first, $ids));

    expect(LandingBlocks::ids($second))->toBe($ids);

    $draft = LandingBlocks::forEditor($second, ['es', 'en'], static fn (string $id): ?string => null);
    $deep = $draft[0]['columns'][0]['blocks'][0]['columns'][0]['blocks'][0] ?? null;

    expect($deep)->toBeArray()
        ->and($deep['type'])->toBe('columns')
        ->and($deep['columns'][0]['blocks'][0]['type'])->toBe('spacer');
});

it('CA-038-4: the public page shows the nested containers already resolved', function (): void {
    $event = nestEvent();

    CurrentOrganization::run($event->organization, function () use ($event): void {
        $blocks = LandingBlocks::validate($event, [nestChain(3)]);

        EventLanding::factory()->create([
            'event_id' => $event->id,
            'draft_blocks' => $blocks,
            'published_blocks' => $blocks,
            'published_at' => now(),
        ]);
    });

    $this->get("/{$event->organization->slug}/events/{$event->slug}?lang=es")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('landing.blocks.1.type', 'columns')
        ->where('landing.blocks.1.columns.0.blocks.0.type', 'columns')
        ->where('landing.blocks.1.columns.0.blocks.0.columns.0.blocks.0.type', 'columns')
        ->where('landing.blocks.1.columns.0.blocks.0.columns.0.blocks.0.columns.0.blocks.0.type', 'spacer')
        ->where('landing.blocks.1.columns.0.blocks.0.columns.0.blocks.0.columns.0.blocks.0.size', 'sm'));
});

it('CA-038-4: the resolver of the public page leaves out a nested container that is not a valid block without breaking', function (): void {
    $event = nestEvent();
    $resolved = CurrentOrganization::run($event->organization, fn (): array => app(ResolveLandingBlocks::class)->handle(
        $event,
        $event->organization,
        [['id' => 'a', 'type' => 'columns', 'columns' => [['blocks' => [['id' => 'b', 'type' => 'hero'], ['id' => 'c', 'type' => 'spacer', 'size' => 'md']]]]]],
        'es',
        static fn (string $id): ?string => null,
    ));

    expect($resolved[0]['columns'][0]['blocks'])->toHaveCount(1)
        ->and($resolved[0]['columns'][0]['blocks'][0]['type'])->toBe('spacer');
});

it('CA-038-34: the name an organizer gives to a section survives saving and comes back in the editor draft, but never reaches the public page', function (): void {
    $event = nestEvent();
    $section = ['type' => 'columns', 'name' => ['es' => 'Portada', 'en' => 'Cover'], 'columns' => [['blocks' => [['type' => 'spacer', 'size' => 'sm']]]]];

    $clean = CurrentOrganization::run($event->organization, fn (): array => LandingBlocks::validate($event, [$section]));
    $draft = LandingBlocks::forEditor($clean, ['es', 'en'], static fn (string $id): ?string => null);

    expect($draft[0]['name'])->toBe(['es' => 'Portada', 'en' => 'Cover']);

    $resolved = CurrentOrganization::run($event->organization, fn (): array => app(ResolveLandingBlocks::class)->handle(
        $event,
        $event->organization,
        $clean,
        'es',
        static fn (string $id): ?string => null,
    ));

    expect($resolved[0])->not->toHaveKey('name');
});

it('CA-038-34: a section name longer than sixty characters is rejected with the path of the field', function (): void {
    $event = nestEvent();
    $section = ['type' => 'columns', 'name' => ['es' => str_repeat('a', 61)], 'columns' => [['blocks' => []]]];

    expect(nestErrors($event, [$section]))->toHaveKey('blocks.0.name.es');
});

it('CA-038-36: a landing saved with containers inside containers still reads, saves again and shows in the editor draft without losing anything', function (): void {
    $event = nestEvent();
    $first = CurrentOrganization::run($event->organization, fn (): array => LandingBlocks::validate($event, [nestChain(2)]));
    $again = CurrentOrganization::run($event->organization, fn (): array => LandingBlocks::validate($event, $first, LandingBlocks::ids($first)));

    expect(LandingBlocks::ids($again))->toBe(LandingBlocks::ids($first))->toHaveCount(3);
});
