import {
    type ColumnStructure,
    chromeBounds,
    EDITOR_NESTS_CONTAINERS,
    isChromeBlock,
    isColumnChild,
    LANDING_LIMITS,
    locateBlock,
    NESTABLE_BLOCK_TYPES,
    removeFromColumn,
    updateColumn,
} from '@/lib/landing-blocks';
import type { LandingBlockDraft, LandingBlockType } from '@/types/landing';

/**
 * Un destino para soltar un bloque (plan 038, F3): un hueco entre dos bloques de la lista de nivel superior o de una columna de un
 * contenedor. `index` es la posición del hueco (0 = antes del primero, `length` = al final), contada ANTES de quitar el bloque que
 * se mueve.
 */
export type DropTarget = { kind: 'top'; index: number } | { kind: 'column'; columnsId: string; column: number; index: number };

/** Lo que se arrastra: un bloque del lienzo, un widget nuevo del panel o una estructura de contenedor nueva. */
export type DragSource =
    { kind: 'block'; id: string } | { kind: 'widget'; type: LandingBlockType } | { kind: 'structure'; structure: ColumnStructure };

/** Lo mínimo que hace falta saber de lo que se inserta: su tipo, cuántos niveles de contenedores trae y cuántos bloques son. */
export interface InsertShape {
    type: LandingBlockType;
    /** Niveles de contenedores que ocupa: 0 si no es un contenedor, 1 un contenedor vacío, 2 uno con otro dentro... */
    containerDepth: number;
    /** Bloques que se suman a la landing (el bloque y todo lo que lleva dentro). */
    count: number;
}

export function sameTarget(a: DropTarget | null, b: DropTarget | null): boolean {
    if (a === null || b === null) {
        return a === b;
    }

    if (a.kind === 'top' || b.kind === 'top') {
        return a.kind === b.kind && a.index === b.index;
    }

    return a.columnsId === b.columnsId && a.column === b.column && a.index === b.index;
}

/** Niveles de contenedores de un bloque: 0 si no lo es, 1 un contenedor sin contenedores dentro, y así por cada nivel. */
export function containerDepth(block: LandingBlockDraft): number {
    if (block.type !== 'columns') {
        return 0;
    }

    return 1 + Math.max(0, ...block.columns.flatMap((column) => column.blocks.map((child) => containerDepth(child))));
}

function countBlocks(block: LandingBlockDraft): number {
    return (
        1 +
        (block.type === 'columns'
            ? block.columns.reduce((sum, column) => sum + column.blocks.reduce((inner, child) => inner + countBlocks(child), 0), 0)
            : 0)
    );
}

/** La forma de un bloque ya creado, para preguntar si cabe en un destino. */
export function shapeOf(block: LandingBlockDraft): InsertShape {
    return {
        type: block.type,
        containerDepth: containerDepth(block),
        count: countBlocks(block),
    };
}

/** La forma de un widget nuevo del panel (todavía sin crear). */
export function shapeOfType(type: LandingBlockType): InsertShape {
    return { type, containerDepth: type === 'columns' ? 1 : 0, count: 1 };
}

/** La forma de un contenedor nuevo con una estructura del selector. */
export function shapeOfContainer(): InsertShape {
    return shapeOfType('columns');
}

/** Cuántos bloques hay en la lista del destino (la de nivel superior o la de la columna), o `null` si el destino no existe. */
function listLength(blocks: LandingBlockDraft[], target: DropTarget): number | null {
    if (target.kind === 'top') {
        return blocks.length;
    }

    const container = locateBlock(blocks, target.columnsId)?.block;

    return container?.type === 'columns' ? (container.columns[target.column]?.blocks.length ?? null) : null;
}

/**
 * `true` si algo con esa forma cabe en el destino: el hueco existe (en el nivel superior, entre el encabezado y el pie fijos), en una
 * columna solo entra lo anidable, y un contenedor no pasa de `LANDING_LIMITS.maxNesting` niveles. No mira el tope de bloques por
 * landing ni el de la columna: quien agrega algo NUEVO los comprueba aparte (`fits`), y mover no los cambia.
 */
export function canInsertAt(blocks: LandingBlockDraft[], target: DropTarget, shape: InsertShape): boolean {
    const length = listLength(blocks, target);

    if (length === null || target.index < 0 || target.index > length) {
        return false;
    }

    if (target.kind === 'top') {
        const bounds = chromeBounds(blocks);

        return (
            shape.type !== 'site_header' &&
            shape.type !== 'site_footer' &&
            target.index >= bounds.top &&
            target.index <= blocks.length - bounds.bottom
        );
    }

    const container = locateBlock(blocks, target.columnsId);

    if (container === null || container.block.type !== 'columns') {
        return false;
    }

    // El editor no anida contenedores (`EDITOR_NESTS_CONTAINERS`): en una columna solo entran widgets.
    if (shape.type === 'columns') {
        return EDITOR_NESTS_CONTAINERS && container.level + 1 + shape.containerDepth <= LANDING_LIMITS.maxNesting;
    }

    return NESTABLE_BLOCK_TYPES.includes(shape.type);
}

/** Inserta sin comprobar nada: el bloque entra en el hueco `target.index`. */
function insertRaw(blocks: LandingBlockDraft[], target: DropTarget, block: LandingBlockDraft): LandingBlockDraft[] {
    if (target.kind === 'top') {
        return [...blocks.slice(0, target.index), block, ...blocks.slice(target.index)];
    }

    if (!isColumnChild(block)) {
        return blocks;
    }

    return updateColumn(blocks, target.columnsId, target.column, (children) => [
        ...children.slice(0, target.index),
        block,
        ...children.slice(target.index),
    ]);
}

/**
 * Agrega un bloque NUEVO en el hueco: respeta el hueco y los niveles (`canInsertAt`), el tope de bloques por landing y el de la
 * columna. Si no cabe, devuelve la lista tal cual.
 */
export function insertBlockAt(blocks: LandingBlockDraft[], target: DropTarget, block: LandingBlockDraft): LandingBlockDraft[] {
    const shape = shapeOf(block);
    const length = listLength(blocks, target);
    const total = blocks.reduce((sum, item) => sum + countBlocks(item), 0);

    if (
        !canInsertAt(blocks, target, shape) ||
        total + shape.count > LANDING_LIMITS.blocks ||
        (target.kind === 'column' && (length ?? LANDING_LIMITS.columnBlocks) >= LANDING_LIMITS.columnBlocks)
    ) {
        return blocks;
    }

    return insertRaw(blocks, target, block);
}

/** `true` si el bloque está en la lista a la que apunta el destino (mover dentro de la misma lista cambia los índices). */
function isSameList(location: NonNullable<ReturnType<typeof locateBlock>>, target: DropTarget): boolean {
    if (target.kind === 'top') {
        return location.parent === null;
    }

    return location.parent?.id === target.columnsId && location.column === target.column;
}

/**
 * `true` si el bloque puede ir a ese destino: no es el encabezado ni el pie, el destino no es él mismo ni algo que lleva dentro, cabe
 * (hueco, columna llena, niveles) y de verdad cambia de lugar (soltarlo donde ya está no cuenta).
 */
export function canMoveBlock(blocks: LandingBlockDraft[], blockId: string, target: DropTarget): boolean {
    const location = locateBlock(blocks, blockId);

    if (location === null || isChromeBlock(location.block)) {
        return false;
    }

    const sameList = isSameList(location, target);

    // Soltarlo justo antes o justo después de sí mismo lo deja donde está.
    if (sameList && (target.index === location.index || target.index === location.index + 1)) {
        return false;
    }

    if (target.kind === 'column') {
        // Un contenedor no entra en sí mismo ni en uno de los que lleva dentro.
        if (location.block.type === 'columns' && locateBlock([location.block], target.columnsId) !== null) {
            return false;
        }

        const length = listLength(blocks, target);

        if (!sameList && (length === null || length >= LANDING_LIMITS.columnBlocks)) {
            return false;
        }
    }

    return canInsertAt(blocks, target, shapeOf(location.block));
}

/** Mueve el bloque (con todo lo que lleva dentro) al destino. Si no puede, devuelve la lista tal cual. */
export function moveBlockTo(blocks: LandingBlockDraft[], blockId: string, target: DropTarget): LandingBlockDraft[] {
    const location = locateBlock(blocks, blockId);

    if (location === null || !canMoveBlock(blocks, blockId, target)) {
        return blocks;
    }

    // Al quitar el bloque, los huecos que venían después de él en su misma lista suben una posición.
    const index = isSameList(location, target) && location.index < target.index ? target.index - 1 : target.index;
    const without = location.parent === null ? blocks.filter((block) => block.id !== blockId) : removeFromColumn(blocks, blockId);

    return insertRaw(without, { ...target, index }, location.block);
}

/**
 * Todos los destinos a los que puede ir el bloque, en el orden en que aparecen en la página (lo que recorre el teclado al mover): los
 * huecos de nivel superior y, tras cada contenedor, los de sus columnas.
 */
export function dropTargets(blocks: LandingBlockDraft[], blockId: string): DropTarget[] {
    const found: DropTarget[] = [];

    const visit = (list: readonly LandingBlockDraft[], make: (index: number) => DropTarget): void => {
        for (let index = 0; index <= list.length; index++) {
            found.push(make(index));

            const item = list[index];

            if (item?.type === 'columns' && item.id !== blockId) {
                item.columns.forEach((column, columnIndex) =>
                    visit(column.blocks, (position) => ({
                        kind: 'column',
                        columnsId: item.id,
                        column: columnIndex,
                        index: position,
                    })),
                );
            }
        }
    };

    visit(blocks, (index) => ({ kind: 'top', index }));

    return found.filter((target) => canMoveBlock(blocks, blockId, target));
}

/** Dónde queda un bloque movido a ese destino, para anunciarlo: columna (desde 1, o `null` en el nivel superior), posición y total. */
export interface TargetPlace {
    column: number | null;
    position: number;
    total: number;
}

export function targetPlace(blocks: LandingBlockDraft[], blockId: string, target: DropTarget): TargetPlace {
    const location = locateBlock(blocks, blockId);
    const length = listLength(blocks, target) ?? 0;
    const sameList = location !== null && isSameList(location, target);
    const index = sameList && location.index < target.index ? target.index - 1 : target.index;

    return {
        column: target.kind === 'column' ? target.column + 1 : null,
        position: index + 1,
        total: sameList ? length : length + 1,
    };
}
