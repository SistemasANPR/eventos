import type { LandingBlockDraft, LandingBlockType } from '@/types/landing';

const HTML_TEXT_STYLE_KEYS = [
    'align',
    'size',
    'color',
    'linkColor',
    'paragraphGap',
    'textColumns',
    'columnGap',
    'uppercase',
    'marginTop',
    'marginRight',
    'marginBottom',
    'marginLeft',
    'paddingTop',
    'paddingRight',
    'paddingBottom',
    'paddingLeft',
    'width',
    'blockAlign',
    'hideMobile',
    'hideTablet',
    'hideDesktop',
] as const;

/**
 * Qué ajustes de aspecto lleva cada tipo de bloque (plan 038, F3): todos son listas cerradas de texto. No incluye contenido, enlaces
 * ni comportamiento (por ejemplo «abrir en pestaña nueva»). Un tipo sin entrada no tiene estilos que copiar.
 */
const STYLE_KEYS: Partial<Record<LandingBlockType, readonly string[]>> = {
    hero: ['tone', 'align'],
    rich_text: ['width'],
    html_text: HTML_TEXT_STYLE_KEYS,
    button: ['variant', 'size', 'align', 'fullWidth', 'marginTop', 'marginBottom', 'hideMobile', 'hideTablet', 'hideDesktop'],
    category: ['tone', 'align'],
    sponsors: ['tone', 'align', 'logoSize'],
    video: ['ratio', 'width', 'marginTop', 'marginBottom', 'hideMobile', 'hideTablet', 'hideDesktop'],
    map: ['zoom', 'height', 'marginTop', 'marginBottom', 'hideMobile', 'hideTablet', 'hideDesktop'],
    heading: ['level', 'align', 'alignTablet', 'alignMobile', 'marginTop', 'marginBottom', 'hideMobile', 'hideTablet', 'hideDesktop'],
    image: ['width', 'align', 'marginTop', 'marginBottom', 'hideMobile', 'hideTablet', 'hideDesktop'],
    divider: ['line', 'width', 'marginTop', 'marginBottom', 'hideMobile', 'hideTablet', 'hideDesktop'],
    icon: ['icon', 'size', 'color', 'align', 'marginTop', 'marginBottom', 'hideMobile', 'hideTablet', 'hideDesktop'],
    spacer: ['size'],
    columns: ['ratio', 'valign', 'gap'],
};

/** Los estilos copiados de un bloque: solo se pegan en bloques del mismo tipo, porque cada tipo tiene sus propias opciones. */
export interface StyleClipboard {
    type: LandingBlockType;
    values: Record<string, string>;
}

/** `true` si el tipo de bloque tiene estilos que copiar. */
export function hasStyles(type: LandingBlockType): boolean {
    return STYLE_KEYS[type] !== undefined;
}

/** Copia los estilos de un bloque, o `null` si su tipo no tiene. */
export function copyStyle(block: LandingBlockDraft): StyleClipboard | null {
    const keys = STYLE_KEYS[block.type];

    if (keys === undefined) {
        return null;
    }

    const values: Record<string, string> = {};

    for (const [key, value] of Object.entries(block)) {
        if (keys.includes(key) && typeof value === 'string') {
            values[key] = value;
        }
    }

    return { type: block.type, values };
}

/** `true` si lo copiado se puede pegar en ese bloque (mismo tipo). */
export function canPasteStyle(clipboard: StyleClipboard | null, block: LandingBlockDraft): boolean {
    return clipboard !== null && clipboard.type === block.type;
}

/** Devuelve el bloque con los estilos pegados; el contenido (textos, enlaces, hijos) no cambia. Con otro tipo, lo devuelve igual. */
export function pasteStyle(block: LandingBlockDraft, clipboard: StyleClipboard | null): LandingBlockDraft {
    if (clipboard === null || !canPasteStyle(clipboard, block)) {
        return block;
    }

    return Object.assign({ ...block }, clipboard.values);
}
