/**
 * Lista blanca del HTML del bloque «Editor de texto» de la landing (plan 038, F0). Es la copia, en el cliente, de la del servidor
 * (`App\Support\Html\LandingHtmlSanitizer`): el servidor es quien manda y sanea al guardar y al mostrar; aquí solo sirve para que el
 * editor visual, el código y el lienzo se vean igual que la página, y para que ningún HTML sin limpiar llegue al DOM del lienzo.
 */

/** Etiquetas que se conservan tal cual (las alias `b`, `i`, `strike` y `del` se normalizan en `normalizeTag`). */
export const KEEP_TAGS = ['p', 'br', 'h2', 'h3', 'h4', 'strong', 'em', 'u', 's', 'ul', 'ol', 'li', 'blockquote', 'hr', 'a', 'img'] as const;
export type KeepTag = (typeof KEEP_TAGS)[number];

const ALIASES: Record<string, KeepTag> = { b: 'strong', i: 'em', strike: 's', del: 's' };

/** Etiquetas sin contenido. */
const VOID_TAGS = new Set<string>(['br', 'hr', 'img']);

/** Elementos cuyo contenido jamás se conserva, ni siquiera como texto. */
export const DROPPED_WITH_CONTENT = new Set([
    'script',
    'style',
    'iframe',
    'object',
    'embed',
    'template',
    'noscript',
    'svg',
    'math',
    'head',
    'title',
    'textarea',
    'select',
    'frame',
    'frameset',
    'applet',
    'form',
    'button',
    'input',
    'link',
    'meta',
    'base',
]);

/** El nombre de la etiqueta de la lista blanca a la que corresponde una etiqueta (`b` → `strong`), o `null` si no está permitida. */
export function normalizeTag(tag: string): KeepTag | null {
    const name = tag.toLowerCase();
    const alias = ALIASES[name];

    if (alias !== undefined) {
        return alias;
    }

    return (KEEP_TAGS as readonly string[]).includes(name) ? (name as KeepTag) : null;
}

export function isVoidTag(tag: string): boolean {
    return VOID_TAGS.has(tag);
}

/** Destino de un enlace: `https`, `mailto`, `tel` o un ancla de la misma página (`#fechas`); `null` si no es seguro. */
export function safeLinkHref(value: string | null): string | null {
    if (value === null) {
        return null;
    }

    const href = value.trim();

    if (/^#[A-Za-z0-9_-]{1,60}$/.test(href)) {
        return href;
    }

    if (/^(?:mailto|tel):[^\s<>"']+$/i.test(href)) {
        return href;
    }

    try {
        const url = new URL(href);

        return url.protocol === 'https:' && !/[\s\\]/.test(href) ? url.href : null;
    } catch {
        return null;
    }
}

/** Origen de una imagen: solo `https`. */
export function safeImageSrc(value: string | null): string | null {
    if (value === null) {
        return null;
    }

    try {
        const url = new URL(value.trim());

        return url.protocol === 'https:' ? url.href : null;
    } catch {
        return null;
    }
}

function escapeText(text: string): string {
    return text.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');
}

function escapeAttribute(text: string): string {
    return escapeText(text).replaceAll('"', '&quot;');
}

function serialize(node: Node): string {
    if (node.nodeType === Node.TEXT_NODE) {
        return escapeText(node.textContent ?? '');
    }

    if (!(node instanceof Element)) {
        return '';
    }

    const raw = node.tagName.toLowerCase();

    if (DROPPED_WITH_CONTENT.has(raw)) {
        return '';
    }

    const children = Array.from(node.childNodes).map(serialize).join('');
    const tag = normalizeTag(raw);

    // Etiqueta desconocida: se conserva solo su texto.
    if (tag === null) {
        return children;
    }

    if (tag === 'a') {
        const href = safeLinkHref(node.getAttribute('href'));

        return href === null ? children : `<a href="${escapeAttribute(href)}">${children}</a>`;
    }

    if (tag === 'img') {
        const src = safeImageSrc(node.getAttribute('src'));

        return src === null ? '' : `<img src="${escapeAttribute(src)}" alt="${escapeAttribute(node.getAttribute('alt') ?? '')}">`;
    }

    if (isVoidTag(tag)) {
        return `<${tag}>`;
    }

    return `<${tag}>${children}</${tag}>`;
}

/**
 * Devuelve el HTML reducido a la lista blanca, normalizado (`b` → `strong`, sin atributos salvo `href`, `src` y `alt`) y sin nada
 * peligroso. Es lo que pasa del editor visual al código y al borrador. No sustituye al servidor.
 */
export function cleanHtml(html: string): string {
    if (html.trim() === '') {
        return '';
    }

    const body = new DOMParser().parseFromString(html, 'text/html').body;
    const clean = Array.from(body.childNodes).map(serialize).join('').trim();

    // `<p><br></p>` (lo que deja un editor vacío) no es contenido.
    const hasContent = clean.replace(/<(?!img\b|hr\b)[^>]*>/g, '').trim() !== '' || /<(?:img|hr)\b/.test(clean);

    return hasContent ? clean : '';
}
