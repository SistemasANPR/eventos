import type {
    ButtonOptions,
    CustomHtmlOptions,
    CallLandingBlockType,
    ColumnChild,
    DraftColumn,
    DraftColumnsBlock,
    DraftFaqItem,
    DraftSiteLink,
    DraftStepItem,
    DraftTextItem,
    HtmlTextOptions,
    LandingBlockDraft,
    LandingBlockType,
    LandingColumnRatio,
    LocalizedText,
    NestableBlockDraft,
    DividerOptions,
    HeadingOptions,
    IconOptions,
    ImageOptions,
    MapOptions,
    VideoOptions,
} from '@/types/landing';

/** Tipos que ofrece la biblioteca, en el orden en que se muestran (DA-3). */
export const BLOCK_TYPES: readonly LandingBlockType[] = [
    'hero',
    'rich_text',
    'html_text',
    'custom_html',
    'event_info',
    'calls',
    'tracks',
    'category',
    'sponsors',
    'lodgings',
    'faq',
    'image_gallery',
    'button',
    'video',
    'map',
    'heading',
    'image',
    'divider',
    'icon',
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
export function blockTypesFor(kind: 'event' | 'call' | 'page'): readonly LandingBlockType[] {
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
    'custom_html',
    'event_info',
    'calls',
    'tracks',
    'category',
    'sponsors',
    'lodgings',
    'faq',
    'image_gallery',
    'button',
    'video',
    'map',
    'heading',
    'image',
    'divider',
    'icon',
    'spacer',
    'call_dates',
    'call_axes',
    'call_requirements',
    'call_steps',
    'call_promos',
];

/** Los tipos que ofrece la biblioteca al agregar a una columna: los de `NESTABLE_BLOCK_TYPES` que admite este editor y, con `withContainer`, otro contenedor. */
export function nestableTypesFor(kind: 'event' | 'call' | 'page', withContainer = false): readonly LandingBlockType[] {
    return blockTypesFor(kind).filter((type) => NESTABLE_BLOCK_TYPES.includes(type) || (withContainer && type === 'columns'));
}

export function isNestableBlock(block: LandingBlockDraft): block is NestableBlockDraft {
    return NESTABLE_BLOCK_TYPES.includes(block.type);
}

/** Límites de la especificación (DA-14): el servidor los hace cumplir; el editor los respeta para no ofrecer lo imposible. */
export const LANDING_LIMITS = {
    /** Bloques por landing, los de dentro de los contenedores incluidos (plan 038, DA-10). */
    blocks: 200,
    /** Niveles de contenedores anidados. */
    maxNesting: 4,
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
    alignTablet: 'inherit',
    alignMobile: 'inherit',
    size: 'base',
    sizeTablet: 'inherit',
    sizeMobile: 'inherit',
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

/** Valores de un «HTML personalizado» nuevo (plan 038, F4). */
export const DEFAULT_CUSTOM_HTML_OPTIONS: CustomHtmlOptions = {
    marginTop: '0',
    marginBottom: '0',
    hideMobile: 'off',
    hideTablet: 'off',
    hideDesktop: 'off',
};

/** Valores de un video nuevo (plan 038, F5): los del servidor, sin cambiar el aspecto de la página. */
export const DEFAULT_VIDEO_OPTIONS: VideoOptions = {
    ratio: '16-9',
    width: 'full',
    marginTop: '0',
    marginBottom: '0',
    hideMobile: 'off',
    hideTablet: 'off',
    hideDesktop: 'off',
};

/** Valores de un mapa nuevo (plan 038, F5): los del servidor. */
export const DEFAULT_MAP_OPTIONS: MapOptions = {
    zoom: '14',
    height: 'md',
    marginTop: '0',
    marginBottom: '0',
    hideMobile: 'off',
    hideTablet: 'off',
    hideDesktop: 'off',
};

/** Lo común de los widgets sencillos nuevos: sin margen y visibles en todos los dispositivos. */
const BASIC_DEFAULTS = { marginTop: '0', marginBottom: '0', hideMobile: 'off', hideTablet: 'off', hideDesktop: 'off' } as const;

/** Valores de un encabezado, una imagen, un separador y un icono nuevos (plan 038, F5): los del servidor. */
export const DEFAULT_HEADING_OPTIONS: HeadingOptions = { level: 'h2', align: 'start', alignTablet: 'inherit', alignMobile: 'inherit', ...BASIC_DEFAULTS };
export const DEFAULT_IMAGE_OPTIONS: ImageOptions = { width: 'full', align: 'center', ...BASIC_DEFAULTS };
export const DEFAULT_DIVIDER_OPTIONS: DividerOptions = { line: 'solid', width: 'full', ...BASIC_DEFAULTS };
export const DEFAULT_ICON_OPTIONS: IconOptions = { icon: 'check', size: 'md', color: 'primary', align: 'center', ...BASIC_DEFAULTS };

/** Valores de un botón nuevo (plan 038, F2). */
export const DEFAULT_BUTTON_OPTIONS: ButtonOptions = {
    newTab: 'off',
    variant: 'primary',
    size: 'md',
    sizeTablet: 'inherit',
    sizeMobile: 'inherit',
    align: 'start',
    alignTablet: 'inherit',
    alignMobile: 'inherit',
    fullWidth: 'off',
    marginTop: '0',
    marginBottom: '0',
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
        case 'custom_html':
            return { id, type, html: emptyText(locales), css: '', anchor: '', ...DEFAULT_CUSTOM_HTML_OPTIONS };
        case 'event_info':
            return { id, type };
        case 'calls':
        case 'tracks':
        case 'lodgings':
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
        case 'button':
            return { id, type, label: emptyText(locales), url: '', ...DEFAULT_BUTTON_OPTIONS };
        case 'video':
            return { id, type, url: '', title: emptyText(locales), ...DEFAULT_VIDEO_OPTIONS };
        case 'heading':
            return { id, type, text: emptyText(locales), ...DEFAULT_HEADING_OPTIONS };
        case 'image':
            return { id, type, image: null, alt: emptyText(locales), ...DEFAULT_IMAGE_OPTIONS };
        case 'divider':
            return { id, type, ...DEFAULT_DIVIDER_OPTIONS };
        case 'icon':
            return { id, type, label: emptyText(locales), ...DEFAULT_ICON_OPTIONS };
        case 'map':
            return { id, type, query: '', title: emptyText(locales), ...DEFAULT_MAP_OPTIONS };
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
                layout: 'grid',
                justify: 'start',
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
    if (copy.type === 'html_text' || copy.type === 'custom_html') {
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

/* ---- Bloques dentro de las columnas de «Columnas / Contenedor» (plan 033, DA-12): un contenedor cabe en otro hasta `maxNesting` niveles (plan 038) ---- */

/** Un bloque que cabe en una columna: lo anidable y otro contenedor. */
export function isColumnChild(block: LandingBlockDraft): block is ColumnChild {
    return block.type === 'columns' || isNestableBlock(block);
}

/** Todos los bloques de la lista, los que van dentro de las columnas incluidos y a cualquier profundidad (cada contenedor antes que sus hijos). */
export function allBlocks(blocks: readonly LandingBlockDraft[]): LandingBlockDraft[] {
    const all: LandingBlockDraft[] = [];

    for (const block of blocks) {
        all.push(block);

        if (block.type === 'columns') {
            for (const column of block.columns) {
                all.push(...allBlocks(column.blocks));
            }
        }
    }

    return all;
}

/** Un paso desde un contenedor hasta un bloque suyo: la columna y la posición dentro de ella. */
export interface BlockStep {
    column: number;
    index: number;
}

/** Dónde está un bloque: en el nivel superior (`parent: null`) o dentro de la columna `column` del contenedor `parent`, a cualquier profundidad. */
export interface BlockLocation {
    block: LandingBlockDraft;
    /** El contenedor que lo envuelve directamente. */
    parent: DraftColumnsBlock | null;
    column: number;
    index: number;
    /** Cuántos bloques hay en su lista (la de nivel superior o la de su columna). */
    siblings: number;
    /** Contenedores que lo envuelven: 0 en el nivel superior, 1 dentro de una columna de un contenedor de nivel superior. */
    level: number;
    /** Posición del bloque de nivel superior que lo contiene (o la suya si es de nivel superior). */
    top: number;
    /** Pasos desde ese bloque de nivel superior hasta este (vacío si es de nivel superior). */
    steps: BlockStep[];
}

interface SearchContext {
    parent: DraftColumnsBlock | null;
    column: number;
    level: number;
    top: number | null;
    /** Pasos hasta `parent`. */
    steps: BlockStep[];
}

function search(list: readonly LandingBlockDraft[], id: string, context: SearchContext): BlockLocation | null {
    for (const [index, block] of list.entries()) {
        const top = context.top ?? index;
        const steps = context.parent === null ? [] : [...context.steps, { column: context.column, index }];

        if (block.id === id) {
            return { block, parent: context.parent, column: context.column, index, siblings: list.length, level: context.level, top, steps };
        }

        if (block.type === 'columns') {
            for (const [column, item] of block.columns.entries()) {
                const found = search(item.blocks, id, { parent: block, column, level: context.level + 1, top, steps });

                if (found !== null) {
                    return found;
                }
            }
        }
    }

    return null;
}

export function locateBlock(blocks: readonly LandingBlockDraft[], id: string | null): BlockLocation | null {
    return id === null ? null : search(blocks, id, { parent: null, column: 0, level: 0, top: null, steps: [] });
}

/**
 * Posición de un bloque por su lugar (no por su id): sobrevive a que el servidor cambie los ids al guardar. `column` e `index` son el
 * primer paso dentro del bloque de nivel superior `top`; `deeper` son los pasos siguientes cuando hay contenedores dentro de contenedores.
 */
export interface BlockPath {
    top: number;
    column?: number;
    index?: number;
    deeper?: BlockStep[];
}

export function pathOf(blocks: LandingBlockDraft[], id: string | null): BlockPath | null {
    const location = locateBlock(blocks, id);

    if (location === null) {
        return null;
    }

    const [first, ...deeper] = location.steps;

    if (first === undefined) {
        return { top: location.top };
    }

    return { top: location.top, column: first.column, index: first.index, ...(deeper.length > 0 ? { deeper } : {}) };
}

export function idAtPath(blocks: LandingBlockDraft[], path: BlockPath | null): string | null {
    const top = path === null ? undefined : blocks[path.top];

    if (path === null || top === undefined) {
        return null;
    }

    if (path.column === undefined || path.index === undefined) {
        return top.id;
    }

    let current: LandingBlockDraft | undefined = top;

    for (const step of [{ column: path.column, index: path.index }, ...(path.deeper ?? [])]) {
        current = current?.type === 'columns' ? current.columns[step.column]?.blocks[step.index] : undefined;
    }

    return current?.id ?? null;
}

/** Ruta del bloque en los errores del servidor: `blocks.2` o, dentro de una columna, `blocks.2.columns.0.blocks.1` (y así por cada nivel). */
export function errorPathOf(blocks: LandingBlockDraft[], id: string | null): string | null {
    const location = locateBlock(blocks, id);

    if (location === null) {
        return null;
    }

    return `blocks.${location.top}${location.steps.map((step) => `.columns.${step.column}.blocks.${step.index}`).join('')}`;
}

/** Reemplaza un bloque por su versión editada, esté en el nivel superior o dentro de una columna, a cualquier profundidad. */
export function replaceBlock(blocks: LandingBlockDraft[], changed: LandingBlockDraft): LandingBlockDraft[] {
    return blocks.map((block) => {
        if (block.id === changed.id) {
            return changed;
        }

        return block.type === 'columns' ? replaceInContainer(block, changed) : block;
    });
}

function replaceInContainer(container: DraftColumnsBlock, changed: LandingBlockDraft): DraftColumnsBlock {
    const swap = (child: ColumnChild): ColumnChild => {
        if (child.id === changed.id) {
            return isColumnChild(changed) ? changed : child;
        }

        return child.type === 'columns' ? replaceInContainer(child, changed) : child;
    };

    return { ...container, columns: container.columns.map((column) => ({ ...column, blocks: column.blocks.map(swap) })) };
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

/** Aplica `update` a la lista de bloques de una columna del contenedor `columnsId` (a cualquier profundidad); el resto queda igual. */
export function updateColumn(
    blocks: LandingBlockDraft[],
    columnsId: string,
    column: number,
    update: (children: ColumnChild[]) => ColumnChild[],
): LandingBlockDraft[] {
    return blocks.map((block) => (block.type === 'columns' ? updateInContainer(block, columnsId, column, update) : block));
}

function updateInContainer(
    container: DraftColumnsBlock,
    columnsId: string,
    column: number,
    update: (children: ColumnChild[]) => ColumnChild[],
): DraftColumnsBlock {
    if (container.id === columnsId) {
        const apply = (item: DraftColumn, position: number): DraftColumn =>
            position === column ? { ...item, blocks: update(item.blocks) } : item;

        return { ...container, columns: container.columns.map(apply) };
    }

    const inner = (child: ColumnChild): ColumnChild =>
        child.type === 'columns' ? updateInContainer(child, columnsId, column, update) : child;

    return { ...container, columns: container.columns.map((item) => ({ ...item, blocks: item.blocks.map(inner) })) };
}

/** Agrega un bloque (o un contenedor) al final de una columna. */
export function addToColumn(blocks: LandingBlockDraft[], columnsId: string, column: number, child: ColumnChild): LandingBlockDraft[] {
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

    if (location === null || location.parent === null || !isColumnChild(location.block)) {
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

/** `true` si se puede añadir un bloque más (límite de la especificación: los de dentro de los contenedores también cuentan). */
export function canAddBlock(blocks: LandingBlockDraft[]): boolean {
    return allBlocks(blocks).length < LANDING_LIMITS.blocks;
}

/** `true` si cabe un bloque más en esa columna. */
export function canAddToColumn(blocks: LandingBlockDraft[], columnsId: string, column: number): boolean {
    const columns = locateBlock(blocks, columnsId)?.block;

    return (
        columns?.type === 'columns' &&
        (columns.columns[column]?.blocks.length ?? LANDING_LIMITS.columnBlocks) < LANDING_LIMITS.columnBlocks &&
        canAddBlock(blocks)
    );
}

/**
 * `true` si copiar `block` (con todo lo que lleva dentro) respeta los topes: los bloques por landing y el máximo por landing de los tipos que
 * lo tienen (categoría y patrocinadores).
 */
export function canDuplicateBlock(blocks: LandingBlockDraft[], block: LandingBlockDraft): boolean {
    const copied = allBlocks([block]);

    if (allBlocks(blocks).length + copied.length > LANDING_LIMITS.blocks) {
        return false;
    }

    const current = allBlocks(blocks);

    return (Object.entries(TYPE_LIMITS) as Array<[LandingBlockType, number]>).every(
        ([type, max]) => current.filter((item) => item.type === type).length + copied.filter((item) => item.type === type).length <= max,
    );
}

/**
 * El editor ya NO anida contenedores (plan 038, simplificación: Sección → Columnas → Widgets). Lo que ya está guardado con contenedores
 * dentro de contenedores se sigue leyendo, mostrando y guardando sin pérdida; `LANDING_LIMITS.maxNesting` queda como tope de lectura del
 * servidor, no como algo que el editor ofrezca.
 */
export const EDITOR_NESTS_CONTAINERS = false;

/** `true` si el editor ofrece poner otro contenedor dentro de las columnas del contenedor `columnsId` (hoy nunca: ver `EDITOR_NESTS_CONTAINERS`). */
export function canNestContainer(blocks: LandingBlockDraft[], columnsId: string): boolean {
    const location = locateBlock(blocks, columnsId);

    return EDITOR_NESTS_CONTAINERS && location?.block.type === 'columns' && location.level + 1 < LANDING_LIMITS.maxNesting;
}

/** Estructura de un contenedor nuevo: cuántas columnas y, con dos, la relación de anchos. */
export interface ColumnStructure {
    id: 'one' | 'two' | 'three' | 'four' | 'thirty_seventy' | 'seventy_thirty';
    columns: number;
    ratio: LandingColumnRatio;
}

/** Las estructuras que ofrece el selector (como en Elementor): una, dos iguales, tres, cuatro, 30/70 y 70/30. */
export const COLUMN_STRUCTURES: readonly ColumnStructure[] = [
    { id: 'one', columns: 1, ratio: '50-50' },
    { id: 'two', columns: 2, ratio: '50-50' },
    { id: 'three', columns: 3, ratio: '50-50' },
    { id: 'four', columns: 4, ratio: '50-50' },
    { id: 'thirty_seventy', columns: 2, ratio: '33-67' },
    { id: 'seventy_thirty', columns: 2, ratio: '67-33' },
];

/** Un contenedor nuevo con la estructura elegida: sus columnas nacen vacías. */
export function createContainer(structure: ColumnStructure): DraftColumnsBlock {
    return {
        id: newClientId(),
        type: 'columns',
        ratio: structure.ratio,
        valign: 'start',
        gap: 'md',
        layout: 'grid',
        justify: 'start',
        columns: Array.from({ length: structure.columns }, () => emptyColumn()),
    };
}

/** Posición de la lista donde se inserta tras el bloque `afterIndex` (o al final), siempre entre el encabezado y el pie fijos. */
export function insertIndexAfter(blocks: { type: LandingBlockType }[], afterIndex: number | null): number {
    const bounds = chromeBounds(blocks);

    return Math.min(Math.max(afterIndex === null ? blocks.length - bounds.bottom : afterIndex + 1, bounds.top), blocks.length - bounds.bottom);
}

/** Una fila del navegador de capas: un bloque con su profundidad. */
export interface LayerRow {
    block: LandingBlockDraft;
    depth: number;
}

/** El árbol de bloques como filas, en orden de aparición, con la profundidad de cada una (el navegador de capas). */
export function layerRows(blocks: readonly LandingBlockDraft[], depth = 0): LayerRow[] {
    return blocks.flatMap((block) => [
        { block, depth },
        ...(block.type === 'columns' ? block.columns.flatMap((column) => layerRows(column.blocks, depth + 1)) : []),
    ]);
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
