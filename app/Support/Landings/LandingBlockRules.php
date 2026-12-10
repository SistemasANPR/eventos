<?php

declare(strict_types=1);

namespace App\Support\Landings;

use App\Enums\LandingBlockType;
use App\Support\Html\LandingCssSanitizer;
use App\Support\Html\LandingCustomHtmlSanitizer;
use App\Support\Html\LandingHtmlSanitizer;
use App\Support\Html\RichTextSanitizer;
use Closure;
use Illuminate\Support\Str;

/**
 * Reglas del contenido de cada tipo de bloque de la landing (plan 022, DA-3, DA-8, DA-14; CA-022-9 a 13).
 * La forma de cada tipo se declara UNA vez como esquema; de él salen la validación, el rechazo de
 * campos que el tipo no admite, la normalización (recorte, saneado del texto con formato, valores por
 * defecto) y la presentación al editor. Nada de lo que llega del cliente se guarda tal cual: solo
 * sobreviven los campos del esquema. La forma coincide con el borrador del editor
 * (`resources/js/types/landing.ts`, `LandingBlockDraft`): un bloque es `{id, type, ...campos}`.
 *
 * Tipos de campo del esquema:
 * - `text`: texto por idioma (`{es: "...", en: "..."}`), solo idiomas del evento; un idioma vacío es un
 *   texto faltante y no se guarda. Con `required`, el idioma base no puede faltar; con `requiredWhen`, solo
 *   si el campo hermano indicado tiene valor.
 * - `rich`: como `text`, pero con formato; se sanea con `RichTextSanitizer` al guardar.
 * - `html`: como `rich`, pero con la lista blanca más amplia del bloque «Editor de texto» (`LandingHtmlSanitizer`).
 * - `enum`: una de varias opciones fijas (variantes sobre tokens, DA-15); sin valor, el predeterminado.
 * - `url`: enlace `https` externo (nunca `javascript:`, `data:` ni `http`); vacío es «sin enlace».
 * - `link`: como `url`, pero también admite un ancla de la misma página (`#fechas`); con `required`, no puede faltar.
 * - `slug`: identificador de una convocatoria del evento (minúsculas, números y guiones).
 * - `uuid`: identificador de un registro del evento (se guarda en minúsculas); que exista y sea del evento lo comprueba
 *   `LandingBlocks`.
 * - `image`: referencia a una imagen de la landing, `{id}`; el `url` que trae el editor se ignora. La
 *   existencia de la imagen la comprueba la Action.
 * - `ignored`: lo que el cliente usa solo como clave de lista; se acepta y no se guarda.
 * - `list`: lista acotada de objetos.
 * - `nested`: las columnas de un bloque `columns` (cada una con su lista `blocks` de bloques normales); aquí solo se acepta la
 *   clave y `LandingBlocks` valida cada bloque anidado como uno de nivel superior.
 *
 * Esta clase es pura: no toca la base ni el disco.
 */
final class LandingBlockRules
{
    /** Bloques por landing, los de dentro de los contenedores incluidos (plan 038, DA-10: antes 30). */
    public const MAX_BLOCKS = LandingNodes::MAX_NODES;

    /** Tamaño del borrador en JSON (plan 038, DA-10: antes 128 KB). */
    public const MAX_DRAFT_BYTES = LandingNodes::MAX_BYTES;

    public const MAX_IMAGES = 20;

    public const MAX_GALLERY_IMAGES = 12;

    public const MAX_FAQ_ITEMS = 20;

    /** Elementos de la lista de requisitos y de pasos de la landing de una convocatoria (plan 033). */
    public const MAX_CALL_ITEMS = 12;

    /** Iconos del diseño de la landing de convocatoria que se pueden elegir para un paso. */
    public const STEP_ICONS = ['doc', 'enviar', 'lupa', 'premio', 'micro', 'check', 'calendario', 'reloj', 'pin', 'impresora', 'hoja', 'personas', 'plano', 'chip', 'ciudad', 'monedas'];

    public const MAX_RICH_CHARACTERS = 5_000;

    /** HTML del bloque «Editor de texto» (plan 038, F0): por idioma, ya saneado por `LandingHtmlSanitizer`. */
    public const MAX_HTML_CHARACTERS = 20_000;

    /** HTML del widget «HTML personalizado» (plan 038, F4): por idioma, saneado por `LandingCustomHtmlSanitizer`. */
    public const MAX_CUSTOM_HTML_CHARACTERS = 20_000;

    /** CSS del widget «HTML personalizado»: un solo texto, saneado por `LandingCssSanitizer`. */
    public const MAX_CSS_CHARACTERS = LandingCssSanitizer::MAX_LENGTH;

    /** Alineación y tamaño por dispositivo (plan 038, F4): `inherit` = el mismo valor que escritorio. */
    public const INHERIT = 'inherit';

    /** Escala cerrada de margen y relleno del bloque «Editor de texto» (unidades de espaciado del tema). */
    /** El conjunto propio de iconos del widget Icono (el mismo de `call-landing/Icon.tsx`; una prueba vigila que coincidan). */
    public const ICONS = ['hoja', 'personas', 'plano', 'chip', 'ciudad', 'monedas', 'calendario', 'reloj', 'premio', 'pin', 'check', 'doc', 'enviar', 'lupa', 'micro', 'impresora', 'flecha'];

    public const SPACES = ['0', '1', '2', '3', '4', '6', '8'];

    /** Anclas que ya usan las secciones de la página: un bloque no puede tomarlas. */
    public const RESERVED_ANCHORS = ['fechas', 'ejes', 'requisitos', 'pasos', 'preguntas', 'contenido', 'main'];

    /** Enlaces del encabezado y del pie, y convocatorias elegidas para el menú (plan 033, DA-10). */
    public const MAX_HEADER_LINKS = 6;

    public const MAX_FOOTER_LINKS = 8;

    public const MAX_MENU_CALLS = 20;

    /** Bloques de categoría de propuesta que puede tener una landing (plan 033, DA-11). */
    public const MAX_CATEGORY_BLOCKS = 12;

    /** Texto descriptivo de un bloque de categoría: corto, no es un artículo. */
    public const MAX_CATEGORY_BODY_CHARACTERS = 2_000;

    /** Bloques de patrocinadores que puede tener una landing y categorías que puede elegir cada uno (plan 033, DA-13). */
    public const MAX_SPONSORS_BLOCKS = 4;

    public const MAX_SPONSOR_CATEGORIES = 50;

    /** Patrocinadores que muestra la página en total (por bloque): un tope razonable para que la landing no crezca sin límite. */
    public const MAX_SPONSORS_SHOWN = 200;

    /**
     * Esquema de los campos de un tipo de bloque (sin `id` ni `type`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function schema(LandingBlockType $type): array
    {
        $title = ['kind' => 'text', 'max' => 120];

        return match ($type) {
            LandingBlockType::Hero => [
                'title' => ['kind' => 'text', 'max' => 160, 'required' => true],
                'subtitle' => ['kind' => 'text', 'max' => 300],
                'image' => ['kind' => 'image'],
                // Fondo decorativo: la alternativa es opcional (vacía = decorativa).
                'imageAlt' => ['kind' => 'text', 'max' => 160],
                'buttonUrl' => ['kind' => 'url'],
                'buttonLabel' => ['kind' => 'text', 'max' => 60, 'requiredWhen' => 'buttonUrl'],
                'tone' => ['kind' => 'enum', 'values' => ['light', 'accent'], 'default' => 'accent'],
                'align' => ['kind' => 'enum', 'values' => ['start', 'center'], 'default' => 'center'],
            ],
            LandingBlockType::RichText => [
                'html' => ['kind' => 'rich', 'max' => self::MAX_RICH_CHARACTERS, 'required' => true],
                'width' => ['kind' => 'enum', 'values' => ['narrow', 'wide'], 'default' => 'narrow'],
            ],
            LandingBlockType::HtmlText => [
                // Contenido (plan 038, F0): HTML por idioma, saneado en el servidor con `LandingHtmlSanitizer`.
                'html' => ['kind' => 'html', 'max' => self::MAX_HTML_CHARACTERS, 'required' => true],
                // Estilo: opciones cerradas sobre los tokens del tema; nunca CSS libre.
                'align' => ['kind' => 'enum', 'values' => ['start', 'center', 'end', 'justify'], 'default' => 'start'],
                'size' => ['kind' => 'enum', 'values' => ['sm', 'base', 'lg', 'xl'], 'default' => 'base'],
                // Por dispositivo (plan 038, F4): escritorio usa `align` y `size`; tableta y móvil pueden cambiarlos o heredarlos.
                'alignTablet' => ['kind' => 'enum', 'values' => [self::INHERIT, 'start', 'center', 'end', 'justify'], 'default' => self::INHERIT],
                'alignMobile' => ['kind' => 'enum', 'values' => [self::INHERIT, 'start', 'center', 'end', 'justify'], 'default' => self::INHERIT],
                'sizeTablet' => ['kind' => 'enum', 'values' => [self::INHERIT, 'sm', 'base', 'lg', 'xl'], 'default' => self::INHERIT],
                'sizeMobile' => ['kind' => 'enum', 'values' => [self::INHERIT, 'sm', 'base', 'lg', 'xl'], 'default' => self::INHERIT],
                'color' => ['kind' => 'enum', 'values' => ['text', 'muted', 'primary', 'support'], 'default' => 'text'],
                'linkColor' => ['kind' => 'enum', 'values' => ['primary', 'text', 'support'], 'default' => 'primary'],
                'paragraphGap' => ['kind' => 'enum', 'values' => ['sm', 'md', 'lg'], 'default' => 'md'],
                'textColumns' => ['kind' => 'enum', 'values' => ['1', '2', '3'], 'default' => '1'],
                'columnGap' => ['kind' => 'enum', 'values' => ['sm', 'md', 'lg'], 'default' => 'md'],
                'uppercase' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
                // Avanzado: margen y relleno de la escala cerrada, ancho, alineación del bloque, ancla y ocultar por dispositivo.
                'marginTop' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'marginRight' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'marginBottom' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'marginLeft' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'paddingTop' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'paddingRight' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'paddingBottom' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'paddingLeft' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'width' => ['kind' => 'enum', 'values' => ['default', 'narrow', 'wide', 'full'], 'default' => 'default'],
                'blockAlign' => ['kind' => 'enum', 'values' => ['start', 'center', 'end'], 'default' => 'start'],
                'anchor' => ['kind' => 'slug', 'max' => 60],
                'hideMobile' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
                'hideTablet' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
                'hideDesktop' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
            ],
            LandingBlockType::EventInfo => [],
            LandingBlockType::Calls, LandingBlockType::Tracks, LandingBlockType::Lodgings => ['title' => $title],
            LandingBlockType::Category => [
                // La categoría de propuesta (`SubmissionType`) de la que el bloque toma su nombre y sus convocatorias.
                'submissionTypeId' => ['kind' => 'uuid', 'required' => true],
                // Vacío = el nombre de la categoría.
                'title' => $title,
                'body' => ['kind' => 'rich', 'max' => self::MAX_CATEGORY_BODY_CHARACTERS],
                'tone' => ['kind' => 'enum', 'values' => ['light', 'accent'], 'default' => 'light'],
                'align' => ['kind' => 'enum', 'values' => ['start', 'center'], 'default' => 'start'],
                // Qué mostrar de las convocatorias de la categoría: sus estados y fechas, y el botón de enviar propuesta.
                'showCalls' => ['kind' => 'enum', 'values' => ['show', 'hide'], 'default' => 'show'],
                'showButton' => ['kind' => 'enum', 'values' => ['show', 'hide'], 'default' => 'show'],
            ],
            LandingBlockType::Sponsors => [
                // Vacío = el título predeterminado («Patrocinadores»).
                'title' => $title,
                // Todas las categorías de patrocinador del evento (por defecto) o solo las elegidas, en el orden del evento.
                'mode' => ['kind' => 'enum', 'values' => ['all', 'custom'], 'default' => 'all'],
                'categories' => ['kind' => 'list', 'max' => self::MAX_SPONSOR_CATEGORIES, 'fields' => [
                    'key' => ['kind' => 'ignored'],
                    'categoryId' => ['kind' => 'uuid', 'required' => true],
                ]],
                // Nombre de la categoría como subtítulo de cada grupo y, solo con «todas», el grupo de los que no tienen categoría.
                'showCategoryNames' => ['kind' => 'enum', 'values' => ['show', 'hide'], 'default' => 'show'],
                'showUncategorized' => ['kind' => 'enum', 'values' => ['show', 'hide'], 'default' => 'show'],
                'tone' => ['kind' => 'enum', 'values' => ['light', 'accent'], 'default' => 'light'],
                'align' => ['kind' => 'enum', 'values' => ['start', 'center'], 'default' => 'start'],
                'logoSize' => ['kind' => 'enum', 'values' => ['sm', 'md', 'lg'], 'default' => 'md'],
            ],
            LandingBlockType::Faq => [
                'title' => $title,
                'items' => ['kind' => 'list', 'max' => self::MAX_FAQ_ITEMS, 'fields' => [
                    'key' => ['kind' => 'ignored'],
                    'question' => ['kind' => 'text', 'max' => 200, 'required' => true],
                    'answer' => ['kind' => 'rich', 'max' => self::MAX_RICH_CHARACTERS, 'required' => true],
                ]],
            ],
            LandingBlockType::ImageGallery => [
                'title' => $title,
                'images' => ['kind' => 'list', 'max' => self::MAX_GALLERY_IMAGES, 'fields' => [
                    'key' => ['kind' => 'ignored'],
                    'image' => ['kind' => 'image', 'required' => true],
                    'alt' => ['kind' => 'text', 'max' => 160, 'required' => true],
                ]],
            ],
            LandingBlockType::Spacer => [
                'size' => ['kind' => 'enum', 'values' => ['sm', 'md', 'lg'], 'default' => 'md'],
            ],
            LandingBlockType::Button => [
                // Contenido: etiqueta por idioma y enlace (https o un ancla `#nombre` de la misma página).
                'label' => ['kind' => 'text', 'max' => 60, 'required' => true],
                'url' => ['kind' => 'link', 'required' => true],
                'newTab' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
                // Estilo: opciones cerradas sobre los tokens del tema.
                'variant' => ['kind' => 'enum', 'values' => ['primary', 'secondary'], 'default' => 'primary'],
                'size' => ['kind' => 'enum', 'values' => ['sm', 'md', 'lg'], 'default' => 'md'],
                'align' => ['kind' => 'enum', 'values' => ['start', 'center', 'end'], 'default' => 'start'],
                'fullWidth' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
                // Por dispositivo (plan 038, F4): escritorio usa `align` y `size`; tableta y móvil pueden cambiarlos o heredarlos.
                'alignTablet' => ['kind' => 'enum', 'values' => [self::INHERIT, 'start', 'center', 'end'], 'default' => self::INHERIT],
                'alignMobile' => ['kind' => 'enum', 'values' => [self::INHERIT, 'start', 'center', 'end'], 'default' => self::INHERIT],
                'sizeTablet' => ['kind' => 'enum', 'values' => [self::INHERIT, 'sm', 'md', 'lg'], 'default' => self::INHERIT],
                'sizeMobile' => ['kind' => 'enum', 'values' => [self::INHERIT, 'sm', 'md', 'lg'], 'default' => self::INHERIT],
                // Avanzado: margen vertical de la escala cerrada y ocultar por dispositivo.
                'marginTop' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'marginBottom' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'hideMobile' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
                'hideTablet' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
                'hideDesktop' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
            ],
            LandingBlockType::Video => [
                // Contenido: la dirección de un video de YouTube o Vimeo (el servidor la reduce a proveedor e id) y su título accesible.
                'url' => ['kind' => 'video', 'required' => true],
                'title' => ['kind' => 'text', 'max' => 100],
                // Estilo: proporción y ancho de listas cerradas.
                'ratio' => ['kind' => 'enum', 'values' => ['16-9', '4-3', '1-1'], 'default' => '16-9'],
                'width' => ['kind' => 'enum', 'values' => ['full', 'wide', 'narrow'], 'default' => 'full'],
                // Avanzado: margen vertical y ocultar por dispositivo.
                'marginTop' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'marginBottom' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'hideMobile' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
                'hideTablet' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
                'hideDesktop' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
            ],
            LandingBlockType::Heading => [
                // Contenido: el texto por idioma y el nivel de encabezado (h1–h6).
                'text' => ['kind' => 'text', 'max' => 160, 'required' => true],
                'level' => ['kind' => 'enum', 'values' => ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], 'default' => 'h2'],
                // Estilo: alineación por dispositivo (escritorio manda; tableta y móvil la heredan salvo valor propio).
                'align' => ['kind' => 'enum', 'values' => ['start', 'center', 'end'], 'default' => 'start'],
                'alignTablet' => ['kind' => 'enum', 'values' => [self::INHERIT, 'start', 'center', 'end'], 'default' => self::INHERIT],
                'alignMobile' => ['kind' => 'enum', 'values' => [self::INHERIT, 'start', 'center', 'end'], 'default' => self::INHERIT],
                'marginTop' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'marginBottom' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'hideMobile' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
                'hideTablet' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
                'hideDesktop' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
            ],
            LandingBlockType::Image => [
                // Contenido: la imagen (del disco de landings, ya validada al subirla) y su texto alternativo, obligatorio en el idioma base.
                'image' => ['kind' => 'image', 'required' => true],
                'alt' => ['kind' => 'text', 'max' => 160, 'required' => true],
                'width' => ['kind' => 'enum', 'values' => ['full', 'wide', 'narrow'], 'default' => 'full'],
                'align' => ['kind' => 'enum', 'values' => ['start', 'center', 'end'], 'default' => 'center'],
                'marginTop' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'marginBottom' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'hideMobile' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
                'hideTablet' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
                'hideDesktop' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
            ],
            LandingBlockType::Divider => [
                'line' => ['kind' => 'enum', 'values' => ['solid', 'dashed', 'dotted'], 'default' => 'solid'],
                'width' => ['kind' => 'enum', 'values' => ['full', 'wide', 'narrow'], 'default' => 'full'],
                'marginTop' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'marginBottom' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'hideMobile' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
                'hideTablet' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
                'hideDesktop' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
            ],
            LandingBlockType::Icon => [
                // El conjunto propio de iconos de la landing (`Icon` de call-landing); sin etiqueta el icono es decorativo.
                'icon' => ['kind' => 'enum', 'values' => self::ICONS, 'default' => 'check'],
                'label' => ['kind' => 'text', 'max' => 100],
                'size' => ['kind' => 'enum', 'values' => ['sm', 'md', 'lg'], 'default' => 'md'],
                'color' => ['kind' => 'enum', 'values' => ['primary', 'text', 'muted', 'support'], 'default' => 'primary'],
                'align' => ['kind' => 'enum', 'values' => ['start', 'center', 'end'], 'default' => 'center'],
                'marginTop' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'marginBottom' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'hideMobile' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
                'hideTablet' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
                'hideDesktop' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
            ],
            LandingBlockType::Map => [
                // Contenido: la dirección o el lugar (texto único, no por idioma) y un título accesible por idioma. La clave de Google nunca se guarda aquí.
                'query' => ['kind' => 'query', 'required' => true],
                'title' => ['kind' => 'text', 'max' => 100],
                // Estilo: zoom y altura de listas cerradas.
                'zoom' => ['kind' => 'enum', 'values' => MapEmbed::ZOOMS, 'default' => MapEmbed::DEFAULT_ZOOM],
                'height' => ['kind' => 'enum', 'values' => ['sm', 'md', 'lg'], 'default' => 'md'],
                // Avanzado: margen vertical y ocultar por dispositivo.
                'marginTop' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'marginBottom' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'hideMobile' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
                'hideTablet' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
                'hideDesktop' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
            ],
            LandingBlockType::CustomHtml => [
                // Código (plan 038, F4): HTML por idioma y CSS propio, siempre saneados en el servidor. Sin JavaScript (DA-2).
                'html' => ['kind' => 'custom_html', 'max' => self::MAX_CUSTOM_HTML_CHARACTERS, 'required' => true],
                'css' => ['kind' => 'css', 'max' => self::MAX_CSS_CHARACTERS],
                // Avanzado: margen vertical, ancla y ocultar por dispositivo.
                'marginTop' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'marginBottom' => ['kind' => 'enum', 'values' => self::SPACES, 'default' => '0'],
                'anchor' => ['kind' => 'slug', 'max' => 60],
                'hideMobile' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
                'hideTablet' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
                'hideDesktop' => ['kind' => 'enum', 'values' => ['off', 'on'], 'default' => 'off'],
            ],
            LandingBlockType::SiteHeader => [
                'brand' => ['kind' => 'text', 'max' => 60, 'required' => true],
                'tagline' => ['kind' => 'text', 'max' => 100],
                'url' => ['kind' => 'url'],
                // Logotipo del evento junto al nombre y estilo de la barra (sobre tokens, nunca colores libres).
                'logo' => ['kind' => 'enum', 'values' => ['show', 'hide'], 'default' => 'show'],
                'style' => ['kind' => 'enum', 'values' => ['brand', 'light'], 'default' => 'brand'],
                'links' => ['kind' => 'list', 'max' => self::MAX_HEADER_LINKS, 'fields' => [
                    'key' => ['kind' => 'ignored'],
                    'label' => ['kind' => 'text', 'max' => 40, 'required' => true],
                    'url' => ['kind' => 'link', 'required' => true],
                ]],
                'ctaUrl' => ['kind' => 'link'],
                'ctaLabel' => ['kind' => 'text', 'max' => 30, 'requiredWhen' => 'ctaUrl'],
                // Convocatorias del menú: todas las publicadas (por defecto) o las que se elijan, en el orden elegido.
                'callsMode' => ['kind' => 'enum', 'values' => ['all', 'custom'], 'default' => 'all'],
                'calls' => ['kind' => 'list', 'max' => self::MAX_MENU_CALLS, 'fields' => [
                    'key' => ['kind' => 'ignored'],
                    'slug' => ['kind' => 'slug', 'required' => true],
                ]],
            ],
            LandingBlockType::SiteFooter => [
                'title' => ['kind' => 'text', 'max' => 80],
                'text' => ['kind' => 'text', 'max' => 300],
                'links' => ['kind' => 'list', 'max' => self::MAX_FOOTER_LINKS, 'fields' => [
                    'key' => ['kind' => 'ignored'],
                    'label' => ['kind' => 'text', 'max' => 40, 'required' => true],
                    'url' => ['kind' => 'link', 'required' => true],
                ]],
                'ctaUrl' => ['kind' => 'link'],
                'ctaLabel' => ['kind' => 'text', 'max' => 30, 'requiredWhen' => 'ctaUrl'],
                'copyright' => ['kind' => 'text', 'max' => 120],
            ],
            LandingBlockType::CallHero => [
                // Vacío = el dato de la convocatoria (título, descripción) o del evento (nombre, logotipo).
                'title' => ['kind' => 'text', 'max' => 160],
                'eventLine' => ['kind' => 'text', 'max' => 160],
                'lede' => ['kind' => 'text', 'max' => 600],
                'notice' => ['kind' => 'text', 'max' => 200],
                'image' => ['kind' => 'image'],
                'imageAlt' => ['kind' => 'text', 'max' => 160, 'requiredWhen' => 'image'],
            ],
            LandingBlockType::CallDates => [
                'timezoneLabel' => ['kind' => 'text', 'max' => 20],
                'resultsLabel' => ['kind' => 'text', 'max' => 80],
                'venueName' => ['kind' => 'text', 'max' => 160],
                'venueNote' => ['kind' => 'text', 'max' => 200, 'requiredWhen' => 'venueName'],
            ],
            LandingBlockType::CallAxes => [
                'title' => $title,
                'intro' => ['kind' => 'text', 'max' => 300],
            ],
            LandingBlockType::CallRequirements => [
                'title' => $title,
                'intro' => ['kind' => 'text', 'max' => 300],
                'items' => ['kind' => 'list', 'max' => self::MAX_CALL_ITEMS, 'fields' => [
                    'key' => ['kind' => 'ignored'],
                    'text' => ['kind' => 'text', 'max' => 300, 'required' => true],
                ]],
                'buttonLabel' => ['kind' => 'text', 'max' => 60],
            ],
            LandingBlockType::CallSteps => [
                'title' => $title,
                'items' => ['kind' => 'list', 'max' => self::MAX_CALL_ITEMS, 'fields' => [
                    'key' => ['kind' => 'ignored'],
                    'icon' => ['kind' => 'enum', 'values' => self::STEP_ICONS, 'default' => 'doc'],
                    'title' => ['kind' => 'text', 'max' => 60, 'required' => true],
                    'text' => ['kind' => 'text', 'max' => 200, 'required' => true],
                ]],
            ],
            LandingBlockType::CallPromos => [
                'buttonLabel' => ['kind' => 'text', 'max' => 60],
            ],
            LandingBlockType::Columns => [
                // Contenedor de 1 a 4 columnas, cada una un hueco donde se agregan bloques (plan 033, DA-12): relación de anchos (solo con
                // dos columnas), alineación vertical y espacio entre ellas.
                // Nombre de la sección en el navegador de estructura del editor (plan 038): solo del editor, no sale a la página pública.
                'name' => ['kind' => 'text', 'max' => 60],
                'ratio' => ['kind' => 'enum', 'values' => LandingColumns::RATIOS, 'default' => '50-50'],
                'valign' => ['kind' => 'enum', 'values' => LandingColumns::ALIGNS, 'default' => 'start'],
                'gap' => ['kind' => 'enum', 'values' => LandingColumns::GAPS, 'default' => 'md'],
                // Disposición (plan 038, F4): rejilla (proporción fija) o flexible (las columnas se reparten el ancho y saltan de línea).
                'layout' => ['kind' => 'enum', 'values' => LandingColumns::LAYOUTS, 'default' => 'grid'],
                'justify' => ['kind' => 'enum', 'values' => LandingColumns::JUSTIFIES, 'default' => 'start'],
                // Las columnas (1 a 4), cada una con su lista de bloques: las valida `LandingBlocks` (necesita el evento y el tipo de landing).
                'columns' => ['kind' => 'nested'],
            ],
        };
    }

    /** ¿Es un ancla que ya usa la página (sus secciones, sus títulos `t-*` o las clases `cl-*` de la landing de convocatoria)? */
    public static function anchorIsReserved(string $anchor): bool
    {
        return in_array($anchor, self::RESERVED_ANCHORS, true) || str_starts_with($anchor, 't-') || str_starts_with($anchor, 'cl-');
    }

    /**
     * Valida y normaliza los campos de un bloque. Devuelve el contenido limpio y los errores por campo
     * (ruta relativa al bloque, p. ej. `items.0.question.es`); con errores el contenido no sirve.
     *
     * @param  array<array-key, mixed>  $fields  el bloque sin `id` ni `type`
     * @param  list<string>  $locales  idiomas del evento (los únicos admitidos como clave de un texto)
     * @return array{content: array<string, mixed>, errors: array<string, string>}
     */
    public static function check(LandingBlockType $type, array $fields, array $locales, string $baseLocale): array
    {
        $errors = [];

        $clean = self::walk(self::schema($type), $fields, '', $locales, $baseLocale, $errors);

        return ['content' => $clean, 'errors' => $errors];
    }

    /**
     * Identificadores de imagen que referencia un contenido ya normalizado.
     *
     * @param  array<string, mixed>  $content
     * @return list<string>
     */
    public static function imageIds(LandingBlockType $type, array $content): array
    {
        return array_values(array_unique(self::collectImages(self::schema($type), $content)));
    }

    /**
     * El contenido guardado tal como lo edita el cliente (`LandingBlockDraft`): todo texto con una clave por
     * idioma del evento (vacía si falta), las imágenes con su URL de editor, los enlaces vacíos como cadena
     * vacía y cada elemento de lista con una clave de cliente.
     *
     * @param  array<string, mixed>  $content
     * @param  list<string>  $locales
     * @param  Closure(string): ?string  $imageUrl
     * @return array<string, mixed>
     */
    public static function present(LandingBlockType $type, array $content, array $locales, Closure $imageUrl, string $keyPrefix): array
    {
        return self::presentFields(self::schema($type), $content, $locales, $imageUrl, $keyPrefix);
    }

    /**
     * @param  array<string, array<string, mixed>>  $schema
     * @param  array<array-key, mixed>  $data
     * @param  list<string>  $locales
     * @param  Closure(string): ?string  $imageUrl
     * @return array<string, mixed>
     */
    private static function presentFields(array $schema, array $data, array $locales, Closure $imageUrl, string $keyPrefix): array
    {
        $out = [];

        foreach ($schema as $name => $field) {
            $value = $data[$name] ?? null;

            $out[$name] = match ($field['kind']) {
                'text', 'rich', 'html', 'custom_html' => self::presentText($value, $locales),
                'css' => is_string($value) ? $value : '',
                'enum' => (string) ($value ?? $field['default']),
                'url', 'link', 'slug', 'uuid', 'video', 'query' => is_string($value) ? $value : '',
                'image' => self::presentImage($value, $imageUrl),
                'ignored' => $keyPrefix,
                'nested' => self::presentColumns($value, $locales, $imageUrl, $keyPrefix),
                default => self::presentList($field, $value, $locales, $imageUrl, "{$keyPrefix}-{$name}"),
            };
        }

        return $out;
    }

    /**
     * @param  Closure(string): ?string  $imageUrl
     * @return array{id: string, url: string}|null
     */
    private static function presentImage(mixed $value, Closure $imageUrl): ?array
    {
        if (! is_array($value) || ! is_string($value['id'] ?? null)) {
            return null;
        }

        $url = $imageUrl($value['id']);

        return $url === null ? null : ['id' => $value['id'], 'url' => $url];
    }

    /**
     * @param  list<string>  $locales
     * @return array<string, string>
     */
    private static function presentText(mixed $value, array $locales): array
    {
        $out = [];

        foreach ($locales as $locale) {
            $text = is_array($value) ? ($value[$locale] ?? '') : '';
            $out[$locale] = is_string($text) ? $text : '';
        }

        return $out;
    }

    /**
     * Las columnas de un bloque `columns` para el editor (`DraftColumn[]`, de 1 a 4): cada una con una clave de cliente y sus
     * bloques, cada bloque presentado como uno de nivel superior. Sin columnas guardadas salen las dos de por defecto.
     *
     * @param  list<string>  $locales
     * @param  Closure(string): ?string  $imageUrl
     * @return list<array{id: string, blocks: list<array<string, mixed>>}>
     */
    private static function presentColumns(mixed $value, array $locales, Closure $imageUrl, string $keyPrefix): array
    {
        $columns = is_array($value) ? array_values($value) : [];
        $count = $columns === [] ? LandingColumns::DEFAULT_COLUMNS : min(count($columns), LandingColumns::MAX_COLUMNS);
        $out = [];

        foreach (range(0, $count - 1) as $position) {
            $blocks = [];
            $column = $columns[$position] ?? null;

            foreach (is_array($column) && is_array($column['blocks'] ?? null) ? $column['blocks'] : [] as $child) {
                $child = (array) $child;
                $type = LandingBlockType::tryFrom((string) ($child['type'] ?? ''));

                // Cabe lo anidable y otro contenedor (plan 038, F1); la profundidad ya la validó el servidor al guardar.
                if ($type !== null && ($type->isNestable() || $type === LandingBlockType::Columns)) {
                    $id = (string) ($child['id'] ?? "{$keyPrefix}-{$position}-".count($blocks));
                    $blocks[] = ['id' => $id, 'type' => $type->value, ...self::present($type, $child, $locales, $imageUrl, $id)];
                }
            }

            $out[] = ['id' => "{$keyPrefix}-column-{$position}", 'blocks' => $blocks];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  list<string>  $locales
     * @param  Closure(string): ?string  $imageUrl
     * @return list<array<string, mixed>>
     */
    private static function presentList(array $field, mixed $value, array $locales, Closure $imageUrl, string $keyPrefix): array
    {
        /** @var array<string, array<string, mixed>> $fields */
        $fields = $field['fields'];
        $items = [];

        foreach (is_array($value) ? array_values($value) : [] as $index => $item) {
            $items[] = self::presentFields($fields, (array) $item, $locales, $imageUrl, "{$keyPrefix}-{$index}");
        }

        return $items;
    }

    /**
     * @param  array<string, array<string, mixed>>  $schema
     * @param  array<array-key, mixed>  $data
     * @param  list<string>  $locales
     * @param  array<string, string>  $errors
     * @return array<string, mixed>
     */
    private static function walk(array $schema, array $data, string $path, array $locales, string $baseLocale, array &$errors): array
    {
        foreach (array_keys($data) as $key) {
            if (! is_string($key) || ! isset($schema[$key])) {
                $errors[self::join($path, (string) $key)] = self::message('landings.errors.unknown_field');
            }
        }

        $clean = [];

        foreach ($schema as $name => $field) {
            if ($field['kind'] === 'ignored') {
                continue;
            }

            $fieldPath = self::join($path, $name);
            $value = $data[$name] ?? null;
            $required = ($field['required'] ?? false) === true
                || (isset($field['requiredWhen']) && ($clean[$field['requiredWhen']] ?? null) !== null);

            $clean[$name] = match ($field['kind']) {
                'text' => self::text($value, $field, $required, 'plain', $fieldPath, $locales, $baseLocale, $errors),
                'rich' => self::text($value, $field, $required, 'rich', $fieldPath, $locales, $baseLocale, $errors),
                'html' => self::text($value, $field, $required, 'html', $fieldPath, $locales, $baseLocale, $errors),
                'custom_html' => self::text($value, $field, $required, 'custom_html', $fieldPath, $locales, $baseLocale, $errors),
                'css' => self::css($value, $field, $fieldPath, $errors),
                'enum' => self::option($value, $field, $fieldPath, $errors),
                'url' => self::url($value, $fieldPath, $errors),
                'link' => self::link($value, $required, $fieldPath, $errors),
                'video' => self::video($value, $required, $fieldPath, $errors),
                'query' => self::mapQuery($value, $required, $fieldPath, $errors),
                'slug' => self::slug($value, $required, $fieldPath, $errors, (int) ($field['max'] ?? 100)),
                'uuid' => self::uuid($value, $required, $fieldPath, $errors),
                'image' => self::image($value, $required, $fieldPath, $errors),
                // Las columnas las completa `LandingBlocks` (necesita el evento y el tipo de landing).
                'nested' => null,
                default => self::items($value, $field, $fieldPath, $locales, $baseLocale, $errors),
            };
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  list<string>  $locales
     * @param  array<string, string>  $errors
     * @return array<string, string>|null
     */
    private static function text(mixed $value, array $field, bool $required, string $format, string $path, array $locales, string $baseLocale, array &$errors): ?array
    {
        if ($value !== null && (! is_array($value) || ($value !== [] && array_is_list($value)))) {
            $errors[$path] = self::message('landings.errors.invalid');

            return null;
        }

        $clean = [];

        foreach ((array) $value as $locale => $text) {
            if (! is_string($locale) || ! in_array($locale, $locales, true)) {
                $errors[self::join($path, (string) $locale)] = self::message('landings.errors.locale_not_offered');

                continue;
            }

            if ($text === null) {
                continue;
            }

            if (! is_string($text)) {
                $errors[self::join($path, $locale)] = self::message('landings.errors.invalid');

                continue;
            }

            $text = trim($text);
            $max = (int) $field['max'];

            if (mb_strlen($text) > $max) {
                $errors[self::join($path, $locale)] = self::message('landings.errors.too_long', ['max' => $max]);

                continue;
            }

            $text = match ($format) {
                'rich' => RichTextSanitizer::clean($text),
                'html' => LandingHtmlSanitizer::clean($text),
                'custom_html' => LandingCustomHtmlSanitizer::clean($text),
                default => $text,
            };

            if ($text !== '') {
                $clean[$locale] = $text;
            }
        }

        if ($required && ! isset($clean[$baseLocale]) && ! isset($errors[self::join($path, $baseLocale)])) {
            $errors[self::join($path, $baseLocale)] = self::message('landings.errors.required');
        }

        return $clean === [] ? null : $clean;
    }

    /**
     * El CSS propio del widget «HTML personalizado»: un solo texto (no cambia por idioma), con tope de tamaño; se guarda saneado y
     * vuelto a escribir por `LandingCssSanitizer`, así que lo descartado no vuelve. `null` si no queda nada.
     *
     * @param  array<string, mixed>  $field
     * @param  array<string, string>  $errors
     */
    private static function css(mixed $value, array $field, string $path, array &$errors): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value)) {
            $errors[$path] = self::message('landings.errors.invalid');

            return null;
        }

        $max = (int) $field['max'];

        if (mb_strlen($value) > $max) {
            $errors[$path] = self::message('landings.errors.too_long', ['max' => $max]);

            return null;
        }

        $clean = LandingCssSanitizer::clean($value);

        return $clean === '' ? null : $clean;
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<string, string>  $errors
     */
    private static function option(mixed $value, array $field, string $path, array &$errors): string
    {
        /** @var list<string> $values */
        $values = $field['values'];

        if ($value === null || $value === '') {
            return (string) $field['default'];
        }

        if (is_scalar($value) && in_array((string) $value, $values, true)) {
            return (string) $value;
        }

        $errors[$path] = self::message('landings.errors.invalid');

        return (string) $field['default'];
    }

    /** @param  array<string, string>  $errors */
    private static function url(mixed $value, string $path, array &$errors): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value)) {
            $errors[$path] = self::message('landings.errors.invalid');

            return null;
        }

        $value = trim($value);
        $parts = parse_url($value);

        // Solo `https` con servidor, sin credenciales, espacios ni caracteres de control.
        $valid = strlen($value) <= 2048
            && is_array($parts)
            && ($parts['scheme'] ?? null) === 'https'
            && isset($parts['host']) && $parts['host'] !== ''
            && ! isset($parts['user'], $parts['pass'])
            && preg_match('/[\s\x00-\x1F\x7F]/', $value) !== 1
            && filter_var($value, FILTER_VALIDATE_URL) !== false;

        if (! $valid) {
            $errors[$path] = self::message('landings.errors.url_https');

            return null;
        }

        return $value;
    }

    /**
     * Enlace de la barra o del pie: `https` externo (las mismas reglas que `url`) o un ancla de la misma página.
     *
     * @param  array<string, string>  $errors
     */
    private static function link(mixed $value, bool $required, string $path, array &$errors): ?string
    {
        if ($value === null || $value === '') {
            if ($required) {
                $errors[$path] = self::message('landings.errors.required');
            }

            return null;
        }

        if (is_string($value) && preg_match('/^#[A-Za-z0-9_-]{1,60}$/', trim($value)) === 1) {
            return trim($value);
        }

        $before = count($errors);
        $url = self::url($value, $path, $errors);

        if (count($errors) > $before) {
            $errors[$path] = self::message('landings.errors.link');
        }

        return $url;
    }

    /**
     * Dirección de un video de YouTube o Vimeo (plan 038, F5, DA-11): se reconoce con `VideoEmbed` y se guarda la dirección canónica
     * (sin parámetros, hora de inicio ni listas); cualquier otra dirección se rechaza.
     *
     * @param  array<string, string>  $errors
     */
    private static function video(mixed $value, bool $required, string $path, array &$errors): ?string
    {
        if ($value === null || $value === '') {
            if ($required) {
                $errors[$path] = self::message('landings.errors.required');
            }

            return null;
        }

        $video = is_string($value) ? VideoEmbed::parse($value) : null;

        if ($video === null) {
            $errors[$path] = self::message('landings.errors.video_url');

            return null;
        }

        return VideoEmbed::watchUrl($video);
    }

    /**
     * Dirección o lugar del widget Mapa (plan 038, F5): una sola línea de texto sin caracteres de control, de hasta
     * `MapEmbed::MAX_QUERY_LENGTH`. Solo viaja codificada como parámetro de Google, nunca como parte de una dirección.
     *
     * @param  array<string, string>  $errors
     */
    private static function mapQuery(mixed $value, bool $required, string $path, array &$errors): ?string
    {
        $text = is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', $value)) : '';

        if ($text === '') {
            if ($required || ($value !== null && $value !== '')) {
                $errors[$path] = self::message('landings.errors.required');
            }

            return null;
        }

        if (mb_strlen($text) > MapEmbed::MAX_QUERY_LENGTH || preg_match('/\p{C}/u', $text) === 1) {
            $errors[$path] = self::message('landings.errors.map_query');

            return null;
        }

        return $text;
    }

    /** @param  array<string, string>  $errors */
    private static function slug(mixed $value, bool $required, string $path, array &$errors, int $max = 100): ?string
    {
        if ($value === null || $value === '') {
            if ($required) {
                $errors[$path] = self::message('landings.errors.required');
            }

            return null;
        }

        if (! is_string($value) || strlen($value) > $max || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $value) !== 1) {
            $errors[$path] = self::message('landings.errors.invalid');

            return null;
        }

        return $value;
    }

    /** @param  array<string, string>  $errors */
    private static function uuid(mixed $value, bool $required, string $path, array &$errors): ?string
    {
        if ($value === null || $value === '') {
            if ($required) {
                $errors[$path] = self::message('landings.errors.required');
            }

            return null;
        }

        if (! is_string($value) || ! Str::isUuid($value)) {
            $errors[$path] = self::message('landings.errors.invalid');

            return null;
        }

        return strtolower($value);
    }

    /**
     * @param  array<string, string>  $errors
     * @return array{id: string}|null
     */
    private static function image(mixed $value, bool $required, string $path, array &$errors): ?array
    {
        if ($value === null) {
            if ($required) {
                $errors[$path] = self::message('landings.errors.required');
            }

            return null;
        }

        // El editor manda `{id, url}`: solo el identificador se conserva (la URL la construye el servidor).
        if (! is_array($value) || array_is_list($value) || ! is_string($value['id'] ?? null) || ! Str::isUuid($value['id'])
            || array_diff(array_keys($value), ['id', 'url']) !== []) {
            $errors[$path] = self::message('landings.errors.invalid');

            return null;
        }

        return ['id' => strtolower($value['id'])];
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  list<string>  $locales
     * @param  array<string, string>  $errors
     * @return list<array<string, mixed>>
     */
    private static function items(mixed $value, array $field, string $path, array $locales, string $baseLocale, array &$errors): array
    {
        $value ??= [];

        if (! is_array($value) || ! array_is_list($value)) {
            $errors[$path] = self::message('landings.errors.invalid');

            return [];
        }

        $max = isset($field['max']) ? (int) $field['max'] : count($value);

        if (count($value) > $max) {
            $errors[$path] = self::message('landings.errors.too_many', ['max' => $max]);

            return [];
        }

        /** @var array<string, array<string, mixed>> $fields */
        $fields = $field['fields'];
        $items = [];

        foreach ($value as $index => $item) {
            $itemPath = self::join($path, (string) $index);

            if (! is_array($item) || ($item !== [] && array_is_list($item))) {
                $errors[$itemPath] = self::message('landings.errors.invalid');

                continue;
            }

            $items[] = self::walk($fields, $item, $itemPath, $locales, $baseLocale, $errors);
        }

        return $items;
    }

    /**
     * @param  array<string, array<string, mixed>>  $schema
     * @param  array<array-key, mixed>  $data
     * @return list<string>
     */
    private static function collectImages(array $schema, array $data): array
    {
        $found = [];

        foreach ($schema as $name => $field) {
            $value = $data[$name] ?? null;

            if ($field['kind'] === 'image' && is_array($value) && is_string($value['id'] ?? null)) {
                $found[] = $value['id'];
            } elseif ($field['kind'] === 'nested' && is_array($value)) {
                foreach (LandingColumns::childrenOf(['type' => LandingBlockType::Columns->value, 'columns' => $value]) as $child) {
                    $childType = LandingBlockType::tryFrom((string) ($child['type'] ?? ''));

                    if ($childType !== null) {
                        $found = [...$found, ...self::collectImages(self::schema($childType), $child)];
                    }
                }
            } elseif ($field['kind'] === 'list' && is_array($value)) {
                /** @var array<string, array<string, mixed>> $fields */
                $fields = $field['fields'];

                foreach ($value as $item) {
                    $found = [...$found, ...self::collectImages($fields, (array) $item)];
                }
            }
        }

        return $found;
    }

    /**
     * Mensaje traducido. `__()` puede devolver un arreglo si la clave apunta a un grupo; aquí siempre es una cadena.
     *
     * @param  array<string, int|string>  $replace
     */
    private static function message(string $key, array $replace = []): string
    {
        $message = __($key, $replace);

        return is_string($message) ? $message : $key;
    }

    private static function join(string $path, string $key): string
    {
        return $path === '' ? $key : "{$path}.{$key}";
    }
}
