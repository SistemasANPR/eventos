<?php

declare(strict_types=1);

namespace App\Support\Landings;

use App\Enums\LandingBlockType;

/**
 * Esquema v2 de una landing (plan 038, F0): un árbol de nodos `{id, type, settings, children}`.
 *
 * Lo guardado hasta hoy (v1) es una lista de bloques con las columnas anidadas en `columns[].blocks`. No se migra ningún dato:
 * la v1 se LEE como árbol con `fromBlocks()`, donde un `columns` es un nodo `container` con un hijo `column` por columna.
 * `schema_version` es la versión con que se guardó; sin ella, una landing es v1.
 *
 * Límites de la v2: 200 nodos, profundidad 4 y 512 KB de JSON (la validación del servidor los aplica sobre el borrador).
 */
final class LandingNodes
{
    public const SCHEMA_VERSION = 2;

    public const MAX_NODES = 200;

    public const MAX_DEPTH = 4;

    public const MAX_BYTES = 524_288;

    /**
     * La lista de bloques v1 como árbol de nodos. Cada nodo: `id`, `type`, `settings` (los campos propios del bloque) y `children`.
     *
     * @param  array<array-key, mixed>  $blocks
     * @return list<array{id: string, type: string, settings: array<string, mixed>, children: list<array<string, mixed>>}>
     */
    public static function fromBlocks(array $blocks): array
    {
        $nodes = [];

        foreach (LandingColumns::normalizeAll($blocks) as $block) {
            $nodes[] = self::node($block);
        }

        return $nodes;
    }

    /**
     * Cantidad de nodos del árbol (columnas incluidas).
     *
     * @param  list<array<string, mixed>>  $nodes
     */
    public static function count(array $nodes): int
    {
        $total = 0;

        foreach ($nodes as $node) {
            $total += 1 + self::count(is_array($node['children'] ?? null) ? array_values($node['children']) : []);
        }

        return $total;
    }

    /**
     * Profundidad del árbol: 1 es una lista sin hijos.
     *
     * @param  list<array<string, mixed>>  $nodes
     */
    public static function depth(array $nodes): int
    {
        $deepest = 0;

        foreach ($nodes as $node) {
            $deepest = max($deepest, 1 + self::depth(is_array($node['children'] ?? null) ? array_values($node['children']) : []));
        }

        return $deepest;
    }

    /**
     * @param  array<array-key, mixed>  $block
     * @return array{id: string, type: string, settings: array<string, mixed>, children: list<array<string, mixed>>}
     */
    private static function node(array $block): array
    {
        $id = is_string($block['id'] ?? null) ? $block['id'] : '';
        $type = (string) ($block['type'] ?? '');
        $children = [];

        if ($type === LandingBlockType::Columns->value) {
            foreach (is_array($block['columns'] ?? null) ? $block['columns'] : [] as $position => $column) {
                $inner = is_array($column) && is_array($column['blocks'] ?? null) ? $column['blocks'] : [];
                $children[] = [
                    'id' => "{$id}-c{$position}",
                    'type' => 'column',
                    'settings' => [],
                    'children' => array_map(static fn (mixed $child): array => self::node((array) $child), array_values($inner)),
                ];
            }

            $type = 'container';
            unset($block['columns']);
        }

        unset($block['id'], $block['type']);

        /** @var array<string, mixed> $settings */
        $settings = $block;

        return ['id' => $id, 'type' => $type, 'settings' => $settings, 'children' => $children];
    }
}
