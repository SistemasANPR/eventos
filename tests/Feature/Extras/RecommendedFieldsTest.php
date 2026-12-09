<?php

declare(strict_types=1);

use App\Actions\Extras\SaveExtraFieldDefinitions;
use App\Actions\Lodgings\CreateLodging;
use App\Actions\Lodgings\UpdateLodging;
use App\Actions\Sponsors\CreateSponsor;
use App\Actions\Sponsors\DeleteSponsor;
use App\Actions\Sponsors\UpdateSponsor;
use App\Filament\Support\FormFieldsEditor;
use App\Models\Event;
use App\Models\Lodging;
use App\Models\Sponsor;
use App\Models\User;
use App\Support\Extras\FormFields;
use App\Support\Files\MediaDisk;
use App\Support\Landings\SponsorsBlockResolver;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

require_once __DIR__.'/../../Support/form-helpers.php';

/*
 * Plan 040, F4: campos recomendados de patrocinadores y hospedajes. Son campos fijos que nacen OCULTOS; al activarlos
 * cumplen su tipo (enlace válido, fecha, servicios de una lista fija, casilla, PDF por su contenido) y los internos
 * nunca salen a lo público (CA-040-15).
 */

beforeEach(function (): void {
    Storage::fake(MediaDisk::name());
});

afterEach(function (): void {
    CurrentOrganization::forget();
});

/** Muestra u oculta campos fijos del formulario del evento, sin tocar los demás. */
function rfShow(string $scope, User $admin, Event $event, string ...$keys): void
{
    $state = array_map(
        fn (array $item): array => in_array($item['key'], $keys, true) ? [...$item, 'visible' => true] : $item,
        FormFieldsEditor::state($event, $scope),
    );

    app(SaveExtraFieldDefinitions::class)->handle($admin, $event, $scope, FormFieldsEditor::items($event, $state));
}

function rfPdf(string $name = 'folleto.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
}

it('CA-040-15: the recommended fields are fixed, hidden by default and offered in the editor of both modules', function (): void {
    [$organization, $event] = formScenario();
    CurrentOrganization::set($organization);

    $expected = [
        'sponsor' => ['social_links', 'video_url', 'logo_dark', 'brochure', 'image_consent', 'internal_notes'],
        'lodging' => ['distance', 'booking_contact', 'rate_valid_until', 'amenities', 'map_url', 'cancellation_policy', 'social_links', 'internal_notes'],
    ];

    foreach ($expected as $scope => $keys) {
        $fields = collect(FormFields::resolve($event, $scope))->keyBy('key');

        foreach ($keys as $key) {
            expect($fields[$key]['kind'])->toBe('fixed')
                ->and($fields[$key]['visible'])->toBeFalse("{$scope}.{$key} debería nacer oculto")
                ->and(FormFields::fixed($event, $scope)[$key]['visible'])->toBeFalse();
        }

        // Lo que ya existía sigue visible.
        expect($fields['name']['visible'])->toBeTrue();
    }

    expect(FormFields::isPublic('sponsor', 'internal_notes'))->toBeFalse()
        ->and(FormFields::isPublic('lodging', 'internal_notes'))->toBeFalse()
        ->and(FormFields::isPublic('lodging', 'amenities'))->toBeTrue();
});

it('CA-040-15: a hidden recommended field is not saved; once shown it is, with its type checked', function (): void {
    [$organization, $event, , $admin] = formScenario();
    CurrentOrganization::set($organization);

    $sponsor = app(CreateSponsor::class)->handle($admin, $event, ['name' => 'Acme', 'video_url' => 'https://v.test/1', 'internal_notes' => 'no']);

    expect(Sponsor::query()->findOrFail($sponsor->id)->video_url)->toBeNull()
        ->and(Sponsor::query()->findOrFail($sponsor->id)->internal_notes)->toBeNull();

    rfShow('sponsor', $admin, $event, 'social_links', 'video_url', 'image_consent', 'internal_notes');

    foreach ([['video_url' => 'javascript:alert(1)'], ['video_url' => 'ftp://v.test'], ['image_consent' => 'quizas']] as $bad) {
        expect(fn () => app(CreateSponsor::class)->handle($admin, $event, ['name' => 'Malo', ...$bad]))->toThrow(ValidationException::class);
    }

    $saved = app(CreateSponsor::class)->handle($admin, $event, [
        'name' => 'Buena', 'social_links' => " @acme\nhttps://x.test/acme ", 'video_url' => 'https://v.test/1', 'image_consent' => true, 'internal_notes' => 'Pidio factura',
    ]);
    $row = Sponsor::query()->findOrFail($saved->id);

    expect($row->social_links)->toBe("@acme\nhttps://x.test/acme")
        ->and($row->video_url)->toBe('https://v.test/1')
        ->and($row->image_consent)->toBeTrue()
        ->and($row->internal_notes)->toBe('Pidio factura');
});

it('CA-040-15: the sponsor brochure must be a real PDF and the dark logo a real image; replaced or removed files leave the disk', function (): void {
    [$organization, $event, , $admin] = formScenario();
    CurrentOrganization::set($organization);
    $disk = Storage::disk(MediaDisk::name());
    rfShow('sponsor', $admin, $event, 'logo_dark', 'brochure');

    expect(fn () => app(CreateSponsor::class)->handle($admin, $event, ['name' => 'Malo', 'brochure' => UploadedFile::fake()->createWithContent('falso.pdf', 'no es un pdf')]))
        ->toThrow(ValidationException::class)
        ->and(fn () => app(CreateSponsor::class)->handle($admin, $event, ['name' => 'Malo', 'logo_dark' => UploadedFile::fake()->createWithContent('falso.png', 'no es una imagen')]))
        ->toThrow(ValidationException::class)
        ->and($disk->allFiles())->toBe([])
        ->and(Sponsor::query()->count())->toBe(0);

    $sponsor = app(CreateSponsor::class)->handle($admin, $event, ['name' => 'Acme', 'brochure' => rfPdf(), 'logo_dark' => UploadedFile::fake()->image('oscuro.png', 30, 30)]);
    $first = Sponsor::query()->findOrFail($sponsor->id);

    expect($first->brochure_path)->toEndWith('.pdf')
        ->and($disk->exists($first->brochure_path))->toBeTrue()
        ->and($disk->exists($first->logo_dark_path))->toBeTrue();

    $firstBrochure = $first->brochure_path;
    $firstDark = $first->logo_dark_path;

    app(UpdateSponsor::class)->handle($admin, $first, ['brochure' => rfPdf('nuevo.pdf'), 'remove_logo_dark' => true]);
    $second = Sponsor::query()->findOrFail($sponsor->id);

    expect($second->brochure_path)->not->toBe($firstBrochure)
        ->and($disk->exists($firstBrochure))->toBeFalse()
        ->and($disk->exists($second->brochure_path))->toBeTrue()
        ->and($second->logo_dark_path)->toBeNull()
        ->and($disk->exists($firstDark))->toBeFalse();

    app(DeleteSponsor::class)->handle($admin, $second);

    expect($disk->allFiles())->toBe([]);
});

it('CA-040-15: the lodging recommended fields check link, date and the fixed list of services', function (): void {
    [$organization, $event, , $admin] = formScenario();
    CurrentOrganization::set($organization);
    rfShow('lodging', $admin, $event, 'distance', 'rate_valid_until', 'amenities', 'map_url', 'internal_notes');

    foreach ([['map_url' => 'javascript:x'], ['rate_valid_until' => '31/12/2027'], ['rate_valid_until' => 'manana'], ['amenities' => ['spa']], ['amenities' => 'wifi']] as $bad) {
        expect(fn () => app(CreateLodging::class)->handle($admin, $event, ['name' => 'Malo', ...$bad]))->toThrow(ValidationException::class);
    }

    $lodging = app(CreateLodging::class)->handle($admin, $event, [
        'name' => 'Hotel Mar', 'distance' => '500 m a pie', 'rate_valid_until' => '2027-03-01', 'amenities' => ['gym', 'wifi', 'wifi'], 'map_url' => 'https://maps.test/hotel', 'internal_notes' => 'Convenio firmado',
    ]);
    $saved = Lodging::query()->findOrFail($lodging->id);

    expect($saved->distance)->toBe('500 m a pie')
        ->and($saved->rate_valid_until?->format('Y-m-d'))->toBe('2027-03-01')
        ->and($saved->amenities)->toBe(['wifi', 'gym'])
        ->and($saved->map_url)->toBe('https://maps.test/hotel');

    app(UpdateLodging::class)->handle($admin, $saved, ['amenities' => []]);

    expect(Lodging::query()->findOrFail($lodging->id)->amenities)->toBeNull()
        ->and(Lodging::query()->findOrFail($lodging->id)->rate_valid_until?->format('Y-m-d'))->toBe('2027-03-01');
});

it('CA-040-11: the internal notes and the representative never reach the sponsors block of the landing', function (): void {
    [$organization, $event, , $admin] = formScenario();
    CurrentOrganization::set($organization);
    rfShow('sponsor', $admin, $event, 'internal_notes');

    app(CreateSponsor::class)->handle($admin, $event, [
        'name' => 'Acme', 'contact_name' => 'Ana Secreta', 'phone' => '+52 669 123 4567', 'email' => 'ana@acme.test', 'internal_notes' => 'nota-interna-secreta',
    ]);

    $resolver = new SponsorsBlockResolver($event, $organization, 'es');
    $json = json_encode([$resolver->resolve(['type' => 'sponsors']), $resolver->preview()], JSON_THROW_ON_ERROR);

    expect($json)->toContain('Acme')
        ->and($json)->not->toContain('Ana Secreta')
        ->and($json)->not->toContain('669 123')
        ->and($json)->not->toContain('ana@acme.test')
        ->and($json)->not->toContain('nota-interna-secreta');
});
