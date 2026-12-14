<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\EventLanding;
use App\Models\Organization;
use App\Support\Landings\LandingBlocks;
use App\Support\Landings\VideoEmbed;
use App\Support\Tenancy\CurrentOrganization;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
});

afterEach(function (): void {
    CurrentOrganization::forget();
    Filament::setTenant(null);
});

function videoEvent(): Event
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
function videoErrors(Event $event, array $blocks): array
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
function videoPublish(Event $event, array $blocks): EventLanding
{
    $blocks = array_map(fn (array $block): array => ['id' => (string) Str::uuid(), ...$block], $blocks);

    return CurrentOrganization::run($event->organization, fn (): EventLanding => EventLanding::factory()->create([
        'event_id' => $event->id,
        'draft_blocks' => $blocks,
        'published_blocks' => $blocks,
        'published_at' => now(),
    ]));
}

it('CA-038-41: only YouTube and Vimeo video addresses are recognized, and the rest of the URL is thrown away', function (string $url, string $provider, string $id): void {
    expect(VideoEmbed::parse($url))->toBe(['provider' => $provider, 'id' => $id]);
})->with([
    'youtube watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=42s&list=PL1', 'youtube', 'dQw4w9WgXcQ'],
    'youtube mobile' => ['https://m.youtube.com/watch?v=dQw4w9WgXcQ', 'youtube', 'dQw4w9WgXcQ'],
    'youtu.be' => ['https://youtu.be/dQw4w9WgXcQ?si=abc', 'youtube', 'dQw4w9WgXcQ'],
    'youtube embed' => ['https://www.youtube.com/embed/dQw4w9WgXcQ', 'youtube', 'dQw4w9WgXcQ'],
    'youtube nocookie embed' => ['https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', 'youtube', 'dQw4w9WgXcQ'],
    'youtube shorts' => ['https://www.youtube.com/shorts/dQw4w9WgXcQ', 'youtube', 'dQw4w9WgXcQ'],
    'vimeo' => ['https://vimeo.com/123456789', 'vimeo', '123456789'],
    'vimeo player' => ['https://player.vimeo.com/video/123456789?h=abc', 'vimeo', '123456789'],
]);

it('CA-038-41: any other address is rejected: other hosts, http, credentials, ports, scripts and look-alike domains', function (string $url): void {
    expect(VideoEmbed::parse($url))->toBeNull();
})->with([
    'plain text' => ['hola'],
    'empty' => [''],
    'http' => ['http://www.youtube.com/watch?v=dQw4w9WgXcQ'],
    'javascript' => ['javascript:alert(1)'],
    'data' => ['data:text/html,<script>alert(1)</script>'],
    'other host' => ['https://evil.test/watch?v=dQw4w9WgXcQ'],
    'look-alike suffix' => ['https://www.youtube.com.evil.test/watch?v=dQw4w9WgXcQ'],
    'look-alike prefix' => ['https://evilyoutube.com/watch?v=dQw4w9WgXcQ'],
    'credentials' => ['https://user:pass@www.youtube.com/watch?v=dQw4w9WgXcQ'],
    'port' => ['https://www.youtube.com:8443/watch?v=dQw4w9WgXcQ'],
    'bad id' => ['https://www.youtube.com/watch?v=<script>'],
    'short id' => ['https://youtu.be/abc'],
    'channel page' => ['https://www.youtube.com/@canal'],
    'playlist' => ['https://www.youtube.com/playlist?list=PL12345678901'],
    'vimeo channel' => ['https://vimeo.com/channels/staffpicks'],
    'vimeo unlisted key' => ['https://vimeo.com/123456789/abcdef0123'],
    'control chars' => ["https://youtu.be/dQw4w9WgXcQ\n<script>"],
    'very long' => ['https://youtu.be/dQw4w9WgXcQ?x='.str_repeat('1', 2100)],
]);

it('CA-038-41: the iframe is always built from the provider and the id, in cookie-free mode', function (): void {
    $youtube = ['provider' => 'youtube', 'id' => 'dQw4w9WgXcQ'];
    $vimeo = ['provider' => 'vimeo', 'id' => '123456789'];

    expect(VideoEmbed::embedUrl($youtube))->toBe('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0')
        ->and(VideoEmbed::embedUrl($vimeo))->toBe('https://player.vimeo.com/video/123456789?dnt=1')
        ->and(VideoEmbed::watchUrl($youtube))->toBe('https://www.youtube.com/watch?v=dQw4w9WgXcQ')
        ->and(VideoEmbed::watchUrl($vimeo))->toBe('https://vimeo.com/123456789');

    // Los servidores que usa el marco están en la lista que la CSP futura debe permitir.
    foreach ([VideoEmbed::embedUrl($youtube), VideoEmbed::embedUrl($vimeo)] as $embed) {
        expect(VideoEmbed::FRAME_HOSTS)->toContain(parse_url($embed, PHP_URL_HOST));
    }
});

it('CA-038-41: the block is saved with the canonical address and rejects a missing or unknown one', function (): void {
    $event = videoEvent();

    $clean = CurrentOrganization::run($event->organization, fn (): array => LandingBlocks::validate($event, [[
        'type' => 'video',
        'url' => 'https://youtu.be/dQw4w9WgXcQ?t=10&list=PL1',
        'title' => ['es' => 'Bienvenida'],
        'ratio' => '4-3',
    ]]));

    expect($clean[0]['type'])->toBe('video')
        ->and($clean[0]['url'])->toBe('https://www.youtube.com/watch?v=dQw4w9WgXcQ')
        ->and($clean[0]['ratio'])->toBe('4-3')
        ->and($clean[0]['width'])->toBe('full')
        ->and($clean[0]['title']['es'])->toBe('Bienvenida');

    expect(videoErrors($event, [['type' => 'video']]))->toHaveKey('blocks.0.url')
        ->and(videoErrors($event, [['type' => 'video', 'url' => 'https://evil.test/video']]))->toHaveKey('blocks.0.url')
        ->and(videoErrors($event, [['type' => 'video', 'url' => '<iframe src="https://evil.test"></iframe>']]))->toHaveKey('blocks.0.url')
        ->and(videoErrors($event, [['type' => 'video', 'url' => 'https://youtu.be/dQw4w9WgXcQ', 'ratio' => '21-9']]))->toHaveKey('blocks.0.ratio')
        ->and(videoErrors($event, [['type' => 'video', 'url' => 'https://youtu.be/dQw4w9WgXcQ', 'iframe' => '<iframe>']]))->toHaveKey('blocks.0.iframe');
});

it('CA-038-41: the public page shows the cookie-free embed and omits a video whose address is no longer recognized', function (): void {
    $event = videoEvent();
    // Lo guardado sin pasar por la validación (como si alguien hubiera tocado la base): al mostrar se vuelve a reconocer.
    videoPublish($event, [
        ['type' => 'video', 'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ&autoplay=1', 'title' => ['es' => 'Bienvenida'], 'hideMobile' => 'on'],
        ['type' => 'video', 'url' => 'https://evil.test/embed/dQw4w9WgXcQ'],
        ['type' => 'video', 'url' => 'https://vimeo.com/123456789'],
    ]);

    $response = $this->get("/{$event->organization->slug}/events/{$event->slug}?lang=es")->assertOk();
    $videos = array_values(array_filter(
        (array) data_get($response->viewData('page'), 'props.landing.blocks'),
        fn (mixed $block): bool => is_array($block) && ($block['type'] ?? null) === 'video',
    ));

    expect($videos)->toHaveCount(2)
        ->and($videos[0]['embedUrl'])->toBe('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0')
        ->and($videos[0]['provider'])->toBe('youtube')
        ->and($videos[0]['title'])->toBe('Bienvenida')
        ->and($videos[0]['hideMobile'])->toBe('on')
        ->and($videos[0]['ratio'])->toBe('16-9')
        ->and($videos[1]['embedUrl'])->toBe('https://player.vimeo.com/video/123456789?dnt=1')
        ->and($videos[1]['title'])->toBeNull();
});

it('CA-038-41: a video fits inside a column of a container', function (): void {
    $event = videoEvent();

    expect(videoErrors($event, [[
        'type' => 'columns',
        'columns' => [['blocks' => [['type' => 'video', 'url' => 'https://vimeo.com/123456789']]]],
    ]]))->toBe([]);
});
