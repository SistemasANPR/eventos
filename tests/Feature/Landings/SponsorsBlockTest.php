<?php

declare(strict_types=1);

use App\Actions\Landings\ResolveLandingBlocks;
use App\Enums\OrganizationRole;
use App\Filament\Resources\Events\Pages\EditEventLanding;
use App\Models\Event;
use App\Models\EventLanding;
use App\Models\Organization;
use App\Models\Sponsor;
use App\Models\SponsorCategory;
use App\Models\User;
use App\Support\Files\MediaDisk;
use App\Support\Landings\LandingBlockRules;
use App\Support\Landings\LandingBlocks;
use App\Support\Tenancy\CurrentOrganization;
use Filament\Facades\Filament;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use Tests\Support\SubmissionTypes;

uses(RefreshDatabase::class);

require_once __DIR__.'/../../Support/form-helpers.php';

beforeEach(function (): void {
    $this->withoutVite();
    Storage::fake(MediaDisk::name());
});

afterEach(function (): void {
    CurrentOrganization::forget();
    Filament::setTenant(null);
});

/** Evento público de la organización, con idiomas es y en. */
function spbEvent(?Organization $organization = null): Event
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

/** Categoría de patrocinador del evento. */
function spbCategory(Event $event, string $name, int $position = 1): SponsorCategory
{
    return CurrentOrganization::run($event->organization, fn (): SponsorCategory => SponsorCategory::factory()->create([
        'organization_id' => $event->organization_id,
        'event_id' => $event->id,
        'name' => $name,
        'position' => $position,
    ]));
}

/** Borra la categoría como lo hace la aplicación: antes deja sin nivel a sus patrocinadores (la base no deja borrarla con ellos). */
function spbDeleteCategory(SponsorCategory $category): void
{
    CurrentOrganization::run($category->organization, function () use ($category): void {
        Sponsor::query()->where('sponsor_category_id', $category->id)->update(['sponsor_category_id' => null]);
        SponsorCategory::query()->whereKey($category->id)->delete();
    });
}

/**
 * Patrocinador del evento; con `logo: true` guarda una imagen real en el disco de medios y deja su ruta.
 *
 * @param  array<string, mixed>  $attributes
 */
function spbSponsor(Event $event, string $name, ?SponsorCategory $category = null, array $attributes = [], bool $logo = false): Sponsor
{
    $path = null;

    if ($logo) {
        $path = "organizations/{$event->organization_id}/events/{$event->id}/media/sponsor_logo/".Str::uuid().'.png';
        Storage::disk(MediaDisk::name())->put($path, (string) UploadedFile::fake()->image('logo.png', 40, 40)->getContent());
    }

    return CurrentOrganization::run($event->organization, fn (): Sponsor => Sponsor::factory()->create([
        'organization_id' => $event->organization_id,
        'event_id' => $event->id,
        'name' => $name,
        'sponsor_category_id' => $category?->id,
        'logo_path' => $path,
        'position' => 0,
        ...$attributes,
    ]));
}

/**
 * @param  array<string, mixed>  $fields
 * @return array<string, mixed>
 */
function spbBlock(array $fields = []): array
{
    return ['type' => 'sponsors', ...$fields];
}

/**
 * Un bloque que elige esas categorías.
 *
 * @param  list<SponsorCategory|string>  $categories
 * @param  array<string, mixed>  $fields
 * @return array<string, mixed>
 */
function spbCustom(array $categories, array $fields = []): array
{
    return spbBlock([
        'mode' => 'custom',
        'categories' => array_map(fn (SponsorCategory|string $category): array => ['categoryId' => $category instanceof SponsorCategory ? $category->id : $category], $categories),
        ...$fields,
    ]);
}

/**
 * @param  list<array<string, mixed>>  $blocks
 * @return array<string, string> errores por campo, o vacío si pasó
 */
function spbErrors(Event $event, array $blocks): array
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
function spbPublish(Event $event, array $blocks): EventLanding
{
    $blocks = array_map(fn (array $block): array => ['id' => (string) Str::uuid(), ...$block], $blocks);

    return CurrentOrganization::run($event->organization, fn (): EventLanding => EventLanding::factory()->create([
        'event_id' => $event->id,
        'draft_blocks' => $blocks,
        'published_blocks' => $blocks,
        'published_at' => now(),
    ]));
}

function spbUrl(Event $event, string $query = '?lang=es'): string
{
    return "/{$event->organization->slug}/events/{$event->slug}{$query}";
}

/**
 * Los tipos de una lista de bloques públicos (Inertia entrega la lista como colección o como arreglo).
 *
 * @return list<string>
 */
function spbTypes(mixed $blocks): array
{
    $list = $blocks instanceof Arrayable ? $blocks->toArray() : (array) $blocks;

    return array_values(array_map(fn (mixed $block): string => (string) (is_array($block) ? ($block['type'] ?? '') : ''), $list));
}

/**
 * Los grupos del bloque de patrocinadores de la página pública, como arreglo.
 *
 * @param  TestResponse<Response>  $response
 * @return list<array{name: ?string, sponsors: list<array{name: string, url: ?string, logoUrl: ?string}>}>
 */
function spbPublicGroups(TestResponse $response): array
{
    $response->assertOk();
    $blocks = AssertableInertia::fromTestResponse($response)->toArray()['props']['landing']['blocks'];

    foreach ($blocks as $block) {
        if ($block['type'] === 'sponsors') {
            return $block['groups'];
        }
    }

    return [];
}

it('CA-033-42: a sponsors block keeps what the organizer customizes (ids in lowercase) with defaults for the rest', function (): void {
    $event = spbEvent();
    $gold = spbCategory($event, 'Oro');
    $clean = CurrentOrganization::run($event->organization, fn (): array => LandingBlocks::validate($event, [
        spbBlock(),
        spbCustom([strtoupper($gold->id)], ['title' => ['es' => 'Nuestros aliados'], 'logoSize' => 'lg', 'showCategoryNames' => 'hide']),
    ]));

    expect($clean[0]['type'])->toBe('sponsors')
        ->and($clean[0]['mode'])->toBe('all')
        ->and($clean[0]['categories'])->toBe([])
        ->and($clean[0]['showCategoryNames'])->toBe('show')
        ->and($clean[0]['showUncategorized'])->toBe('show')
        ->and($clean[0]['tone'])->toBe('light')
        ->and($clean[0]['align'])->toBe('start')
        ->and($clean[0]['logoSize'])->toBe('md')
        ->and($clean[1]['mode'])->toBe('custom')
        ->and($clean[1]['categories'])->toBe([['categoryId' => $gold->id]])
        ->and($clean[1]['title'])->toBe(['es' => 'Nuestros aliados'])
        ->and($clean[1]['logoSize'])->toBe('lg')
        ->and($clean[1]['showCategoryNames'])->toBe('hide');
});

it('CA-033-42: the block admits no copy of the sponsors and refuses what is not allowed', function (): void {
    $event = spbEvent();

    expect(spbErrors($event, [spbBlock(['sponsors' => [['name' => 'Copia']]])]))->toHaveKey('blocks.0.sponsors')
        ->and(spbErrors($event, [spbBlock(['mode' => 'some'])]))->toHaveKey('blocks.0.mode')
        ->and(spbErrors($event, [spbBlock(['logoSize' => 'xl'])]))->toHaveKey('blocks.0.logoSize')
        ->and(spbErrors($event, [spbBlock(['tone' => 'neon'])]))->toHaveKey('blocks.0.tone')
        ->and(spbErrors($event, [spbBlock(['showUncategorized' => 'maybe'])]))->toHaveKey('blocks.0.showUncategorized')
        ->and(spbErrors($event, [spbBlock(['title' => ['fr' => 'Bonjour']])]))->toHaveKey('blocks.0.title.fr')
        ->and(spbErrors($event, [spbBlock(['title' => ['es' => str_repeat('a', 121)]])]))->toHaveKey('blocks.0.title.es')
        ->and(spbErrors($event, [spbBlock()]))->toBe([]);
});

it('CA-033-43: with «only these categories» at least one is needed, and it must be a uuid', function (): void {
    $event = spbEvent();
    $gold = spbCategory($event, 'Oro');

    expect(spbErrors($event, [spbBlock(['mode' => 'custom'])]))->toHaveKey('blocks.0.categories')
        ->and(spbErrors($event, [spbCustom(['no-es-un-uuid'])]))->toHaveKey('blocks.0.categories.0.categoryId')
        ->and(spbErrors($event, [spbBlock(['mode' => 'custom', 'categories' => [['name' => 'x']]])]))->not->toBe([])
        ->and(spbErrors($event, [spbCustom([$gold])]))->toBe([])
        // Con «todas» la lista de categorías no hace falta.
        ->and(spbErrors($event, [spbBlock(['mode' => 'all'])]))->toBe([]);
});

it('CA-033-43: a category that does not exist, or is of another event or organization (or is not a sponsor category), is rejected', function (): void {
    $event = spbEvent();
    $otherEvent = spbEvent($event->organization);
    $foreign = spbEvent();
    $own = spbCategory($event, 'Oro');
    $sameOrgOtherEvent = spbCategory($otherEvent, 'De otro evento');
    $foreignCategory = spbCategory($foreign, 'De otra organización');
    $submissionType = SubmissionTypes::for($event);

    expect(spbErrors($event, [spbCustom([(string) Str::uuid()])]))->toHaveKey('blocks.0.categories.0.categoryId')
        ->and(spbErrors($event, [spbCustom([$sameOrgOtherEvent])]))->toHaveKey('blocks.0.categories.0.categoryId')
        ->and(spbErrors($event, [spbCustom([$foreignCategory])]))->toHaveKey('blocks.0.categories.0.categoryId')
        // Una categoría de propuesta no es una categoría de patrocinador.
        ->and(spbErrors($event, [spbCustom([$submissionType->id])]))->toHaveKey('blocks.0.categories.0.categoryId')
        ->and(spbErrors($event, [spbCustom([$own, $foreignCategory])]))->toHaveKey('blocks.0.categories.1.categoryId')
        ->and(spbErrors($event, [spbCustom([$own, $foreignCategory])]))->not->toHaveKey('blocks.0.categories.0.categoryId');
});

it('CA-033-43: a landing has at most 4 sponsors blocks', function (): void {
    $event = spbEvent();
    $blocks = array_fill(0, LandingBlockRules::MAX_SPONSORS_BLOCKS + 1, spbBlock());

    expect(spbErrors($event, array_slice($blocks, 0, LandingBlockRules::MAX_SPONSORS_BLOCKS)))->toBe([])
        ->and(spbErrors($event, $blocks))->toHaveKey('blocks');
});

it('CA-033-43: a sponsors block fits inside a column, and a foreign category there is rejected too', function (): void {
    $event = spbEvent();
    $own = spbCategory($event, 'Oro');
    $foreignCategory = spbCategory(spbEvent(), 'Ajena');
    $columns = fn (array $block): array => ['type' => 'columns', 'columns' => [['blocks' => [$block]], ['blocks' => []]]];

    expect(spbErrors($event, [$columns(spbCustom([$own]))]))->toBe([])
        ->and(spbErrors($event, [$columns(spbCustom([$foreignCategory]))]))->toHaveKey('blocks.0.columns.0.blocks.0.categories.0.categoryId');
});

it('CA-033-44: the public page groups the sponsors by category, in the order of the categories and of the sponsors, «no category» last', function (): void {
    $event = spbEvent();
    $silver = spbCategory($event, 'Plata', 2);
    $gold = spbCategory($event, 'Oro', 1);
    spbSponsor($event, 'Plata B', $silver, ['position' => 2]);
    spbSponsor($event, 'Plata A', $silver, ['position' => 1]);
    spbSponsor($event, 'Oro Uno', $gold, ['website_url' => 'https://oro.test']);
    spbSponsor($event, 'Sin nivel');
    spbPublish($event, [spbBlock(['title' => ['es' => 'Aliados', 'en' => 'Allies']])]);

    $this->get(spbUrl($event, '?lang=en'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Events/Show')
            ->where('landing.blocks.1.type', 'sponsors')
            ->where('landing.blocks.1.title', 'Allies')
            ->where('landing.blocks.1.tone', 'light')
            ->where('landing.blocks.1.logoSize', 'md')
            ->has('landing.blocks.1.groups', 3)
            ->where('landing.blocks.1.groups.0.name', 'Oro')
            ->where('landing.blocks.1.groups.0.sponsors.0.name', 'Oro Uno')
            ->where('landing.blocks.1.groups.0.sponsors.0.url', 'https://oro.test')
            ->where('landing.blocks.1.groups.0.sponsors.0.logoUrl', null)
            ->where('landing.blocks.1.groups.1.name', 'Plata')
            ->where('landing.blocks.1.groups.1.sponsors.0.name', 'Plata A')
            ->where('landing.blocks.1.groups.1.sponsors.1.name', 'Plata B')
            ->where('landing.blocks.1.groups.2.name', 'No category')
            ->where('landing.blocks.1.groups.2.sponsors.0.name', 'Sin nivel'));

    expect(spbPublicGroups($this->get(spbUrl($event)))[2]['name'])->toBe('Sin categoría');
});

it('CA-033-44: a new category or a new sponsor shows up by itself, without touching the landing', function (): void {
    $event = spbEvent();
    $gold = spbCategory($event, 'Oro', 2);
    spbSponsor($event, 'Oro Uno', $gold);
    $landing = spbPublish($event, [spbBlock()]);

    expect(array_column(spbPublicGroups($this->get(spbUrl($event))), 'name'))->toBe(['Oro']);

    $platinum = spbCategory($event, 'Platino', 1);
    spbSponsor($event, 'Platino Uno', $platinum);
    spbSponsor($event, 'Oro Dos', $gold, ['position' => 5]);

    $groups = spbPublicGroups($this->get(spbUrl($event)));

    expect(array_column($groups, 'name'))->toBe(['Platino', 'Oro'])
        ->and(array_column($groups[1]['sponsors'], 'name'))->toBe(['Oro Uno', 'Oro Dos'])
        ->and($landing->fresh()->published_blocks)->toHaveCount(1);

    // Un sponsor que cambia de categoría pasa de grupo; una categoría borrada lo deja «sin categoría».
    spbDeleteCategory($platinum);

    expect(array_column(spbPublicGroups($this->get(spbUrl($event))), 'name'))->toBe(['Oro', 'Sin categoría']);
});

it('CA-033-45: «only these categories» shows just those, ignores a deleted one and never shows «no category»', function (): void {
    $event = spbEvent();
    $gold = spbCategory($event, 'Oro', 1);
    $silver = spbCategory($event, 'Plata', 2);
    $bronze = spbCategory($event, 'Bronce', 3);
    spbSponsor($event, 'Oro Uno', $gold);
    spbSponsor($event, 'Plata Uno', $silver);
    spbSponsor($event, 'Bronce Uno', $bronze);
    spbSponsor($event, 'Sin nivel');
    spbPublish($event, [spbCustom([$bronze, $gold, $silver])]);

    // Las categorías salen en el orden del evento, no en el de la elección.
    expect(array_column(spbPublicGroups($this->get(spbUrl($event))), 'name'))->toBe(['Oro', 'Plata', 'Bronce']);

    spbDeleteCategory($silver);

    expect(array_column(spbPublicGroups($this->get(spbUrl($event))), 'name'))->toBe(['Oro', 'Bronce']);
});

it('CA-033-45: the toggles hide the names of the categories and the «no category» group', function (): void {
    $event = spbEvent();
    $gold = spbCategory($event, 'Oro', 1);
    $silver = spbCategory($event, 'Plata', 2);
    spbSponsor($event, 'Oro Uno', $gold);
    spbSponsor($event, 'Plata Uno', $silver);
    spbSponsor($event, 'Sin nivel');
    $landing = spbPublish($event, [spbBlock(['showUncategorized' => 'hide'])]);

    expect(array_column(spbPublicGroups($this->get(spbUrl($event))), 'name'))->toBe(['Oro', 'Plata']);

    $blocks = $landing->published_blocks;
    $blocks[0]['showUncategorized'] = 'show';
    $blocks[0]['showCategoryNames'] = 'hide';
    CurrentOrganization::run($event->organization, fn () => $landing->forceFill(['published_blocks' => $blocks])->save());

    // Con los nombres ocultos, un solo grupo sin subtítulo con todos, en orden.
    $groups = spbPublicGroups($this->get(spbUrl($event)));

    expect($groups)->toHaveCount(1)
        ->and($groups[0]['name'])->toBeNull()
        ->and(array_column($groups[0]['sponsors'], 'name'))->toBe(['Oro Uno', 'Plata Uno', 'Sin nivel']);
});

it('CA-033-45: without any sponsor to show the block is left out of the page', function (): void {
    $event = spbEvent();
    $gold = spbCategory($event, 'Oro');
    $silver = spbCategory($event, 'Plata');
    spbSponsor($event, 'Plata Uno', $silver);
    spbPublish($event, [spbCustom([$gold]), ['type' => 'spacer', 'size' => 'md']]);

    $this->get(spbUrl($event))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('landing.blocks', fn ($blocks): bool => ! in_array('sponsors', spbTypes($blocks), true) && in_array('spacer', spbTypes($blocks), true)));
});

it('CA-033-46: only a website that starts with http(s) is offered, and the private path of the logo is never exposed', function (): void {
    $event = spbEvent();
    $gold = spbCategory($event, 'Oro');
    // Guardado directo (saltándose las reglas de alta): aun así no se publica un enlace que no sea http(s).
    $risky = spbSponsor($event, 'Riesgo', $gold, ['website_url' => 'javascript:alert(1)'], true);
    $good = spbSponsor($event, 'Seguro', $gold, ['website_url' => 'https://seguro.test'], true);
    spbPublish($event, [spbBlock()]);

    $sponsors = spbPublicGroups($this->get(spbUrl($event)))[0]['sponsors'];
    $byName = array_column($sponsors, null, 'name');

    expect($byName['Riesgo']['url'])->toBeNull()
        ->and($byName['Seguro']['url'])->toBe('https://seguro.test')
        ->and($byName['Seguro']['logoUrl'])->toBe(route('public.sponsors.logo', [
            'organization' => $event->organization->slug,
            'event' => $event->slug,
            'sponsor' => $good->id,
            'v' => hash('crc32b', (string) $good->logo_path),
        ], false))
        ->and($byName['Riesgo']['logoUrl'])->toContain("/sponsors/{$risky->id}/logo");

    $html = $this->get(spbUrl($event))->assertOk()->getContent();

    expect($html)->not->toContain('organizations/')
        ->and($html)->not->toContain('logo_path')
        ->and($html)->not->toContain('javascript:alert');
});

it('CA-033-46: at most 200 sponsors are shown', function (): void {
    $event = spbEvent();
    $gold = spbCategory($event, 'Oro');
    CurrentOrganization::run($event->organization, function () use ($event, $gold): void {
        Sponsor::factory()->count(LandingBlockRules::MAX_SPONSORS_SHOWN + 5)->create([
            'organization_id' => $event->organization_id,
            'event_id' => $event->id,
            'sponsor_category_id' => $gold->id,
        ]);
    });
    spbPublish($event, [spbBlock()]);

    expect(spbPublicGroups($this->get(spbUrl($event)))[0]['sponsors'])->toHaveCount(LandingBlockRules::MAX_SPONSORS_SHOWN);
});

it('CA-033-47: sponsors and categories of ANOTHER event or organization are never shown (isolation)', function (): void {
    $event = spbEvent();
    $otherEvent = spbEvent($event->organization);
    $foreign = spbEvent();
    $own = spbCategory($event, 'Oro');
    spbSponsor($event, 'Propio', $own);
    spbSponsor($otherEvent, 'De otro evento', spbCategory($otherEvent, 'Otro nivel'));
    spbSponsor($foreign, 'De otra organización', spbCategory($foreign, 'Nivel ajeno'));
    // Un bloque guardado que apunta a una categoría ajena no muestra nada de ella.
    spbPublish($event, [spbCustom([$own, spbCategory($foreign, 'Nivel secreto')])]);

    $groups = spbPublicGroups($this->get(spbUrl($event)));

    expect(array_column($groups, 'name'))->toBe(['Oro'])
        ->and(array_column($groups[0]['sponsors'], 'name'))->toBe(['Propio']);

    $this->get(spbUrl($event))->assertDontSee('De otro evento')->assertDontSee('De otra organización')->assertDontSee('Nivel secreto');
});

it('CA-033-47: a sponsors block inside a column, and in the landing of a call, resolves with the same data', function (): void {
    $event = spbEvent();
    $gold = spbCategory($event, 'Oro');
    spbSponsor($event, 'Oro Uno', $gold);
    $column = ['id' => (string) Str::uuid(), 'type' => 'columns', 'ratio' => '50-50', 'valign' => 'start', 'gap' => 'md', 'columns' => [
        ['blocks' => [['id' => (string) Str::uuid(), ...spbBlock()]]],
        ['blocks' => []],
    ]];

    $resolved = CurrentOrganization::run($event->organization, fn (): array => app(ResolveLandingBlocks::class)
        ->handle($event, $event->organization, [$column], 'es', static fn (string $id): ?string => null));

    expect($resolved[0]['type'])->toBe('columns')
        ->and($resolved[0]['columns'][0]['blocks'][0]['type'])->toBe('sponsors')
        ->and($resolved[0]['columns'][0]['blocks'][0]['groups'][0]['name'])->toBe('Oro')
        ->and($resolved[0]['columns'][0]['blocks'][0]['groups'][0]['sponsors'][0]['name'])->toBe('Oro Uno');
});

it('CA-033-46: the logo route serves the image of a published event and answers 404 to everything else', function (): void {
    $event = spbEvent();
    $other = spbEvent();
    $withLogo = spbSponsor($event, 'Con logo', null, [], true);
    $withoutLogo = spbSponsor($event, 'Sin logo');
    $foreignSponsor = spbSponsor($other, 'Ajeno', null, [], true);
    $url = fn (Event $of, Sponsor $sponsor): string => "/{$of->organization->slug}/events/{$of->slug}/sponsors/{$sponsor->id}/logo";

    $this->get($url($event, $withLogo))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // Sin logotipo, de otro evento (con la ruta de éste) o de otra organización, con un id que no es uuid, o de un evento en borrador.
    $this->get($url($event, $withoutLogo))->assertNotFound();
    $this->get($url($event, $foreignSponsor))->assertNotFound();
    $this->get("/{$event->organization->slug}/events/{$event->slug}/sponsors/no-es-un-uuid/logo")->assertNotFound();
    $this->get("/{$other->organization->slug}/events/{$other->slug}/sponsors/{$withLogo->id}/logo")->assertNotFound();
    $this->get("/{$other->organization->slug}/events/{$event->slug}/sponsors/{$withLogo->id}/logo")->assertNotFound();

    CurrentOrganization::run($event->organization, fn () => $event->forceFill(['status' => 'draft'])->save());

    $this->get($url($event, $withLogo))->assertNotFound();
});

it('CA-033-46: a logo that is no longer on the disk answers 404, not a server error', function (): void {
    $event = spbEvent();
    $sponsor = spbSponsor($event, 'Con logo', null, [], true);
    Storage::disk(MediaDisk::name())->delete((string) $sponsor->logo_path);

    $this->get("/{$event->organization->slug}/events/{$event->slug}/sponsors/{$sponsor->id}/logo")->assertNotFound();
});

/**
 * Props del editor de la landing del evento.
 *
 * @return array<string, mixed>
 */
function spbEditorProps(Organization $organization, Event $event, User $admin): array
{
    Auth::login($admin);
    Filament::setCurrentPanel('admin');
    Filament::setTenant($organization);
    CurrentOrganization::set($organization);

    $html = Livewire::test(EditEventLanding::class, ['record' => $event->id])->html();
    preg_match('/data-props="([^"]*)"/', $html, $matches);

    return json_decode(html_entity_decode($matches[1] ?? ''), true, flags: JSON_THROW_ON_ERROR);
}

it('CA-033-48: the editor receives every category of the event (also the empty ones) with its sponsors, «no category» last', function (): void {
    [$organization, $event, $admin] = formScenario(OrganizationRole::OrgAdmin);
    $gold = spbCategory($event, 'Oro', 1);
    spbCategory($event, 'Vacía', 2);
    spbSponsor($event, 'Oro Uno', $gold, ['website_url' => 'https://oro.test'], true);
    spbSponsor($event, 'Sin nivel');

    $sponsors = spbEditorProps($organization, $event, $admin)['preview']['sponsors'];
    $groups = $sponsors['groups'];

    expect(array_column($groups, 'name'))->toBe(['Oro', 'Vacía', 'Sin categoría'])
        ->and($groups[0]['id'])->toBe($gold->id)
        ->and($groups[1]['sponsors'])->toBe([])
        ->and($groups[2]['id'])->toBeNull()
        ->and($groups[0]['sponsors'][0]['url'])->toBe('https://oro.test')
        // El evento puede no estar publicado todavía: el lienzo ve el logotipo como miniatura incrustada, no por la ruta pública.
        ->and($groups[0]['sponsors'][0]['logoUrl'])->toStartWith('data:image/jpeg;base64,')
        ->and($sponsors['uncategorizedLabel'])->toBe('Sin categoría');
});

it('CA-033-48: the editor saves and publishes a sponsors block, and a foreign category comes back as a field error', function (): void {
    [$organization, $event, $admin] = formScenario(OrganizationRole::OrgAdmin);
    $gold = spbCategory($event, 'Oro');
    $foreignCategory = spbCategory(spbEvent(), 'Ajena');
    $props = spbEditorProps($organization, $event, $admin);
    $page = Livewire::test(EditEventLanding::class, ['record' => $event->id])->instance();
    assert($page instanceof EditEventLanding);

    $blocks = $props['blocks'];
    array_splice($blocks, 1, 0, [['id' => 'new-1'] + spbCustom([$gold], ['title' => ['es' => 'Aliados']])]);

    $rejected = $page->saveDraft([...$blocks, ['id' => 'new-2'] + spbCustom([$foreignCategory])], $props['version']);

    expect($rejected['ok'])->toBeFalse()
        ->and($rejected['reason'])->toBe('invalid');

    $saved = $page->saveDraft($blocks, $props['version']);

    expect($saved['ok'])->toBeTrue();

    $landing = EventLanding::query()->where('event_id', $event->id)->sole();
    $block = array_values(array_filter($landing->draft_blocks, fn (array $block): bool => $block['type'] === 'sponsors'))[0];

    expect($block['mode'])->toBe('custom')
        ->and($block['categories'])->toBe([['categoryId' => $gold->id]])
        ->and($block['title'])->toBe(['es' => 'Aliados'])
        ->and($block)->not->toHaveKey('groups')
        ->and($block)->not->toHaveKey('sponsors');
});
