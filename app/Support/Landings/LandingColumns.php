<?php

declare(strict_types=1);

namespace App\Support\Landings;

use App\Enums\LandingBlockType;

/**
 * El bloque «Columnas / Contenedor» (tipo `columns`; plan 033, DA-12): de 1 a 4 columnas (dos por defecto), cada una un hueco
 * donde se agregan bloques de la biblioteca. Cada columna guarda una lista `blocks` de bloques normales
 * (`{id, type, ...campos}`), con profundidad máxima 1 (una columna no admite otro `columns`). Lo que cabe en una columna lo
 * decide `LandingBlockType::isNestable()`. En móvil las columnas se apilan.
 *
 * Compatibilidad: antes cada columna guardaba un contenido simple, `{kind: 'text', html}` o `{kind: 'image', image, alt}`.
 * Una landing guardada así se normaliza AL LEER (y al validar lo que llega): un texto pasa a ser un bloque `rich_text`
 * y una imagen, una galería de una imagen. Sin migración de base y sin perder datos.
 */
final class LandingColumns
{
    /** Bloques que cabe apilar en una columna. */
    public const MAX_BLOCKS_PER_COLUMN = 6;

    /** Columnas del contenedor: de 1 a 4 (dos por defecto). Cada una es un hueco con su lista de bloques. */
    public const MIN_COLUMNS = 1;

    public const MAX_COLUMNS = 4;

    public const DEFAULT_COLUMNS = 2;

    /** Relación de anchos de la primera a la segunda columna; solo cuenta con DOS columnas (con 1, 3 o 4 son iguales). */
    public const RATIOS = ['50-50', '33-67', '67-33'];

    public const GAPS = ['sm', 'md', 'lg'];

    public const ALIGNS = ['start', 'center'];

    /** ¿Admite este tipo una columna? `$forCall`: en la landing de una convocatoria también caben sus secciones `call_*`. */
    public static function accepts(LandingBlockType $type, bool $forCall): bool
    {
        return $type->isNestable() && ($forCall || ! $type->isForCall());
    }

    /**
     * Un bloque `columns` con sus columnas en la forma actual (`{blocks: [...]}`): las que venían en la forma anterior se
     * convierten. Cualquier otro bloque, o uno con una forma que no se reconoce (la validación la rechaza), se devuelve igual.
     *
     * @param  array<array-key, mixed>  $block
     * @return array<array-key, mixed>
     */
    public static function normalize(array $block): array
    {
        if (($block['type'] ?? null) !== LandingBlockType::Columns->value) {
            return $block;
        }

        $columns = $block['columns'] ?? null;

        if (! is_array($columns) || ! array_is_list($columns)) {
            return $block;
        }

        $id = is_string($block['id'] ?? null) ? $block['id'] : 'columns';

        foreach ($columns as $position => $column) {
            if (is_array($column) && ! array_key_exists('blocks', $column) && self::isLegacy($column)) {
                $columns[$position] = ['blocks' => self::legacyBlocks($column, "{$id}-c{$position}")];
            }
        }

        $block['columns'] = $columns;

        return $block;
    }

    /**
     * @param  list<mixed>|array<array-key, mixed>  $blocks
     * @return list<array<array-key, mixed>>
     */
    public static function normalizeAll(array $blocks): array
    {
        $out = [];

        foreach ($blocks as $block) {
            $out[] = self::normalize((array) $block);
        }

        return $out;
    }

    /**
     * Todos los bloques de la lista, con los que van dentro de las columnas (en orden de aparición).
     *
     * @param  array<array-key, mixed>  $blocks
     * @return list<array<array-key, mixed>>
     */
    public static function flatten(array $blocks): array
    {
        $all = [];

        foreach (self::normalizeAll($blocks) as $block) {
            $all[] = $block;

            foreach (self::childrenOf($block) as $child) {
                $all[] = $child;
            }
        }

        return $all;
    }

    /**
     * Los bloques que contienen las columnas de un bloque `columns` ya normalizado.
     *
     * @param  array<array-key, mixed>  $block
     * @return list<array<array-key, mixed>>
     */
    public static function childrenOf(array $block): array
    {
        if (($block['type'] ?? null) !== LandingBlockType::Columns->value || ! is_array($block['columns'] ?? null)) {
            return [];
        }

        $children = [];

        foreach ($block['columns'] as $column) {
            foreach (is_array($column) && is_array($column['blocks'] ?? null) ? $column['blocks'] : [] as $child) {
                if (is_array($child)) {
                    $children[] = $child;
                }
            }
        }

        return $children;
    }

    /** @param  array<array-key, mixed>  $column */
    private static function isLegacy(array $column): bool
    {
        return $column !== [] && array_diff(array_keys($column), ['kind', 'html', 'image', 'alt']) === [];
    }

    /**
     * @param  array<array-key, mixed>  $column
     * @return list<array<string, mixed>>
     */
    private static function legacyBlocks(array $column, string $id): array
    {
        if (($column['kind'] ?? 'text') === 'image') {
            return ($column['image'] ?? null) === null ? [] : [[
                'id' => $id,
                'type' => LandingBlockType::ImageGallery->value,
                'title' => null,
                'images' => [['image' => $column['image'], 'alt' => $column['alt'] ?? null]],
            ]];
        }

        return ($column['html'] ?? null) === null ? [] : [[
            'id' => $id,
            'type' => LandingBlockType::RichText->value,
            'html' => $column['html'],
            'width' => 'wide',
        ]];
    }
}
