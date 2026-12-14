import { createElement, type ReactNode } from 'react';

import { DROPPED_WITH_CONTENT, safeImageSrc, safeLinkHref } from '@/lib/html-allowlist';

interface CustomHtmlProps {
    /** HTML que el servidor ya saneó (`LandingCustomHtmlSanitizer::forDisplay`, con las clases `lwc-`). Aun así, el cliente no confía en él. */
    html: string;
    className?: string;
}

/** Etiquetas de maquetación y texto del widget «HTML personalizado»: la copia, en el cliente, de la lista del servidor. */
const ELEMENTS = new Set([
    'div', 'span', 'section', 'article', 'header', 'footer', 'main', 'aside', 'figure', 'figcaption', 'nav', 'address',
    'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'ins', 'small', 'sub', 'sup', 'mark', 'abbr', 'cite', 'q',
    'ul', 'ol', 'li', 'dl', 'dt', 'dd', 'blockquote', 'pre', 'code', 'hr', 'br',
    'table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'caption',
]); // prettier-ignore

const VOID_ELEMENTS = new Set(['hr', 'br']);
const CLASS_NAME = /^[A-Za-z_][A-Za-z0-9_-]{0,40}$/;
const MAX_CLASSES = 10;
const LINK_REL = 'noopener noreferrer nofollow';

/**
 * Dibuja el HTML del widget «HTML personalizado» construyendo elementos de React desde una lista blanca, sin inyectar HTML en el DOM
 * : el HTML se analiza en un documento inerte (`DOMParser`), solo sobreviven las etiquetas de la lista
 * y, de los atributos, `class` (nombres seguros), `href` (`https`, `mailto`, `tel` o ancla) y, en las imágenes, `src` (`https`), `alt`,
 * `width` y `height`. El texto se dibuja siempre como nodo de texto. Usar en: `LandingCustomHtmlBlock`.
 */
export function CustomHtml({ html, className }: CustomHtmlProps) {
    const body = new DOMParser().parseFromString(html, 'text/html').body;

    return <div className={className}>{convertChildren(body, '0')}</div>;
}

function convertChildren(parent: Node, keyPrefix: string): ReactNode[] {
    return Array.from(parent.childNodes).map((node, index) => convertNode(node, `${keyPrefix}.${index}`));
}

function convertNode(node: Node, key: string): ReactNode {
    if (node.nodeType === Node.TEXT_NODE) {
        return node.textContent;
    }

    if (!(node instanceof Element)) {
        return null;
    }

    const tag = node.tagName.toLowerCase();

    if (DROPPED_WITH_CONTENT.has(tag)) {
        return null;
    }

    const children = convertChildren(node, key);

    if (tag === 'a') {
        const href = safeLinkHref(node.getAttribute('href'));

        return href === null
            ? children
            : createElement(
                  'a',
                  { key, href, rel: LINK_REL, target: href.startsWith('https:') ? '_blank' : undefined, ...classProps(node) },
                  children,
              );
    }

    if (tag === 'img') {
        const src = safeImageSrc(node.getAttribute('src'));

        return src === null
            ? null
            : createElement('img', {
                  key,
                  src,
                  alt: node.getAttribute('alt') ?? '',
                  loading: 'lazy',
                  ...sizeProps(node),
                  ...classProps(node),
              });
    }

    // Etiqueta que no está en la lista: se conserva solo su texto.
    if (!ELEMENTS.has(tag)) {
        return children;
    }

    return VOID_ELEMENTS.has(tag)
        ? createElement(tag, { key, ...classProps(node) })
        : createElement(tag, { key, ...classProps(node) }, children);
}

function classProps(element: Element): { className?: string } {
    const names = (element.getAttribute('class') ?? '')
        .split(/\s+/)
        .filter((name) => CLASS_NAME.test(name))
        .slice(0, MAX_CLASSES);

    return names.length === 0 ? {} : { className: names.join(' ') };
}

function sizeProps(element: Element): { width?: number; height?: number } {
    const width = Number(element.getAttribute('width'));
    const height = Number(element.getAttribute('height'));

    return {
        ...(Number.isInteger(width) && width > 0 && width <= 4000 ? { width } : {}),
        ...(Number.isInteger(height) && height > 0 && height <= 4000 ? { height } : {}),
    };
}
