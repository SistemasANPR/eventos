import type { ReactNode } from 'react';

import { FOCUS_RING } from '@/lib/classes';
import { DROPPED_WITH_CONTENT, normalizeTag, safeImageSrc, safeLinkHref, type KeepTag } from '@/lib/html-allowlist';
import { cn } from '@/lib/utils';

interface RichHtmlProps {
    /** HTML que el servidor ya saneó (`LandingHtmlSanitizer`). Aun así, el cliente no confía en él. */
    html: string;
    className?: string;
}

const LINK_REL = 'noopener noreferrer nofollow';

/**
 * Muestra el HTML del bloque «Editor de texto» (títulos, énfasis, listas, citas, enlaces, imágenes y regla horizontal) construyendo
 * elementos de React desde una lista blanca, sin inyectar HTML en el DOM: el HTML se analiza en un documento inerte (`DOMParser`),
 * se descartan etiquetas y atributos no permitidos y el texto se dibuja siempre como nodo de texto. Solo sobreviven `href`
 * `https`, `mailto`, `tel` o un ancla; las imágenes, solo `https`. No aplica colores ni tamaños: los pone quien lo envuelve.
 * Usar en: `LandingHtmlTextBlock`. Para texto sin títulos ni imágenes, `RichText`.
 */
export function RichHtml({ html, className }: RichHtmlProps) {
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

    const raw = node.tagName.toLowerCase();

    if (DROPPED_WITH_CONTENT.has(raw)) {
        return null;
    }

    const tag = normalizeTag(raw);
    const children = convertChildren(node, key);

    // Etiqueta desconocida: se conserva solo su texto.
    if (tag === null) {
        return children;
    }

    if (tag === 'a') {
        return renderLink(node, key, children);
    }

    if (tag === 'img') {
        return renderImage(node, key);
    }

    return renderTag(tag, key, children);
}

function renderTag(tag: Exclude<KeepTag, 'a' | 'img'>, key: string, children: ReactNode[]): ReactNode {
    switch (tag) {
        case 'p':
            return <p key={key}>{children}</p>;
        case 'br':
            return <br key={key} />;
        case 'hr':
            return <hr key={key} className="border-border" />;
        case 'h2':
            return (
                <h2 key={key} className="font-display text-2xl font-bold">
                    {children}
                </h2>
            );
        case 'h3':
            return (
                <h3 key={key} className="font-display text-xl font-bold">
                    {children}
                </h3>
            );
        case 'h4':
            return (
                <h4 key={key} className="font-display text-lg font-bold">
                    {children}
                </h4>
            );
        case 'strong':
            return <strong key={key}>{children}</strong>;
        case 'em':
            return <em key={key}>{children}</em>;
        case 'u':
            return <u key={key}>{children}</u>;
        case 's':
            return <s key={key}>{children}</s>;
        case 'ul':
            return (
                <ul key={key} className="list-disc pl-6">
                    {children}
                </ul>
            );
        case 'ol':
            return (
                <ol key={key} className="list-decimal pl-6">
                    {children}
                </ol>
            );
        case 'li':
            return <li key={key}>{children}</li>;
        case 'blockquote':
            return (
                <blockquote key={key} className="border-s-4 border-border-input ps-4 italic">
                    {children}
                </blockquote>
            );
    }
}

function renderLink(element: Element, key: string, children: ReactNode[]): ReactNode {
    const href = safeLinkHref(element.getAttribute('href'));

    if (href === null) {
        return children;
    }

    const isExternal = href.startsWith('https:');

    return (
        <a
            key={key}
            href={href}
            rel={LINK_REL}
            target={isExternal ? '_blank' : undefined}
            className={cn('underline underline-offset-4 break-words', FOCUS_RING)}
        >
            {children}
        </a>
    );
}

function renderImage(element: Element, key: string): ReactNode {
    const src = safeImageSrc(element.getAttribute('src'));

    if (src === null) {
        return null;
    }

    return <img key={key} src={src} alt={element.getAttribute('alt') ?? ''} loading="lazy" className="h-auto max-w-full rounded-md" />;
}
