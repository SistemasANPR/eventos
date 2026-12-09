<?php

declare(strict_types=1);

namespace App\Support\Html;

/**
 * Sanea el CSS propio del widget «HTML personalizado» de la landing (plan 038, F4, DA-8). El CSS es una superficie de ataque
 * (exfiltración por `url()`, `@import`, `expression`, superposición de la página con `position: fixed`), así que NO se filtra con
 * expresiones sobre el texto: se **analiza** en reglas y se **vuelve a escribir** solo lo permitido (lista blanca), de modo que lo
 * que sale siempre es CSS bien formado y nunca lo que el usuario escribió tal cual.
 *
 * Conserva:
 * - reglas de estilo `selector { propiedad: valor; }` con selectores de caracteres seguros (clases, ids, etiquetas, combinadores,
 *   pseudo-clases y atributos);
 * - `@media (min-width: Npx) and (max-width: Npx)`, con las mismas reglas dentro. Cualquier otra regla `@` (`@import`, `@font-face`,
 *   `@keyframes`, `@charset`, `@namespace`, `@supports`...) se descarta con todo su contenido.
 *
 * Descarta toda declaración fuera de `PROPERTIES`, y todo valor con `url(`, `image-set(`, `expression`, `javascript:`, `behavior`,
 * `binding`, `@`, llaves, `<` o `\` (las secuencias de escape son la vía clásica de ocultar lo anterior); `position` solo admite
 * `static` y `relative`; `background-image` solo admite degradados. Se quita `!important`. Nunca hay propiedades personalizadas (`--x`).
 *
 * `scoped()` antepone el ámbito del widget (`.lw-<id>`) a cada selector y renombra las clases `.x` a `.lwc-x`, que es como
 * `LandingCustomHtmlSanitizer::forDisplay()` las deja en el HTML: así el CSS del usuario no puede tocar el resto de la página ni
 * reutilizar las clases utilitarias del sitio (`fixed`, `inset-0`, `z-50`...).
 *
 * API estable: `clean(string): string` (idempotente), `scoped(string, string): string`.
 */
final class LandingCssSanitizer
{
    public const MAX_LENGTH = 20_000;

    private const MAX_RULES = 200;

    private const MAX_DECLARATIONS = 50;

    private const MAX_VALUE_LENGTH = 200;

    private const MAX_SELECTOR_LENGTH = 200;

    /** Propiedades de aspecto y disposición. Nada de `position` libre, `z-index`, `top`/`left`, `content`, `transform`, `animation` ni `cursor`. */
    private const PROPERTIES = [
        'color', 'background', 'background-color', 'background-image', 'background-size', 'background-position', 'background-repeat',
        'font', 'font-family', 'font-size', 'font-weight', 'font-style', 'line-height', 'letter-spacing', 'word-spacing',
        'text-align', 'text-decoration', 'text-transform', 'text-indent', 'text-shadow', 'white-space', 'word-break', 'overflow-wrap',
        'margin', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left',
        'padding', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left',
        'border', 'border-top', 'border-right', 'border-bottom', 'border-left',
        'border-width', 'border-style', 'border-color', 'border-radius', 'border-collapse', 'border-spacing',
        'box-shadow', 'opacity', 'overflow', 'overflow-x', 'overflow-y',
        'width', 'min-width', 'max-width', 'height', 'min-height', 'max-height', 'aspect-ratio', 'object-fit', 'object-position',
        'display', 'position', 'flex', 'flex-direction', 'flex-wrap', 'flex-flow', 'flex-grow', 'flex-shrink', 'flex-basis',
        'justify-content', 'justify-items', 'align-items', 'align-content', 'align-self', 'order',
        'gap', 'row-gap', 'column-gap', 'grid-template-columns', 'grid-template-rows', 'grid-column', 'grid-row', 'grid-auto-flow',
        'columns', 'column-count', 'list-style', 'list-style-type', 'vertical-align', 'table-layout',
    ];

    /** Fragmentos que invalidan un valor sin importar la propiedad (se comparan en minúsculas y sin espacios). */
    private const FORBIDDEN_IN_VALUE = ['url(', 'image-set(', 'src(', 'expression', 'javascript', 'vbscript', 'behavior', 'binding', 'data:', '//', '@', '{', '}', '<', '\\', ';'];

    private const DISPLAY_VALUES = ['block', 'inline', 'inline-block', 'flex', 'inline-flex', 'grid', 'inline-grid', 'none', 'table', 'list-item', 'contents'];

    /** Devuelve el CSS saneado y reescrito (sin ámbito): lo que se guarda y se muestra de vuelta en el editor. Cadena vacía si no queda nada. */
    public static function clean(string $css): string
    {
        return self::render(self::parse($css), null);
    }

    /** Devuelve el CSS saneado con el ámbito del widget y las clases renombradas, listo para ir dentro de un `<style>`. */
    public static function scoped(string $css, string $scope): string
    {
        if (preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,40}$/', $scope) !== 1) {
            return '';
        }

        return self::render(self::parse($css), $scope);
    }

    /**
     * @return list<array{media: ?string, selectors: list<string>, declarations: list<array{0: string, 1: string}>}>
     */
    private static function parse(string $css): array
    {
        $css = mb_substr($css, 0, self::MAX_LENGTH * 2);
        $css = (string) preg_replace('~/\*.*?\*/~s', ' ', $css);
        // Fuera todo lo que no es texto de CSS: caracteres de control, `<` (cierre de `<style>`) y la barra invertida (escapes).
        $css = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F<\\\\]/u', '', $css);

        $rules = [];
        $length = strlen($css);
        $position = 0;

        while ($position < $length && count($rules) < self::MAX_RULES) {
            $open = strpos($css, '{', $position);
            $semicolon = strpos($css, ';', $position);

            // Una regla `@` sin bloque (`@import ...;`, `@charset ...;`) se salta entera.
            if ($semicolon !== false && ($open === false || $semicolon < $open)) {
                $position = $semicolon + 1;

                continue;
            }

            if ($open === false) {
                break;
            }

            $prelude = trim(substr($css, $position, $open - $position));
            $close = self::closingBrace($css, $open);
            $body = substr($css, $open + 1, $close - $open - 1);
            $position = $close + 1;

            if (str_starts_with($prelude, '@')) {
                $media = self::media($prelude);

                if ($media !== null) {
                    foreach (self::parseRules($body) as $rule) {
                        $rules[] = ['media' => $media] + $rule;
                    }
                }

                continue;
            }

            $rule = self::rule($prelude, $body);

            if ($rule !== null) {
                $rules[] = ['media' => null] + $rule;
            }
        }

        return array_slice($rules, 0, self::MAX_RULES);
    }

    /**
     * Las reglas de estilo (sin `@`) de un bloque `@media`; una regla `@` anidada se ignora.
     *
     * @return list<array{selectors: list<string>, declarations: list<array{0: string, 1: string}>}>
     */
    private static function parseRules(string $css): array
    {
        $rules = [];
        $length = strlen($css);
        $position = 0;

        while ($position < $length) {
            $open = strpos($css, '{', $position);

            if ($open === false) {
                break;
            }

            $prelude = trim(substr($css, $position, $open - $position));
            $close = self::closingBrace($css, $open);
            $position = $close + 1;

            if (str_starts_with($prelude, '@')) {
                continue;
            }

            $rule = self::rule($prelude, substr($css, $open + 1, $close - $open - 1));

            if ($rule !== null) {
                $rules[] = $rule;
            }
        }

        return $rules;
    }

    /** Posición de la llave que cierra la que abre en `$open` (o el final del texto si falta). */
    private static function closingBrace(string $css, int $open): int
    {
        $depth = 0;
        $length = strlen($css);

        for ($i = $open; $i < $length; $i++) {
            if ($css[$i] === '{') {
                $depth++;
            } elseif ($css[$i] === '}' && --$depth === 0) {
                return $i;
            }
        }

        return $length;
    }

    /** `(min-width: 600px) and (max-width: 900px)`, o `null` si la condición no es una de esas. */
    private static function media(string $prelude): ?string
    {
        if (preg_match('/^@media\s+(.+)$/is', $prelude, $match) !== 1) {
            return null;
        }

        $conditions = preg_split('/\s+and\s+/i', trim($match[1]));

        if ($conditions === false || $conditions === [] || count($conditions) > 2) {
            return null;
        }

        $clean = [];

        foreach ($conditions as $condition) {
            if (preg_match('/^\(\s*(min|max)-width\s*:\s*(\d{1,4})px\s*\)$/i', trim($condition), $part) !== 1) {
                return null;
            }

            $clean[] = '('.strtolower($part[1]).'-width: '.$part[2].'px)';
        }

        return '@media '.implode(' and ', $clean);
    }

    /**
     * @return array{selectors: list<string>, declarations: list<array{0: string, 1: string}>}|null
     */
    private static function rule(string $prelude, string $body): ?array
    {
        $selectors = [];

        foreach (explode(',', $prelude) as $selector) {
            $selector = trim((string) preg_replace('/\s+/', ' ', $selector));

            if ($selector !== '' && self::isSafeSelector($selector)) {
                $selectors[] = $selector;
            }
        }

        $declarations = self::declarations($body);

        return $selectors === [] || $declarations === [] ? null : ['selectors' => $selectors, 'declarations' => $declarations];
    }

    private static function isSafeSelector(string $selector): bool
    {
        if (strlen($selector) > self::MAX_SELECTOR_LENGTH || preg_match('/^[A-Za-z0-9_\-\s.#>+~*:()\[\]="\'^$|]+$/', $selector) !== 1) {
            return false;
        }

        // El ámbito del widget ya lo limita, pero estos selectores no tienen sentido dentro de él y se descartan.
        return preg_match('/(^|[\s>+~])(html|body|:root|:host)\b/i', $selector) !== 1;
    }

    /** @return list<array{0: string, 1: string}> */
    private static function declarations(string $body): array
    {
        $declarations = [];

        foreach (explode(';', $body) as $declaration) {
            $parts = explode(':', $declaration, 2);

            if (count($parts) !== 2) {
                continue;
            }

            $property = strtolower(trim($parts[0]));
            $value = trim((string) preg_replace('/\s*!\s*important\s*$/i', '', trim($parts[1])));

            if (! in_array($property, self::PROPERTIES, true) || ! self::isSafeValue($property, $value)) {
                continue;
            }

            $declarations[] = [$property, (string) preg_replace('/\s+/', ' ', $value)];

            if (count($declarations) >= self::MAX_DECLARATIONS) {
                break;
            }
        }

        return $declarations;
    }

    private static function isSafeValue(string $property, string $value): bool
    {
        if ($value === '' || strlen($value) > self::MAX_VALUE_LENGTH) {
            return false;
        }

        $compact = strtolower((string) preg_replace('/\s+/', '', $value));

        foreach (self::FORBIDDEN_IN_VALUE as $fragment) {
            if (str_contains($compact, $fragment)) {
                return false;
            }
        }

        if (preg_match('/^[A-Za-z0-9\s.,#%()+\-*\/"\'!:]+$/', $value) !== 1) {
            return false;
        }

        return match ($property) {
            'position' => in_array(strtolower($value), ['static', 'relative'], true),
            'display' => in_array(strtolower($value), self::DISPLAY_VALUES, true),
            // Un degradado es la única imagen de fondo posible: nunca una dirección.
            'background-image' => preg_match('/^(repeating-)?(linear|radial|conic)-gradient\(/i', $value) === 1,
            // `background` puede traer una imagen: solo se admite sin función de imagen distinta de un degradado.
            'background' => ! preg_match('/image\(|cross-fade\(|element\(|paint\(/i', $value),
            default => true,
        };
    }

    /**
     * @param  list<array{media: ?string, selectors: list<string>, declarations: list<array{0: string, 1: string}>}>  $rules
     */
    private static function render(array $rules, ?string $scope): string
    {
        $out = [];
        $media = null;
        $inMedia = false;

        foreach ($rules as $rule) {
            if ($rule['media'] !== $media) {
                if ($inMedia) {
                    $out[] = '}';
                }

                $media = $rule['media'];
                $inMedia = $media !== null;

                if ($inMedia) {
                    $out[] = $media.' {';
                }
            }

            $indent = $inMedia ? '  ' : '';
            $selectors = array_map(static fn (string $selector): string => self::scopeSelector($selector, $scope), $rule['selectors']);
            $out[] = $indent.implode(', ', $selectors).' {';

            foreach ($rule['declarations'] as [$property, $value]) {
                $out[] = "{$indent}  {$property}: {$value};";
            }

            $out[] = $indent.'}';
        }

        if ($inMedia) {
            $out[] = '}';
        }

        return implode("\n", $out);
    }

    private static function scopeSelector(string $selector, ?string $scope): string
    {
        if ($scope === null) {
            return $selector;
        }

        $renamed = (string) preg_replace('/\.([A-Za-z_][A-Za-z0-9_-]*)/', '.lwc-$1', $selector);

        return ".{$scope} {$renamed}";
    }
}
