import {
    addToColumn,
    allBlocks,
    canNestContainer,
    COLUMN_STRUCTURES,
    createContainer,
    duplicateInColumn,
    errorPathOf,
    idAtPath,
    insertIndexAfter,
    LANDING_LIMITS,
    layerRows,
    locateBlock,
    pathOf,
    removeFromColumn,
    replaceBlock,
} from '@/lib/landing-blocks';
import type { ColumnChild, DraftColumnsBlock, LandingBlockDraft, LandingBlockType } from '@/types/landing';

function box(id: string, columns: ColumnChild[][]): DraftColumnsBlock {
    return {
        id,
        type: 'columns',
        ratio: '50-50',
        valign: 'start',
        gap: 'md',
        columns: columns.map((blocks, index) => ({ id: `${id}-c${index}`, blocks })),
    };
}

const spacer = (id: string): ColumnChild => ({ id, type: 'spacer', size: 'md' });

/** Un contenedor dentro de la segunda columna de otro: «outer» > «inner» > espaciador «deep». */
function nested(): LandingBlockDraft[] {
    return [{ id: 'top', type: 'spacer', size: 'md' }, box('outer', [[spacer('a')], [box('inner', [[spacer('deep')], []])]])];
}

describe('nested containers (plan 038, F1)', () => {
    it('CA-038-4: finds a block at any depth, with its level, its steps and the path of the server errors', () => {
        const blocks = nested();

        expect(locateBlock(blocks, 'deep')).toMatchObject({ parent: { id: 'inner' }, column: 0, index: 0, level: 2, top: 1 });
        expect(locateBlock(blocks, 'inner')).toMatchObject({ parent: { id: 'outer' }, column: 1, index: 0, level: 1 });
        expect(errorPathOf(blocks, 'deep')).toBe('blocks.1.columns.1.blocks.0.columns.0.blocks.0');
        expect(pathOf(blocks, 'deep')).toEqual({ top: 1, column: 1, index: 0, deeper: [{ column: 0, index: 0 }] });
        expect(allBlocks(blocks).map((block) => block.id)).toEqual(['top', 'outer', 'a', 'inner', 'deep']);
    });

    it('CA-038-4: the selection follows the PLACE of a deep block when the server renames the ids', () => {
        const server: LandingBlockDraft[] = [
            { id: 'x', type: 'spacer', size: 'md' },
            box('o2', [[spacer('a2')], [box('i2', [[spacer('d2')], []])]]),
        ];

        expect(idAtPath(server, pathOf(nested(), 'deep'))).toBe('d2');
        expect(idAtPath(server, pathOf(nested(), 'inner'))).toBe('i2');
    });

    it('CA-038-4: adds, duplicates, replaces and removes inside a nested container without touching the rest', () => {
        const blocks = nested();
        const added = addToColumn(blocks, 'inner', 1, spacer('new'));
        const copied = duplicateInColumn(added, 'deep');
        const changed = replaceBlock(copied, { id: 'deep', type: 'spacer', size: 'lg' });
        const removed = removeFromColumn(changed, 'new');

        expect(allBlocks(added).map((block) => block.id)).toEqual(['top', 'outer', 'a', 'inner', 'deep', 'new']);
        expect(allBlocks(copied)).toHaveLength(7);
        expect(locateBlock(changed, 'deep')?.block).toMatchObject({ size: 'lg' });
        expect(locateBlock(removed, 'new')).toBeNull();
        // Lo que no se tocó conserva su identidad.
        expect(removed[0]).toBe(blocks[0]);
    });

    it('CA-038-4: a container fits inside another only until the fourth level', () => {
        const blocks: LandingBlockDraft[] = [box('l1', [[box('l2', [[box('l3', [[box('l4', [[]])]])]])]])];

        expect(LANDING_LIMITS.maxNesting).toBe(4);
        expect(canNestContainer(blocks, 'l1')).toBe(true);
        expect(canNestContainer(blocks, 'l3')).toBe(true);
        // «l4» ya es el cuarto nivel: dentro de él no cabe otro contenedor.
        expect(canNestContainer(blocks, 'l4')).toBe(false);
        expect(canNestContainer(blocks, 'nope')).toBe(false);
    });

    it('CA-038-3: every structure creates a container with that many EMPTY columns and its ratio', () => {
        expect(COLUMN_STRUCTURES.map((structure) => [structure.id, structure.columns, structure.ratio])).toEqual([
            ['one', 1, '50-50'],
            ['two', 2, '50-50'],
            ['three', 3, '50-50'],
            ['four', 4, '50-50'],
            ['thirty_seventy', 2, '33-67'],
            ['seventy_thirty', 2, '67-33'],
        ]);

        for (const structure of COLUMN_STRUCTURES) {
            const created = createContainer(structure);

            expect(created.columns).toHaveLength(structure.columns);
            expect(created.columns.every((column) => column.blocks.length === 0)).toBe(true);
            expect(created.ratio).toBe(structure.ratio);
        }

        // Dos contenedores nuevos nunca comparten ids.
        const [one, two] = COLUMN_STRUCTURES.filter((structure) => structure.id === 'two').concat(COLUMN_STRUCTURES.filter((structure) => structure.id === 'two')).map((structure) => createContainer(structure));

        expect(one?.id).not.toBe(two?.id);
        expect(one?.columns[0]?.id).not.toBe(two?.columns[0]?.id);
    });

    it('CA-038-5: a container is inserted below a block or at the end, always between the fixed header and footer', () => {
        const blocks: Array<{ id: string; type: LandingBlockType }> = [
            { id: 'h', type: 'site_header' },
            { id: 'a', type: 'spacer' },
            { id: 'b', type: 'spacer' },
            { id: 'f', type: 'site_footer' },
        ];

        expect(insertIndexAfter(blocks, null)).toBe(3);
        expect(insertIndexAfter(blocks, 1)).toBe(2);
        expect(insertIndexAfter(blocks, 2)).toBe(3);
        // Debajo del encabezado fijo (0) o del pie (3): nunca antes del encabezado ni después del pie.
        expect(insertIndexAfter(blocks, 0)).toBe(1);
        expect(insertIndexAfter(blocks, 3)).toBe(3);
        const alone: Array<{ id: string; type: LandingBlockType }> = [{ id: 'a', type: 'spacer' }];

        expect(insertIndexAfter(alone, null)).toBe(1);
    });

    it('CA-038-4: the layers list shows the tree in order with the depth of each block', () => {
        const rows = layerRows(nested());

        expect(rows.map((row) => [row.block.id, row.depth])).toEqual([
            ['top', 0],
            ['outer', 0],
            ['a', 1],
            ['inner', 1],
            ['deep', 2],
        ]);
    });
});
