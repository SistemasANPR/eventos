<?php

declare(strict_types=1);

use App\Actions\Extras\SaveExtraFieldDefinitions;
use App\Actions\Lodgings\CreateLodging;
use App\Actions\Lodgings\UpdateLodging;
use App\Actions\Sponsors\CreateSponsor;
use App\Actions\Sponsors\UpdateSponsor;
use App\Enums\OrganizationRole;
use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Events\Pages\EditEventLodgingForm;
use App\Filament\Resources\Events\Pages\EditEventSponsorForm;
use App\Filament\Resources\Events\Pages\ManageEventLodgings;
use App\Filament\Resources\Events\Pages\ManageEventSponsors;
use App\Filament\Support\ExtraFieldsInput;
use App\Filament\Support\FormFieldsEditor;
use App\Models\Event;
use App\Models\ExtraFieldDefinition;
use App\Models\Lodging;
use App\Models\Organization;
use App\Models\Sponsor;
use App\Models\User;
use App\Support\Extras\FormFields;
use App\Support\Files\MediaDisk;
use App\Support\Tenancy\CurrentOrganization;
use Filament\Facades\Filament;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\Memberships;

uses(RefreshDatabase::class);

require_once __DIR__.'/../../Support/form-helpers.php';

/*
 * Plan 030, DA-8 (F5): editor del formulario de hospedajes y de patrocinadores. El formulario es una sola lista ordenada
 * con los campos fijos del módulo y las preguntas del evento; de cada uno se edita su texto, su ayuda, si es obligatorio,
 * si se muestra y su lugar. Las Actions de alta y edición respetan esa definición.
 */

beforeEach(function (): void {
    Storage::fake(MediaDisk::name());
});

afterEach(function (): void {
    CurrentOrganization::forget();
    Filament::setTenant(null);
});

/**
 * Los campos fijos del módulo con sus ajustes de siempre, en su orden, con cambios por clave y preguntas propias al final.
 *
 * @param  array<string, array<string, mixed>>  $changes  ajustes que cambian, por clave del campo fijo
 * @param  list<array<string, mixed>>  $questions  preguntas propias, en su orden
 * @param  list<string>|null  $order  claves de los campos fijos en el orden deseado (sin él, el de siempre)
 * @return list<array<string, mixed>>
 */
function formItems(string $scope, array $changes = [], array $questions = [], ?array $order = null): array
{
    $items = [];

    foreach ($order ?? FormFields::fixedKeys($scope) as $key) {
        $items[] = ['key' => $key, 'required' => false, 'visible' => true, 'labels' => [], 'helps' => [], ...($changes[$key] ?? [])];
    }

    return [...$items, ...$questions];
}

/** @return array{0: Organization, 1: Event, 2: User} */
function formEditorScenario(OrganizationRole $role = OrganizationRole::OrgAdmin): array
{
    [$organization, $event, $user] = formScenario($role);
    CurrentOrganization::set($organization);

    return [$organization, $event, $user];
}

function inPanel(User $user, Organization $organization): void
{
    Auth::login($user);
    Filament::setCurrentPanel('admin');
    Filament::setTenant($organization);
    CurrentOrganization::set($organization);
}

dataset('form_modules', [
    'hospedaje' => [['lodging', CreateLodging::class, UpdateLodging::class, Lodging::class, 'booking_url', 'https://hotel.test/reserva', 7]],
    'patrocinador' => [['sponsor', CreateSponsor::class, UpdateSponsor::class, Sponsor::class, 'website_url', 'https://acme.test', 5]],
]);

it('CA-030-21: the form is one ordered list: the fixed fields as always, with their usual texts, and the name locked', function (): void {
    [, $event] = formEditorScenario();

    $sponsor = FormFields::resolve($event, 'sponsor', 'es');
    $lodging = FormFields::resolve($event, 'lodging', 'en');

    expect(array_column($sponsor, 'key'))->toBe(['name', 'sponsor_category_id', 'website_url', 'logo', 'position', 'description', 'contact_name', 'phone', 'email', 'images', 'social_links', 'video_url', 'logo_dark', 'brochure', 'image_consent', 'internal_notes'])
        ->and(array_column($sponsor, 'label'))->toBe(['Nombre', 'Nivel', 'Sitio web', 'Logotipo', 'Orden', 'Acerca del patrocinador', 'Representante', 'Teléfono', 'Correo electrónico', 'Galería', 'Redes sociales', 'Video (enlace)', 'Logotipo en versión oscura', 'Folleto (PDF)', 'Autoriza el uso de su imagen', 'Notas internas'])
        ->and(array_column($lodging, 'key'))->toBe(['name', 'address', 'description', 'booking_url', 'rate', 'images', 'position', 'logo', 'website_url', 'phone', 'email', 'stars', 'distance', 'booking_contact', 'rate_valid_until', 'amenities', 'map_url', 'cancellation_policy', 'social_links', 'internal_notes'])
        ->and($lodging[0]['label'])->toBe('Name')
        ->and($sponsor[0]['locked'])->toBeTrue()
        ->and($sponsor[0]['required'])->toBeTrue()
        ->and($sponsor[1]['required'])->toBeFalse()
        ->and($sponsor[1]['visible'])->toBeTrue()
        // Sin cambios no hay filas de ajustes: lo ya guardado no cambia de aspecto.
        ->and(ExtraFieldDefinition::query()->where('event_id', $event->id)->count())->toBe(0);
});

it('CA-030-21: an admin changes text, help, required, visibility and place of the fixed fields; the usual text is not stored', function (array $module): void {
    [$scope, , , , $key] = $module;
    [, $event, $admin] = formEditorScenario();
    $order = FormFields::fixedKeys($scope);
    $moved = array_values(array_diff($order, [$key]));
    array_splice($moved, 1, 0, [$key]);

    app(SaveExtraFieldDefinitions::class)->handle($admin, $event, $scope, formItems($scope, [
        $key => ['required' => true, 'labels' => ['es' => 'Página', 'en' => 'Page'], 'helps' => ['es' => 'Con https']],
        'name' => ['labels' => ['es' => 'Nombre']],
    ], [], $moved));

    $fields = FormFields::resolve($event, $scope, 'es');
    $changed = collect($fields)->firstWhere('key', $key);

    expect(array_column($fields, 'key'))->toBe($moved)
        ->and($changed['label'])->toBe('Página')
        ->and($changed['help'])->toBe('Con https')
        ->and($changed['required'])->toBeTrue()
        ->and(collect(FormFields::resolve($event, $scope, 'en'))->firstWhere('key', $key)['label'])->toBe('Page')
        // El texto igual al de siempre no se guarda: el campo sigue al idioma.
        ->and(ExtraFieldDefinition::query()->where('fixed_key', 'name')->value('texts'))->toBeNull();
})->with('form_modules');

it('CA-030-21: the name is always shown and required, the order is never required, a fixed field cannot be removed and a wrong one is refused', function (array $module): void {
    [$scope] = $module;
    [, $event, $admin] = formEditorScenario();

    app(SaveExtraFieldDefinitions::class)->handle($admin, $event, $scope, formItems($scope, [
        'name' => ['required' => false, 'visible' => false],
        'position' => ['required' => true],
    ]));

    $fields = collect(FormFields::resolve($event, $scope));

    expect($fields->firstWhere('key', 'name')['visible'])->toBeTrue()
        ->and($fields->firstWhere('key', 'name')['required'])->toBeTrue()
        ->and($fields->firstWhere('key', 'position')['required'])->toBeFalse()
        ->and(FormFields::fixed($event, $scope)['name'])->toMatchArray(['visible' => true, 'required' => true]);

    // Guardar sin los campos fijos (lista de solo preguntas) no los borra ni cambia sus ajustes.
    app(SaveExtraFieldDefinitions::class)->handle($admin, $event, $scope, [['label' => 'Pregunta', 'type' => 'short_text']]);

    expect(ExtraFieldDefinition::query()->where('event_id', $event->id)->where('scope', $scope)->whereNotNull('fixed_key')->count())->toBe(count(FormFields::fixedKeys($scope)));

    foreach ([[['key' => 'inventado']], [['key' => 'name'], ['key' => 'name']]] as $bad) {
        expect(fn () => app(SaveExtraFieldDefinitions::class)->handle($admin, $event, $scope, $bad))->toThrow(ValidationException::class);
    }

    // Un campo fijo de otro módulo tampoco vale.
    $other = $scope === 'sponsor' ? 'address' : 'sponsor_category_id';

    expect(fn () => app(SaveExtraFieldDefinitions::class)->handle($admin, $event, $scope, [['key' => $other]]))->toThrow(ValidationException::class);
})->with('form_modules');

it('CA-030-22: the questions of the event take their place among the fixed fields and follow the saved order', function (array $module): void {
    [$scope] = $module;
    [, $event, $admin] = formEditorScenario();

    app(SaveExtraFieldDefinitions::class)->handle($admin, $event, $scope, [
        ['key' => 'name'],
        ['label' => 'Teléfono', 'type' => 'short_text', 'helps' => ['es' => 'Con lada']],
        ...array_slice(formItems($scope), 1),
    ]);

    $fields = FormFields::resolve($event, $scope, 'es');

    expect($fields[0]['key'])->toBe('name')
        ->and($fields[1]['kind'])->toBe('custom')
        ->and($fields[1]['label'])->toBe('Teléfono')
        ->and($fields[1]['help'])->toBe('Con lada')
        ->and($fields[2]['key'])->toBe(FormFields::fixedKeys($scope)[1]);
})->with('form_modules');

it('CA-030-22: a required field is demanded, a hidden one is neither asked nor saved, and the errors use the label of the event', function (array $module): void {
    [$scope, $create, , $model, $key, $value] = $module;
    [, $event, $admin] = formEditorScenario();

    app(SaveExtraFieldDefinitions::class)->handle($admin, $event, $scope, formItems($scope, [$key => ['required' => true, 'labels' => ['es' => 'Página oficial']]]));

    try {
        app($create)->handle($admin, $event, ['name' => 'Sin página']);
        $this->fail('Debió exigir el campo obligatorio.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($key)
            ->and($exception->errors()[$key][0])->toContain('Página oficial');
    }

    expect($model::query()->count())->toBe(0);

    app($create)->handle($admin, $event, ['name' => 'Con página', $key => $value]);

    expect($model::query()->where('name', 'Con página')->value($key))->toBe($value);

    // Se oculta: ya no se pide (aunque fuera obligatorio) y lo que llegue no se guarda.
    app(SaveExtraFieldDefinitions::class)->handle($admin, $event, $scope, formItems($scope, [$key => ['required' => true, 'visible' => false]]));

    app($create)->handle($admin, $event, ['name' => 'Sin campo', $key => $value]);

    expect($model::query()->where('name', 'Sin campo')->value($key))->toBeNull()
        ->and(FormFields::fixed($event, $scope)[$key])->toMatchArray(['visible' => false, 'required' => false]);
})->with('form_modules');

it('CA-030-22: editing keeps what a hidden field already had, and a new required field only demands itself when the record is edited', function (array $module): void {
    [$scope, $create, $update, $model, $key, $value] = $module;
    [, $event, $admin] = formEditorScenario();

    $record = app($create)->handle($admin, $event, ['name' => 'Uno', $key => $value]);
    $other = app($create)->handle($admin, $event, ['name' => 'Dos']);

    // Oculto: editar el nombre conserva el valor y un valor que llegue se ignora.
    app(SaveExtraFieldDefinitions::class)->handle($admin, $event, $scope, formItems($scope, [$key => ['visible' => false]]));
    app($update)->handle($admin, $record, ['name' => 'Uno bis', $key => 'https://otro.test']);

    expect($record->fresh()->name)->toBe('Uno bis')
        ->and($record->fresh()->{$key})->toBe($value);

    // Obligatorio y visible otra vez: el registro que no lo tenía sigue existiendo; solo al editarlo se le exige.
    app(SaveExtraFieldDefinitions::class)->handle($admin, $event, $scope, formItems($scope, [$key => ['required' => true]]));

    expect($model::query()->whereKey($other->id)->exists())->toBeTrue()
        ->and(fn () => app($update)->handle($admin, $other, ['name' => 'Dos bis']))->toThrow(ValidationException::class);

    app($update)->handle($admin, $other, ['name' => 'Dos bis', $key => $value]);

    expect($other->fresh()->{$key})->toBe($value);
})->with('form_modules');

it('CA-030-22: a required photo field of the sponsor and the required images of the lodging are demanded', function (): void {
    [, $event, $admin] = formEditorScenario();

    app(SaveExtraFieldDefinitions::class)->handle($admin, $event, 'sponsor', formItems('sponsor', ['logo' => ['required' => true]]));
    app(SaveExtraFieldDefinitions::class)->handle($admin, $event, 'lodging', formItems('lodging', ['images' => ['required' => true]]));

    expect(fn () => app(CreateSponsor::class)->handle($admin, $event, ['name' => 'Sin logo']))->toThrow(ValidationException::class)
        ->and(fn () => app(CreateLodging::class)->handle($admin, $event, ['name' => 'Sin fotos']))->toThrow(ValidationException::class)
        ->and(Sponsor::query()->count())->toBe(0)
        ->and(Lodging::query()->count())->toBe(0);

    $sponsor = app(CreateSponsor::class)->handle($admin, $event, ['name' => 'Con logo', 'logo' => UploadedFile::fake()->image('logo.png', 30, 30)]);
    $lodging = app(CreateLodging::class)->handle($admin, $event, ['name' => 'Con fotos', 'images' => [UploadedFile::fake()->image('a.png', 30, 30)]]);

    // Editar otra cosa conserva el logotipo y las fotos; quitar la única foto se rechaza.
    app(UpdateSponsor::class)->handle($admin, $sponsor, ['name' => 'Con logo bis']);

    expect($sponsor->fresh()->logo_path)->not->toBeNull()
        ->and(fn () => app(UpdateSponsor::class)->handle($admin, $sponsor, ['remove_logo' => true]))->toThrow(ValidationException::class)
        ->and(fn () => app(UpdateLodging::class)->handle($admin, $lodging, ['remove_images' => [$lodging->images()->firstOrFail()->id]]))->toThrow(ValidationException::class)
        ->and($lodging->images()->count())->toBe(1);
});

it('CA-030-23: the editor page lists every question in order, saves the changes and keeps the identity of the questions', function (array $module): void {
    [$scope] = $module;
    [$organization, $event, $admin] = formEditorScenario();
    inPanel($admin, $organization);
    $page = $scope === 'lodging' ? EditEventLodgingForm::class : EditEventSponsorForm::class;

    $state = FormFieldsEditor::state($event, $scope);

    expect(array_column($state, 'key'))->toBe(FormFields::fixedKeys($scope))
        ->and(array_unique(array_column($state, 'kind')))->toBe(['fixed']);

    $items = $state;
    $items[1]['labels'] = ['es' => 'Texto nuevo', 'en' => 'New text'];
    $items[1]['required'] = true;
    $items[] = ['kind' => 'custom', 'key' => null, 'id' => null, 'type' => 'long_text', 'labels' => ['es' => 'Notas'], 'helps' => ['es' => 'Lo que quieras'], 'required' => true, 'visible' => true];

    Livewire::test($page, ['record' => $event->id])
        ->fillForm(['fields' => $items])
        ->call('save')
        ->assertHasNoFormErrors();

    $fields = FormFields::resolve($event, $scope, 'es');
    $notes = collect($fields)->firstWhere('kind', 'custom');

    expect($fields[1]['label'])->toBe('Texto nuevo')
        ->and($fields[1]['required'])->toBeTrue()
        ->and($notes['label'])->toBe('Notas')
        ->and($notes['required'])->toBeTrue()
        ->and($notes['help'])->toBe('Lo que quieras');

    // Al guardar de nuevo con ese mismo identificador, la pregunta sigue siendo la misma.
    $reloaded = FormFieldsEditor::state($event, $scope);
    $reloaded[count($reloaded) - 1]['labels'] = ['es' => 'Notas internas'];

    Livewire::test($page, ['record' => $event->id])->fillForm(['fields' => $reloaded])->call('save')->assertHasNoFormErrors();

    expect(ExtraFieldDefinition::query()->whereNull('fixed_key')->where('event_id', $event->id)->pluck('id')->all())->toBe([$notes['id']])
        ->and(ExtraFieldDefinition::query()->findOrFail($notes['id'])->label)->toBe('Notas internas');
})->with('form_modules');

it('CA-030-23: a question without its title in the base language is refused on the editor page, with its error on the field', function (): void {
    [$organization, $event, $admin] = formEditorScenario();
    inPanel($admin, $organization);

    $items = FormFieldsEditor::state($event, 'sponsor');
    $items[] = ['kind' => 'custom', 'key' => null, 'id' => null, 'type' => 'short_text', 'labels' => ['es' => ''], 'helps' => [], 'required' => false, 'visible' => true];

    Livewire::test(EditEventSponsorForm::class, ['record' => $event->id])
        ->fillForm(['fields' => $items])
        ->call('save')
        ->assertHasFormErrors();

    expect(ExtraFieldDefinition::query()->count())->toBe(0);
});

it('CA-030-23: removing a question on the editor page deletes its answers and files in every record', function (): void {
    [$organization, $event, $admin] = formEditorScenario();
    inPanel($admin, $organization);

    $items = [...FormFieldsEditor::state($event, 'sponsor'), editorQuestionFor('Contacto', 'short_text'), editorQuestionFor('Stand', 'photo')];

    Livewire::test(EditEventSponsorForm::class, ['record' => $event->id])->fillForm(['fields' => $items])->call('save')->assertHasNoFormErrors();

    [$contact, $stand] = ExtraFieldDefinition::query()->whereNull('fixed_key')->where('event_id', $event->id)->orderBy('position')->get()->all();
    $sponsor = app(CreateSponsor::class)->handle($admin, $event, ['name' => 'Acme', 'extra_fields' => [$contact->id => 'Ana', $stand->id => UploadedFile::fake()->image('s.png', 30, 30)]]);
    $path = $sponsor->extra_fields[$stand->id]['path'];

    expect(Storage::disk(MediaDisk::name())->exists($path))->toBeTrue();

    $kept = array_values(array_filter(FormFieldsEditor::state($event, 'sponsor'), fn (array $item): bool => $item['id'] !== $stand->id));

    Livewire::test(EditEventSponsorForm::class, ['record' => $event->id])->fillForm(['fields' => $kept])->call('save')->assertHasNoFormErrors();

    expect($sponsor->fresh()->extra_fields)->toBe([$contact->id => 'Ana'])
        ->and(Storage::disk(MediaDisk::name())->exists($path))->toBeFalse();
});

/**
 * Pregunta propia nueva tal como la trae el editor.
 *
 * @return array<string, mixed>
 */
function editorQuestionFor(string $label, string $type): array
{
    return ['kind' => 'custom', 'key' => null, 'id' => null, 'type' => $type, 'labels' => ['es' => $label], 'helps' => [], 'required' => false, 'visible' => true];
}

it('CA-030-23: the list of each module has the edit-form button that leads to its editor page', function (): void {
    [$organization, $event, $admin] = formEditorScenario();
    inPanel($admin, $organization);

    Livewire::test(ManageEventSponsors::class, ['record' => $event->id])
        ->assertActionVisible('editForm')
        ->assertActionHasUrl('editForm', EventResource::getUrl('sponsor-form', ['record' => $event]));
    Livewire::test(ManageEventLodgings::class, ['record' => $event->id])
        ->assertActionVisible('editForm')
        ->assertActionHasUrl('editForm', EventResource::getUrl('lodging-form', ['record' => $event]));
});

it('CA-030-22: the add form of the list follows the definition: a hidden field is not sent and the label is the one of the event', function (): void {
    [$organization, $event, $admin] = formEditorScenario();
    inPanel($admin, $organization);

    app(SaveExtraFieldDefinitions::class)->handle($admin, $event, 'sponsor', formItems('sponsor', [
        'website_url' => ['visible' => false],
        'logo' => ['labels' => ['es' => 'Marca']],
    ]));

    Livewire::test(ManageEventSponsors::class, ['record' => $event->id])
        ->callAction('createSponsor', ['name' => 'Acme', 'website_url' => 'https://acme.test'])
        ->assertHasNoActionErrors();

    expect(Sponsor::query()->where('name', 'Acme')->value('website_url'))->toBeNull();

    // El formulario sale con los campos visibles, en su orden y con la etiqueta del evento.
    $components = ExtraFieldsInput::arrange($event, 'sponsor', [
        'name' => TextInput::make('name'),
        'sponsor_category_id' => TextInput::make('sponsor_category_id'),
        'website_url' => TextInput::make('website_url'),
        'logo' => [FileUpload::make('logo'), Toggle::make('remove_logo')],
        'position' => TextInput::make('position'),
    ]);

    $names = array_map(fn (Component $component): string => $component instanceof Field ? $component->getName() : '', $components);
    $logo = $components[2];

    expect($names)->toBe(['name', 'sponsor_category_id', 'logo', 'remove_logo', 'position'])
        ->and($logo instanceof Field ? $logo->getLabel() : null)->toBe('Marca');
});

it('CA-030-24: the editor page is for whoever manages the module: an admin and an organizer enter, a reviewer gets 403 and another organization 404', function (): void {
    [$organization, $event, $admin] = formEditorScenario();
    $organizer = Memberships::attach(User::factory()->create(), $organization, OrganizationRole::Organizer);
    $reviewer = Memberships::attach(User::factory()->create(), $organization, OrganizationRole::Reviewer);
    [, $foreign] = formScenario();

    foreach (['sponsor-form' => 'Formulario de patrocinadores', 'lodging-form' => 'Formulario de hospedaje'] as $route => $title) {
        $url = EventResource::getUrl($route, ['record' => $event], panel: 'admin', tenant: $organization);

        $this->actingAs($admin)->get($url)->assertOk()->assertSee($title);
        $this->actingAs($organizer)->get($url)->assertOk();
        $this->actingAs($reviewer)->get($url)->assertForbidden();
        $this->actingAs($admin)->get(EventResource::getUrl($route, ['record' => $foreign], panel: 'admin', tenant: $organization))->assertNotFound();
    }
});

it('CA-030-24: only who manages the module can save its form; the form of an organization is invisible from another one', function (): void {
    [, $event, $admin] = formEditorScenario();
    $reviewer = Memberships::attach(User::factory()->create(), Organization::query()->findOrFail($event->organization_id), OrganizationRole::Reviewer);

    expect(fn () => app(SaveExtraFieldDefinitions::class)->handle($reviewer, $event, 'sponsor', formItems('sponsor')))->toThrow(AuthorizationException::class);

    app(SaveExtraFieldDefinitions::class)->handle($admin, $event, 'sponsor', formItems('sponsor', ['website_url' => ['visible' => false]]));

    [$other, $otherEvent] = formScenario();
    CurrentOrganization::set($other);

    expect(FormFields::fixed($otherEvent, 'sponsor')['website_url']['visible'])->toBeTrue()
        ->and(ExtraFieldDefinition::query()->count())->toBe(0);
});

it('the preview shows only the visible fields, in order, with the label of the event or the usual one', function (): void {
    [, $event] = formEditorScenario();
    $state = FormFieldsEditor::state($event, 'sponsor');
    $state[1]['visible'] = false;
    $state[2]['labels'] = ['es' => 'Página'];
    $state[] = ['kind' => 'custom', 'key' => null, 'id' => null, 'type' => 'single_choice', 'labels' => ['es' => 'Tamaño'], 'helps' => [], 'required' => true, 'visible' => true, 'config' => ['options' => [['label' => 'Chico'], ['label' => 'Grande']]]];

    $preview = FormFieldsEditor::previewFields($event, 'sponsor', $state);

    expect(array_column($preview, 'label'))->toBe(['Nombre', 'Página', 'Logotipo', 'Orden', 'Acerca del patrocinador', 'Representante', 'Teléfono', 'Correo electrónico', 'Galería', 'Tamaño'])
        ->and($preview[0]['required'])->toBeTrue()
        ->and($preview[1]['required'])->toBeFalse()
        ->and(end($preview)['options'])->toBe(['Chico', 'Grande']);
});

it('the errors of the Action reach the fields of the editor', function (): void {
    [, $event] = formEditorScenario();

    $mapped = FormFieldsEditor::errors($event, ['questions.3.label' => ['x'], 'questions.3.config.options' => ['y'], 'questions' => ['z']]);

    expect(array_keys($mapped))->toBe(['data.fields.3.labels.es', 'data.fields.3.config.options', 'data.fields']);
});

it('the migration keeps the questions already created after the fixed fields and goes back without losing them', function (): void {
    [, $event, $admin] = formEditorScenario();
    $questions = app(SaveExtraFieldDefinitions::class)->handle($admin, $event, 'sponsor', formItems('sponsor', [], [
        ['label' => 'Contacto', 'type' => 'short_text'],
        ['label' => 'Stand', 'type' => 'photo'],
    ]));

    expect(collect($questions)->pluck('position')->all())->toBe([count(FormFields::fixedKeys('sponsor')) + 1, count(FormFields::fixedKeys('sponsor')) + 2]);

    $migration = require base_path('database/migrations/2026_12_02_100000_add_form_settings_to_extra_field_definitions.php');
    $migration->down();

    expect(Schema::hasColumn('extra_field_definitions', 'fixed_key'))->toBeFalse()
        ->and(DB::table('extra_field_definitions')->where('event_id', $event->id)->orderBy('position')->pluck('position', 'label')->all())->toBe(['Contacto' => count(FormFields::fixedKeys('sponsor')) - 4, 'Stand' => count(FormFields::fixedKeys('sponsor')) - 3]);

    $migration->up();

    expect(Schema::hasColumn('extra_field_definitions', 'fixed_key'))->toBeTrue()
        ->and(DB::table('extra_field_definitions')->where('event_id', $event->id)->orderBy('position')->pluck('position', 'label')->all())->toBe(['Contacto' => count(FormFields::fixedKeys('sponsor')) + 1, 'Stand' => count(FormFields::fixedKeys('sponsor')) + 2]);
});
