<?php

declare(strict_types=1);

namespace App\Support\Html;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Sanea el HTML del bloque «Editor de texto» de la landing (plan 038, F0): una lista blanca más amplia que la de
 * `RichTextSanitizer` (títulos h2 a h4, subrayado, tachado, cita, regla horizontal e imágenes), pero igual de estricta con lo
 * peligroso. Se aplica al GUARDAR y otra vez al mostrar la página; es idempotente.
 *
 * Conserva `p, br, h2, h3, h4, strong, b, em, i, u, s, del, ul, ol, li, blockquote, hr, a, img`, sin ningún atributo salvo:
 * - `a[href]`: solo `https`, `mailto`, `tel` o un ancla de la misma página (`#fechas`); `rel="noopener noreferrer nofollow"` forzado.
 *   Cualquier otro destino (`http`, `javascript:`, `data:`, relativo, `//host`) pierde el `href` y el enlace queda como texto.
 * - `img[src, alt]`: solo `https`; `loading="lazy"` forzado. Nada de `data:` ni rutas relativas.
 *
 * Se descartan con todo su contenido `script`, `style`, `iframe`, `object`, `embed`, `svg`, `form`... y se eliminan los atributos `on*`,
 * `style` y `class`. Las etiquetas inofensivas fuera de la lista (`div`, `span`, `section`, `table`, `h1`, `h5`...) pierden la etiqueta y
 * conservan su texto. Usa `symfony/html-sanitizer` (el mismo que `RichTextSanitizer`): sanear HTML a mano es una fuente clásica de XSS.
 *
 * API estable: `LandingHtmlSanitizer::clean(string): string`.
 */
final class LandingHtmlSanitizer
{
    /** Tope de entrada: más que `LandingBlockRules::MAX_HTML_CHARACTERS` para que el tope lo ponga la regla, no el sanitizador. */
    private const MAX_INPUT_LENGTH = 100_000;

    /** Etiquetas fuera de la lista blanca cuyo texto se conserva. */
    private const HARMLESS_WRAPPERS = [
        'div', 'span', 'section', 'article', 'header', 'footer', 'main', 'aside', 'figure', 'figcaption', 'nav',
        'h1', 'h5', 'h6', 'pre', 'code', 'small', 'sub', 'sup', 'mark', 'ins', 'center', 'font', 'label', 'abbr', 'cite', 'q', 'address',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'caption', 'dl', 'dt', 'dd',
    ];

    private static ?HtmlSanitizer $sanitizer = null;

    /** Devuelve el HTML saneado, o cadena vacía si no queda texto visible ni imágenes. */
    public static function clean(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $clean = trim(self::sanitizer()->sanitize($html));
        $clean = self::dropUnsafeHrefs($clean);
        // Una imagen cuyo `src` el saneador descartó (`data:`, ruta relativa) no es contenido: se quita entera.
        $clean = (string) preg_replace('/<img\b(?![^>]*\ssrc=")[^>]*>/i', '', $clean);

        // `<p></p>` (lo que emite un editor vacío) no es contenido; una imagen o una regla sí lo es.
        $hasContent = trim(strip_tags($clean, '<img><hr>')) !== '';

        return $hasContent ? $clean : '';
    }

    /**
     * El saneador deja pasar los enlaces relativos que pide la regla de los anclas (`#fechas`). Aquí se quita el `href` de todo lo que no
     * sea `https`, `mailto`, `tel` o un ancla. La salida del saneador está normalizada (atributos entre comillas dobles), así que el
     * patrón es fiable.
     */
    private static function dropUnsafeHrefs(string $html): string
    {
        return (string) preg_replace_callback(
            '/<a\b([^>]*)>/i',
            static function (array $match): string {
                $attributes = (string) preg_replace_callback(
                    '/\shref="([^"]*)"/i',
                    static fn (array $href): string => preg_match('/^(?:#[A-Za-z0-9_-]{1,60}|https:\/\/|mailto:|tel:)/i', html_entity_decode($href[1], ENT_QUOTES | ENT_HTML5)) === 1
                        && ! str_starts_with(html_entity_decode($href[1], ENT_QUOTES | ENT_HTML5), '//')
                        ? $href[0]
                        : '',
                    $match[1],
                );

                return '<a'.$attributes.'>';
            },
            $html,
        );
    }

    private static function sanitizer(): HtmlSanitizer
    {
        if (self::$sanitizer !== null) {
            return self::$sanitizer;
        }

        $config = (new HtmlSanitizerConfig)
            ->allowElement('p')
            ->allowElement('br')
            ->allowElement('h2')
            ->allowElement('h3')
            ->allowElement('h4')
            ->allowElement('strong')
            ->allowElement('b')
            ->allowElement('em')
            ->allowElement('i')
            ->allowElement('u')
            ->allowElement('s')
            ->allowElement('del')
            ->allowElement('ul')
            ->allowElement('ol')
            ->allowElement('li')
            ->allowElement('blockquote')
            ->allowElement('hr')
            ->allowElement('a', ['href'])
            ->allowElement('img', ['src', 'alt'])
            ->allowLinkSchemes(['https', 'mailto', 'tel'])
            ->allowMediaSchemes(['https'])
            // Relativos permitidos solo para que pasen los anclas (`#fechas`); `dropUnsafeHrefs` quita cualquier otro.
            ->allowRelativeLinks(true)
            ->allowRelativeMedias(false)
            ->forceAttribute('a', 'rel', 'noopener noreferrer nofollow')
            ->forceAttribute('img', 'loading', 'lazy')
            ->withMaxInputLength(self::MAX_INPUT_LENGTH);

        // Los elementos peligrosos (script, style, iframe, object...) no están aquí: el saneador los descarta con todo su contenido.
        foreach (self::HARMLESS_WRAPPERS as $element) {
            $config = $config->blockElement($element);
        }

        return self::$sanitizer = new HtmlSanitizer($config);
    }
}
