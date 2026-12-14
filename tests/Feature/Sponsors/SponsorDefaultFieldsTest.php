<?php

declare(strict_types=1);

use App\Actions\Extras\SaveExtraFieldDefinitions;
use App\Actions\Sponsors\CreateSponsor;
use App\Actions\Sponsors\DeleteSponsor;
use App\Actions\Sponsors\UpdateSponsor;
use App\Enums\OrganizationRole;
use App\Filament\Support\FormFieldsEditor;
use App\Models\Event;
use App\Models\ExtraFieldDefinition;
use App\Models\Organization;
use App\Models\Sponsor;
use App\Models\SponsorImage;
use App\Models\User;
use App\Support\Extras\FormFields;
use App\Support\Files\MediaDisk;
use App\Support\Landings\SponsorsBlockResolver;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

require_once __DIR__.'/../../Support/form-helpers.php';

/*
 * Plan 040, F1: descripción, representante, teléfono, correo y galería pasan a ser campos FIJOS del formulario de
 * patrocinadores (en todos los eventos, no se borran, solo se ocultan).
 */

beforeEach(function (): void {
    Storage::fake(MediaDisk::name());
});

afterEach(function (): void {
    CurrentOrganization::forget();
});

/** @return list<UploadedFile> */
function dfPhotos(int $count, string $prefix = 'foto'): array
{
    return array_map(fn (int $i): UploadedFile => UploadedFile::fake()->image("{$prefix}{$i}.png", 30, 30), range(1, $count));
}

/** Guarda los ajustes de un campo fijo (visible, obligatorio) sin tocar los demás. */
/** @param  array<string, mixed>  $changes */
function dfSetFixed(string $scope, User $admin, Event $event, string $key, array $changes): void
{
    $state = FormFieldsEditor::state($event, $scope);
    $state = array_map(fn (array $item): array => $item['key'] === $key ? [...$item, ...$changes] : $item, $state);
    app(SaveExtraFieldDefinitions::class)->handle($admin, $event, $scope, FormFieldsEditor::items($event, $state));
}

it('CA-040-2: a new event offers description, representative, phone, email and gallery as fixed fields of the sponsor form', function (): void {
    [$organization, $event, $admin] = formScenario();
    CurrentOrganization::set($organization);

    $fields = collect(FormFields::resolve($event, ExtraFieldDefinition::SCOPE_SPONSOR))->keyBy('key');
    $expected = [
        'description' => ExtraFieldDefinition::TYPE_LONG_TEXT,
        'contact_name' => ExtraFieldDefinition::TYPE_SHORT_TEXT,
        'phone' => ExtraFieldDefinition::TYPE_SHORT_TEXT,
        'email' => ExtraFieldDefinition::TYPE_SHORT_TEXT,
        'images' => ExtraFieldDefinition::TYPE_PHOTO,
    ];

    foreach ($expected as $key => $type) {
        expect($fields[$key]['kind'])->toBe('fixed')
            ->and($fields[$key]['type'])->toBe($type)
            ->and($fields[$key]['visible'])->toBeTrue()
            ->and($fields[$key]['required'])->toBeFalse()
            ->and($fields[$key]['locked'])->toBeFalse();
    }

    // El editor los muestra entre las preguntas fijas, y el formulario de siempre conserva las suyas.
    $inEditor = collect(FormFieldsEditor::state($event, ExtraFieldDefinition::SCOPE_SPONSOR))->where('kind', 'fixed')->pluck('key')->all();

    expect($inEditor)->toContain(...array_keys($expected))
        ->toContain('name', 'sponsor_category_id', 'website_url', 'logo', 'position');
});

it('CA-040-2: the representative, phone and email of a sponsor are internal; the description and gallery are public', function (): void {
    expect(FormFields::isPublic(ExtraFieldDefinition::SCOPE_SPONSOR, 'contact_name'))->toBeFalse()
        ->and(FormFields::isPublic(ExtraFieldDefinition::SCOPE_SPONSOR, 'phone'))->toBeFalse()
        ->and(FormFields::isPublic(ExtraFieldDefinition::SCOPE_SPONSOR, 'email'))->toBeFalse()
        ->and(FormFields::isPublic(ExtraFieldDefinition::SCOPE_SPONSOR, 'description'))->toBeTrue()
        ->and(FormFields::isPublic(ExtraFieldDefinition::SCOPE_SPONSOR, 'images'))->toBeTrue()
        ->and(FormFields::isPublic(ExtraFieldDefinition::SCOPE_SPONSOR, 'name'))->toBeTrue();
});

it('CA-040-3: a sponsor is saved with its new fields in their own columns and a gallery of images', function (): void {
    [$organization, $event, $admin] = formScenario();
    CurrentOrganization::set($organization);

    $sponsor = app(CreateSponsor::class)->handle($admin, $event, [
        'name' => ' Acme ',
        'description' => "  Empresa de parques.\nDesde 1990.  ",
        'contact_name' => ' Ana Torres ',
        'phone' => '+52 669 123 4567',
        'email' => 'Ana@Acme.test',
        'images' => dfPhotos(2),
    ]);
    $saved = Sponsor::query()->findOrFail($sponsor->id);
    $images = SponsorImage::query()->where('sponsor_id', $sponsor->id)->orderBy('position')->get();
    $disk = Storage::disk(MediaDisk::name());

    expect($saved->name)->toBe('Acme')
        ->and($saved->description)->toBe("Empresa de parques.\nDesde 1990.")
        ->and($saved->contact_name)->toBe('Ana Torres')
        ->and($saved->phone)->toBe('+52 669 123 4567')
        ->and($saved->email)->toBe('ana@acme.test')
        ->and($images)->toHaveCount(2)
        ->and($images->pluck('position')->all())->toBe([1, 2])
        ->and($disk->exists($images[0]->path))->toBeTrue()
        ->and($saved->images)->toHaveCount(2);
});

it('CA-040-3: the gallery refuses a fake image or more than ten and leaves no file behind', function (): void {
    [$organization, $event, $admin] = formScenario();
    CurrentOrganization::set($organization);

    expect(fn () => app(CreateSponsor::class)->handle($admin, $event, ['name' => 'Malo', 'images' => [...dfPhotos(1), UploadedFile::fake()->createWithContent('falsa.png', 'no es una imagen')]]))
        ->toThrow(ValidationException::class)
        ->and(fn () => app(CreateSponsor::class)->handle($admin, $event, ['name' => 'Muchas', 'images' => dfPhotos(11)]))
        ->toThrow(ValidationException::class)
        ->and(Sponsor::query()->count())->toBe(0)
        ->and(Storage::disk(MediaDisk::name())->allFiles())->toBe([]);
});

it('CA-040-3: editing adds images at the end and removes the chosen ones, deleting their files; deleting the sponsor deletes the rest', function (): void {
    [$organization, $event, $admin] = formScenario();
    CurrentOrganization::set($organization);
    $sponsor = app(CreateSponsor::class)->handle($admin, $event, ['name' => 'Acme', 'images' => dfPhotos(2)]);
    [$first, $second] = SponsorImage::query()->where('sponsor_id', $sponsor->id)->orderBy('position')->get()->all();
    $disk = Storage::disk(MediaDisk::name());
    $firstPath = $first->path;

    app(UpdateSponsor::class)->handle($admin, $sponsor, ['images' => dfPhotos(1, 'nueva'), 'remove_images' => [$first->id]]);
    $left = SponsorImage::query()->where('sponsor_id', $sponsor->id)->orderBy('position')->get();

    expect($left)->toHaveCount(2)
        ->and($left[0]->id)->toBe($second->id)
        ->and($left[1]->position)->toBeGreaterThan($left[0]->position)
        ->and($disk->exists($firstPath))->toBeFalse();

    app(DeleteSponsor::class)->handle($admin, Sponsor::query()->findOrFail($sponsor->id));

    expect(SponsorImage::query()->count())->toBe(0)
        ->and($disk->allFiles())->toBe([]);
});

it('CA-040-4: a hidden field is neither asked nor saved; a required visible one is demanded with its own label', function (): void {
    [$organization, $event, $admin] = formScenario();
    CurrentOrganization::set($organization);

    dfSetFixed(ExtraFieldDefinition::SCOPE_SPONSOR, $admin, $event, 'phone', ['visible' => false]);
    dfSetFixed(ExtraFieldDefinition::SCOPE_SPONSOR, $admin, $event, 'contact_name', ['required' => true]);

    expect(fn () => app(CreateSponsor::class)->handle($admin, $event, ['name' => 'Sin representante']))
        ->toThrow(ValidationException::class, 'Representante');

    $sponsor = app(CreateSponsor::class)->handle($admin, $event, ['name' => 'Acme', 'contact_name' => 'Ana', 'phone' => '+52 669 123 4567']);

    expect(Sponsor::query()->findOrFail($sponsor->id)->phone)->toBeNull();

    // En una edición, lo oculto conserva lo que ya tenía.
    dfSetFixed(ExtraFieldDefinition::SCOPE_SPONSOR, $admin, $event, 'phone', ['visible' => true]);
    app(UpdateSponsor::class)->handle($admin, $sponsor, ['phone' => '6691234567']);
    dfSetFixed(ExtraFieldDefinition::SCOPE_SPONSOR, $admin, $event, 'phone', ['visible' => false]);
    app(UpdateSponsor::class)->handle($admin, Sponsor::query()->findOrFail($sponsor->id), ['phone' => '0000000']);

    expect(Sponsor::query()->findOrFail($sponsor->id)->phone)->toBe('6691234567');
});

it('CA-040-7: a phone or an email with a bad format is refused with its own field error', function (): void {
    [$organization, $event, $admin] = formScenario();
    CurrentOrganization::set($organization);

    foreach ([['phone' => 'llamame'], ['phone' => '12'], ['phone' => str_repeat('1', 41)], ['email' => 'no-es-correo'], ['email' => 'a@'], ['email' => str_repeat('a', 250).'@b.test']] as $bad) {
        try {
            app(CreateSponsor::class)->handle($admin, $event, ['name' => 'Malo', ...$bad]);
            $this->fail('Se esperaba un error de validación para '.json_encode($bad));
        } catch (ValidationException $exception) {
            expect(array_keys($exception->errors()))->toContain(array_key_first($bad));
        }
    }

    expect(Sponsor::query()->count())->toBe(0);
});

it('CA-040-11: the landing block never carries the internal fields of a sponsor', function (): void {
    [$organization, $event, $admin] = formScenario();
    CurrentOrganization::set($organization);
    app(CreateSponsor::class)->handle($admin, $event, [
        'name' => 'Acme', 'contact_name' => 'Ana Torres', 'phone' => '+52 669 123 4567', 'email' => 'ana@acme.test', 'description' => 'Texto',
    ]);

    $resolver = new SponsorsBlockResolver($event, $organization, 'es');
    $json = json_encode([$resolver->resolve(['type' => 'sponsors']), $resolver->preview()], JSON_THROW_ON_ERROR);

    expect($json)->toContain('Acme')
        ->and($json)->not->toContain('Ana Torres')
        ->and($json)->not->toContain('669 123')
        ->and($json)->not->toContain('ana@acme.test');
});

it('CA-040-14: the images and fields of a sponsor are invisible and untouchable from another organization', function (): void {
    [$organization, $event, $admin] = formScenario();
    CurrentOrganization::set($organization);
    $sponsor = app(CreateSponsor::class)->handle($admin, $event, ['name' => 'Acme', 'images' => dfPhotos(1)]);
    CurrentOrganization::forget();

    [$other, , $otherAdmin] = formScenario();

    expect(fn () => app(UpdateSponsor::class)->handle($otherAdmin, $sponsor, ['phone' => '6691234567']))->toThrow(AuthorizationException::class);

    CurrentOrganization::run($other, function () use ($sponsor): void {
        expect(SponsorImage::query()->count())->toBe(0)
            ->and(Sponsor::query()->whereKey($sponsor->id)->exists())->toBeFalse();
    });

    CurrentOrganization::run(Organization::query()->findOrFail($organization->id), function (): void {
        expect(SponsorImage::query()->count())->toBe(1);
    });
});

it('CA-040-14: a reviewer cannot add a sponsor with the new fields', function (): void {
    [, $event, $reviewer] = formScenario(OrganizationRole::Reviewer);

    expect(fn () => app(CreateSponsor::class)->handle($reviewer, $event, ['name' => 'Acme', 'email' => 'a@b.test']))->toThrow(AuthorizationException::class);
});
