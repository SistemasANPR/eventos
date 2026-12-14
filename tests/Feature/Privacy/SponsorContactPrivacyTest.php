<?php

declare(strict_types=1);

use App\Actions\Privacy\AnonymizePerson;
use App\Actions\Privacy\ExportPersonData;
use App\Actions\Privacy\ReapplyAnonymizations;
use App\Models\Organization;
use App\Models\Sponsor;
use App\Models\User;
use App\Support\Privacy\AnonymizationResult;
use App\Support\Privacy\PersonDataEraser;
use App\Support\Privacy\PersonDataExport;
use App\Support\Privacy\PersonRecords;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PersonFixtures;

uses(RefreshDatabase::class);

/*
 * Plan 040 (CA-040-13): el representante de un patrocinador (nombre, teléfono y correo) es un dato personal. Se localiza por
 * correo, se SUSTITUYE al anonimizar a la persona (la empresa se conserva), entra en su exportación y se vuelve a
 * sustituir si un respaldo lo trae de vuelta.
 */

beforeEach(function (): void {
    PersonFixtures::prepare();
});

afterEach(function (): void {
    CurrentOrganization::forget();
});

/** @param  array<string, mixed>  $attributes */
function spcSponsor(Organization $organization, array $attributes = []): Sponsor
{
    return CurrentOrganization::run($organization, fn (): Sponsor => Sponsor::factory()->create([
        'organization_id' => $organization->id,
        'name' => 'Cafe del Parque',
        'contact_name' => PersonFixtures::NAME,
        'phone' => '5512345678',
        'email' => PersonFixtures::EMAIL,
        ...$attributes,
    ]));
}

function spcAnonymize(User $admin, Organization $organization, string $email = PersonFixtures::EMAIL): AnonymizationResult
{
    return CurrentOrganization::run($organization, fn (): AnonymizationResult => app(AnonymizePerson::class)->handle($admin, PersonFixtures::anonymizeData($email)));
}

it('CA-040-13: anonymizing a person replaces the sponsor contact data and keeps the company', function (): void {
    [$organization, $admin] = PersonFixtures::organizationWithAdmin();
    $mine = spcSponsor($organization, ['email' => strtoupper(PersonFixtures::EMAIL)]);
    $other = spcSponsor($organization, ['name' => 'Otra empresa', 'contact_name' => 'Luis Otro', 'email' => 'luis.otro@example.test']);

    $result = spcAnonymize($admin, $organization);

    $row = DB::table('sponsors')->where('id', $mine->id)->first();

    expect($result->counts['sponsor_contacts'])->toBe(1)
        ->and($row->name)->toBe('Cafe del Parque')
        ->and($row->contact_name)->toBe(PersonDataEraser::NAME)
        ->and($row->phone)->toBeNull()
        ->and($row->email)->toBe("anonymized-{$mine->id}@".PersonDataEraser::EMAIL_DOMAIN)
        ->and(DB::table('sponsors')->where('id', $other->id)->value('email'))->toBe('luis.otro@example.test');
});

it('CA-040-13: a person who is only a sponsor representative can be found and anonymized', function (): void {
    [$organization, $admin] = PersonFixtures::organizationWithAdmin();
    spcSponsor($organization, ['email' => 'solo.rep@example.test', 'contact_name' => 'Rosa Representante']);

    $records = CurrentOrganization::run($organization, fn (): PersonRecords => PersonRecords::find('solo.rep@example.test'));
    $result = spcAnonymize($admin, $organization, 'solo.rep@example.test');

    expect($records->isEmpty())->toBeFalse()
        ->and($result->counts['sponsor_contacts'])->toBe(1);
});

it('CA-040-13: the anonymization only touches the sponsors of the organization in context', function (): void {
    [$organization, $admin] = PersonFixtures::organizationWithAdmin();
    [$other] = PersonFixtures::organizationWithAdmin();
    spcSponsor($organization);
    $foreign = spcSponsor($other);

    spcAnonymize($admin, $organization);

    expect(DB::table('sponsors')->where('id', $foreign->id)->value('email'))->toBe(PersonFixtures::EMAIL);
});

it('CA-040-13: the person export includes the sponsor contacts', function (): void {
    [$organization, $admin] = PersonFixtures::organizationWithAdmin();
    $sponsor = spcSponsor($organization);

    /** @var PersonDataExport $export */
    $export = CurrentOrganization::run($organization, fn (): PersonDataExport => app(ExportPersonData::class)->handle($admin, ['email' => PersonFixtures::EMAIL, 'reason' => 'data_subject_request']));

    $disk = Storage::disk((string) config('filesystems.private_uploads_disk'));
    /** @var array<string, mixed> $decoded */
    $decoded = json_decode((string) $disk->get("organizations/{$organization->id}/exports/person-{$export->id}.json"), true, flags: JSON_THROW_ON_ERROR);

    expect($decoded['sponsor_contacts'])->toHaveCount(1)
        ->and($decoded['sponsor_contacts'][0]['sponsor_id'])->toBe($sponsor->id)
        ->and($decoded['sponsor_contacts'][0]['email'])->toBe(PersonFixtures::EMAIL);
});

it('CA-040-13: reapplying anonymizations replaces a sponsor contact restored from a backup', function (): void {
    [$organization, $admin] = PersonFixtures::organizationWithAdmin();
    $sponsor = spcSponsor($organization);
    spcAnonymize($admin, $organization);

    // Un respaldo antiguo devuelve el dato personal.
    DB::table('sponsors')->where('id', $sponsor->id)->update(['contact_name' => PersonFixtures::NAME, 'phone' => '5512345678', 'email' => PersonFixtures::EMAIL]);

    app(ReapplyAnonymizations::class)->handle($organization);

    expect(DB::table('sponsors')->where('id', $sponsor->id)->value('email'))->toBe("anonymized-{$sponsor->id}@".PersonDataEraser::EMAIL_DOMAIN);
});
