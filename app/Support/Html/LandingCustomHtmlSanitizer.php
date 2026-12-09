<?php

declare(strict_types=1);

namespace App\Support\Html;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Sanea el HTML del widget «HTML personalizado» de la landing (plan 038, F4, DA-8). Es más amplio que `LandingHtmlSanitizer` porque
 * quien lo usa maqueta: admite contenedores (`div`, `section`, `article`, `header`, `footer`, `figure`, `span`), tablas, títulos
 * `h1` a `h6`, código y el atributo `class` (que es lo que el CSS del widget necesita). Sigue siendo una lista blanca de `symfony/html-sanitizer`:
 *
 * - `a[href]` solo `https`, `mailto`, `tel` o un ancla de la página (igual que `LandingHtmlSanitizer`), con `rel="noopener noreferrer nofollow"`;
 * - `img[src, alt, width, height]` solo `https`, con `loading="lazy"`;
 * - `class` se reduce a nombres seguros (letras, cifras, guion y guion bajo; hasta 10 por etiqueta);
 * - nunca `script`, `style`, `iframe`, `object`, `embed`, `svg`, `form`, `input`, `button`, `link`, `meta`, `base`, atributos `on*`, `style` ni `id`.
 *
 * `clean()` es lo que se guarda y se vuelve a mostrar al editor (idempotente). `forDisplay()` es lo que va a la página pública: las clases
 * pasan a `lwc-<nombre>` para coincidir con `LandingCssSanitizer::scoped()` y para que el HTML del usuario no pueda usar las
 * clases utilitarias del sitio.
 */
final class LandingCustomHtmlSanitizer
{
    /** Tope de entrada: más que `LandingBlockRules::MAX_CUSTOM_HTML_CHARACTERS` para que el tope lo ponga la regla. */
    private const MAX_INPUT_LENGTH = 100_000;

    private const MAX_CLASSES = 10;

    /** Etiquetas de maquetación y texto que se conservan, con `class`. */
    private const ELEMENTS = [
        'div', 'span', 'section', 'article', 'header', 'footer', 'main', 'aside', 'figure', 'figcaption', 'nav', 'address',
        'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'ins', 'small', 'sub', 'sup', 'mark', 'abbr', 'cite', 'q',
        'ul', 'ol', 'li', 'dl', 'dt', 'dd', 'blockquote', 'pre', 'code', 'hr', 'br',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'caption',
    ];

    private static ?HtmlSanitizer $sanitizer = null;

    /** El HTML saneado tal como se guarda (clases sin prefijo), o cadena vacía si no queda contenido. */
    public static function clean(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $clean = trim(self::sanitizer()->sanitize($html));
        $clean = LandingHtmlSanitizer::dropUnsafeHrefs($clean);
        $clean = (string) preg_replace('/<img\b(?![^>]*\ssrc=")[^>]*>/i', '', $clean);
        $clean = self::safeClasses($clean);

        return trim(strip_tags($clean, '<img><hr>')) !== '' ? $clean : '';
    }

    /** El HTML para la página pública: saneado otra vez y con las clases `lwc-` que el CSS con ámbito espera. */
    public static function forDisplay(string $html): string
    {
        return (string) preg_replace_callback(
            '/\sclass="([^"]*)"/',
            static fn (array $match): string => ' class="'.implode(' ', array_map(static fn (string $name): string => 'lwc-'.$name, explode(' ', $match[1]))).'"',
            self::clean($html),
        );
    }

    /** Deja en cada `class` solo nombres seguros y sin repetir; sin ninguno, quita el atributo. */
    private static function safeClasses(string $html): string
    {
        return (string) preg_replace_callback(
            '/\sclass="([^"]*)"/',
            static function (array $match): string {
                $names = [];

                foreach (preg_split('/\s+/', trim(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5))) ?: [] as $name) {
                    if (preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,40}$/', $name) === 1) {
                        $names[$name] = $name;
                    }
                }

                $names = array_slice(array_values($names), 0, self::MAX_CLASSES);

                return $names === [] ? '' : ' class="'.implode(' ', $names).'"';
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
            ->allowLinkSchemes(['https', 'mailto', 'tel'])
            ->allowMediaSchemes(['https'])
            // Relativos permitidos solo para que pasen los anclas; `dropUnsafeHrefs` quita cualquier otro destino.
            ->allowRelativeLinks(true)
            ->allowRelativeMedias(false)
            ->allowElement('a', ['href', 'class'])
            ->allowElement('img', ['src', 'alt', 'width', 'height', 'class'])
            ->forceAttribute('a', 'rel', 'noopener noreferrer nofollow')
            ->forceAttribute('img', 'loading', 'lazy')
            ->withMaxInputLength(self::MAX_INPUT_LENGTH);

        foreach (self::ELEMENTS as $element) {
            $config = $config->allowElement($element, ['class']);
        }

        return self::$sanitizer = new HtmlSanitizer($config);
    }
}
