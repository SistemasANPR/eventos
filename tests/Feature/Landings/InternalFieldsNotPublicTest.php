<?php

declare(strict_types=1);

use App\Models\ExtraFieldDefinition;
use App\Support\Extras\FormFields;

/*
 * Plan 040, F5: lo público y lo interno de los campos fijos. Un campo declarado interno (`public => false` en
 * `FormFields`) no puede aparecer en el código que arma la landing, el sitio público o la API de patrocinadores
 * (CA-040-11); uno público lo declara el catálogo para que quien arme una vista lo consulte (CA-040-12).
 */

/** @return list<string> */
function ifnInternalKeys(): array
{
    $keys = [];

    foreach ([ExtraFieldDefinition::SCOPE_SPONSOR, ExtraFieldDefinition::SCOPE_LODGING] as $scope) {
        foreach (FormFields::fixedKeys($scope) as $key) {
            if (! FormFields::isPublic($scope, $key)) {
                $keys[] = $key;
            }
        }
    }

    return array_values(array_unique($keys));
}

it('CA-040-11: the internal fields are exactly the representative, its contact data and the internal notes', function (): void {
    expect(ifnInternalKeys())->toEqualCanonicalizing(['contact_name', 'phone', 'email', 'internal_notes']);

    // El teléfono y el correo del HOSPEDAJE son del negocio: públicos; los del patrocinador son de su representante: internos.
    expect(FormFields::isPublic(ExtraFieldDefinition::SCOPE_LODGING, 'phone'))->toBeTrue()
        ->and(FormFields::isPublic(ExtraFieldDefinition::SCOPE_LODGING, 'email'))->toBeTrue()
        ->and(FormFields::isPublic(ExtraFieldDefinition::SCOPE_SPONSOR, 'phone'))->toBeFalse()
        ->and(FormFields::isPublic(ExtraFieldDefinition::SCOPE_SPONSOR, 'email'))->toBeFalse();
});

it('CA-040-11: the code that builds the public sponsors surfaces never reads an internal sponsor field', function (): void {
    $files = [
        base_path('app/Support/Landings/SponsorsBlockResolver.php'),
        base_path('app/Http/Controllers/Public/ShowSponsorLogoController.php'),
    ];

    foreach ($files as $file) {
        $source = (string) file_get_contents($file);

        foreach (['contact_name', 'internal_notes', "'phone'", "'email'", 'brochure_path', 'logo_dark_path', 'image_consent'] as $internal) {
            expect($source)->not->toContain($internal, basename($file)." no debe leer {$internal}");
        }
    }
});
