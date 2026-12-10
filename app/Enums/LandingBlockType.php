<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Tipos de bloque de la landing: la lista blanca cerrada (plan 022, DA-3; plan 033). Un tipo fuera de esta
 * lista no se guarda ni se renderiza. Los bloques `event_info`, `calls`, `tracks`, `category` y `sponsors` no guardan copia de datos:
 * se leen del evento al mostrar la página. `sponsors` (plan 033, DA-13) muestra los patrocinadores del evento agrupados por su
 * categoría (el «Nivel»); guarda solo qué categorías mostrar (todas, o las elegidas por id) y lo que el organizador personaliza.
 * `category` (plan 033, DA-11) guarda solo el id de la categoría de propuesta
 * (`SubmissionType`) y los textos y toggles que el organizador personaliza; el nombre y las convocatorias de esa categoría
 * se leen de ella al mostrar la página, en la landing del evento y en la de cada convocatoria. Los bloques `call_*` (plan 033) son las secciones de la landing de
 * una CONVOCATORIA: solo se admiten en la landing de una convocatoria y leen sus fechas, ejes, formulario y
 * demás convocatorias al mostrar la página; guardan solo los textos que el organizador personaliza. El bloque
 * `site_header` y `site_footer` son el encabezado y el pie del sitio (plan 033, DA-10): fijos, no se eligen de la
 * biblioteca; la landing del evento siempre los tiene (con valores por defecto si nadie los editó), van arriba y abajo,
 * una vez cada uno, y las páginas de sus convocatorias los leen de ahí.
 * `custom_html` (plan 038, F4) es el widget «HTML personalizado»: HTML por idioma y CSS propio, saneados en el servidor; sin JavaScript.
 * `button` (plan 038, F2) es el widget Botón: etiqueta por idioma, enlace (https o ancla), aspecto y alineación; no lee datos del evento.
 * `video` (plan 038, F5) es el widget Video: una dirección de YouTube o Vimeo que el servidor reduce a proveedor e identificador y pinta en modo sin cookies (`VideoEmbed`).
 * `heading`, `image`, `divider` e `icon` (plan 038, F5) son widgets sencillos: encabezado h1–h6, imagen suelta con texto alternativo obligatorio, separador y un icono del conjunto propio de la landing.
 * `map` (plan 038, F5) es el widget Mapa: una dirección que se muestra con la Maps Embed API de Google si hay clave configurada, o como enlace «Ver en Google Maps» si no (`MapEmbed`).
 */
enum LandingBlockType: string
{
    case Hero = 'hero';
    case RichText = 'rich_text';
    case HtmlText = 'html_text';
    case CustomHtml = 'custom_html';
    case EventInfo = 'event_info';
    case Calls = 'calls';
    case Tracks = 'tracks';
    case Category = 'category';
    case Sponsors = 'sponsors';
    case Lodgings = 'lodgings';
    case Faq = 'faq';
    case ImageGallery = 'image_gallery';
    case Spacer = 'spacer';
    case Button = 'button';
    case Video = 'video';
    case Map = 'map';
    case Heading = 'heading';
    case Image = 'image';
    case Divider = 'divider';
    case Icon = 'icon';
    case Columns = 'columns';
    case SiteHeader = 'site_header';
    case SiteFooter = 'site_footer';
    case CallHero = 'call_hero';
    case CallDates = 'call_dates';
    case CallAxes = 'call_axes';
    case CallRequirements = 'call_requirements';
    case CallSteps = 'call_steps';
    case CallPromos = 'call_promos';

    /** Bloques que se leen del evento o de la convocatoria al mostrar la página y no guardan copia. */
    public function readsFromEvent(): bool
    {
        return in_array($this, [self::EventInfo, self::Calls, self::Tracks, self::Category, self::Sponsors, self::Lodgings, self::CallDates, self::CallAxes, self::CallRequirements, self::CallPromos], true);
    }

    /** ¿Es el encabezado o el pie del sitio? Son fijos: siempre arriba y abajo, solo en la landing del evento, una vez cada uno. */
    public function isChrome(): bool
    {
        return $this === self::SiteHeader || $this === self::SiteFooter;
    }

    /**
     * ¿Puede ir dentro de una columna del bloque «Dos columnas»? (plan 033, DA-12). Esta es la lista blanca ÚNICA: el servidor
     * la hace cumplir y el editor la copia en `NESTABLE_BLOCK_TYPES` (`resources/js/lib/landing-blocks.ts`; una prueba vigila que
     * coincidan). No entran la portada (`hero`, `call_hero`) ni el encabezado y el pie. Otro `columns` cabe aparte, hasta 4 niveles (`LandingColumns::acceptsAt()`, plan 038).
     * Las secciones `call_*` que sí entran solo se admiten, como siempre, en la landing de una convocatoria.
     */
    public function isNestable(): bool
    {
        return in_array($this, [
            self::RichText, self::HtmlText, self::CustomHtml, self::EventInfo, self::Calls, self::Tracks, self::Category, self::Sponsors, self::Lodgings, self::Faq, self::ImageGallery, self::Spacer, self::Button, self::Video, self::Map, self::Heading, self::Image, self::Divider, self::Icon,
            self::CallDates, self::CallAxes, self::CallRequirements, self::CallSteps, self::CallPromos,
        ], true);
    }

    /** ¿Es una sección propia de la landing de una convocatoria? */
    public function isForCall(): bool
    {
        return str_starts_with($this->value, 'call_');
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }
}
