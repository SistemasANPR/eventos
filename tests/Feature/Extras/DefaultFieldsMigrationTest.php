<?php

declare(strict_types=1);

use App\Models\ExtraFieldDefinition;
use App\Models\Lodging;
use App\Models\Sponsor;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../Support/form-helpers.php';

uses(RefreshDatabase::class);

/*
 * Plan 040, F3: las preguntas propias que coinciden con un campo fijo (lista cerrada de etiquetas y tipo) pasan a él, sin
 * perder ningún valor, y la migración se revierte (CA-040-8, CA-040-9, CA-040-10).
 */

afterEach(function (): void {
    CurrentOrganization::forget();
});

/** @param  array<string, mixed>  $attributes */
function dfmQuestion(object $event, string $scope, string $label, string $type, int $position, array $attributes = []): ExtraFieldDefinition
{
    return ExtraFieldDefinition::factory()->create([
        'organization_id' => $event->organization_id,
        'event_id' => $event->id,
        'scope' => $scope,
        'label' => $label,
        'type' => $type,
        'position' => $position,
        ...$attributes,
    ]);
}

it('CA-040-8: the custom questions with a default field name move to it, keep every value and retire their definitions', function (): void {
    [$organization, $event] = formScenario();
    CurrentOrganization::set($organization);
    (require base_path('database/migrations/2026_12_09_100300_move_custom_questions_to_default_fields.php'))->down();

    $about = dfmQuestion($event, 'sponsor', ' Acerca del Patrocinador ', 'long_text', 11);
    $rep = dfmQuestion($event, 'sponsor', 'Representante', 'short_text', 12);
    $phone = dfmQuestion($event, 'sponsor', 'Teléfono', 'short_text', 13);
    $mail = dfmQuestion($event, 'sponsor', 'Correo Electrónico', 'short_text', 14);
    $gallery = dfmQuestion($event, 'sponsor', 'Galería', 'photo', 15);
    $other = dfmQuestion($event, 'sponsor', 'Talla de playera', 'short_text', 16);

    $sponsor = Sponsor::factory()->create(['event_id' => $event->id, 'extra_fields' => [
        $about->id => 'Somos una cafeteria.',
        $rep->id => 'Rosa Perez',
        $phone->id => '6691234567',
        $mail->id => 'rosa@cafe.test',
        $gallery->id => ['path' => "organizations/{$organization->id}/sponsors/uno.jpg"],
        $other->id => 'M',
    ]]);
    $untouched = Sponsor::factory()->create(['event_id' => $event->id, 'extra_fields' => [$other->id => 'L']]);

    (require base_path('database/migrations/2026_12_09_100300_move_custom_questions_to_default_fields.php'))->up();

    $saved = Sponsor::query()->findOrFail($sponsor->id);

    expect($saved->description)->toBe('Somos una cafeteria.')
        ->and($saved->contact_name)->toBe('Rosa Perez')
        ->and($saved->phone)->toBe('6691234567')
        ->and($saved->email)->toBe('rosa@cafe.test')
        ->and($saved->images()->pluck('path')->all())->toBe(["organizations/{$organization->id}/sponsors/uno.jpg"])
        ->and($saved->extra_fields)->toBe([$other->id => 'M'])
        ->and(Sponsor::query()->findOrFail($untouched->id)->extra_fields)->toBe([$other->id => 'L'])
        ->and(ExtraFieldDefinition::query()->where('event_id', $event->id)->whereNull('fixed_key')->pluck('label')->all())->toBe(['Talla de playera']);
});

it('CA-040-9: a question with another label, or the same label with another type, stays untouched', function (): void {
    [$organization, $event] = formScenario();
    CurrentOrganization::set($organization);
    (require base_path('database/migrations/2026_12_09_100300_move_custom_questions_to_default_fields.php'))->down();

    $similar = dfmQuestion($event, 'sponsor', 'Telefono de emergencia', 'short_text', 11);
    $wrongType = dfmQuestion($event, 'sponsor', 'Representante', 'number', 12);
    $sponsor = Sponsor::factory()->create(['event_id' => $event->id, 'extra_fields' => [$similar->id => '911', $wrongType->id => 7]]);

    (require base_path('database/migrations/2026_12_09_100300_move_custom_questions_to_default_fields.php'))->up();

    expect(Sponsor::query()->findOrFail($sponsor->id)->extra_fields)->toBe([$similar->id => '911', $wrongType->id => 7])
        ->and(Sponsor::query()->findOrFail($sponsor->id)->phone)->toBeNull()
        ->and(ExtraFieldDefinition::query()->where('event_id', $event->id)->whereNull('fixed_key')->count())->toBe(2);
});

it('CA-040-8: a question whose value does not fit the fixed field keeps its definition and answers', function (): void {
    [$organization, $event] = formScenario();
    CurrentOrganization::set($organization);
    (require base_path('database/migrations/2026_12_09_100300_move_custom_questions_to_default_fields.php'))->down();

    $phone = dfmQuestion($event, 'sponsor', 'Telefono', 'short_text', 11);
    $long = str_repeat('9', 60);
    $sponsor = Sponsor::factory()->create(['event_id' => $event->id, 'extra_fields' => [$phone->id => $long]]);

    (require base_path('database/migrations/2026_12_09_100300_move_custom_questions_to_default_fields.php'))->up();

    expect(Sponsor::query()->findOrFail($sponsor->id)->extra_fields)->toBe([$phone->id => $long])
        ->and(Sponsor::query()->findOrFail($sponsor->id)->phone)->toBeNull()
        ->and(ExtraFieldDefinition::query()->whereKey($phone->id)->exists())->toBeTrue();
});

it('CA-040-8: the lodging questions move too, and a full logo or gallery is not overwritten', function (): void {
    [$organization, $event] = formScenario();
    CurrentOrganization::set($organization);
    (require base_path('database/migrations/2026_12_09_100300_move_custom_questions_to_default_fields.php'))->down();

    $site = dfmQuestion($event, 'lodging', 'Página web', 'short_text', 11);
    $phone = dfmQuestion($event, 'lodging', 'Teléfono', 'short_text', 12);
    $logo = dfmQuestion($event, 'lodging', 'Logotipo', 'photo', 13);

    $lodging = Lodging::factory()->create(['event_id' => $event->id, 'extra_fields' => [
        $site->id => 'https://hotel.test', $phone->id => '6690000000', $logo->id => ['path' => 'organizations/x/lodgings/logo.png'],
    ]]);

    (require base_path('database/migrations/2026_12_09_100300_move_custom_questions_to_default_fields.php'))->up();

    $saved = Lodging::query()->findOrFail($lodging->id);

    expect($saved->website_url)->toBe('https://hotel.test')
        ->and($saved->phone)->toBe('6690000000')
        ->and($saved->logo_path)->toBe('organizations/x/lodgings/logo.png')
        ->and($saved->extra_fields)->toBeNull()
        ->and(ExtraFieldDefinition::query()->where('event_id', $event->id)->whereNull('fixed_key')->count())->toBe(0);
});

it('CA-040-10: reverting recreates the questions and returns every value to extra_fields', function (): void {
    [$organization, $event] = formScenario();
    CurrentOrganization::set($organization);
    (require base_path('database/migrations/2026_12_09_100300_move_custom_questions_to_default_fields.php'))->down();

    $rep = dfmQuestion($event, 'sponsor', 'Representante', 'short_text', 11);
    $gallery = dfmQuestion($event, 'sponsor', 'Galería', 'photo', 12);
    $original = [$rep->id => 'Rosa Perez', $gallery->id => ['path' => "organizations/{$organization->id}/sponsors/uno.jpg"]];
    $sponsor = Sponsor::factory()->create(['event_id' => $event->id, 'extra_fields' => $original]);

    $migration = (require base_path('database/migrations/2026_12_09_100300_move_custom_questions_to_default_fields.php'));
    $migration->up();

    expect(Sponsor::query()->findOrFail($sponsor->id)->contact_name)->toBe('Rosa Perez');

    $migration->down();

    $saved = Sponsor::query()->findOrFail($sponsor->id);

    expect($saved->extra_fields)->toBe($original)
        ->and($saved->contact_name)->toBeNull()
        ->and($saved->images()->count())->toBe(0)
        ->and(ExtraFieldDefinition::query()->whereKey([$rep->id, $gallery->id])->count())->toBe(2)
        ->and(DB::getSchemaBuilder()->hasTable('extra_field_moves'))->toBeFalse();

    $migration->up();
});
