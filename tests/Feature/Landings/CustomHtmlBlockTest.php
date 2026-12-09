<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\EventLanding;
use App\Models\Organization;
use App\Support\Html\LandingCssSanitizer;
use App\Support\Html\LandingCustomHtmlSanitizer;
use App\Support\Landings\LandingBlocks;
use App\Support\Tenancy\CurrentOrganization;
use Filament\Facades\Filament;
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
    Filament::setTenant(null);
});

function customEvent(): Event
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
function customErrors(Event $event, array $blocks): array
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
function customPublish(Event $event, array $blocks): EventLanding
{
    $blocks = array_map(fn (array $block): array => ['id' => (string) Str::uuid(), ...$block], $blocks);

    return CurrentOrganization::run($event->organization, fn (): EventLanding => EventLanding::factory()->create([
        'event_id' => $event->id,
        'draft_blocks' => $blocks,
        'published_blocks' => $blocks,
        'published_at' => now(),
    ]));
}

it('CA-038-10: the custom HTML keeps layout tags and classes and drops scripts, handlers, frames and dangerous links', function (string $payload, array $forbidden): void {
    $clean = LandingCustomHtmlSanitizer::clean("<div class=\"tarjeta destacada\"><h2>Título</h2><p>Texto</p></div>{$payload}");

    expect($clean)->toContain('<div class="tarjeta destacada">')->and($clean)->toContain('<h2>Título</h2>');

    foreach ($forbidden as $needle) {
        expect(strtolower($clean))->not->toContain($needle);
    }
})->with([
    'script' => ['<script>alert(1)</script>', ['<script', 'alert(']],
    'onerror' => ['<img src="https://example.test/a.png" onerror="alert(1)">', ['onerror', 'alert(']],
    'onclick' => ['<p onclick="alert(1)">x</p>', ['onclick']],
    'iframe' => ['<iframe src="https://example.test"></iframe>', ['<iframe']],
    'object' => ['<object data="https://example.test/x.swf"></object><embed src="https://example.test/x">', ['<object', '<embed']],
    'svg' => ['<svg onload="alert(1)"><script>alert(2)</script></svg>', ['<svg', 'onload', 'alert(']],
    'form' => ['<form action="https://evil.test"><input name="x"><button>Enviar</button></form>', ['<form', '<input', '<button']],
    'style tag' => ['<style>body{display:none}</style>', ['<style', 'display:none']],
    'style attribute' => ['<p style="position:fixed;top:0">x</p>', ['style=', 'position']],
    'id attribute' => ['<p id="admin">x</p>', ['id="admin"']],
    'meta and base' => ['<meta http-equiv="refresh" content="0;url=https://evil.test"><base href="https://evil.test/">', ['<meta', '<base']],
    'javascript link' => ['<a href="javascript:alert(1)">x</a>', ['javascript:']],
    'javascript link camouflaged' => ['<a href="  JaVa&#x09;Script:alert(1)">x</a>', ['javascript', 'alert(']],
    'data link' => ['<a href="data:text/html;base64,PHNjcmlwdD4=">x</a>', ['data:']],
    'http image' => ['<img src="http://example.test/a.png">', ['http://']],
    'relative link' => ['<a href="/admin">x</a>', ['href="/admin"']],
]);

it('CA-038-10: the classes are reduced to safe names, and the public version prefixes them so the site utilities cannot be used', function (): void {
    $clean = LandingCustomHtmlSanitizer::clean('<p class="a b" >x</p><p class="x&quot; onclick=&quot;1">y</p><p class="a a a">z</p>');

    expect($clean)->toContain('class="a b"')->and($clean)->not->toContain('onclick')->and($clean)->toContain('class="a"');

    $display = LandingCustomHtmlSanitizer::forDisplay('<div class="hero text-white">x</div>');

    expect($display)->toContain('class="lwc-hero lwc-text-white"');
});

it('CA-038-10: an empty or tag-only HTML is not content', function (): void {
    expect(LandingCustomHtmlSanitizer::clean('  '))->toBe('')
        ->and(LandingCustomHtmlSanitizer::clean('<div></div>'))->toBe('')
        ->and(LandingCustomHtmlSanitizer::clean('<script>alert(1)</script>'))->toBe('');
});

it('CA-038-11: the CSS keeps safe rules, scopes them to the widget and renames the classes', function (): void {
    $scoped = LandingCssSanitizer::scoped(".tarjeta { color: #123456; padding: 1rem; }\n.tarjeta h2, p { margin: 0 auto; }", 'lwabc');

    expect($scoped)->toContain('.lwabc .lwc-tarjeta {')
        ->and($scoped)->toContain('color: #123456;')
        ->and($scoped)->toContain('.lwabc p')
        ->and($scoped)->not->toContain('.tarjeta ');
});

it('CA-038-11: the CSS drops @import, external url(), expression and the rest of what could leak out of the widget', function (string $css, array $forbidden): void {
    $clean = LandingCssSanitizer::scoped("{$css}\n.ok { color: red; }", 'lwabc');

    foreach ($forbidden as $needle) {
        expect(strtolower($clean))->not->toContain($needle);
    }

    expect($clean)->toContain('color: red;');
})->with([
    '@import' => ['@import url("https://evil.test/x.css");', ['@import', 'evil.test']],
    'external url' => ['.a { background: url(https://evil.test/x.png); }', ['url(', 'evil.test']],
    'javascript url' => ['.a { background: url(javascript:alert(1)); }', ['javascript', 'alert']],
    'expression' => ['.a { width: expression(alert(1)); }', ['expression', 'alert']],
    'behavior' => ['.a { behavior: url(x.htc); }', ['behavior', '.htc']],
    'binding' => ['.a { -moz-binding: url(x.xml#a); }', ['binding']],
    'font-face' => ['@font-face { font-family: x; src: url(https://evil.test/f.woff); }', ['font-face', 'evil.test']],
    'keyframes' => ['@keyframes x { from { color: red } }', ['keyframes']],
    'global selector body' => ['body { display: none; }', ['body']],
    'global selector html' => ['html, * { display: none; }', ['html']],
    'fixed position' => ['.a { position: fixed; top: 0; left: 0; }', ['fixed']],
    'escaped chars' => ['.a { background: \75rl(https://evil.test/x.png); }', ['evil.test', '\\']],
    'closing the style tag' => ['.a { content: "</style><script>alert(1)</script>"; }', ['</style', '<script', 'alert']],
    'comment trick' => ['.a { color: /* x */ red; background: ur/**/l(https://evil.test/a.png); }', ['evil.test']],
]);

it('CA-038-11: media queries survive and the CSS is limited in size', function (): void {
    $clean = LandingCssSanitizer::scoped('@media (max-width: 640px) { .a { display: none; } }', 'lwabc');

    expect($clean)->toContain('@media (max-width: 640px) {')->and($clean)->toContain('.lwabc .lwc-a {');

    expect(LandingCssSanitizer::scoped('.a{color:red}', 'no valido!'))->toBe('')
        ->and(LandingCssSanitizer::clean(str_repeat('.a { color: red; }', 5000)))->toBeString();
});

it('CA-038-10: the block is sanitized when saved, needs HTML in the base language and respects its limits', function (): void {
    $event = customEvent();

    $clean = CurrentOrganization::run($event->organization, fn (): array => LandingBlocks::validate($event, [[
        'type' => 'custom_html',
        'html' => ['es' => '<div class="a">Hola</div><script>x</script>'],
        'css' => '.a { color: red; } @import url(https://evil.test/x.css);',
    ]]));

    expect($clean[0]['type'])->toBe('custom_html')
        ->and($clean[0]['html']['es'])->toBe('<div class="a">Hola</div>')
        ->and($clean[0]['css'])->not->toContain('@import')
        ->and($clean[0]['css'])->toContain('color: red;');

    expect(customErrors($event, [['type' => 'custom_html', 'html' => []]]))->toHaveKey('blocks.0.html.es')
        ->and(customErrors($event, [['type' => 'custom_html', 'html' => ['es' => str_repeat('a', 20_001)]]]))->toHaveKey('blocks.0.html.es')
        ->and(customErrors($event, [['type' => 'custom_html', 'html' => ['es' => '<p>x</p>'], 'css' => str_repeat('a', 20_001)]]))->toHaveKey('blocks.0.css')
        ->and(customErrors($event, [['type' => 'custom_html', 'html' => ['es' => '<p>x</p>'], 'marginTop' => '99']]))->toHaveKey('blocks.0.marginTop');
});

it('CA-038-10: the anchor of a custom HTML is unique in the landing together with the text editor anchors', function (): void {
    $event = customEvent();

    expect(customErrors($event, [
        ['type' => 'custom_html', 'html' => ['es' => '<p>x</p>'], 'anchor' => 'mapa'],
        ['type' => 'html_text', 'html' => ['es' => '<p>y</p>'], 'anchor' => 'mapa'],
    ]))->toHaveKey('blocks.1.anchor');
});

it('CA-038-10: the public page shows the HTML sanitized again with scoped CSS, and a block without HTML is omitted', function (): void {
    $event = customEvent();
    // Lo guardado sin pasar por la validación (como si alguien hubiera tocado la base): al mostrar se vuelve a sanear.
    customPublish($event, [
        [
            'type' => 'custom_html',
            'html' => ['es' => '<div class="a">Hola</div><script>alert(1)</script>', 'en' => '<p class="b">Hello</p>'],
            'css' => ".a { color: red; }\n@import url(https://evil.test/x.css);\nbody { display: none; }",
            'anchor' => 'mi-bloque',
            'hideMobile' => 'on',
        ],
        ['type' => 'custom_html', 'html' => ['es' => '<script>alert(1)</script>']],
    ]);

    $response = $this->get("/{$event->organization->slug}/events/{$event->slug}?lang=es")->assertOk();
    $block = data_get($response->viewData('page'), 'props.landing.blocks.1');

    expect($block['type'])->toBe('custom_html')
        ->and($block['html'])->toBe('<div class="lwc-a">Hola</div>')
        ->and($block['css'])->toContain('.'.$block['scope'].' .lwc-a')
        ->and($block['css'])->not->toContain('@import')
        ->and($block['css'])->not->toContain('body')
        ->and($block['anchor'])->toBe('mi-bloque')
        ->and($block['hideMobile'])->toBe('on')
        ->and($block['hideDesktop'])->toBe('off')
        ->and(count(array_filter((array) data_get($response->viewData('page'), 'props.landing.blocks'), fn (mixed $one): bool => is_array($one) && ($one['type'] ?? null) === 'custom_html')))->toBe(1);

    $this->get("/{$event->organization->slug}/events/{$event->slug}?lang=en")
        ->assertInertia(fn (Assert $page) => $page->where('landing.blocks.1.html', '<p class="lwc-b">Hello</p>'));
});

it('CA-038-9: tablet and mobile values of the text editor and button are closed lists and default to inherit', function (): void {
    $event = customEvent();

    $clean = CurrentOrganization::run($event->organization, fn (): array => LandingBlocks::validate($event, [
        ['type' => 'html_text', 'html' => ['es' => '<p>x</p>'], 'alignTablet' => 'center', 'sizeMobile' => 'sm'],
        ['type' => 'button', 'label' => ['es' => 'Ir'], 'url' => 'https://example.test', 'alignMobile' => 'center'],
    ]));

    expect($clean[0]['alignTablet'])->toBe('center')
        ->and($clean[0]['sizeMobile'])->toBe('sm')
        ->and($clean[0]['alignMobile'] ?? 'inherit')->toBe('inherit')
        ->and($clean[1]['alignMobile'])->toBe('center');

    expect(customErrors($event, [['type' => 'html_text', 'html' => ['es' => '<p>x</p>'], 'alignTablet' => 'nope']]))->toHaveKey('blocks.0.alignTablet')
        ->and(customErrors($event, [['type' => 'button', 'label' => ['es' => 'Ir'], 'url' => 'https://example.test', 'sizeMobile' => 'xl']]))->toHaveKey('blocks.0.sizeMobile');

    customPublish($event, [['type' => 'html_text', 'html' => ['es' => '<p>x</p>'], 'sizeTablet' => 'lg']]);

    $this->get("/{$event->organization->slug}/events/{$event->slug}?lang=es")
        ->assertInertia(fn (Assert $page) => $page
            ->where('landing.blocks.1.sizeTablet', 'lg')
            ->where('landing.blocks.1.sizeMobile', 'inherit')
            ->where('landing.blocks.1.alignTablet', 'inherit'));
});

it('CA-038-39: the container takes a layout (grid or flex) and a justify value, closed lists that default to grid and start', function (): void {
    $event = customEvent();

    $clean = CurrentOrganization::run($event->organization, fn (): array => LandingBlocks::validate($event, [
        ['type' => 'columns', 'layout' => 'flex', 'justify' => 'between', 'columns' => [['blocks' => []], ['blocks' => []]]],
    ]));

    expect($clean[0]['layout'])->toBe('flex')->and($clean[0]['justify'])->toBe('between');

    expect(customErrors($event, [['type' => 'columns', 'layout' => 'masonry', 'columns' => [['blocks' => []]]]]))->toHaveKey('blocks.0.layout')
        ->and(customErrors($event, [['type' => 'columns', 'justify' => 'around', 'columns' => [['blocks' => []]]]]))->toHaveKey('blocks.0.justify');

    // Una landing guardada antes de F4 no tiene `layout`: se publica como rejilla.
    customPublish($event, [['type' => 'columns', 'columns' => [['blocks' => []], ['blocks' => []]]]]);

    $this->get("/{$event->organization->slug}/events/{$event->slug}?lang=es")
        ->assertInertia(fn (Assert $page) => $page->where('landing.blocks.1.layout', 'grid')->where('landing.blocks.1.justify', 'start'));
});
