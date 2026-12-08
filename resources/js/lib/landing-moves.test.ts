import { LANDING_LIMITS, locateBlock } from '@/lib/landing-blocks';
import {
    canInsertAt,
    canMoveBlock,
    containerDepth,
    dropTargets,
    insertBlockAt,
    moveBlockTo,
    sameTarget,
    shapeOfContainer,
    shapeOfType,
    targetPlace,
} from '@/lib/landing-moves';
import type { ColumnChild, DraftColumnsBlock, LandingBlockDraft } from '@/types/landing';

function box(id: string, columns: ColumnChild[][]): DraftColumnsBlock {
    return {
        id,
        type: 'columns',
        ratio: '50-50',
        valign: 'start',
        gap: 'md',
        columns: columns.map((blocks, index) => ({
            id: `${id}-c${index}`,
            blocks,
        })),
    };
}

const spacer = (id: string): ColumnChild => ({
    id,
    type: 'spacer',
    size: 'md',
});
const ids = (blocks: readonly LandingBlockDraft[]): string[] => blocks.map((block) => block.id);

/** Página: header, a, caja «k» con [x, y] y [z], b, footer. */
function page(): LandingBlockDraft[] {
    const header: LandingBlockDraft = {
        id: 'hd',
        type: 'site_header',
        brand: { es: '' },
        tagline: { es: '' },
        url: '',
        logo: 'show',
        style: 'light',
        links: [],
        ctaLabel: { es: '' },
        ctaUrl: '',
        callsMode: 'all',
        calls: [],
    };
    const footer: LandingBlockDraft = {
        id: 'ft',
        type: 'site_footer',
        title: { es: '' },
        text: { es: '' },
        links: [],
        ctaLabel: { es: '' },
        ctaUrl: '',
        copyright: { es: '' },
    };

    return [header, spacer('a'), box('k', [[spacer('x'), spacer('y')], [spacer('z')]]), spacer('b'), footer];
}

describe('moving blocks (plan 038, F3)', () => {
    it('CA-038-7: moves a top-level block to another gap of the page, between the fixed header and footer', () => {
        const moved = moveBlockTo(page(), 'b', { kind: 'top', index: 1 });

        expect(ids(moved)).toEqual(['hd', 'b', 'a', 'k', 'ft']);
    });

    it('CA-038-7: a gap after the block shifts down by one once the block is taken out (moving forward in the same list)', () => {
        const moved = moveBlockTo(page(), 'a', { kind: 'top', index: 4 });

        expect(ids(moved)).toEqual(['hd', 'k', 'b', 'a', 'ft']);
    });

    it('CA-038-7: moves a top-level block into a column and a column block out to the page', () => {
        const inside = moveBlockTo(page(), 'a', {
            kind: 'column',
            columnsId: 'k',
            column: 1,
            index: 0,
        });
        const container = locateBlock(inside, 'k')?.block;

        expect(ids(inside)).toEqual(['hd', 'k', 'b', 'ft']);
        expect(container?.type === 'columns' ? ids(container.columns[1]?.blocks ?? []) : []).toEqual(['a', 'z']);

        const outside = moveBlockTo(page(), 'y', { kind: 'top', index: 4 });

        expect(ids(outside)).toEqual(['hd', 'a', 'k', 'b', 'y', 'ft']);
        expect(locateBlock(outside, 'y')?.parent).toBeNull();
    });

    it('CA-038-7: reorders inside a column and between two columns', () => {
        const reordered = moveBlockTo(page(), 'x', {
            kind: 'column',
            columnsId: 'k',
            column: 0,
            index: 2,
        });
        const first = locateBlock(reordered, 'k')?.block;

        expect(first?.type === 'columns' ? ids(first.columns[0]?.blocks ?? []) : []).toEqual(['y', 'x']);

        const across = moveBlockTo(page(), 'x', {
            kind: 'column',
            columnsId: 'k',
            column: 1,
            index: 1,
        });
        const second = locateBlock(across, 'k')?.block;

        expect(second?.type === 'columns' ? ids(second.columns.map((column) => column.blocks).flat()) : []).toEqual(['y', 'z', 'x']);
    });

    it('CA-038-7: dropping a block where it already is does nothing', () => {
        const blocks = page();

        expect(canMoveBlock(blocks, 'a', { kind: 'top', index: 1 })).toBe(false);
        expect(canMoveBlock(blocks, 'a', { kind: 'top', index: 2 })).toBe(false);
        expect(moveBlockTo(blocks, 'a', { kind: 'top', index: 2 })).toBe(blocks);
    });

    it('CA-038-7: the fixed header and footer neither move nor accept anything above the header or below the footer', () => {
        const blocks = page();

        expect(canMoveBlock(blocks, 'hd', { kind: 'top', index: 3 })).toBe(false);
        expect(canMoveBlock(blocks, 'ft', { kind: 'top', index: 1 })).toBe(false);
        expect(canMoveBlock(blocks, 'a', { kind: 'top', index: 0 })).toBe(false);
        expect(canMoveBlock(blocks, 'a', { kind: 'top', index: 5 })).toBe(false);
    });

    it('CA-038-7: a container cannot go inside itself or inside one of the containers it carries', () => {
        const blocks: LandingBlockDraft[] = [box('outer', [[box('inner', [[spacer('deep')]])]])];

        expect(
            canMoveBlock(blocks, 'outer', {
                kind: 'column',
                columnsId: 'outer',
                column: 0,
                index: 0,
            }),
        ).toBe(false);
        expect(
            canMoveBlock(blocks, 'outer', {
                kind: 'column',
                columnsId: 'inner',
                column: 0,
                index: 0,
            }),
        ).toBe(false);
        expect(
            canMoveBlock(blocks, 'inner', {
                kind: 'column',
                columnsId: 'inner',
                column: 0,
                index: 0,
            }),
        ).toBe(false);
    });

    it('CA-038-4: a container does not pass the nesting depth when moved (counting what it carries)', () => {
        // Cuatro contenedores anidados en «d1» (profundidad máxima) y otro suelto con un contenedor dentro.
        const chain = box('d1', [[box('d2', [[box('d3', [[box('d4', [[]])]])]])]]);
        const pair = box('p1', [[box('p2', [[]])]]);
        const blocks: LandingBlockDraft[] = [chain, pair, box('lone', [[]])];

        expect(containerDepth(chain)).toBe(LANDING_LIMITS.maxNesting);
        // Un contenedor suelto cabe dentro del de nivel 3 (queda en 4), pero no dentro del de nivel 4.
        expect(
            canMoveBlock(blocks, 'lone', {
                kind: 'column',
                columnsId: 'd3',
                column: 0,
                index: 1,
            }),
        ).toBe(true);
        expect(
            canMoveBlock(blocks, 'lone', {
                kind: 'column',
                columnsId: 'd4',
                column: 0,
                index: 0,
            }),
        ).toBe(false);
        // Un contenedor con otro dentro (profundidad 2) solo cabe hasta el nivel 2.
        expect(
            canMoveBlock(blocks, 'p1', {
                kind: 'column',
                columnsId: 'd2',
                column: 0,
                index: 1,
            }),
        ).toBe(true);
        expect(
            canMoveBlock(blocks, 'p1', {
                kind: 'column',
                columnsId: 'd3',
                column: 0,
                index: 1,
            }),
        ).toBe(false);
    });

    it('CA-038-4: a full column rejects a block from another column but still lets its own blocks reorder', () => {
        const full = Array.from({ length: LANDING_LIMITS.columnBlocks }, (_, position) => spacer(`f${position}`));
        const blocks: LandingBlockDraft[] = [spacer('out'), box('k', [full, []])];

        expect(
            canMoveBlock(blocks, 'out', {
                kind: 'column',
                columnsId: 'k',
                column: 0,
                index: 0,
            }),
        ).toBe(false);
        expect(
            canMoveBlock(blocks, 'f0', {
                kind: 'column',
                columnsId: 'k',
                column: 0,
                index: 3,
            }),
        ).toBe(true);
        expect(
            canMoveBlock(blocks, 'f0', {
                kind: 'column',
                columnsId: 'k',
                column: 1,
                index: 0,
            }),
        ).toBe(true);
    });

    it('CA-038-7: a block that does not fit inside a column (the hero) is refused there', () => {
        const hero: LandingBlockDraft = {
            id: 'h',
            type: 'hero',
            title: { es: '' },
            subtitle: { es: '' },
            image: null,
            imageAlt: { es: '' },
            buttonLabel: { es: '' },
            buttonUrl: '',
            tone: 'light',
            align: 'start',
        };
        const blocks: LandingBlockDraft[] = [hero, box('k', [[]])];

        expect(
            canMoveBlock(blocks, 'h', {
                kind: 'column',
                columnsId: 'k',
                column: 0,
                index: 0,
            }),
        ).toBe(false);
    });

    it('CA-038-7: lists every valid destination in page order, without the block’s own gaps or the fixed ends', () => {
        const targets = dropTargets(page(), 'a');

        expect(targets).toEqual([
            { kind: 'column', columnsId: 'k', column: 0, index: 0 },
            { kind: 'column', columnsId: 'k', column: 0, index: 1 },
            { kind: 'column', columnsId: 'k', column: 0, index: 2 },
            { kind: 'column', columnsId: 'k', column: 1, index: 0 },
            { kind: 'column', columnsId: 'k', column: 1, index: 1 },
            { kind: 'top', index: 3 },
            { kind: 'top', index: 4 },
        ]);
    });

    it('CA-038-7: the keyboard path and the drop path give the same result', () => {
        const blocks = page();
        const target = dropTargets(blocks, 'b')[0];

        expect(target).toBeDefined();
        expect(target === undefined ? blocks : moveBlockTo(blocks, 'b', target)).toEqual(
            moveBlockTo(blocks, 'b', { kind: 'top', index: 1 }),
        );
    });

    it('CA-038-7: describes where a moved block lands (column, position and total)', () => {
        expect(
            targetPlace(page(), 'a', {
                kind: 'column',
                columnsId: 'k',
                column: 1,
                index: 1,
            }),
        ).toEqual({ column: 2, position: 2, total: 2 });
        expect(targetPlace(page(), 'b', { kind: 'top', index: 1 })).toEqual({
            column: null,
            position: 2,
            total: 5,
        });
    });
});

describe('inserting new blocks (plan 038, F3)', () => {
    it('CA-038-7: a new widget dropped on a gap or in a column goes there; a new container respects the depth', () => {
        const blocks = page();

        expect(ids(insertBlockAt(blocks, { kind: 'top', index: 1 }, spacer('n')))).toEqual(['hd', 'n', 'a', 'k', 'b', 'ft']);

        const inColumn = insertBlockAt(blocks, { kind: 'column', columnsId: 'k', column: 1, index: 0 }, spacer('n'));

        expect(locateBlock(inColumn, 'n')?.parent?.id).toBe('k');
        expect(canInsertAt(blocks, { kind: 'column', columnsId: 'k', column: 0, index: 0 }, shapeOfContainer())).toBe(true);
    });

    it('CA-038-16: a new block does not pass the limit of blocks per landing or of the column', () => {
        const crowded: LandingBlockDraft[] = Array.from({ length: LANDING_LIMITS.blocks }, (_, position) => spacer(`s${position}`));
        const full: LandingBlockDraft[] = [
            box('k', [Array.from({ length: LANDING_LIMITS.columnBlocks }, (_, position) => spacer(`f${position}`))]),
        ];

        expect(insertBlockAt(crowded, { kind: 'top', index: 0 }, spacer('n'))).toBe(crowded);
        expect(insertBlockAt(full, { kind: 'column', columnsId: 'k', column: 0, index: 0 }, spacer('n'))).toBe(full);
    });

    it('CA-038-7: only what is nestable fits in a column; nothing but the fixed ends is refused on the page', () => {
        const blocks = page();

        expect(canInsertAt(blocks, { kind: 'column', columnsId: 'k', column: 0, index: 0 }, shapeOfType('hero'))).toBe(false);
        expect(canInsertAt(blocks, { kind: 'column', columnsId: 'k', column: 0, index: 0 }, shapeOfType('button'))).toBe(true);
        expect(canInsertAt(blocks, { kind: 'top', index: 1 }, shapeOfType('hero'))).toBe(true);
        expect(canInsertAt(blocks, { kind: 'top', index: 1 }, shapeOfType('site_header'))).toBe(false);
        expect(canInsertAt(blocks, { kind: 'column', columnsId: 'nope', column: 0, index: 0 }, shapeOfType('button'))).toBe(false);
    });

    it('CA-038-7: two targets are the same only when they point at the same gap', () => {
        expect(sameTarget({ kind: 'top', index: 1 }, { kind: 'top', index: 1 })).toBe(true);
        expect(sameTarget({ kind: 'top', index: 1 }, { kind: 'top', index: 2 })).toBe(false);
        expect(sameTarget({ kind: 'top', index: 1 }, { kind: 'column', columnsId: 'k', column: 0, index: 1 })).toBe(false);
        expect(sameTarget(null, null)).toBe(true);
        expect(sameTarget(null, { kind: 'top', index: 0 })).toBe(false);
    });
});
