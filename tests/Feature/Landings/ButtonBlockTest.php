<?php

declare(strict_types=1);

use App\Enums\LandingBlockType;
use App\Models\Event;
use App\Models\EventLanding;
use App\Models\Organization;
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
function buttonEvent(): Event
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
function buttonBlock(array $fields = []): array
{
    return ['type' => 'button', 'label' => ['es' => 'Inscribirme', 'en' => 'Register'], 'url' => 'https://example.test/registro', ...$fields];
}

/**
 * @param  list<array<string, mixed>>  $blocks
 * @return array<string, string> errores por campo, o vacío si pasó
 */
function buttonErrors(Event $event, array $blocks): array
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
function buttonPublish(Event $event, array $blocks): EventLanding
{
    $blocks = array_map(fn (array $block): array => ['id' => (string) Str::uuid(), ...$block], $blocks);

    return CurrentOrganization::run($event->organization, fn (): EventLanding => EventLanding::factory()->create([
        'event_id' => $event->id,
        'draft_blocks' => $blocks,
        'published_blocks' => $blocks,
        'published_at' => now(),
    ]));
}

function buttonUrl(Event $event, string $query = '?lang=es'): string
{
    return "/{$event->organization->slug}/events/{$event->slug}{$query}";
}

it('CA-038-24: the button is saved with its defaults and is a closed set of options', function (): void {
    $event = buttonEvent();

    $clean = CurrentOrganization::run($event->organization, fn (): array => LandingBlocks::validate($event, [buttonBlock()]));

    expect($clean[0]['type'])->toBe('button')
        ->and($clean[0]['label']['es'])->toBe('Inscribirme')
        ->and($clean[0]['url'])->toBe('https://example.test/registro')
        ->and($clean[0]['newTab'])->toBe('off')
        ->and($clean[0]['variant'])->toBe('primary')
        ->and($clean[0]['size'])->toBe('md')
        ->and($clean[0]['align'])->toBe('start');

    expect(buttonErrors($event, [buttonBlock(['variant' => 'neon'])]))->toHaveKey('blocks.0.variant')
        ->and(buttonErrors($event, [buttonBlock(['newTab' => 'maybe'])]))->toHaveKey('blocks.0.newTab')
        ->and(buttonErrors($event, [buttonBlock(['marginTop' => '99'])]))->toHaveKey('blocks.0.marginTop');
});

it('CA-038-24: the text and the link are required and the link must be https or an anchor', function (): void {
    $event = buttonEvent();

    expect(buttonErrors($event, [buttonBlock(['label' => ['es' => '']])]))->toHaveKey('blocks.0.label.es')
        ->and(buttonErrors($event, [buttonBlock(['url' => ''])]))->toHaveKey('blocks.0.url')
        ->and(buttonErrors($event, [buttonBlock(['url' => 'javascript:alert(1)'])]))->toHaveKey('blocks.0.url')
        ->and(buttonErrors($event, [buttonBlock(['url' => '#fechas'])]))->toBe([]);
});

it('CA-038-24: the button goes inside a column of a container', function (): void {
    $event = buttonEvent();

    expect(LandingBlockType::Button->isNestable())->toBeTrue()
        ->and(buttonErrors($event, [['type' => 'columns', 'columns' => [['blocks' => [buttonBlock()]], ['blocks' => []]]]]))->toBe([]);
});

it('CA-038-24: the public page shows the button in the language asked, with its options, and omits one without link', function (): void {
    $event = buttonEvent();
    buttonPublish($event, [
        buttonBlock(['newTab' => 'on', 'variant' => 'secondary', 'align' => 'center']),
        buttonBlock(['url' => '']),
    ]);

    $this->get(buttonUrl($event, '?lang=en'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Events/Show')
            ->where('landing.blocks.1.type', 'button')
            ->where('landing.blocks.1.label', 'Register')
            ->where('landing.blocks.1.url', 'https://example.test/registro')
            ->where('landing.blocks.1.newTab', 'on')
            ->where('landing.blocks.1.variant', 'secondary')
            ->where('landing.blocks.1.align', 'center')
            ->where('landing.blocks.1.fullWidth', 'off')
            ->where('landing.blocks.2.type', 'site_footer'));
});
