<?php

declare(strict_types=1);

namespace App\Support\Landings;

use App\Enums\LandingBlockType;
use Illuminate\Support\Str;

/**
 * Operaciones sobre el árbol de bloques de una plantilla guardada (plan 038, F5, DA-12): quitar lo que no se puede llevar a otro
 * evento (imágenes y datos propios del evento) y dar identificadores nuevos al insertarla. Recorre también las columnas anidadas.
 */
final class LandingTemplateTree
{
    /**
     * Los bloques sin imágenes: el campo de imagen queda en `null` y una lista con imágenes (la galería) queda vacía. Un archivo
     * pertenece a la landing donde se subió, así que una plantilla nunca lo referencia.
     *
     * @param  list<array<string, mixed>>  $blocks  bloques ya validados
     * @return list<array<string, mixed>>
     */
    public static function withoutImages(array $blocks): array
    {
        return array_values(array_map(static fn (array $block): array => self::stripBlock($block), $blocks));
    }

    /**
     * ¿Algún bloque (también dentro de columnas) depende de datos de un evento? Una categoría de propuesta, o patrocinadores de
     * categorías elegidas, apuntan a identificadores que no existen en otro evento.
     *
     * @param  list<array<string, mixed>>  $blocks
     */
    public static function isEventSpecific(array $blocks): bool
    {
        foreach ($blocks as $block) {
            $type = $block['type'] ?? null;

            if ($type === LandingBlockType::Category->value || ($type === LandingBlockType::Sponsors->value && ($block['mode'] ?? 'all') === 'custom')) {
                return true;
            }

            foreach (self::columnsOf($block) as $column) {
                if (self::isEventSpecific($column['blocks'])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Los mismos bloques con identificadores nuevos (`new-…`) en cada bloque, columna y elemento de lista, para insertarlos en un
     * borrador sin repetir los de otra inserción.
     *
     * @param  list<array<string, mixed>>  $blocks  forma del editor
     * @return list<array<string, mixed>>
     */
    public static function withFreshIds(array $blocks): array
    {
        return array_values(array_map(static function (array $block): array {
            $block['id'] = 'new-'.Str::uuid();

            if (is_array($block['columns'] ?? null)) {
                $block['columns'] = array_values(array_map(static function (mixed $column): array {
                    $column = is_array($column) ? $column : [];
                    $column['id'] = 'new-'.Str::uuid();
                    $column['blocks'] = self::withFreshIds(self::blocksOf($column));

                    return $column;
                }, $block['columns']));
            }

            return $block;
        }, $blocks));
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private static function stripBlock(array $block): array
    {
        $type = LandingBlockType::tryFrom((string) ($block['type'] ?? ''));

        if ($type === null) {
            return $block;
        }

        foreach (LandingBlockRules::schema($type) as $name => $field) {
            if ($field['kind'] === 'image') {
                $block[$name] = null;
            } elseif ($field['kind'] === 'list' && self::listHasImages($field)) {
                $block[$name] = [];
            }
        }

        if (is_array($block['columns'] ?? null)) {
            $block['columns'] = array_values(array_map(static function (mixed $column): array {
                $column = is_array($column) ? $column : [];
                $column['blocks'] = self::withoutImages(self::blocksOf($column));

                return $column;
            }, $block['columns']));
        }

        return $block;
    }

    /** @param  array<string, mixed>  $field */
    private static function listHasImages(array $field): bool
    {
        foreach ((array) ($field['fields'] ?? []) as $inner) {
            if (is_array($inner) && ($inner['kind'] ?? null) === 'image') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $block
     * @return list<array{blocks: list<array<string, mixed>>}>
     */
    private static function columnsOf(array $block): array
    {
        $columns = [];

        foreach ((array) ($block['columns'] ?? []) as $column) {
            if (is_array($column)) {
                $columns[] = ['blocks' => self::blocksOf($column)];
            }
        }

        return $columns;
    }

    /**
     * @param  array<array-key, mixed>  $column
     * @return list<array<string, mixed>>
     */
    private static function blocksOf(array $column): array
    {
        $blocks = [];

        foreach ((array) ($column['blocks'] ?? []) as $block) {
            if (is_array($block)) {
                $blocks[] = $block;
            }
        }

        return $blocks;
    }
}
