<?php

declare(strict_types=1);

namespace App\Support\Directory;

use App\Models\Event;
use App\Support\Extras\FormFields;

/**
 * Qué campos fijos de un patrocinador o de un hospedaje se pueden mostrar al público en el directorio (plan 041, CA-041-5):
 * los que el equipo dejó VISIBLES en el editor del formulario y que además son PÚBLICOS por su naturaleza (los internos — representante,
 * teléfono y correo del patrocinador, notas internas — nunca salen, estén o no visibles). Las preguntas propias de un evento no se
 * publican: pueden pedir datos que no son para el público.
 */
final class PublicFields
{
    /**
     * @return array<string, true> clave del campo fijo => true
     */
    public static function for(Event $event, string $scope): array
    {
        $keys = [];

        foreach (FormFields::resolve($event, $scope, $event->default_locale) as $field) {
            if ($field['kind'] === 'fixed' && $field['visible'] && FormFields::isPublic($scope, $field['key'])) {
                $keys[$field['key']] = true;
            }
        }

        return $keys;
    }
}
