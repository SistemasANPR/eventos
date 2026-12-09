<?php

declare(strict_types=1);

use App\Actions\Extras\SaveExtraFieldDefinitions;
use App\Actions\Lodgings\CreateLodging;
use App\Actions\Sponsors\CreateSponsor;
use App\Models\ExtraFieldDefinition;
use App\Models\Lodging;
use App\Models\Sponsor;
use App\Support\Extras\ExtraFields;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

require_once __DIR__.'/../../Support/form-helpers.php';

/*
 * Plan 040, F0: tipo de pregunta «calificación con estrellas» (1 a 5). Disponible para las preguntas propias de
 * hospedajes y patrocinadores; se guarda como entero.
 */

afterEach(function (): void {
    CurrentOrganization::forget();
});

dataset('rating_owners', [
    'hospedaje' => [[CreateLodging::class, Lodging::class, 'lodging']],
    'patrocinador' => [[CreateSponsor::class, Sponsor::class, 'sponsor']],
]);

it('CA-040-1: a rating answer from 1 to 5 is saved as a whole number; 0, 6, text or decimals are refused', function (array $classes): void {
    [$create, $model, $scope] = $classes;
    [$organization, $event, $admin] = formScenario();
    CurrentOrganization::set($organization);
    [$stars] = app(SaveExtraFieldDefinitions::class)->handle($admin, $event, $scope, [['label' => 'Estrellas', 'type' => 'rating']]);

    expect($stars->type)->toBe(ExtraFieldDefinition::TYPE_RATING)
        ->and(ExtraFieldDefinition::TYPES)->toContain('rating');

    foreach ([1, '3', 5, ' 4 '] as $good) {
        $record = app($create)->handle($admin, $event, ['name' => 'Con '.$good, 'extra_fields' => [$stars->id => $good]]);

        expect($model::query()->findOrFail($record->id)->extra_fields[$stars->id])->toBe((int) trim((string) $good));
    }

    foreach ([0, 6, -1, 'muchas', '4.5', 4.5, [3], true] as $bad) {
        expect(fn () => app($create)->handle($admin, $event, ['name' => 'Malo', 'extra_fields' => [$stars->id => $bad]]))
            ->toThrow(ValidationException::class);
    }

    expect($model::query()->count())->toBe(4);
})->with('rating_owners');

it('CA-040-1: an empty rating is fine when the question is optional and refused when it is required', function (array $classes): void {
    [$create, $model, $scope] = $classes;
    [$organization, $event, $admin] = formScenario();
    CurrentOrganization::set($organization);
    [$stars] = app(SaveExtraFieldDefinitions::class)->handle($admin, $event, $scope, [['label' => 'Estrellas', 'type' => 'rating']]);

    $record = app($create)->handle($admin, $event, ['name' => 'Sin estrellas', 'extra_fields' => [$stars->id => '']]);

    expect($model::query()->findOrFail($record->id)->extra_fields)->toBeNull();

    app(SaveExtraFieldDefinitions::class)->handle($admin, $event, $scope, [['id' => $stars->id, 'label' => 'Estrellas', 'type' => 'rating', 'required' => true]]);

    expect(fn () => app($create)->handle($admin, $event, ['name' => 'Falta', 'extra_fields' => [$stars->id => '']]))
        ->toThrow(ValidationException::class);
})->with('rating_owners');

it('CA-040-1: the stars are drawn as filled and empty stars with a readable text', function (): void {
    expect(ExtraFields::stars(4))->toBe('★★★★☆')
        ->and(ExtraFields::stars(5))->toBe('★★★★★')
        ->and(ExtraFields::stars(1))->toBe('★☆☆☆☆')
        ->and(ExtraFields::stars(9))->toBe('★★★★★')
        ->and(ExtraFields::stars(0))->toBe('☆☆☆☆☆');
});

it('CA-040-1: the type is offered in the form editor in Spanish and English', function (): void {
    expect(__('form_questions.types.rating', [], 'es'))->toBe('Calificación (estrellas)')
        ->and(__('form_questions.types.rating', [], 'en'))->toBe('Rating (stars)');
});
