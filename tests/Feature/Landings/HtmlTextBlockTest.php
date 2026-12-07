<?php

declare(strict_types=1);

use App\Enums\LandingBlockType;
use App\Models\Event;
use App\Models\EventLanding;
use App\Models\Organization;
use App\Support\Html\LandingHtmlSanitizer;
use App\Support\Landings\LandingBlockRules;
use App\Support\Landings\LandingBlocks;
use App\Support\Tenancy\CurrentOrganization;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

require_once __DIR__.'/../../Support/form-helpers.php';

beforeEach(function (): void {
    $this->withoutVite();
});

afterEach(function (): void {
    CurrentOrganization::forget();
    Filament::setTenant(null);
});

/** Evento público con idiomas es y en. */
function htmlEvent(): Event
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
 * @param  array<string, mixed>  $fields
 * @return array<string, mixed>
 */
function htmlBlock(array $fields = []): array
{
    return ['type' => 'html_text', 'html' => ['es' => '<p>Hola</p>'], ...$fields];
}

/**
 * @param  list<array<string, mixed>>  $blocks
 * @return array<string, string> errores por campo, o vacío si pasó
 */
function htmlErrors(Event $event, array $blocks): array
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
 * La landing del evento con esos bloques ya publicados (tal cual, sin pasar por la validación: así se prueba lo que ya había guardado).
 *
 * @param  list<array<string, mixed>>  $blocks
 */
function htmlPublish(Event $event, array $blocks): EventLanding
{
    $blocks = array_map(fn (array $block): array => ['id' => (string) Str::uuid(), ...$block], $blocks);

    return CurrentOrganization::run($event->organization, fn (): EventLanding => EventLanding::factory()->create([
        'event_id' => $event->id,
        'draft_blocks' => $blocks,
        'published_blocks' => $blocks,
        'published_at' => now(),
    ]));
}

function htmlUrl(Event $event, string $query = '?lang=es'): string
{
    return "/{$event->organization->slug}/events/{$event->slug}{$query}";
}

it('CA-038-19: the sanitizer keeps the allowed HTML (headings, emphasis, lists, quote, rule, safe links and https images)', function (): void {
    $html = '<h2>Título</h2><h3>Sub</h3><h4>Sub sub</h4><p>Texto con <strong>negrita</strong>, <em>cursiva</em>, <u>subrayado</u> y <s>tachado</s>.</p>'
        .'<ul><li>Uno</li></ul><ol><li>Dos</li></ol><blockquote>Cita</blockquote><hr>'
        .'<p><a href="https://example.test/x">enlace</a> <a href="mailto:hola@example.test">correo</a> <a href="tel:+5255555555">llamar</a> <a href="#fechas">ancla</a></p>'
        .'<p><img src="https://example.test/a.png" alt="Foto"></p>';

    $clean = LandingHtmlSanitizer::clean($html);

    expect($clean)->toContain('<h2>Título</h2>')
        ->and($clean)->toContain('<h3>Sub</h3>')
        ->and($clean)->toContain('<h4>Sub sub</h4>')
        ->and($clean)->toContain('<strong>negrita</strong>')
        ->and($clean)->toContain('<em>cursiva</em>')
        ->and($clean)->toContain('<u>subrayado</u>')
        ->and($clean)->toContain('<blockquote>Cita</blockquote>')
        ->and($clean)->toContain('<hr')
        ->and($clean)->toContain('href="https://example.test/x"')
        ->and(html_entity_decode($clean))->toContain('href="mailto:hola@example.test"')
        ->and(html_entity_decode($clean))->toContain('href="tel:+5255555555"')
        ->and($clean)->toContain('href="#fechas"')
        ->and($clean)->toContain('src="https://example.test/a.png"')
        ->and($clean)->toContain('alt="Foto"')
        ->and($clean)->toContain('rel="noopener noreferrer nofollow"');
});

it('CA-038-19: the sanitizer removes everything dangerous', function (string $payload, array $forbidden): void {
    $clean = LandingHtmlSanitizer::clean("<p>Texto</p>{$payload}");

    foreach ($forbidden as $needle) {
        expect(strtolower($clean))->not->toContain($needle);
    }

    expect($clean)->toContain('Texto');
})->with([
    'script' => ['<script>alert(1)</script>', ['<script', 'alert(']],
    'onerror' => ['<img src="https://example.test/a.png" onerror="alert(1)">', ['onerror', 'alert(']],
    'onclick' => ['<p onclick="alert(1)">x</p>', ['onclick']],
    'javascript link' => ['<a href="javascript:alert(1)">x</a>', ['javascript:']],
    'javascript link camouflaged' => ['<a href="  JaVa&#x09;Script:alert(1)">x</a>', ['javascript', 'alert(']],
    'data link' => ['<a href="data:text/html;base64,PHNjcmlwdD4=">x</a>', ['data:']],
    'data image' => ['<img src="data:image/svg+xml;base64,PHN2Zz4=">', ['data:', '<img']],
    'http image' => ['<img src="http://example.test/a.png">', ['http://']],
    'relative image' => ['<img src="/secreto.png">', ['/secreto.png']],
    'relative link' => ['<a href="/admin">x</a>', ['href="/admin"']],
    'scheme relative link' => ['<a href="//evil.test/x">x</a>', ['//evil.test']],
    'http link' => ['<a href="http://example.test">x</a>', ['href="http://']],
    'iframe' => ['<iframe src="https://evil.test"></iframe>', ['<iframe', 'evil.test']],
    'style tag' => ['<style>body{display:none}</style>', ['<style', 'display:none']],
    'style attribute' => ['<p style="background:url(javascript:alert(1))">x</p>', ['style=', 'javascript']],
    'svg onload' => ['<svg onload="alert(1)"><circle/></svg>', ['<svg', 'onload']],
    'object' => ['<object data="https://evil.test/x.swf"></object>', ['<object', 'evil.test']],
    'embed' => ['<embed src="https://evil.test/x.swf">', ['<embed', 'evil.test']],
    'form' => ['<form action="https://evil.test"><input name="x"></form>', ['<form', '<input', 'evil.test']],
    'class attribute' => ['<p class="fixed inset-0">x</p>', ['class=']],
    'target attribute' => ['<a href="https://example.test" target="_top">x</a>', ['target=']],
    'meta refresh' => ['<meta http-equiv="refresh" content="0;url=https://evil.test">', ['<meta', 'evil.test']],
    'comment' => ['<!-- <script>alert(1)</script> -->', ['<!--', 'alert(']],
]);

it('CA-038-19: harmless wrappers lose the tag and keep the text; an empty editor is not content', function (): void {
    expect(LandingHtmlSanitizer::clean('<div><span>Texto</span></div><h1>Grande</h1>'))->toBe('TextoGrande')
        ->and(LandingHtmlSanitizer::clean('<p></p><p><br></p>'))->toBe('')
        ->and(LandingHtmlSanitizer::clean('   '))->toBe('')
        ->and(LandingHtmlSanitizer::clean('<p><img src="https://example.test/a.png" alt=""></p>'))->toContain('<img')
        // Idempotente: sanear dos veces da lo mismo.
        ->and(LandingHtmlSanitizer::clean(LandingHtmlSanitizer::clean('<h2>A</h2><p><a href="https://example.test">b</a></p>')))
        ->toBe(LandingHtmlSanitizer::clean('<h2>A</h2><p><a href="https://example.test">b</a></p>'));
});

it('CA-038-20: the block is sanitized when saved and gets the defaults for style and advanced options', function (): void {
    $event = htmlEvent();
    $clean = CurrentOrganization::run($event->organization, fn (): array => LandingBlocks::validate($event, [
        htmlBlock(['html' => ['es' => '<h2>Hola</h2><script>x</script><p onclick="x">Texto</p>', 'en' => '<p>Hello</p>']]),
    ]));

    $block = $clean[0];

    expect($block['type'])->toBe('html_text')
        ->and($block['html']['es'])->toContain('<h2>Hola</h2>')
        ->and($block['html']['es'])->not->toContain('<script')
        ->and($block['html']['es'])->not->toContain('onclick')
        ->and($block['html']['en'])->toBe('<p>Hello</p>')
        ->and($block['align'])->toBe('start')
        ->and($block['size'])->toBe('base')
        ->and($block['color'])->toBe('text')
        ->and($block['linkColor'])->toBe('primary')
        ->and($block['paragraphGap'])->toBe('md')
        ->and($block['textColumns'])->toBe('1')
        ->and($block['uppercase'])->toBe('off')
        ->and($block['marginTop'])->toBe('0')
        ->and($block['paddingLeft'])->toBe('0')
        ->and($block['width'])->toBe('default')
        ->and($block['blockAlign'])->toBe('start')
        ->and($block['anchor'])->toBeNull()
        ->and($block['hideMobile'])->toBe('off');
});

it('CA-038-20: the style and advanced options are closed lists: anything else is rejected', function (): void {
    $event = htmlEvent();

    expect(htmlErrors($event, [htmlBlock(['align' => 'left'])]))->toHaveKey('blocks.0.align')
        ->and(htmlErrors($event, [htmlBlock(['size' => '2xl'])]))->toHaveKey('blocks.0.size')
        ->and(htmlErrors($event, [htmlBlock(['color' => '#ff0000'])]))->toHaveKey('blocks.0.color')
        ->and(htmlErrors($event, [htmlBlock(['linkColor' => 'red'])]))->toHaveKey('blocks.0.linkColor')
        ->and(htmlErrors($event, [htmlBlock(['textColumns' => '4'])]))->toHaveKey('blocks.0.textColumns')
        ->and(htmlErrors($event, [htmlBlock(['marginTop' => '5'])]))->toHaveKey('blocks.0.marginTop')
        ->and(htmlErrors($event, [htmlBlock(['paddingRight' => '1rem'])]))->toHaveKey('blocks.0.paddingRight')
        ->and(htmlErrors($event, [htmlBlock(['width' => '100vw'])]))->toHaveKey('blocks.0.width')
        ->and(htmlErrors($event, [htmlBlock(['hideTablet' => 'yes'])]))->toHaveKey('blocks.0.hideTablet')
        ->and(htmlErrors($event, [htmlBlock(['style' => 'color:red'])]))->toHaveKey('blocks.0.style')
        ->and(htmlErrors($event, [htmlBlock(['cssClass' => 'fixed inset-0'])]))->toHaveKey('blocks.0.cssClass')
        ->and(htmlErrors($event, [htmlBlock(['align' => 'justify', 'size' => 'xl', 'color' => 'support', 'marginTop' => '8', 'width' => 'full', 'hideMobile' => 'on'])]))->toBe([]);
});

it('CA-038-20: the text is required in the base language and limited per language', function (): void {
    $event = htmlEvent();

    expect(htmlErrors($event, [htmlBlock(['html' => []])]))->toHaveKey('blocks.0.html.es')
        ->and(htmlErrors($event, [htmlBlock(['html' => ['es' => '<p></p>']])]))->toHaveKey('blocks.0.html.es')
        ->and(htmlErrors($event, [htmlBlock(['html' => ['en' => '<p>Only English</p>']])]))->toHaveKey('blocks.0.html.es')
        ->and(htmlErrors($event, [htmlBlock(['html' => ['es' => '<p>Hola</p>', 'fr' => '<p>Salut</p>']])]))->toHaveKey('blocks.0.html.fr')
        ->and(htmlErrors($event, [htmlBlock(['html' => ['es' => str_repeat('a', LandingBlockRules::MAX_HTML_CHARACTERS + 1)]])]))->toHaveKey('blocks.0.html.es')
        ->and(htmlErrors($event, [htmlBlock(['html' => ['es' => str_repeat('a', LandingBlockRules::MAX_HTML_CHARACTERS)]])]))->toBe([]);
});

it('CA-038-21: the anchor is a slug, unique in the landing (also inside the columns) and never one the page already uses', function (): void {
    $event = htmlEvent();
    $inColumns = ['type' => 'columns', 'columns' => [['blocks' => [htmlBlock(['anchor' => 'sobre-el-evento'])]], ['blocks' => []]]];

    expect(htmlErrors($event, [htmlBlock(['anchor' => 'Sobre El Evento'])]))->toHaveKey('blocks.0.anchor')
        ->and(htmlErrors($event, [htmlBlock(['anchor' => 'con espacio'])]))->toHaveKey('blocks.0.anchor')
        ->and(htmlErrors($event, [htmlBlock(['anchor' => '-inicio'])]))->toHaveKey('blocks.0.anchor')
        ->and(htmlErrors($event, [htmlBlock(['anchor' => str_repeat('a', 61)])]))->toHaveKey('blocks.0.anchor')
        ->and(htmlErrors($event, [htmlBlock(['anchor' => 'sobre-el-evento'])]))->toBe([])
        // Repetida: la segunda es la que falla.
        ->and(htmlErrors($event, [htmlBlock(['anchor' => 'dos']), htmlBlock(['anchor' => 'dos'])]))->toHaveKey('blocks.1.anchor')
        ->and(htmlErrors($event, [htmlBlock(['anchor' => 'dos']), htmlBlock(['anchor' => 'dos'])]))->not->toHaveKey('blocks.0.anchor')
        // También contra un bloque que está dentro de una columna.
        ->and(htmlErrors($event, [htmlBlock(['anchor' => 'sobre-el-evento']), $inColumns]))->toHaveKey('blocks.1.columns.0.blocks.0.anchor')
        // Las anclas que ya usa la página.
        ->and(htmlErrors($event, [htmlBlock(['anchor' => 'fechas'])]))->toHaveKey('blocks.0.anchor')
        ->and(htmlErrors($event, [htmlBlock(['anchor' => 'contenido'])]))->toHaveKey('blocks.0.anchor')
        ->and(htmlErrors($event, [htmlBlock(['anchor' => 't-fechas'])]))->toHaveKey('blocks.0.anchor')
        ->and(htmlErrors($event, [htmlBlock(['anchor' => 'cl-in'])]))->toHaveKey('blocks.0.anchor');
});

it('CA-038-22: the block goes inside a column of the container, with the same rules', function (): void {
    $event = htmlEvent();

    expect(LandingBlockType::HtmlText->isNestable())->toBeTrue();

    $clean = CurrentOrganization::run($event->organization, fn (): array => LandingBlocks::validate($event, [
        ['type' => 'columns', 'columns' => [['blocks' => [htmlBlock(['html' => ['es' => '<p>A</p><script>x</script>']])]], ['blocks' => []]]],
    ]));

    $child = $clean[0]['columns'][0]['blocks'][0];

    expect($child['type'])->toBe('html_text')
        ->and($child['html']['es'])->toBe('<p>A</p>');

    expect(htmlErrors($event, [['type' => 'columns', 'columns' => [['blocks' => [htmlBlock(['align' => 'nope'])]], ['blocks' => []]]]]))
        ->toHaveKey('blocks.0.columns.0.blocks.0.align');
});

it('CA-038-23: the public page shows the HTML sanitized again, in the language asked (or the base one) and with the options', function (): void {
    $event = htmlEvent();
    // Lo guardado sin pasar por la validación (como si alguien hubiera tocado la base): al mostrar se vuelve a sanear.
    htmlPublish($event, [
        htmlBlock([
            'html' => ['es' => '<h2>Hola</h2><script>alert(1)</script><p onclick="x">Texto</p>', 'en' => '<p>Hello</p>'],
            'align' => 'center',
            'size' => 'lg',
            'anchor' => 'sobre-el-evento',
            'hideMobile' => 'on',
        ]),
        htmlBlock(['html' => ['es' => '<p>Solo en español</p>']]),
    ]);

    $this->get(htmlUrl($event, '?lang=en'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Events/Show')
            ->where('landing.blocks.1.type', 'html_text')
            ->where('landing.blocks.1.html', '<p>Hello</p>')
            ->where('landing.blocks.1.align', 'center')
            ->where('landing.blocks.1.size', 'lg')
            ->where('landing.blocks.1.anchor', 'sobre-el-evento')
            ->where('landing.blocks.1.hideMobile', 'on')
            ->where('landing.blocks.1.hideDesktop', 'off')
            ->where('landing.blocks.1.marginTop', '0')
            // Sin su idioma, el del idioma base del evento.
            ->where('landing.blocks.2.html', '<p>Solo en español</p>')
            ->where('landing.blocks.2.anchor', null));

    $response = $this->get(htmlUrl($event))->assertOk();
    $page = $response->viewData('page');
    $html = (string) data_get($page, 'props.landing.blocks.1.html');

    expect($html)->toContain('<h2>Hola</h2>')
        ->and($html)->not->toContain('<script')
        ->and($html)->not->toContain('onclick');
});
