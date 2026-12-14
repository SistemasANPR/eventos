/** Resultado de aplicar un formato: el texto nuevo y la selección que debe quedar. */
export interface FormatResult {
    value: string;
    selectionStart: number;
    selectionEnd: number;
}

export type TextFormat = 'bold' | 'italic' | 'list' | 'link';

const WRAPPERS: Record<'bold' | 'italic', [string, string]> = {
    bold: ['<strong>', '</strong>'],
    italic: ['<em>', '</em>'],
};

/**
 * Aplica un formato al fragmento seleccionado de un texto con etiquetas (las que acepta el
 * servidor: p, strong, em, ul, ol, li y a). El servidor vuelve a sanear al guardar; esto solo
 * ahorra al organizador escribir las etiquetas.
 * `url` solo se usa con `link` y debe ser un `https` (el servidor rechaza lo demás).
 */
export function applyFormat(value: string, selectionStart: number, selectionEnd: number, format: TextFormat, url = ''): FormatResult {
    const before = value.slice(0, selectionStart);
    const selected = value.slice(selectionStart, selectionEnd);
    const after = value.slice(selectionEnd);

    if (format === 'list') {
        const items = selected
            .split('\n')
            .map((line) => line.trim())
            .filter((line) => line !== '')
            .map((line) => `<li>${line}</li>`)
            .join('');
        const html = `<ul>${items === '' ? '<li></li>' : items}</ul>`;

        return { value: `${before}${html}${after}`, selectionStart, selectionEnd: selectionStart + html.length };
    }

    const [open, close] = format === 'link' ? [`<a href="${url.replaceAll('"', '&quot;')}">`, '</a>'] : WRAPPERS[format];
    const html = `${open}${selected}${close}`;
    const caret = selectionStart + open.length;

    return {
        value: `${before}${html}${after}`,
        selectionStart: caret,
        selectionEnd: caret + selected.length,
    };
}

/** `true` si la dirección es un `https` absoluto (el único destino que acepta la landing, DA-8). */
export function isHttpsUrl(value: string): boolean {
    try {
        return new URL(value.trim()).protocol === 'https:';
    } catch {
        return false;
    }
}

/** Rodea la selección con una etiqueta de apertura y cierre (botones rápidos de la pestaña Código del «Editor de texto»). */
export function wrapSelection(value: string, selectionStart: number, selectionEnd: number, open: string, close: string): FormatResult {
    const selected = value.slice(selectionStart, selectionEnd);
    const caret = selectionStart + open.length;

    return {
        value: `${value.slice(0, selectionStart)}${open}${selected}${close}${value.slice(selectionEnd)}`,
        selectionStart: caret,
        selectionEnd: caret + selected.length,
    };
}

/** Inserta un texto en la posición del cursor y deja el cursor al final de lo insertado. */
export function insertAtCursor(value: string, selectionStart: number, selectionEnd: number, snippet: string): FormatResult {
    const caret = selectionStart + snippet.length;

    return {
        value: `${value.slice(0, selectionStart)}${snippet}${value.slice(selectionEnd)}`,
        selectionStart: caret,
        selectionEnd: caret,
    };
}

const VOID_ELEMENTS = new Set(['br', 'hr', 'img', 'input', 'meta', 'link']);

/**
 * Cierra las etiquetas que quedaron abiertas, en el orden inverso en que se abrieron («cerrar las etiquetas» de la pestaña Código).
 * Es un recorrido sencillo de lo escrito: no valida el HTML (el servidor lo sanea), solo ahorra escribir los cierres.
 */
export function closeOpenTags(html: string): string {
    const open: string[] = [];

    for (const match of html.matchAll(/<(\/?)([a-zA-Z][a-zA-Z0-9]*)\b[^>]*?(\/?)>/g)) {
        const name = (match[2] ?? '').toLowerCase();

        if (VOID_ELEMENTS.has(name) || match[3] === '/') {
            continue;
        }

        if (match[1] === '/') {
            const position = open.lastIndexOf(name);

            if (position !== -1) {
                open.length = position;
            }

            continue;
        }

        open.push(name);
    }

    return html + open.reverse().map((name) => `</${name}>`).join('');
}
