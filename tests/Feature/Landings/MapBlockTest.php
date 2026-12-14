<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\EventLanding;
use App\Models\Organization;
use App\Support\Landings\LandingBlocks;
use App\Support\Landings\MapEmbed;
use App\Support\Tenancy\CurrentOrganization;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
    config()->set('services.google_maps.embed_key', null);
});

afterEach(function (): void {
    CurrentOrganization::forget();
    Filament::setTenant(null);
});

function mapEvent(): Event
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
function mapErrors(Event $event, array $blocks): array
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
 * @param  list<array<string, mixed>>  $blocks
 */
function mapPublish(Event $event, array $blocks): EventLanding
{
    $blocks = array_map(fn (array $block): array => ['id' => (string) Str::uuid(), ...$block], $blocks);

    return CurrentOrganization::run($event->organization, fn (): EventLanding => EventLanding::factory()->create([
        'event_id' => $event->id,
        'draft_blocks' => $blocks,
        'published_blocks' => $blocks,
        'published_at' => now(),
    ]));
}

/**
 * @return array<string, mixed>|null
 */
function mapBlockOf(mixed $response): ?array
{
    foreach ((array) data_get($response->viewData('page'), 'props.landing.blocks') as $block) {
        if (is_array($block) && ($block['type'] ?? null) === 'map') {
            return $block;
        }
    }

    return null;
}

it('CA-038-42: the iframe and the fallback link are built from the query, which only travels encoded', function (): void {
    $embed = MapEmbed::embedUrl('Av. Reforma 1 & key=evil', '16', 'TESTKEY');

    expect($embed)->toStartWith('https://www.google.com/maps/embed/v1/place?key=TESTKEY&q=')
        ->and($embed)->toContain('q=Av.%20Reforma%201%20%26%20key%3Devil')
        ->and($embed)->toContain('&zoom=16')
        ->and(substr_count($embed, 'key='))->toBe(1) // un solo parámetro `key`: el del texto va codificado (`key%3D`)
        ->and(MapEmbed::embedUrl('x', '99', 'K'))->toContain('zoom=14')
        ->and(MapEmbed::linkUrl('Parque Central, Mazatlán'))->toBe('https://www.google.com/maps/search/?api=1&query=Parque%20Central%2C%20Mazatl%C3%A1n');
});

it('CA-038-42: the block is saved without any key and rejects a missing query or values outside its lists', function (): void {
    $event = mapEvent();
    config()->set('services.google_maps.embed_key', 'SECRET-KEY-123');

    $clean = CurrentOrganization::run($event->organization, fn (): array => LandingBlocks::validate($event, [[
        'type' => 'map',
        'query' => "  Parque Central\n  Mazatlán  ",
        'zoom' => '16',
        'height' => 'lg',
    ]]));

    expect($clean[0]['query'])->toBe('Parque Central Mazatlán')
        ->and($clean[0]['zoom'])->toBe('16')
        ->and($clean[0]['height'])->toBe('lg')
        ->and(json_encode($clean))->not->toContain('SECRET-KEY-123');

    expect(mapErrors($event, [['type' => 'map']]))->toHaveKey('blocks.0.query')
        ->and(mapErrors($event, [['type' => 'map', 'query' => str_repeat('a', 201)]]))->toHaveKey('blocks.0.query')
        ->and(mapErrors($event, [['type' => 'map', 'query' => 'Parque', 'zoom' => '3']]))->toHaveKey('blocks.0.zoom')
        ->and(mapErrors($event, [['type' => 'map', 'query' => 'Parque', 'height' => 'xl']]))->toHaveKey('blocks.0.height')
        ->and(mapErrors($event, [['type' => 'map', 'query' => 'Parque', 'key' => 'abc']]))->toHaveKey('blocks.0.key');
});

it('CA-038-42: without a key the public page shows only the Google Maps link', function (): void {
    $event = mapEvent();
    mapPublish($event, [['type' => 'map', 'query' => 'Parque Central, Mazatlán', 'title' => ['es' => 'Sede'], 'zoom' => '16']]);

    $block = mapBlockOf($this->get("/{$event->organization->slug}/events/{$event->slug}?lang=es")->assertOk());

    expect($block)->not->toBeNull()
        ->and($block['mode'])->toBe('link')
        ->and($block['embedUrl'])->toBeNull()
        ->and($block['linkUrl'])->toBe('https://www.google.com/maps/search/?api=1&query=Parque%20Central%2C%20Mazatl%C3%A1n')
        ->and($block['title'])->toBe('Sede')
        ->and($block['height'])->toBe('md');
});

it('CA-038-42: with a key the public page embeds the map of the address and keeps the link as fallback', function (): void {
    $event = mapEvent();
    config()->set('services.google_maps.embed_key', 'TESTKEY');
    mapPublish($event, [['type' => 'map', 'query' => 'Parque Central, Mazatlán', 'zoom' => '16']]);

    $block = mapBlockOf($this->get("/{$event->organization->slug}/events/{$event->slug}?lang=es")->assertOk());

    expect($block['mode'])->toBe('embed')
        ->and($block['embedUrl'])->toBe('https://www.google.com/maps/embed/v1/place?key=TESTKEY&q=Parque%20Central%2C%20Mazatl%C3%A1n&zoom=16')
        ->and($block['linkUrl'])->toStartWith('https://www.google.com/maps/search/');
});

it('CA-038-42: a map without a query is not published, and the editor only learns whether a key exists, never the key', function (): void {
    $event = mapEvent();
    config()->set('services.google_maps.embed_key', 'TESTKEY');
    mapPublish($event, [['type' => 'map', 'query' => '   ']]);

    expect(mapBlockOf($this->get("/{$event->organization->slug}/events/{$event->slug}?lang=es")->assertOk()))->toBeNull();

    expect(MapEmbed::isConfigured())->toBeTrue();
    config()->set('services.google_maps.embed_key', '  ');
    expect(MapEmbed::isConfigured())->toBeFalse();
});
