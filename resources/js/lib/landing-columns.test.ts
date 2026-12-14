import {
    addToColumn,
    allBlocks,
    blocksToMove,
    canAddBlock,
    canAddToColumn,
    cloneBlock,
    createBlock,
    duplicateInColumn,
    errorPathOf,
    idAtPath,
    LANDING_LIMITS,
    locateBlock,
    moveInColumn,
    NESTABLE_BLOCK_TYPES,
    nestableTypesFor,
    pathOf,
    removeFromColumn,
    replaceBlock,
    resizeColumns,
    typesAtLimit,
} from '@/lib/landing-blocks';
import { resolveDraftBlock } from '@/lib/landing-draft';
import type { DraftColumnsBlock, LandingBlockDraft, LandingPreviewData, NestableBlockDraft } from '@/types/landing';

const preview: LandingPreviewData = {
    event: {
        name: 'Congreso',
        description: null,
        startsAt: '2027-03-10T15:00:00Z',
        endsAt: '2027-03-12T23:00:00Z',
        timezone: 'America/Mexico_City',
        timeFormat: '12h',
        venueName: null,
        city: null,
    },
    calls: [],
    tracks: [],
};

function text(id: string, html = ''): NestableBlockDraft {
    return { id, type: 'rich_text', html: { es: html, en: '' }, width: 'wide' };
}

function container(id: string, columns: NestableBlockDraft[][]): DraftColumnsBlock {
    return {
        id,
        type: 'columns',
        ratio: '50-50',
        valign: 'start',
        gap: 'md',
        layout: 'grid',
        justify: 'start',
        columns: columns.map((blocks, index) => ({ id: `${id}-c${index}`, blocks })),
    };
}

const spacer: LandingBlockDraft = { id: 's', type: 'spacer', size: 'md' };

describe('columns container: draft', () => {
    it('CA-033-33: a new container starts with two EMPTY columns (holes to fill)', () => {
        const block = createBlock('columns', ['es']);

        expect(block).toMatchObject({ type: 'columns', ratio: '50-50', valign: 'start', gap: 'md' });
        expect(block.type === 'columns' ? block.columns.map((column) => column.blocks) : null).toEqual([[], []]);
    });

    it('CA-033-33: the whitelist of what fits in a column leaves out the cover, the header, the footer and another container', () => {
        expect(NESTABLE_BLOCK_TYPES).toContain('rich_text');
        expect(NESTABLE_BLOCK_TYPES).toContain('category');

        for (const type of ['hero', 'call_hero', 'site_header', 'site_footer', 'columns'] as const) {
            expect(NESTABLE_BLOCK_TYPES).not.toContain(type);
        }

        expect(nestableTypesFor('event')).not.toContain('call_axes');
        expect(nestableTypesFor('call')).toContain('call_axes');
        expect(nestableTypesFor('call')).not.toContain('call_hero');
    });

    it('CA-033-35: finds a block inside a column and tells where it is, by place and for the server errors', () => {
        const blocks: LandingBlockDraft[] = [spacer, container('k', [[text('a')], [text('b'), text('c')]])];

        expect(locateBlock(blocks, 'c')).toMatchObject({ parent: { id: 'k' }, column: 1, index: 1, siblings: 2 });
        expect(locateBlock(blocks, 's')).toMatchObject({ parent: null, index: 0 });
        expect(locateBlock(blocks, 'nope')).toBeNull();
        expect(pathOf(blocks, 'c')).toEqual({ top: 1, column: 1, index: 1 });
        expect(errorPathOf(blocks, 'c')).toBe('blocks.1.columns.1.blocks.1');
        expect(errorPathOf(blocks, 's')).toBe('blocks.0');
        // La selección sigue al LUGAR: con ids nuevos del servidor, el mismo lugar es otro id.
        const server: LandingBlockDraft[] = [spacer, container('k2', [[text('a2')], [text('b2'), text('c2')]])];

        expect(idAtPath(server, pathOf(blocks, 'c'))).toBe('c2');
        expect(idAtPath(server, null)).toBeNull();
    });

    it('CA-033-35: adds, moves, duplicates and removes blocks inside a column without touching the rest', () => {
        const blocks: LandingBlockDraft[] = [spacer, container('k', [[text('a')], []])];

        const added = addToColumn(blocks, 'k', 0, text('b'));
        const moved = moveInColumn(added, 'a', 1);
        const copied = duplicateInColumn(moved, 'a');
        const removed = removeFromColumn(copied, 'b');

        const idsOf = (list: LandingBlockDraft[]): string[] => {
            const box = list[1];

            return box?.type === 'columns' ? (box.columns[0]?.blocks.map((block) => block.id) ?? []) : [];
        };

        expect(idsOf(added)).toEqual(['a', 'b']);
        expect(idsOf(moved)).toEqual(['b', 'a']);
        // La copia queda debajo del original y con id propio.
        expect(idsOf(copied)).toHaveLength(3);
        expect(idsOf(copied)[1]).toBe('a');
        expect(idsOf(copied)[2]).not.toBe('a');
        expect(idsOf(removed)).toHaveLength(2);
        expect(removed[0]).toBe(spacer);
        // En los extremos moverse no hace nada.
        expect(moveInColumn(added, 'a', -1)).toBe(added);
        expect(moveInColumn(added, 'b', 1)).toBe(added);
        // Un bloque de nivel superior no se mueve con las funciones de columna.
        expect(moveInColumn(added, 's', 1)).toBe(added);
        expect(removeFromColumn(added, 's')).toBe(added);
    });

    it('CA-033-35: editing a nested block replaces it in place', () => {
        const blocks: LandingBlockDraft[] = [container('k', [[text('a', 'antes')], []])];
        const next = replaceBlock(blocks, text('a', 'después'));
        const box = next[0];

        expect(box?.type === 'columns' ? box.columns[0]?.blocks[0] : null).toMatchObject({ html: { es: 'después' } });
    });

    it('CA-033-37: the blocks inside the columns count against the landing limit and the limit of each column', () => {
        const full = container('k', [Array.from({ length: LANDING_LIMITS.columnBlocks }, (_, index) => text(`t${index}`)), []]);

        expect(allBlocks([spacer, full])).toHaveLength(2 + LANDING_LIMITS.columnBlocks);
        expect(canAddToColumn([full], 'k', 0)).toBe(false);
        expect(canAddToColumn([full], 'k', 1)).toBe(true);
        expect(canAddToColumn([full], 'k', 7)).toBe(false);
        expect(canAddToColumn([full], 'nope', 0)).toBe(false);

        const crowded: LandingBlockDraft[] = [
            ...Array.from({ length: LANDING_LIMITS.blocks - 2 }, (_, index) => ({ ...spacer, id: `x${index}` })),
            container('k', [[], []]),
        ];

        expect(canAddBlock(crowded)).toBe(true);
        expect(canAddToColumn([...crowded, spacer], 'k', 0)).toBe(false);
    });

    it('CA-033-37: a category inside a column counts against the 12 categories of the landing', () => {
        const category = (id: string): NestableBlockDraft => ({
            id,
            type: 'category',
            submissionTypeId: 'c',
            title: { es: '' },
            body: { es: '' },
            tone: 'light',
            align: 'start',
            showCalls: 'show',
            showButton: 'show',
        });
        const six = (prefix: string): NestableBlockDraft[] => Array.from({ length: 6 }, (_, index) => category(`${prefix}${index}`));

        expect(typesAtLimit([container('k', [six('a'), six('b')])])).toEqual(['category']);
        expect(typesAtLimit([container('k', [six('a'), []])])).toEqual([]);
    });

    it('CA-033-35: a copy of a container renews the ids of its columns and of every block inside', () => {
        const original = container('k', [[text('a')], [text('b')]]);
        const copy = cloneBlock(original);
        const ids = (box: DraftColumnsBlock): string[] => [
            box.id,
            ...box.columns.flatMap((column) => [column.id, ...column.blocks.map((block) => block.id)]),
        ];

        expect(ids(copy)).toHaveLength(ids(original).length);
        expect(ids(copy).filter((id) => ids(original).includes(id))).toEqual([]);
    });

    it('CA-033-41: more columns are born empty; fewer move the blocks to the end of the last kept column, never deleting them', () => {
        const box = container('k', [[text('a')], [text('b')], [text('c'), text('d')]]);

        const wider = resizeColumns(box, 4);
        const narrower = resizeColumns(box, 2);
        const one = resizeColumns(box, 1);

        expect(wider?.columns).toHaveLength(4);
        expect(wider?.columns[3]?.blocks).toEqual([]);
        expect(narrower?.columns.map((column) => column.blocks.map((block) => block.id))).toEqual([['a'], ['b', 'c', 'd']]);
        expect(one?.columns.map((column) => column.blocks.map((block) => block.id))).toEqual([['a', 'b', 'c', 'd']]);
        expect(blocksToMove(box, 2)).toBe(2);
        expect(blocksToMove(box, 3)).toBe(0);
        // El mismo número, el mismo bloque; fuera de 1 a 4, nada.
        expect(resizeColumns(box, 3)).toBe(box);
        expect(resizeColumns(box, 0)).toBeNull();
        expect(resizeColumns(box, 5)).toBeNull();
    });

    it('CA-033-41: lowering the columns is refused when the blocks would not fit in the last column (nothing is lost)', () => {
        const six = (prefix: string): NestableBlockDraft[] =>
            Array.from({ length: LANDING_LIMITS.columnBlocks }, (_, index) => text(`${prefix}${index}`));
        const box = container('k', [six('a'), six('b')]);

        expect(resizeColumns(box, 1)).toBeNull();
        expect(box.columns.flatMap((column) => column.blocks)).toHaveLength(12);
    });

    it('CA-033-39: the canvas resolves every block of every column like a top-level block, in the chosen language', () => {
        const box = container('k', [[text('a', 'Hola'), { id: 'sp', type: 'spacer', size: 'lg' }], [], [text('c', 'Tres')]]);
        const resolved = resolveDraftBlock(box, 'es', 'es', preview);

        expect(resolved.type).toBe('columns');

        if (resolved.type === 'columns') {
            expect(resolved.columns).toHaveLength(3);
            expect(resolved.columns[0]?.blocks.map((block) => block.type)).toEqual(['rich_text', 'spacer']);
            expect(resolved.columns[1]?.blocks).toEqual([]);
            expect(resolved.columns[2]?.blocks[0]).toMatchObject({ type: 'rich_text', html: 'Tres' });
            expect(resolved).toMatchObject({ ratio: '50-50', valign: 'start', gap: 'md' });
        }
    });
});
