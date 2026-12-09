<?php

declare(strict_types=1);

use App\Actions\Extras\SaveExtraFieldDefinitions;
use App\Actions\Lodgings\CreateLodging;
use App\Actions\Lodgings\DeleteLodging;
use App\Actions\Lodgings\UpdateLodging;
use App\Filament\Support\FormFieldsEditor;
use App\Models\Event;
use App\Models\ExtraFieldDefinition;
use App\Models\Lodging;
use App\Models\User;
use App\Support\Extras\FormFields;
use App\Support\Files\MediaDisk;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

require_once __DIR__.'/../../Support/form-helpers.php';

/*
 * Plan 040, F2: logotipo, sitio web, teléfono, correo y categoría (estrellas) pasan a ser campos FIJOS del formulario de
 * hospedajes. La descripción y las imágenes ya lo eran.
 */

beforeEach(function (): void {
    Storage::fake(MediaDisk::name());
});

afterEach(function (): void {
    CurrentOrganization::forget();
});

/** Cambia los ajustes de un campo fijo (visible, obligatorio) sin tocar los demás. */
/** @param  array<string, mixed>  $changes */
function ldfSetFixed(User $admin, Event $event, string $key, array $changes): void
{
    $state = array_map(
        fn (array $item): array => $item['key'] === $key ? [...$item, ...$changes] : $item,
        FormFieldsEditor::state($event, ExtraFieldDefinition::SCOPE_LODGING),
    );

    app(SaveExtraFieldDefinitions::class)->handle($admin, $event, ExtraFieldDefinition::SCOPE_LODGING, FormFieldsEditor::items($event, $state));
}

it('CA-040-5: a new event offers logo, description, website, phone, email and stars as fixed fields of the lodging form', function (): void {
    [$organization, $event] = formScenario();
    CurrentOrganization::set($organization);

    $fields = collect(FormFields::resolve($event, ExtraFieldDefinition::SCOPE_LODGING))->keyBy('key');
    $expected = [
        'logo' => ExtraFieldDefinition::TYPE_PHOTO,
        'description' => ExtraFieldDefinition::TYPE_LONG_TEXT,
        'website_url' => ExtraFieldDefinition::TYPE_SHORT_TEXT,
        'phone' => ExtraFieldDefinition::TYPE_SHORT_TEXT,
        'email' => ExtraFieldDefinition::TYPE_SHORT_TEXT,
        'stars' => ExtraFieldDefinition::TYPE_RATING,
    ];

    foreach ($expected as $key => $type) {
        expect($fields[$key]['kind'])->toBe('fixed')
            ->and($fields[$key]['type'])->toBe($type)
            ->and($fields[$key]['visible'])->toBeTrue()
            ->and($fields[$key]['locked'])->toBeFalse();
    }

    // Los textos de «Categoría» son los de una calificación con estrellas.
    expect($fields['stars']['label'])->toBe('Categoría')
        ->and($fields['logo']['label'])->toBe('Logotipo')
        ->and($fields['website_url']['label'])->toBe('Sitio web');
});

it('CA-040-5: phone and email of a lodging are public by default, like the stars, logo and website', function (): void {
    foreach (['phone', 'email', 'stars', 'logo', 'website_url', 'description', 'images'] as $key) {
        expect(FormFields::isPublic(ExtraFieldDefinition::SCOPE_LODGING, $key))->toBeTrue("{$key} debería ser público");
    }
});

it('CA-040-6: a lodging is saved with its logo, website, phone, email and 4 stars in their own columns', function (): void {
    [$organization, $event, $admin] = formScenario();
    CurrentOrganization::set($organization);

    $lodging = app(CreateLodging::class)->handle($admin, $event, [
        'name' => 'Hotel Mar',
        'website_url' => 'https://hotelmar.test',
        'phone' => '+52 669 987 6543',
        'email' => 'Reservas@HotelMar.test',
        'stars' => '4',
        'logo' => UploadedFile::fake()->image('logo.png', 40, 40),
    ]);
    $saved = Lodging::query()->findOrFail($lodging->id);

    expect($saved->website_url)->toBe('https://hotelmar.test')
        ->and($saved->phone)->toBe('+52 669 987 6543')
        ->and($saved->email)->toBe('reservas@hotelmar.test')
        ->and($saved->stars)->toBe(4)
        ->and($saved->logo_path)->toStartWith('organizations/')
        ->and(Storage::disk(MediaDisk::name())->exists($saved->logo_path))->toBeTrue();
});

it('CA-040-6: the stars accept 1 to 5 only and can be cleared', function (): void {
    [$organization, $event, $admin] = formScenario();
    CurrentOrganization::set($organization);

    foreach ([0, 6, 'tres', '3.5', -1] as $bad) {
        expect(fn () => app(CreateLodging::class)->handle($admin, $event, ['name' => 'Malo', 'stars' => $bad]))->toThrow(ValidationException::class);
    }

    $lodging = app(CreateLodging::class)->handle($admin, $event, ['name' => 'Bueno', 'stars' => 5]);
    app(UpdateLodging::class)->handle($admin, $lodging, ['stars' => '']);

    expect(Lodging::query()->findOrFail($lodging->id)->stars)->toBeNull()
        ->and(Lodging::query()->count())->toBe(1);
});

it('CA-040-6: the database refuses stars outside 1 to 5', function (): void {
    [$organization, $event, $admin] = formScenario();
    CurrentOrganization::set($organization);
    $lodging = app(CreateLodging::class)->handle($admin, $event, ['name' => 'Hotel']);

    expect(fn () => DB::table('lodgings')->where('id', $lodging->id)->update(['stars' => 6]))->toThrow(QueryException::class);
});

it('CA-040-7: a lodging phone or email with a bad format, or a website that is not http, is refused', function (): void {
    [$organization, $event, $admin] = formScenario();
    CurrentOrganization::set($organization);

    foreach ([['phone' => 'llamame'], ['phone' => '12'], ['email' => 'no-es-correo'], ['website_url' => 'javascript:alert(1)'], ['website_url' => 'ftp://hotel.test']] as $bad) {
        try {
            app(CreateLodging::class)->handle($admin, $event, ['name' => 'Malo', ...$bad]);
            $this->fail('Se esperaba un error de validación para '.json_encode($bad));
        } catch (ValidationException $exception) {
            expect(array_keys($exception->errors()))->toContain(array_key_first($bad));
        }
    }

    expect(Lodging::query()->count())->toBe(0);
});

it('CA-040-6: a hidden field is not saved, a required one is demanded, and the logo is replaced, removed and deleted from the disk', function (): void {
    [$organization, $event, $admin] = formScenario();
    CurrentOrganization::set($organization);
    $disk = Storage::disk(MediaDisk::name());

    ldfSetFixed($admin, $event, 'email', ['visible' => false]);
    ldfSetFixed($admin, $event, 'phone', ['required' => true]);

    expect(fn () => app(CreateLodging::class)->handle($admin, $event, ['name' => 'Sin telefono']))->toThrow(ValidationException::class, 'Teléfono');

    $lodging = app(CreateLodging::class)->handle($admin, $event, ['name' => 'Hotel', 'phone' => '6691234567', 'email' => 'a@b.test', 'logo' => UploadedFile::fake()->image('uno.png', 30, 30)]);
    $first = Lodging::query()->findOrFail($lodging->id)->logo_path;

    expect(Lodging::query()->findOrFail($lodging->id)->email)->toBeNull();

    app(UpdateLodging::class)->handle($admin, $lodging, ['logo' => UploadedFile::fake()->image('dos.png', 30, 30)]);
    $second = Lodging::query()->findOrFail($lodging->id)->logo_path;

    expect($second)->not->toBe($first)
        ->and($disk->exists($first))->toBeFalse()
        ->and($disk->exists($second))->toBeTrue();

    app(UpdateLodging::class)->handle($admin, Lodging::query()->findOrFail($lodging->id), ['remove_logo' => true]);

    expect(Lodging::query()->findOrFail($lodging->id)->logo_path)->toBeNull()
        ->and($disk->exists($second))->toBeFalse();

    app(UpdateLodging::class)->handle($admin, Lodging::query()->findOrFail($lodging->id), ['logo' => UploadedFile::fake()->image('tres.png', 30, 30)]);
    app(DeleteLodging::class)->handle($admin, Lodging::query()->findOrFail($lodging->id));

    expect($disk->allFiles())->toBe([]);
});

it('CA-040-6: a fake logo is refused and leaves no file behind', function (): void {
    [$organization, $event, $admin] = formScenario();
    CurrentOrganization::set($organization);

    expect(fn () => app(CreateLodging::class)->handle($admin, $event, ['name' => 'Malo', 'logo' => UploadedFile::fake()->createWithContent('falso.png', 'no es una imagen')]))
        ->toThrow(ValidationException::class)
        ->and(Storage::disk(MediaDisk::name())->allFiles())->toBe([])
        ->and(Lodging::query()->count())->toBe(0);
});
