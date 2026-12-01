<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\EventLanding;
use App\Models\Organization;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../../Support/public-program-helpers.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
});

afterEach(function (): void {
    CurrentOrganization::forget();
});

/*
 * Plan 029, F4: metadatos de las páginas públicas del programa (`seo`, CA-029-18) y enlaces de
 * `Events/Show` hacia ellas solo si hay contenido visible (CA-029-19).
 */

function seoEvent(): Event
{
    $event = ppEvent();
    $event->forceFill(['locales' => ['es', 'en', 'pt'], 'default_locale' => 'es'])->save();

    return $event->refresh();
}

function seoBase(Event $event): string
{
    return url("/{$event->organization->slug}/events/{$event->slug}");
}

/** @return array<string, string> ruta relativa de cada página pública, con contenido visible */
function seoPages(Event $event): array
{
    $activity = ppActivity($event, ['is_published' => true]);
    $speaker = ppSpeaker($event);
    $path = "/{$event->organization->slug}/events/{$event->slug}";

    return [
        'Events/Program' => "{$path}/program",
        'Events/Speakers' => "{$path}/speakers",
        'Events/Speaker' => "{$path}/speakers/{$speaker->id}",
        'Events/Activity' => "{$path}/activities/{$activity->id}",
    ];
}

it('CA-029-18: canonical has no ?lang= in the default language and one alternate per offered language except pt', function (): void {
    $event = seoEvent();

    foreach (seoPages($event) as $component => $path) {
        $this->get($path.'?lang=es')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component($component)
                ->where('seo.canonicalUrl', url($path))
                ->has('seo.alternates', 2)
                ->where('seo.alternates.0', ['locale' => 'es', 'url' => url($path).'?lang=es'])
                ->where('seo.alternates.1', ['locale' => 'en', 'url' => url($path).'?lang=en']));
    }
});

it('CA-029-18: canonical carries ?lang= when the requested language is not the default', function (): void {
    $event = seoEvent();

    foreach (seoPages($event) as $component => $path) {
        $this->get($path.'?lang=en')
            ->assertInertia(fn (Assert $page) => $page
                ->component($component)
                ->where('seo.canonicalUrl', url($path).'?lang=en')
                ->where('seo.alternates.1.url', url($path).'?lang=en'));
    }
});

it('CA-029-18: a language the event does not offer is ignored and urls are absolute', function (): void {
    $event = seoEvent();
    $event->forceFill(['locales' => ['es']])->save();

    foreach (seoPages($event) as $path) {
        $this->get($path.'?lang=en')
            ->assertInertia(fn (Assert $page) => $page
                ->where('seo.canonicalUrl', url($path))
                ->has('seo.alternates', 1)
                ->where('seo.alternates.0.locale', 'es')
                ->where('seo.alternates.0.url', fn (string $url) => str_starts_with($url, 'http')));
    }
});

it('CA-029-18: the page props already carry the event and organization names for the title', function (): void {
    $event = seoEvent();

    foreach (seoPages($event) as $path) {
        $this->get($path.'?lang=es')->assertInertia(fn (Assert $page) => $page
            ->where('event.name', $event->getTranslation('name', 'es'))
            ->where('organization.name', $event->organization->name));
    }
});

it('CA-029-19: the event page links to program and speakers only when there is visible content', function (): void {
    $event = ppEvent();
    $path = "/{$event->organization->slug}/events/{$event->slug}";

    $this->get($path)->assertInertia(fn (Assert $page) => $page
        ->component('Events/Show')->where('programUrl', null)->where('speakersUrl', null));

    ppActivity($event, ['is_published' => false]);
    ppSpeaker($event, ['is_published' => false]);
    $this->get($path)->assertInertia(fn (Assert $page) => $page->where('programUrl', null)->where('speakersUrl', null));

    ppActivity($event, ['is_published' => true]);
    $this->get($path)->assertInertia(fn (Assert $page) => $page
        ->where('programUrl', $path.'/program')->where('speakersUrl', null));

    ppSpeaker($event);
    $this->get($path.'?lang=en')->assertInertia(fn (Assert $page) => $page
        ->where('programUrl', $path.'/program?lang=en')->where('speakersUrl', $path.'/speakers?lang=en'));
});

it('CA-029-19: the links also reach the event page with a published landing', function (): void {
    $event = ppEvent();
    ppActivity($event, ['is_published' => true]);
    $path = "/{$event->organization->slug}/events/{$event->slug}";

    CurrentOrganization::run($event->organization, fn () => EventLanding::factory()->published()->create(['event_id' => $event->id]));

    $this->get($path)->assertInertia(fn (Assert $page) => $page
        ->component('Events/Show')->where('programUrl', $path.'/program')->where('speakersUrl', null));
});

it('CA-029-19: content of another organization does not enable the links', function (): void {
    $event = ppEvent();
    $other = ppEvent(Organization::factory()->create());
    ppActivity($other, ['is_published' => true]);
    ppSpeaker($other);

    $this->get("/{$event->organization->slug}/events/{$event->slug}")
        ->assertInertia(fn (Assert $page) => $page->where('programUrl', null)->where('speakersUrl', null));
});
