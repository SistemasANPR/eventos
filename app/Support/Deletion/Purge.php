<?php

declare(strict_types=1);

namespace App\Support\Deletion;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Borrado físico por consulta de Eloquent (plan 037): siempre dentro del alcance de la organización en contexto
 * (`BelongsToOrganization`), sin atajos a la base. Incluye las filas ya borradas de forma lógica (`SoftDeletes`),
 * que también deben salir; los modelos sin borrado lógico se borran sin más. No dispara eventos del modelo.
 */
final class Purge
{
    /**
     * La consulta incluyendo las filas con borrado lógico, si el modelo lo usa.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function including(Builder $query): Builder
    {
        // `withTrashed()` es un macro del alcance de `SoftDeletes` que el análisis estático no ve en el constructor genérico.
        return in_array(SoftDeletes::class, class_uses_recursive($query->getModel()), true)
            ? $query->withTrashed() // @phpstan-ignore method.notFound
            : $query;
    }

    /**
     * Borra físicamente lo que la consulta selecciona; devuelve cuántas filas salieron.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function rows(Builder $query): int
    {
        $query = self::including($query);

        return in_array(SoftDeletes::class, class_uses_recursive($query->getModel()), true)
            ? (int) $query->forceDelete()
            : (int) $query->delete();
    }
}
