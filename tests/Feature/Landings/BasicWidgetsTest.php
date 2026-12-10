<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\EventLanding;
use App\Models\LandingImage;
use App\Models\Organization;
use App\Support\Files\MediaDisk;
use App\Support\Landings\LandingBlockRules;
use App\Support\Landings\LandingBlocks;
use App\Support\Tenancy\CurrentOrganization;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
    Storage::fake(MediaDisk::name());
});

afterEach(function (): void {
    CurrentOrganization::forget();
    Filament::setTenant(null);
});

function basicEvent(): Event
{
    $organization = Organization::factory()->create();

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
 * @param  list<array<string, mixed>>  $blocks
 * @return array<string, string>
 */
function basicErrors(Event $event, array $blocks): array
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
 * Publica la landing con los bloques dados; `$withImage` crea una imagen real de la landing y la devuelve.
 *
 * @param  list<array<string, mixed>>  $blocks
 * @return array{0: EventLanding, 1: ?LandingImage}
 */
function basicPublish(Event $event, array $blocks, bool $withImage = false): array
{
    $landing = CurrentOrganization::run($event->organization, fn (): EventLanding => EventLanding::factory()->create([
        'event_id' => $event->id,
        'draft_blocks' => [],
        'published_blocks' => [],
        'published_at' => now(),
    ]));
    $image = null;

    if ($withImage) {
        $path = "organizations/{$event->organization_id}/events/{$event->id}/media/landing/".Str::uuid().'.png';
        Storage::disk(MediaDisk::name())->put($path, UploadedFile::fake()->image('a.png', 4, 4)->getContent(), 'private');
        $image = CurrentOrganization::run($event->organization, fn (): LandingImage => LandingImage::factory()->create(['event_landing_id' => $landing->id, 'path' => $path]));
        $blocks = array_map(fn (array $block): array => ($block['type'] ?? null) === 'image' ? [...$block, 'image' => ['id' => $image->id]] : $block, $blocks);
    }

    $blocks = array_map(fn (array $block): array => ['id' => (string) Str::uuid(), ...$block], $blocks);
    CurrentOrganization::run($event->organization, fn () => EventLanding::query()->whereKey($landing->id)->firstOrFail()->forceFill([
        'draft_blocks' => $blocks,
        'published_blocks' => $blocks,
    ])->save());

    return [$landing, $image];
}

/**
 * @return list<array<string, mixed>>
 */
function basicPageBlocks(mixed $response, string $type): array
{
    return array_values(array_filter(
        (array) data_get($response->viewData('page'), 'props.landing.blocks'),
        fn (mixed $block): bool => is_array($block) && ($block['type'] ?? null) === $type,
    ));
}

it('CA-038-43: a heading needs text, takes a level h1 to h6 and an alignment per device', function (): void {
    $event = basicEvent();

    $clean = CurrentOrganization::run($event->organization, fn (): array => LandingBlocks::validate($event, [[
        'type' => 'heading',
        'text' => ['es' => 'Bienvenidos', 'en' => 'Welcome'],
        'level' => 'h1',
        'align' => 'center',
        'alignMobile' => 'start',
    ]]));

    expect($clean[0]['level'])->toBe('h1')
        ->and($clean[0]['align'])->toBe('center')
        ->and($clean[0]['alignMobile'])->toBe('start')
        ->and($clean[0]['alignTablet'])->toBe('inherit');

    expect(basicErrors($event, [['type' => 'heading']]))->toHaveKey('blocks.0.text.es')
        ->and(basicErrors($event, [['type' => 'heading', 'text' => ['es' => 'Hola'], 'level' => 'h7']]))->toHaveKey('blocks.0.level')
        ->and(basicErrors($event, [['type' => 'heading', 'text' => ['es' => 'Hola'], 'align' => 'justify']]))->toHaveKey('blocks.0.align')
        ->and(basicErrors($event, [['type' => 'heading', 'text' => ['es' => str_repeat('a', 161)]]]))->toHaveKey('blocks.0.text.es');
});

it('CA-038-43: the public page prints the heading in its language with the chosen level', function (): void {
    $event = basicEvent();
    basicPublish($event, [['type' => 'heading', 'text' => ['es' => 'Bienvenidos', 'en' => 'Welcome'], 'level' => 'h3', 'align' => 'end']]);

    $es = basicPageBlocks($this->get("/{$event->organization->slug}/events/{$event->slug}?lang=es")->assertOk(), 'heading');
    $en = basicPageBlocks($this->get("/{$event->organization->slug}/events/{$event->slug}?lang=en")->assertOk(), 'heading');

    expect($es[0]['text'])->toBe('Bienvenidos')
        ->and($es[0]['level'])->toBe('h3')
        ->and($es[0]['align'])->toBe('end')
        ->and($en[0]['text'])->toBe('Welcome');
});

it('CA-038-43: an image needs its file and the alternative text in the base language, and the public page serves it', function (): void {
    $event = basicEvent();
    $id = (string) Str::uuid();

    expect(basicErrors($event, [['type' => 'image', 'alt' => ['es' => 'Foto']]]))->toHaveKey('blocks.0.image')
        ->and(basicErrors($event, [['type' => 'image', 'image' => ['id' => $id]]]))->toHaveKey('blocks.0.alt.es')
        ->and(basicErrors($event, [['type' => 'image', 'image' => ['id' => $id], 'alt' => ['es' => 'Foto'], 'width' => 'huge']]))->toHaveKey('blocks.0.width')
        ->and(basicErrors($event, [['type' => 'image', 'image' => ['id' => $id], 'alt' => ['es' => 'Foto'], 'align' => 'justify']]))->toHaveKey('blocks.0.align')
        ->and(basicErrors($event, [['type' => 'image', 'image' => ['id' => $id], 'alt' => ['es' => 'Foto']]]))->toBe([]);

    [, $image] = basicPublish($event, [['type' => 'image', 'alt' => ['es' => 'Foto del parque'], 'width' => 'wide']], true);
    $blocks = basicPageBlocks($this->get("/{$event->organization->slug}/events/{$event->slug}?lang=es")->assertOk(), 'image');

    expect($blocks)->toHaveCount(1)
        ->and($blocks[0]['alt'])->toBe('Foto del parque')
        ->and($blocks[0]['width'])->toBe('wide')
        ->and($blocks[0]['imageUrl'])->toContain($image?->id ?? 'x');
});

it('CA-038-43: an image that no longer exists is not published', function (): void {
    $event = basicEvent();
    basicPublish($event, [['type' => 'image', 'image' => ['id' => (string) Str::uuid()], 'alt' => ['es' => 'Foto']]]);

    expect(basicPageBlocks($this->get("/{$event->organization->slug}/events/{$event->slug}?lang=es")->assertOk(), 'image'))->toBe([]);
});

it('CA-038-43: a divider takes its line and width from closed lists', function (): void {
    $event = basicEvent();

    expect(basicErrors($event, [['type' => 'divider', 'line' => 'wavy']]))->toHaveKey('blocks.0.line')
        ->and(basicErrors($event, [['type' => 'divider', 'width' => 'huge']]))->toHaveKey('blocks.0.width')
        ->and(basicErrors($event, [['type' => 'divider', 'line' => 'dashed', 'width' => 'narrow']]))->toBe([]);

    basicPublish($event, [['type' => 'divider', 'line' => 'dotted']]);
    $blocks = basicPageBlocks($this->get("/{$event->organization->slug}/events/{$event->slug}?lang=es")->assertOk(), 'divider');

    expect($blocks[0]['line'])->toBe('dotted')->and($blocks[0]['width'])->toBe('full');
});

it('CA-038-43: an icon comes from the own set, with an optional accessible label', function (): void {
    $event = basicEvent();

    expect(basicErrors($event, [['type' => 'icon', 'icon' => 'rocket']]))->toHaveKey('blocks.0.icon')
        ->and(basicErrors($event, [['type' => 'icon', 'size' => 'xl']]))->toHaveKey('blocks.0.size')
        ->and(basicErrors($event, [['type' => 'icon', 'color' => 'red']]))->toHaveKey('blocks.0.color')
        ->and(basicErrors($event, [['type' => 'icon', 'icon' => 'pin', 'label' => ['es' => 'Sede']]]))->toBe([])
        ->and(LandingBlockRules::ICONS)->toHaveCount(17);

    basicPublish($event, [['type' => 'icon', 'icon' => 'pin', 'label' => ['es' => 'Sede'], 'size' => 'lg']]);
    $blocks = basicPageBlocks($this->get("/{$event->organization->slug}/events/{$event->slug}?lang=es")->assertOk(), 'icon');

    expect($blocks[0]['icon'])->toBe('pin')->and($blocks[0]['label'])->toBe('Sede')->and($blocks[0]['size'])->toBe('lg');
});

it('CA-038-43: the basic widgets fit inside a column and keep their margins and hiding options', function (): void {
    $event = basicEvent();

    $clean = CurrentOrganization::run($event->organization, fn (): array => LandingBlocks::validate($event, [[
        'type' => 'columns',
        'columns' => [['blocks' => [
            ['type' => 'heading', 'text' => ['es' => 'Hola'], 'marginTop' => '4', 'hideMobile' => 'on'],
            ['type' => 'divider'],
            ['type' => 'icon', 'icon' => 'hoja'],
        ]]],
    ]]));

    $children = $clean[0]['columns'][0]['blocks'];

    expect($children)->toHaveCount(3)
        ->and($children[0]['marginTop'])->toBe('4')
        ->and($children[0]['hideMobile'])->toBe('on');

    expect(basicErrors($event, [['type' => 'heading', 'text' => ['es' => 'Hola'], 'marginTop' => '5']]))->toHaveKey('blocks.0.marginTop');
});
