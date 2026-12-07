import type {
    CallLandingBlockType,
    DraftColumn,
    DraftColumnsBlock,
    DraftFaqItem,
    DraftSiteLink,
    DraftStepItem,
    DraftTextItem,
    HtmlTextOptions,
    LandingBlockDraft,
    LandingBlockType,
    LocalizedText,
    NestableBlockDraft,
} from '@/types/landing';

/** Tipos que ofrece la biblioteca, en el orden en que se muestran (DA-3). */
export const BLOCK_TYPES: readonly LandingBlockType[] = [
    'hero',
    'rich_text',
    'html_text',
    'event_info',
    'calls',
    'tracks',
    'category',
    'sponsors',
    'faq',
    'image_gallery',
    'columns',
    'spacer',
];

/**
 * Encabezado y pie del sitio (plan 033, DA-10): bloques fijos de la landing del evento. No están en la biblioteca, no se
 * mueven, duplican ni quitan: el encabezado va siempre arriba y el pie siempre abajo.
 */
export const CHROME_BLOCK_TYPES: readonly LandingBlockType[] = ['site_header', 'site_footer'];

export function isChromeBlock(block: { type: LandingBlockType }): boolean {
    return CHROME_BLOCK_TYPES.includes(block.type);
}

/** Cuántos bloques fijos hay arriba (0 o 1) y abajo (0 o 1): lo que queda en medio es lo que el organizador ordena. */
export function chromeBounds(blocks: { type: LandingBlockType }[]): {
    top: number;
    bottom: number;
} {
    return {
        top: blocks[0]?.type === 'site_header' ? 1 : 0,
        bottom: blocks[blocks.length - 1]?.type === 'site_footer' ? 1 : 0,
    };
}

/** Secciones propias de la landing de una convocatoria (plan 033), en el orden de su plantilla. */
export const CALL_BLOCK_TYPES: readonly CallLandingBlockType[] = [
    'call_hero',
    'call_dates',
    'call_axes',
    'call_requirements',
    'call_steps',
    'call_promos',
];

/** Los tipos que ofrece la biblioteca según el editor: el del evento, o el de una convocatoria (que suma sus secciones). */
export function blockTypesFor(kind: 'event' | 'call'): readonly LandingBlockType[] {
    return kind === 'call' ? [...CALL_BLOCK_TYPES, ...BLOCK_TYPES] : BLOCK_TYPES;
}

/**
 * Lo que cabe dentro de una columna de «Dos columnas» (plan 033, DA-12): LA lista blanca, copia de
 * `LandingBlockType::isNestable()` (una prueba vigila que coincidan). No entran la portada, el encabezado, el pie ni otro
 * «Dos columnas».
 */
export const NESTABLE_BLOCK_TYPES: readonly LandingBlockType[] = [
    'rich_text',
    'html_text',
    'event_info',
    'calls',
    'tracks',
    'category',
    'sponsors',
    'faq',
    'image_gallery',
    'spacer',
    'call_dates',
    'call_axes',
    'call_requirements',
    'call_steps',
    'call_promos',
];

/** Los tipos que ofrece la biblioteca al agregar a una columna: los de `NESTABLE_BLOCK_TYPES` que admite este editor. */
export function nestableTypesFor(kind: 'event' | 'call'): readonly LandingBlockType[] {
    return blockTypesFor(kind).filter((type) => NESTABLE_BLOCK_TYPES.includes(type));
}

export function isNestableBlock(block: LandingBlockDraft): block is NestableBlockDraft {
    return NESTABLE_BLOCK_TYPES.includes(block.type);
}

/** Límites de la especificación (DA-14): el servidor los hace cumplir; el editor los respeta para no ofrecer lo imposible. */
export const LANDING_LIMITS = {
    blocks: 30,
    galleryImages: 12,
    faqItems: 20,
    callItems: 12,
    headerLinks: 6,
    footerLinks: 8,
    menuCalls: 20,
    categoryBlocks: 12,
    /** Bloques de patrocinadores por landing y categorías que puede elegir cada uno. */
    sponsorsBlocks: 4,
    sponsorCategories: 50,
    /** Bloques que se apilan en una columna del contenedor «Columnas». */
    columnBlocks: 6,
    /** Columnas del contenedor: de 1 a 4 (dos por defecto). */
    minColumns: 1,
    maxColumns: 4,
    defaultColumns: 2,
} as const;

/** Estilo y ajustes avanzados de un «Editor de texto» nuevo: los valores por defecto del servidor (no cambian el aspecto de la página). */
export const DEFAULT_HTML_TEXT_OPTIONS: HtmlTextOptions = {
    align: 'start',
    size: 'base',
    color: 'text',
    linkColor: 'primary',
    paragraphGap: 'md',
    textColumns: '1',
    columnGap: 'md',
    uppercase: 'off',
    marginTop: '0',
    marginRight: '0',
    marginBottom: '0',
    marginLeft: '0',
    paddingTop: '0',
    paddingRight: '0',
    paddingBottom: '0',
    paddingLeft: '0',
    width: 'default',
    blockAlign: 'start',
    hideMobile: 'off',
    hideTablet: 'off',
    hideDesktop: 'off',
};

let counter = 0;

/** Identificador temporal de un bloque o elemento nuevo; el servidor lo reemplaza al guardar (CA-022-14). */
export function newClientId(): string {
    counter += 1;

    return `new-${counter}`;
}

/** Un texto vacío en cada idioma del evento. */
export function emptyText(locales: string[]): LocalizedText {
    return Object.fromEntries(locales.map((locale) => [locale, '']));
}

export function emptyFaqItem(locales: string[]): DraftFaqItem {
    return {
        key: newClientId(),
        question: emptyText(locales),
        answer: emptyText(locales),
    };
}

export function emptySiteLink(locales: string[]): DraftSiteLink {
    return { key: newClientId(), label: emptyText(locales), url: '' };
}

export function emptyTextItem(locales: string[]): DraftTextItem {
    return { key: newClientId(), text: emptyText(locales) };
}

export function emptyStepItem(locales: string[]): DraftStepItem {
    return {
        key: newClientId(),
        icon: 'doc',
        title: emptyText(locales),
        text: emptyText(locales),
    };
}

/** Una columna vacía: un hueco listo para agregarle bloques. */
export function emptyColumn(): DraftColumn {
    return { id: newClientId(), blocks: [] };
}

/** Bloque nuevo con valores de partida válidos para su tipo. */
export function createBlock(type: LandingBlockType, locales: string[]): LandingBlockDraft {
    const id = newClientId();

    switch (type) {
        case 'hero':
            return {
                id,
                type,
                title: emptyText(locales),
                subtitle: emptyText(locales),
                image: null,
                imageAlt: emptyText(locales),
                buttonLabel: emptyText(locales),
                buttonUrl: '',
                tone: 'light',
                align: 'start',
            };
        case 'rich_text':
            return { id, type, html: emptyText(locales), width: 'narrow' };
        case 'html_text':
            return { id, type, html: emptyText(locales), anchor: '', ...DEFAULT_HTML_TEXT_OPTIONS };
        case 'event_info':
            return { id, type };
        case 'calls':
        case 'tracks':
            return { id, type, title: emptyText(locales) };
        case 'category':
            return {
                id,
                type,
                submissionTypeId: '',
                title: emptyText(locales),
                body: emptyText(locales),
                tone: 'light',
                align: 'start',
                showCalls: 'show',
                showButton: 'show',
            };
        case 'sponsors':
            return {
                id,
                type,
                title: emptyText(locales),
                mode: 'all',
                categories: [],
                showCategoryNames: 'show',
                showUncategorized: 'show',
                tone: 'light',
                align: 'start',
                logoSize: 'md',
            };
        case 'faq':
            return {
                id,
                type,
                title: emptyText(locales),
                items: [emptyFaqItem(locales)],
            };
        case 'image_gallery':
            return { id, type, title: emptyText(locales), images: [] };
        case 'spacer':
            return { id, type, size: 'md' };
        case 'columns':
            // Dos columnas VACÍAS: los bloques se agregan en cada hueco (plan 033, DA-12).
            return {
                id,
                type,
                ratio: '50-50',
                valign: 'start',
                gap: 'md',
                columns: Array.from({ length: LANDING_LIMITS.defaultColumns }, () => emptyColumn()),
            };
        case 'site_header':
            return {
                id,
                type,
                brand: emptyText(locales),
                tagline: emptyText(locales),
                url: '',
                logo: 'show',
                style: 'brand',
                links: [],
                ctaLabel: emptyText(locales),
                ctaUrl: '',
                callsMode: 'all',
                calls: [],
            };
        case 'site_footer':
            return {
                id,
                type,
                title: emptyText(locales),
                text: emptyText(locales),
                links: [],
                ctaLabel: emptyText(locales),
                ctaUrl: '',
                copyright: emptyText(locales),
            };
        case 'call_hero':
            return {
                id,
                type,
                title: emptyText(locales),
                eventLine: emptyText(locales),
                lede: emptyText(locales),
                notice: emptyText(locales),
                image: null,
                imageAlt: emptyText(locales),
            };
        case 'call_dates':
            return {
                id,
                type,
                timezoneLabel: emptyText(locales),
                resultsLabel: emptyText(locales),
                venueName: emptyText(locales),
                venueNote: emptyText(locales),
            };
        case 'call_axes':
            return { id, type, title: emptyText(locales), intro: emptyText(locales) };
        case 'call_requirements':
            return {
                id,
                type,
                title: emptyText(locales),
                intro: emptyText(locales),
                items: [],
                buttonLabel: emptyText(locales),
            };
        case 'call_steps':
            return { id, type, title: emptyText(locales), items: [] };
        case 'call_promos':
            return { id, type, buttonLabel: emptyText(locales) };
    }
}

/** Mueve el bloque de `index` una posición (`-1` sube, `1` baja). Sin efecto en los extremos. */
export function moveBlock(blocks: LandingBlockDraft[], index: number, direction: -1 | 1): LandingBlockDraft[] {
    const target = index + direction;
    const block = blocks[index];
    const other = blocks[target];

    // El encabezado y el pie no se mueven ni se pasan por encima.
    if (block === undefined || other === undefined || isChromeBlock(block) || isChromeBlock(other)) {
        return blocks;
    }

    const next = [...blocks];
    next[index] = other;
    next[target] = block;

    return next;
}

/** Copia profunda de un bloque con identificadores y claves de lista nuevos (también los de los bloques de sus columnas). */
export function cloneBlock<T extends LandingBlockDraft>(block: T): T {
    const copy = structuredClone(block);
    copy.id = newClientId();

    // El ancla es única en la landing: la copia nace sin ella.
    if (copy.type === 'html_text') {
        copy.anchor = '';
    }

    if (copy.type === 'faq') {
        copy.items = copy.items.map((item) => ({ ...item, key: newClientId() }));
    }

    if (copy.type === 'sponsors') {
        copy.categories = copy.categories.map((category) => ({ ...category, key: newClientId() }));
    }

    if (copy.type === 'image_gallery') {
        copy.images = copy.images.map((image) => ({
            ...image,
            key: newClientId(),
        }));
    }

    if (copy.type === 'columns') {
        const renew = (column: DraftColumn): DraftColumn => ({
            id: newClientId(),
            blocks: column.blocks.map((child) => cloneBlock(child)),
        });

        copy.columns = copy.columns.map(renew);
    }

    return copy;
}

/** Copia el bloque justo debajo del original, con identificadores nuevos. */
export function duplicateBlock(blocks: LandingBlockDraft[], index: number): LandingBlockDraft[] {
    const block = blocks[index];

    if (block === undefined) {
        return blocks;
    }

    return [...blocks.slice(0, index + 1), cloneBlock(block), ...blocks.slice(index + 1)];
}

export function removeBlock(blocks: LandingBlockDraft[], index: number): LandingBlockDraft[] {
    return blocks.filter((_, position) => position !== index);
}

/* ---- Bloques dentro de las columnas de «Dos columnas» (plan 033, DA-12): profundidad máxima 1 ---- */

/** Todos los bloques de la lista, los que van dentro de las columnas incluidos (el bloque «Dos columnas» antes que sus hijos). */
export function allBlocks(blocks: LandingBlockDraft[]): LandingBlockDraft[] {
    const all: LandingBlockDraft[] = [];

    for (const block of blocks) {
        all.push(block);

        if (block.type === 'columns') {
            for (const column of block.columns) {
                all.push(...column.blocks);
            }
        }
    }

    return all;
}

/** Dónde está un bloque: en el nivel superior (`parent: null`) o dentro de la columna `column` de un «Dos columnas». */
export interface BlockLocation {
    block: LandingBlockDraft;
    parent: Extract<LandingBlockDraft, { type: 'columns' }> | null;
    column: number;
    index: number;
    /** Cuántos bloques hay en su lista (la de nivel superior o la de su columna). */
    siblings: number;
}

export function locateBlock(blocks: LandingBlockDraft[], id: string | null): BlockLocation | null {
    if (id === null) {
        return null;
    }

    const top = blocks.findIndex((block) => block.id === id);
    const found = blocks[top];

    if (found !== undefined) {
        return { block: found, parent: null, column: 0, index: top, siblings: blocks.length };
    }

    for (const block of blocks) {
        if (block.type !== 'columns') {
            continue;
        }

        for (const [column, item] of block.columns.entries()) {
            const index = item.blocks.findIndex((child) => child.id === id);
            const child = item.blocks[index];

            if (child !== undefined) {
                return { block: child, parent: block, column, index, siblings: item.blocks.length };
            }
        }
    }

    return null;
}

/** Posición de un bloque por su lugar (no por su id): sobrevive a que el servidor cambie los ids al guardar. */
export interface BlockPath {
    top: number;
    column?: number;
    index?: number;
}

export function pathOf(blocks: LandingBlockDraft[], id: string | null): BlockPath | null {
    const location = locateBlock(blocks, id);

    if (location === null) {
        return null;
    }

    if (location.parent === null) {
        return { top: location.index };
    }

    const parent = location.parent;

    return { top: blocks.findIndex((block) => block.id === parent.id), column: location.column, index: location.index };
}

export function idAtPath(blocks: LandingBlockDraft[], path: BlockPath | null): string | null {
    const top = path === null ? undefined : blocks[path.top];

    if (path === null || top === undefined) {
        return null;
    }

    if (path.column === undefined || path.index === undefined) {
        return top.id;
    }

    return top.type === 'columns' ? (top.columns[path.column]?.blocks[path.index]?.id ?? null) : null;
}

/** Ruta del bloque en los errores del servidor: `blocks.2` o, dentro de una columna, `blocks.2.columns.0.blocks.1`. */
export function errorPathOf(blocks: LandingBlockDraft[], id: string | null): string | null {
    const path = pathOf(blocks, id);

    if (path === null) {
        return null;
    }

    return path.column === undefined ? `blocks.${path.top}` : `blocks.${path.top}.columns.${path.column}.blocks.${path.index}`;
}

/** Reemplaza un bloque por su versión editada, esté en el nivel superior o dentro de una columna. */
export function replaceBlock(blocks: LandingBlockDraft[], changed: LandingBlockDraft): LandingBlockDraft[] {
    return blocks.map((block) => {
        if (block.id === changed.id) {
            return changed;
        }

        if (block.type !== 'columns') {
            return block;
        }

        const swap = (column: DraftColumn): DraftColumn => ({
            ...column,
            blocks: column.blocks.map((child) => (child.id === changed.id && isNestableBlock(changed) ? changed : child)),
        });

        return { ...block, columns: block.columns.map(swap) };
    });
}

/**
 * Cambia cuántas columnas tiene un contenedor (1 a 4). Al AGREGAR columnas nacen vacías. Al QUITAR, los bloques de las columnas
 * que sobran NO se borran: pasan, en su orden, al final de la última columna que se conserva (la opción más segura: nunca se
 * pierde contenido). Si así la última columna superaría `LANDING_LIMITS.columnBlocks`, el cambio se rechaza (`null`) y el
 * organizador debe quitar bloques antes. Con el mismo número de columnas devuelve el bloque tal cual.
 */
export function resizeColumns(block: DraftColumnsBlock, count: number): DraftColumnsBlock | null {
    if (count < LANDING_LIMITS.minColumns || count > LANDING_LIMITS.maxColumns) {
        return null;
    }

    if (count === block.columns.length) {
        return block;
    }

    if (count > block.columns.length) {
        return { ...block, columns: [...block.columns, ...Array.from({ length: count - block.columns.length }, () => emptyColumn())] };
    }

    const kept = block.columns.slice(0, count);
    const moved = block.columns.slice(count).flatMap((column) => column.blocks);
    const last = kept[count - 1];

    if (last === undefined || last.blocks.length + moved.length > LANDING_LIMITS.columnBlocks) {
        return null;
    }

    return { ...block, columns: [...kept.slice(0, count - 1), { ...last, blocks: [...last.blocks, ...moved] }] };
}

/** Cuántos bloques pasan a la última columna si el contenedor baja a `count` columnas (0 si no sobra ninguna con bloques). */
export function blocksToMove(block: DraftColumnsBlock, count: number): number {
    return block.columns.slice(count).reduce((total, column) => total + column.blocks.length, 0);
}

/** Aplica `update` a la lista de bloques de una columna; el resto de la landing queda igual. */
function updateColumn(
    blocks: LandingBlockDraft[],
    columnsId: string,
    column: number,
    update: (children: NestableBlockDraft[]) => NestableBlockDraft[],
): LandingBlockDraft[] {
    return blocks.map((block) => {
        if (block.type !== 'columns' || block.id !== columnsId) {
            return block;
        }

        const apply = (item: DraftColumn, position: number): DraftColumn =>
            position === column ? { ...item, blocks: update(item.blocks) } : item;

        return { ...block, columns: block.columns.map(apply) };
    });
}

/** Agrega un bloque al final de una columna. */
export function addToColumn(
    blocks: LandingBlockDraft[],
    columnsId: string,
    column: number,
    child: NestableBlockDraft,
): LandingBlockDraft[] {
    return updateColumn(blocks, columnsId, column, (children) => [...children, child]);
}

/** Mueve un bloque de una columna una posición (`-1` sube, `1` baja) dentro de su columna. Sin efecto en los extremos. */
export function moveInColumn(blocks: LandingBlockDraft[], childId: string, direction: -1 | 1): LandingBlockDraft[] {
    const location = locateBlock(blocks, childId);

    if (
        location === null ||
        location.parent === null ||
        location.index + direction < 0 ||
        location.index + direction >= location.siblings
    ) {
        return blocks;
    }

    return updateColumn(blocks, location.parent.id, location.column, (children) => {
        const target = location.index + direction;
        const current = children[location.index];
        const other = children[target];

        if (current === undefined || other === undefined) {
            return children;
        }

        const next = [...children];
        next[location.index] = other;
        next[target] = current;

        return next;
    });
}

/** Copia un bloque de una columna justo debajo del original, con identificadores nuevos. */
export function duplicateInColumn(blocks: LandingBlockDraft[], childId: string): LandingBlockDraft[] {
    const location = locateBlock(blocks, childId);

    if (location === null || location.parent === null || !isNestableBlock(location.block)) {
        return blocks;
    }

    const copy = cloneBlock(location.block);

    return updateColumn(blocks, location.parent.id, location.column, (children) => [
        ...children.slice(0, location.index + 1),
        copy,
        ...children.slice(location.index + 1),
    ]);
}

/** Quita un bloque de su columna. */
export function removeFromColumn(blocks: LandingBlockDraft[], childId: string): LandingBlockDraft[] {
    const location = locateBlock(blocks, childId);

    if (location === null || location.parent === null) {
        return blocks;
    }

    return updateColumn(blocks, location.parent.id, location.column, (children) => children.filter((child) => child.id !== childId));
}

/** `true` si se puede añadir un bloque más (límite de la especificación: los de dentro de las columnas también cuentan). */
export function canAddBlock(blocks: LandingBlockDraft[]): boolean {
    return allBlocks(blocks).length < LANDING_LIMITS.blocks;
}

/** `true` si cabe un bloque más en esa columna. */
export function canAddToColumn(blocks: LandingBlockDraft[], columnsId: string, column: number): boolean {
    const columns = blocks.find((block) => block.id === columnsId);

    return (
        columns?.type === 'columns' &&
        (columns.columns[column]?.blocks.length ?? LANDING_LIMITS.columnBlocks) < LANDING_LIMITS.columnBlocks &&
        canAddBlock(blocks)
    );
}

/** Máximo de bloques por landing de los tipos que lo tienen (los de categoría y los de patrocinadores). */
export const TYPE_LIMITS: Partial<Record<LandingBlockType, number>> = {
    category: LANDING_LIMITS.categoryBlocks,
    sponsors: LANDING_LIMITS.sponsorsBlocks,
};

/** Tipos que ya llegaron a su máximo por landing (categoría y patrocinadores): la biblioteca los muestra deshabilitados. */
export function typesAtLimit(blocks: LandingBlockDraft[]): readonly LandingBlockType[] {
    const all = allBlocks(blocks);

    return (Object.entries(TYPE_LIMITS) as Array<[LandingBlockType, number]>)
        .filter(([type, max]) => all.filter((block) => block.type === type).length >= max)
        .map(([type]) => type);
}
