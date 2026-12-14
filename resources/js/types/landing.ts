import type { CallState, PublicCall, PublicTrack } from '@/types/call';
import type { CallLandingData, CallRouteSlugs, LandingIconName } from '@/types/call-landing';
import type { TimeFormat } from '@/types/event';
import type { Translations } from '@/types/inertia';

/*
 * Contrato de tipos de la landing del evento (plan 022). Dos mitades:
 *
 *  1. `PublicLandingBlock`: lo que recibe el sitio público. Ya resuelto en el servidor: textos en el
 *     idioma pedido (o el base), fechas e identificadores listos para mostrar, URLs de imágenes
 *     construidas. Nunca incluye el borrador ni identificadores internos.
 *  2. `LandingBlockDraft`: el borrador que edita el organizador, con cada texto en todos los idiomas
 *     del evento. Lo que el editor envía a `saveDraft` y `publish`; el servidor valida cada bloque
 *     con su clase de reglas y fija los identificadores (los `id` que genera el cliente se ignoran).
 */

/** Tipos de bloque de la lista blanca (DA-3): coincide con `App\Enums\LandingBlockType`. */
export type LandingBlockType =
    | 'hero'
    | 'rich_text'
    | 'html_text'
    | 'custom_html'
    | 'event_info'
    | 'calls'
    | 'tracks'
    | 'category'
    | 'sponsors'
    | 'lodgings'
    | 'faq'
    | 'image_gallery'
    | 'button'
    | 'video'
    | 'map'
    | 'heading'
    | 'image'
    | 'divider'
    | 'icon'
    | 'spacer'
    | 'columns'
    | 'site_header'
    | 'site_footer'
    | CallLandingBlockType;

/** Secciones propias de la landing de una convocatoria (plan 033). */
export type CallLandingBlockType = 'call_hero' | 'call_dates' | 'call_axes' | 'call_requirements' | 'call_steps' | 'call_promos';

/** Variantes de aspecto (DA-15): sobre tokens, nunca colores libres. */
export type LandingTone = 'light' | 'accent';
export type LandingAlign = 'start' | 'center';
export type LandingWidth = 'narrow' | 'wide';
export type LandingSpacerSize = 'sm' | 'md' | 'lg';

/* ------------------------------------------------------------------ */
/* Sitio público: bloques ya resueltos                                  */
/* ------------------------------------------------------------------ */

interface PublicBlockBase {
    /** Identificador del bloque (generado por el servidor); solo sirve de clave de lista. */
    id: string;
}

/** Botón con enlace `https` externo. */
export interface PublicLandingButton {
    label: string;
    url: string;
}

export interface PublicHeroBlock extends PublicBlockBase {
    type: 'hero';
    title: string;
    subtitle: string | null;
    /** URL de la imagen de fondo ya construida por el servidor, o `null`. */
    imageUrl: string | null;
    imageAlt: string | null;
    button: PublicLandingButton | null;
    tone: LandingTone;
    align: LandingAlign;
}

export interface PublicRichTextBlock extends PublicBlockBase {
    type: 'rich_text';
    /** HTML ya saneado por el servidor (`RichTextSanitizer`). */
    html: string;
    width: LandingWidth;
}

/** Opciones del bloque «Editor de texto» (plan 038, F0): todas cerradas, sobre los tokens del tema; nunca CSS libre. */
export type HtmlTextAlign = 'start' | 'center' | 'end' | 'justify';
export type HtmlTextSize = 'sm' | 'base' | 'lg' | 'xl';
export type HtmlTextColor = 'text' | 'muted' | 'primary' | 'support';
export type HtmlTextLinkColor = 'primary' | 'text' | 'support';
export type HtmlTextGap = 'sm' | 'md' | 'lg';
export type HtmlTextColumns = '1' | '2' | '3';
export type HtmlTextSpace = '0' | '1' | '2' | '3' | '4' | '6' | '8';
export type HtmlTextWidth = 'default' | 'narrow' | 'wide' | 'full';
export type HtmlTextBlockAlign = 'start' | 'center' | 'end';
export type HtmlTextToggle = 'off' | 'on';

/** Valor de tableta o móvil (plan 038, F4): `inherit` = el mismo que escritorio. */
export type Inheritable<Value extends string> = Value | 'inherit';

/** Estilo y ajustes avanzados del bloque «Editor de texto»: los mismos en el borrador y en el sitio público. */
export interface HtmlTextOptions {
    align: HtmlTextAlign;
    alignTablet: Inheritable<HtmlTextAlign>;
    alignMobile: Inheritable<HtmlTextAlign>;
    size: HtmlTextSize;
    sizeTablet: Inheritable<HtmlTextSize>;
    sizeMobile: Inheritable<HtmlTextSize>;
    color: HtmlTextColor;
    linkColor: HtmlTextLinkColor;
    paragraphGap: HtmlTextGap;
    textColumns: HtmlTextColumns;
    columnGap: HtmlTextGap;
    uppercase: HtmlTextToggle;
    marginTop: HtmlTextSpace;
    marginRight: HtmlTextSpace;
    marginBottom: HtmlTextSpace;
    marginLeft: HtmlTextSpace;
    paddingTop: HtmlTextSpace;
    paddingRight: HtmlTextSpace;
    paddingBottom: HtmlTextSpace;
    paddingLeft: HtmlTextSpace;
    width: HtmlTextWidth;
    blockAlign: HtmlTextBlockAlign;
    hideMobile: HtmlTextToggle;
    hideTablet: HtmlTextToggle;
    hideDesktop: HtmlTextToggle;
}

/** «Editor de texto»: HTML con la lista blanca amplia (títulos, subrayado, citas, imágenes…), más estilo y ajustes avanzados. */
export interface PublicHtmlTextBlock extends PublicBlockBase, HtmlTextOptions {
    type: 'html_text';
    /** HTML ya saneado por el servidor (`LandingHtmlSanitizer`). */
    html: string;
    /** Ancla de la página (`id` del bloque, para enlaces `#ancla`), o `null`. */
    anchor: string | null;
}

/** Lo que comparten los widgets sencillos en su pestaña Avanzado (plan 038, F4 y F5): margen vertical y ocultar por dispositivo. */
export interface WidgetBasicOptions {
    marginTop: HtmlTextSpace;
    marginBottom: HtmlTextSpace;
    hideMobile: HtmlTextToggle;
    hideTablet: HtmlTextToggle;
    hideDesktop: HtmlTextToggle;
}

/** Opciones comunes del widget «HTML personalizado» (plan 038, F4). */
export type CustomHtmlOptions = WidgetBasicOptions;

/** Proporciones y anchos del widget Video (plan 038, F5). */
export type VideoRatio = '16-9' | '4-3' | '1-1';
export type VideoWidth = 'full' | 'wide' | 'narrow';

/** Opciones del widget Video (plan 038, F5, DA-11): proporción y ancho, más lo común de los widgets sencillos. */
export interface VideoOptions extends WidgetBasicOptions {
    ratio: VideoRatio;
    width: VideoWidth;
}

/** Video incrustado: el servidor reduce la dirección a proveedor e id y entrega el marco ya construido, siempre sin cookies. */
export interface PublicVideoBlock extends PublicBlockBase, VideoOptions {
    type: 'video';
    provider: 'youtube' | 'vimeo';
    /** Dirección del marco (`youtube-nocookie.com` o `player.vimeo.com` con `dnt=1`); nunca viene del texto del organizador. */
    embedUrl: string;
    /** La dirección del video, para el enlace de respaldo. */
    watchUrl: string;
    /** Título accesible del marco, o `null` (se usa uno genérico). */
    title: string | null;
}

/** Opciones de lista cerrada de los widgets Encabezado, Imagen, Separador e Icono (plan 038, F5). */
export type HeadingLevel = 'h1' | 'h2' | 'h3' | 'h4' | 'h5' | 'h6';
export type WidgetAlign = 'start' | 'center' | 'end';
export type WidgetWidth = 'full' | 'wide' | 'narrow';
export type DividerLine = 'solid' | 'dashed' | 'dotted';
export type IconSize = 'sm' | 'md' | 'lg';
export type IconColor = 'primary' | 'text' | 'muted' | 'support';

export interface HeadingOptions extends WidgetBasicOptions {
    level: HeadingLevel;
    align: WidgetAlign;
    alignTablet: Inheritable<WidgetAlign>;
    alignMobile: Inheritable<WidgetAlign>;
}

export interface ImageOptions extends WidgetBasicOptions {
    width: WidgetWidth;
    align: WidgetAlign;
}

export interface DividerOptions extends WidgetBasicOptions {
    line: DividerLine;
    width: WidgetWidth;
}

export interface IconOptions extends WidgetBasicOptions {
    icon: LandingIconName;
    size: IconSize;
    color: IconColor;
    align: WidgetAlign;
}

/** Encabezado: el texto en el idioma pedido y su nivel (h1 a h6). */
export interface PublicHeadingBlock extends PublicBlockBase, HeadingOptions {
    type: 'heading';
    text: string;
}

/** Imagen suelta: `imageUrl` vacío solo ocurre en el lienzo del editor (aún sin imagen); el servidor omite una imagen que no existe. */
export interface PublicImageBlock extends PublicBlockBase, ImageOptions {
    type: 'image';
    imageUrl: string;
    alt: string;
}

export interface PublicDividerBlock extends PublicBlockBase, DividerOptions {
    type: 'divider';
}

/** Icono del conjunto propio de la landing; con `label` es informativo, sin él es decorativo. */
export interface PublicIconBlock extends PublicBlockBase, IconOptions {
    type: 'icon';
    label: string | null;
}

/** Zoom y altura del widget Mapa (plan 038, F5). */
export type MapZoom = '10' | '12' | '14' | '16' | '18';
export type MapHeight = 'sm' | 'md' | 'lg';

/** Opciones del widget Mapa (plan 038, F5, DA-3): zoom y altura, más lo común de los widgets sencillos. */
export interface MapOptions extends WidgetBasicOptions {
    zoom: MapZoom;
    height: MapHeight;
}

/** Mapa: con clave de la Maps Embed API el servidor entrega `embedUrl` (`mode: 'embed'`); sin ella solo el enlace de respaldo. */
export interface PublicMapBlock extends PublicBlockBase, MapOptions {
    type: 'map';
    mode: 'embed' | 'link';
    /** La dirección del marco, o `null` sin clave. La clave no se guarda en la landing: se lee de la configuración al mostrar. */
    embedUrl: string | null;
    /** Enlace «Ver en Google Maps»; no necesita clave. */
    linkUrl: string;
    /** La dirección o el lugar, para mostrarla junto al enlace. */
    query: string;
    /** Título accesible del marco, o `null` (se usa uno genérico). */
    title: string | null;
    /** Solo en el lienzo del editor: si el servidor tiene la clave (`ready`) o el mapa quedará como enlace (`missing_key`). */
    editorNote?: 'ready' | 'missing_key';
}

/** «HTML personalizado»: el HTML y el CSS ya saneados por el servidor; el CSS viene acotado a `.{scope}` (vacío en la vista previa del editor). */
export interface PublicCustomHtmlBlock extends PublicBlockBase, CustomHtmlOptions {
    type: 'custom_html';
    html: string;
    css: string;
    scope: string;
    anchor: string | null;
}

/** Datos del evento, tomados del evento (no se copian a la landing). */
export interface PublicEventInfoBlock extends PublicBlockBase {
    type: 'event_info';
    name: string;
    description: string | null;
    /** Instantes en UTC (ISO 8601). */
    startsAt: string;
    endsAt: string;
    /** Zona IANA del evento, solo para mostrar las fechas. */
    timezone: string;
    timeFormat: TimeFormat;
    venueName: string | null;
    city: string | null;
}

/** Convocatoria publicada del evento, con el estado calculado al mostrar la página. */
export interface PublicLandingCall {
    title: string;
    /** Nombre del tipo de propuesta, ya traducido. */
    submissionType: string;
    state: CallState;
    /** Instantes en UTC (ISO 8601). */
    opensAt: string;
    closesAt: string;
    timezone: string;
    timeFormat: TimeFormat;
    /** URL de la página de la convocatoria; `null` si no está abierta (botón bloqueado, DA-17). */
    registerUrl: string | null;
}

export interface PublicCallsBlock extends PublicBlockBase {
    type: 'calls';
    /** Título de la sección; `null` usa el texto predeterminado. */
    title: string | null;
    calls: PublicLandingCall[];
}

/** Un hospedaje del bloque «Directorio de hospedajes»: solo campos públicos (plan 041). */
export interface PublicLodgingCard {
    name: string;
    address: string | null;
    stars: number | null;
    rate: string | null;
    bookingUrl: string | null;
}

export interface PublicLodgingsBlock extends PublicBlockBase {
    type: 'lodgings';
    title: string | null;
    lodgings: PublicLodgingCard[];
    /** Página de hospedajes del evento, si está publicada; con ella el bloque ofrece «Ver todos». */
    pageUrl: string | null;
}

export interface PublicTracksBlock extends PublicBlockBase {
    type: 'tracks';
    title: string | null;
    tracks: PublicTrack[];
}

/**
 * Categoría de propuesta (plan 033, DA-11): su nombre y sus convocatorias publicadas se leen de ella al mostrar la página.
 * El servidor omite el bloque si la categoría ya no existe; `missing` solo lo pone el lienzo del editor, para avisar
 * (`unset`: aún sin categoría elegida; `gone`: la categoría ya no existe).
 */
export interface PublicCategoryBlock extends PublicBlockBase {
    type: 'category';
    /** Nombre de la categoría, ya traducido. */
    name: string;
    /** Título propio; `null` usa el nombre de la categoría. */
    title: string | null;
    /** HTML ya saneado; `null` si no hay texto. */
    bodyHtml: string | null;
    tone: LandingTone;
    align: LandingAlign;
    /** Muestra el estado y las fechas de cada convocatoria. */
    showCalls: boolean;
    /** Muestra el botón de enviar propuesta de cada convocatoria. */
    showButton: boolean;
    calls: PublicLandingCall[];
    missing?: 'unset' | 'gone';
}

/** Tamaño de los logotipos de un bloque de patrocinadores. */
export type SponsorLogoSize = 'sm' | 'md' | 'lg';

/** Un patrocinador tal como lo ve el público: solo su nombre, su sitio web (`http`/`https`) y la dirección pública de su logotipo. */
export interface PublicSponsor {
    name: string;
    url: string | null;
    logoUrl: string | null;
}

/** Los patrocinadores de una categoría; `name` es `null` cuando el bloque oculta los nombres de categoría. */
export interface PublicSponsorGroup {
    name: string | null;
    sponsors: PublicSponsor[];
}

/**
 * Patrocinadores del evento agrupados por su categoría (plan 033, DA-13): se leen del evento al mostrar la página. El servidor
 * omite el bloque si no hay patrocinadores que mostrar; `empty` solo lo pone el lienzo del editor, para avisar.
 */
export interface PublicSponsorsBlock extends PublicBlockBase {
    type: 'sponsors';
    /** Título propio; `null` usa el predeterminado («Patrocinadores»). */
    title: string | null;
    tone: LandingTone;
    align: LandingAlign;
    logoSize: SponsorLogoSize;
    groups: PublicSponsorGroup[];
    empty?: boolean;
}

export interface PublicFaqItem {
    question: string;
    /** HTML ya saneado. */
    answerHtml: string;
}

export interface PublicFaqBlock extends PublicBlockBase {
    type: 'faq';
    title: string | null;
    items: PublicFaqItem[];
}

export interface PublicGalleryImage {
    url: string;
    alt: string;
}

export interface PublicImageGalleryBlock extends PublicBlockBase {
    type: 'image_gallery';
    title: string | null;
    images: PublicGalleryImage[];
}

/** Opciones del bloque «Botón» (plan 038, F2): todas cerradas, sobre los tokens del tema. */
export type ButtonVariant = 'primary' | 'secondary';
export type ButtonSize = 'sm' | 'md' | 'lg';

export interface ButtonOptions {
    newTab: HtmlTextToggle;
    variant: ButtonVariant;
    size: ButtonSize;
    sizeTablet: Inheritable<ButtonSize>;
    sizeMobile: Inheritable<ButtonSize>;
    align: HtmlTextBlockAlign;
    alignTablet: Inheritable<HtmlTextBlockAlign>;
    alignMobile: Inheritable<HtmlTextBlockAlign>;
    fullWidth: HtmlTextToggle;
    marginTop: HtmlTextSpace;
    marginBottom: HtmlTextSpace;
    hideMobile: HtmlTextToggle;
    hideTablet: HtmlTextToggle;
    hideDesktop: HtmlTextToggle;
}

/** «Botón»: texto y enlace (https externo o ancla) ya resueltos, más sus opciones. */
export interface PublicButtonBlock extends PublicBlockBase, ButtonOptions {
    type: 'button';
    label: string;
    url: string;
}

export interface PublicSpacerBlock extends PublicBlockBase {
    type: 'spacer';
    size: LandingSpacerSize;
}

/** Relación de anchos de las dos columnas, de la primera a la segunda. */
export type LandingColumnRatio = '50-50' | '33-67' | '67-33';
export type LandingGap = 'sm' | 'md' | 'lg';

/** Disposición del contenedor (plan 038, F4): rejilla con proporción fija o flexible; y el reparto horizontal de las columnas flexibles. */
export type LandingLayout = 'grid' | 'flex';
export type LandingJustify = 'start' | 'center' | 'end' | 'between';

/** Una columna: sus bloques ya resueltos, cada uno como uno de nivel superior. Puede estar vacía. */
export interface PublicColumn {
    blocks: PublicLandingBlock[];
}

/** «Columnas / Contenedor» (plan 033, DA-12): de 1 a 4 columnas, cada una un hueco con los bloques que se le agregaron. */
export interface PublicColumnsBlock extends PublicBlockBase {
    type: 'columns';
    ratio: LandingColumnRatio;
    /** Alineación vertical de las columnas. */
    valign: LandingAlign;
    gap: LandingGap;
    layout: LandingLayout;
    justify: LandingJustify;
    /** De 1 a 4 columnas; en móvil se apilan. */
    columns: PublicColumn[];
}

/* Secciones de la landing de una convocatoria (plan 033): ya resueltas; las fechas, el estado y el botón al formulario salen de la propia convocatoria. */

export interface PublicCallHeroBlock extends PublicBlockBase {
    type: 'call_hero';
    title: string;
    /** Línea bajo el título (el evento). */
    eventLine: string;
    lede: string;
    notice: string | null;
    /** Portada propia de la convocatoria; sin ella se usa el logotipo del evento. */
    imageUrl: string | null;
    imageAlt: string | null;
}

export interface PublicCallDatesBlock extends PublicBlockBase {
    type: 'call_dates';
    timezoneLabel: string | null;
    resultsLabel: string | null;
    venue: { name: string; note: string } | null;
}

export interface PublicCallAxesBlock extends PublicBlockBase {
    type: 'call_axes';
    /** Vacío = el título de la página automática de la convocatoria. */
    title: string;
    intro: string;
}

export interface PublicCallRequirementsBlock extends PublicBlockBase {
    type: 'call_requirements';
    title: string;
    intro: string | null;
    /** Texto con partes en negrita entre `**`. Vacío = los requisitos de la página automática. */
    items: string[];
    buttonLabel: string;
}

export interface PublicCallStep {
    icon: LandingIconName;
    title: string;
    text: string;
}

export interface PublicCallStepsBlock extends PublicBlockBase {
    type: 'call_steps';
    title: string;
    steps: PublicCallStep[];
}

/** La portada propia de otra convocatoria (la imagen de su landing publicada), por la dirección de su página. */
export interface PublicCallPromoCover {
    url: string;
    coverUrl: string;
}

export interface PublicCallPromosBlock extends PublicBlockBase {
    type: 'call_promos';
    /** Vacío = el texto del botón de la página automática. */
    buttonLabel: string;
    promos: PublicCallPromoCover[];
}

export type PublicLandingBlock =
    | PublicCallHeroBlock
    | PublicCallDatesBlock
    | PublicCallAxesBlock
    | PublicCallRequirementsBlock
    | PublicCallStepsBlock
    | PublicCallPromosBlock
    | PublicHeroBlock
    | PublicRichTextBlock
    | PublicHtmlTextBlock
    | PublicCustomHtmlBlock
    | PublicVideoBlock
    | PublicMapBlock
    | PublicHeadingBlock
    | PublicImageBlock
    | PublicDividerBlock
    | PublicIconBlock
    | PublicEventInfoBlock
    | PublicCallsBlock
    | PublicTracksBlock
    | PublicCategoryBlock
    | PublicSponsorsBlock
    | PublicLodgingsBlock
    | PublicFaqBlock
    | PublicImageGalleryBlock
    | PublicButtonBlock
    | PublicSpacerBlock
    | PublicColumnsBlock
    | PublicSiteHeaderBlock
    | PublicSiteFooterBlock;

/** Enlace del encabezado o del pie: `https` externo o un ancla de la misma página (`#fechas`). */
export interface SiteLink {
    label: string;
    url: string;
}

export type SiteHeaderStyle = 'brand' | 'light';

/**
 * Encabezado del sitio (plan 033, DA-10): nombre, subtítulo, logotipo, enlaces, botón y convocatorias del menú. Lo publica la
 * landing del evento y lo usan también las páginas de sus convocatorias. Siempre existe: sin edición, el de por defecto.
 */
export interface SiteHeaderData {
    brand: string;
    tagline: string | null;
    url: string | null;
    logoUrl?: string | null;
    style?: SiteHeaderStyle;
    links?: SiteLink[];
    cta?: SiteLink | null;
    /** Convocatorias publicadas que van al menú (todas o las elegidas, en el orden elegido). */
    calls?: SiteLink[];
}

export interface PublicSiteHeaderBlock extends PublicBlockBase, SiteHeaderData {
    type: 'site_header';
}

/** Pie del sitio: título, texto, enlaces, botón y derechos. */
export interface SiteFooterData {
    title: string;
    text: string | null;
    links: SiteLink[];
    cta: SiteLink | null;
    copyright: string;
}

export interface PublicSiteFooterBlock extends PublicBlockBase, SiteFooterData {
    type: 'site_footer';
}

/** Prop `landing` de `Events/Show`: `null` (o ausente) conserva la página actual del evento. */
export interface PublicLanding {
    blocks: PublicLandingBlock[];
}

/* ------------------------------------------------------------------ */
/* Editor: borrador con textos por idioma                              */
/* ------------------------------------------------------------------ */

/** Un texto por idioma del evento: `{ es: 'Hola', en: 'Hello' }`. Una clave ausente o vacía es un texto faltante. */
export type LocalizedText = Record<string, string>;

/**
 * Imagen del borrador. El bloque guarda solo el identificador (`id`); `url` es la ruta autenticada
 * con que el editor la ve (solo lectura: el servidor la ignora al guardar).
 */
export interface DraftImageRef {
    id: string;
    url: string;
}

interface DraftBlockBase {
    /** Generado por el servidor. Un bloque nuevo lleva uno temporal del cliente (`new-…`) que el servidor reemplaza. */
    id: string;
}

export interface DraftHeroBlock extends DraftBlockBase {
    type: 'hero';
    title: LocalizedText;
    subtitle: LocalizedText;
    image: DraftImageRef | null;
    imageAlt: LocalizedText;
    buttonLabel: LocalizedText;
    /** `https` externo o vacío (sin botón). */
    buttonUrl: string;
    tone: LandingTone;
    align: LandingAlign;
}

export interface DraftRichTextBlock extends DraftBlockBase {
    type: 'rich_text';
    html: LocalizedText;
    width: LandingWidth;
}

/** «Editor de texto» del borrador: el HTML en cada idioma del evento, el estilo y los ajustes avanzados (`anchor` vacío = sin ancla). */
export interface DraftHtmlTextBlock extends DraftBlockBase, HtmlTextOptions {
    type: 'html_text';
    html: LocalizedText;
    anchor: string;
}

/** «HTML personalizado» del borrador: HTML por idioma y CSS propio (un solo texto); `anchor` vacío = sin ancla. */
export interface DraftCustomHtmlBlock extends DraftBlockBase, CustomHtmlOptions {
    type: 'custom_html';
    html: LocalizedText;
    css: string;
    anchor: string;
}

/** Video del borrador: la dirección de YouTube o Vimeo (el servidor la reduce a su forma canónica) y su título accesible por idioma. */
export interface DraftVideoBlock extends DraftBlockBase, VideoOptions {
    type: 'video';
    url: string;
    title: LocalizedText;
}

/** Mapa del borrador: la dirección o el lugar (un texto, no por idioma) y su título accesible por idioma. Nunca lleva la clave de Google. */
export interface DraftMapBlock extends DraftBlockBase, MapOptions {
    type: 'map';
    query: string;
    title: LocalizedText;
}

export interface DraftHeadingBlock extends DraftBlockBase, HeadingOptions {
    type: 'heading';
    text: LocalizedText;
}

/** Imagen suelta del borrador: la imagen subida (o `null` aún) y su texto alternativo por idioma, obligatorio en el idioma base. */
export interface DraftImageBlock extends DraftBlockBase, ImageOptions {
    type: 'image';
    image: DraftImageRef | null;
    alt: LocalizedText;
}

export interface DraftDividerBlock extends DraftBlockBase, DividerOptions {
    type: 'divider';
}

export interface DraftIconBlock extends DraftBlockBase, IconOptions {
    type: 'icon';
    label: LocalizedText;
}

export interface DraftEventInfoBlock extends DraftBlockBase {
    type: 'event_info';
}

export interface DraftCallsBlock extends DraftBlockBase {
    type: 'calls';
    title: LocalizedText;
}

export interface DraftLodgingsBlock extends DraftBlockBase {
    type: 'lodgings';
    title: LocalizedText;
}

export interface DraftTracksBlock extends DraftBlockBase {
    type: 'tracks';
    title: LocalizedText;
}

/** Bloque de una categoría de propuesta, elegida por su id (plan 033, DA-11). Sin categoría elegida (`''`) no se puede guardar. */
export interface DraftCategoryBlock extends DraftBlockBase {
    type: 'category';
    /** Id de la categoría de propuesta del evento. */
    submissionTypeId: string;
    /** Vacío = el nombre de la categoría. */
    title: LocalizedText;
    body: LocalizedText;
    tone: LandingTone;
    align: LandingAlign;
    showCalls: 'show' | 'hide';
    showButton: 'show' | 'hide';
}

/** Una categoría de patrocinador elegida por un bloque de patrocinadores (`categoryId`), con su clave de lista del cliente. */
export interface DraftSponsorCategory {
    key: string;
    categoryId: string;
}

/** Bloque de patrocinadores (plan 033, DA-13): todas las categorías (`all`) o solo las elegidas (`custom`). */
export interface DraftSponsorsBlock extends DraftBlockBase {
    type: 'sponsors';
    /** Vacío = el título predeterminado. */
    title: LocalizedText;
    mode: 'all' | 'custom';
    categories: DraftSponsorCategory[];
    showCategoryNames: 'show' | 'hide';
    /** Solo cuenta con `all`. */
    showUncategorized: 'show' | 'hide';
    tone: LandingTone;
    align: LandingAlign;
    logoSize: SponsorLogoSize;
}

export interface DraftFaqItem {
    /** Clave de lista del cliente; el servidor no la guarda. */
    key: string;
    question: LocalizedText;
    answer: LocalizedText;
}

export interface DraftFaqBlock extends DraftBlockBase {
    type: 'faq';
    title: LocalizedText;
    items: DraftFaqItem[];
}

export interface DraftGalleryImage {
    key: string;
    image: DraftImageRef;
    alt: LocalizedText;
}

export interface DraftImageGalleryBlock extends DraftBlockBase {
    type: 'image_gallery';
    title: LocalizedText;
    images: DraftGalleryImage[];
}

/** «Botón» del borrador: el texto en cada idioma del evento y la dirección (vacía = aún sin enlace). */
export interface DraftButtonBlock extends DraftBlockBase, ButtonOptions {
    type: 'button';
    label: LocalizedText;
    url: string;
}

export interface DraftSpacerBlock extends DraftBlockBase {
    type: 'spacer';
    size: LandingSpacerSize;
}

/** Enlace editable del encabezado o del pie. `url` es `https` externo o un ancla (`#fechas`). */
export interface DraftSiteLink {
    /** Clave de lista del cliente; el servidor no la guarda. */
    key: string;
    label: LocalizedText;
    url: string;
}

/** Convocatoria elegida para el menú del encabezado, por la dirección de su página. */
export interface DraftMenuCall {
    key: string;
    slug: string;
}

/** Encabezado del sitio: fijo, solo en la landing del evento, una vez y siempre arriba (plan 033, DA-10). */
export interface DraftSiteHeaderBlock extends DraftBlockBase {
    type: 'site_header';
    brand: LocalizedText;
    tagline: LocalizedText;
    url: string;
    logo: 'show' | 'hide';
    style: SiteHeaderStyle;
    links: DraftSiteLink[];
    ctaLabel: LocalizedText;
    ctaUrl: string;
    /** `all`: todas las convocatorias publicadas; `custom`: las de `calls`, en ese orden. */
    callsMode: 'all' | 'custom';
    calls: DraftMenuCall[];
}

/** Pie del sitio: fijo, solo en la landing del evento, una vez y siempre abajo. */
export interface DraftSiteFooterBlock extends DraftBlockBase {
    type: 'site_footer';
    title: LocalizedText;
    text: LocalizedText;
    links: DraftSiteLink[];
    ctaLabel: LocalizedText;
    ctaUrl: string;
    copyright: LocalizedText;
}

/**
 * Una columna del bloque «Dos columnas»: un hueco con los bloques que se le agregaron. `id` es una clave de cliente (el
 * servidor no la guarda).
 */
export interface DraftColumn {
    id: string;
    blocks: ColumnChild[];
}

/** «Columnas / Contenedor» (plan 033, DA-12): columnas vacías donde se agregan bloques; un contenedor cabe dentro de otro hasta 4 niveles (plan 038). `ratio` solo cuenta con dos columnas. */
export interface DraftColumnsBlock extends DraftBlockBase {
    type: 'columns';
    /** Nombre de la sección en el navegador de estructura (solo del editor; vacío = «Sección N»). */
    name?: LocalizedText;
    ratio: LandingColumnRatio;
    valign: LandingAlign;
    gap: LandingGap;
    layout: LandingLayout;
    justify: LandingJustify;
    /** De 1 a 4 columnas (dos por defecto). */
    columns: DraftColumn[];
}

/* Secciones de la landing de una convocatoria (plan 033): borrador con textos por idioma. */

export interface DraftCallHeroBlock extends DraftBlockBase {
    type: 'call_hero';
    /** Vacío = el título de la convocatoria. */
    title: LocalizedText;
    /** Vacío = el nombre del evento. */
    eventLine: LocalizedText;
    /** Vacío = la descripción de la convocatoria. */
    lede: LocalizedText;
    notice: LocalizedText;
    /** Vacío = el logotipo del evento. */
    image: DraftImageRef | null;
    imageAlt: LocalizedText;
}

export interface DraftCallDatesBlock extends DraftBlockBase {
    type: 'call_dates';
    timezoneLabel: LocalizedText;
    resultsLabel: LocalizedText;
    venueName: LocalizedText;
    venueNote: LocalizedText;
}

export interface DraftCallAxesBlock extends DraftBlockBase {
    type: 'call_axes';
    title: LocalizedText;
    intro: LocalizedText;
}

export interface DraftTextItem {
    key: string;
    text: LocalizedText;
}

export interface DraftCallRequirementsBlock extends DraftBlockBase {
    type: 'call_requirements';
    title: LocalizedText;
    intro: LocalizedText;
    items: DraftTextItem[];
    buttonLabel: LocalizedText;
}

export interface DraftStepItem {
    key: string;
    icon: LandingIconName;
    title: LocalizedText;
    text: LocalizedText;
}

export interface DraftCallStepsBlock extends DraftBlockBase {
    type: 'call_steps';
    title: LocalizedText;
    items: DraftStepItem[];
}

export interface DraftCallPromosBlock extends DraftBlockBase {
    type: 'call_promos';
    buttonLabel: LocalizedText;
}

/** Las secciones propias de la landing de una convocatoria. */
export type CallLandingBlockDraft =
    DraftCallHeroBlock | DraftCallDatesBlock | DraftCallAxesBlock | DraftCallRequirementsBlock | DraftCallStepsBlock | DraftCallPromosBlock;

export type LandingBlockDraft =
    | CallLandingBlockDraft
    | DraftHeroBlock
    | DraftRichTextBlock
    | DraftHtmlTextBlock
    | DraftCustomHtmlBlock
    | DraftVideoBlock
    | DraftMapBlock
    | DraftHeadingBlock
    | DraftImageBlock
    | DraftDividerBlock
    | DraftIconBlock
    | DraftEventInfoBlock
    | DraftCallsBlock
    | DraftTracksBlock
    | DraftCategoryBlock
    | DraftSponsorsBlock
    | DraftLodgingsBlock
    | DraftFaqBlock
    | DraftImageGalleryBlock
    | DraftButtonBlock
    | DraftSpacerBlock
    | DraftColumnsBlock
    | DraftSiteHeaderBlock
    | DraftSiteFooterBlock;

/**
 * Lo que cabe dentro de una columna: cualquier bloque menos la portada (`hero`, `call_hero`), el encabezado, el pie y otro
 * `columns`. Coincide con `LandingBlockType::isNestable()` (y con `NESTABLE_BLOCK_TYPES`).
 */
export type NestableBlockDraft = Exclude<
    LandingBlockDraft,
    DraftHeroBlock | DraftCallHeroBlock | DraftColumnsBlock | DraftSiteHeaderBlock | DraftSiteFooterBlock
>;

/** Lo que va en una columna: un bloque anidable o, desde el plan 038, otro contenedor (hasta 4 niveles). */
export type ColumnChild = NestableBlockDraft | DraftColumnsBlock;

/* ------------------------------------------------------------------ */
/* Editor: props y API que monta el panel                              */
/* ------------------------------------------------------------------ */

/** Un grupo de patrocinadores del evento (una categoría, también vacía; `id` nulo es «Sin categoría») tal como lo lee el editor. */
export interface PreviewSponsorGroup {
    id: string | null;
    name: string;
    sponsors: PublicSponsor[];
}

export interface PreviewSponsors {
    groups: PreviewSponsorGroup[];
    /** «Sin categoría» en el idioma base del evento. */
    uncategorizedLabel: string;
}

export interface PreviewCategory {
    id: string;
    name: string;
    /** Una categoría archivada no se ofrece en bloques nuevos; un bloque que ya la usa sigue mostrándola. */
    archived: boolean;
    calls: PublicLandingCall[];
}

/**
 * Datos del evento con que el lienzo dibuja los bloques que no guardan copia
 * (`event_info`, `calls`, `tracks`). Los resuelve el servidor en el idioma base; el lienzo solo
 * los muestra.
 */
export interface LandingPreviewData {
    event: Omit<PublicEventInfoBlock, 'id' | 'type'>;
    calls: PublicLandingCall[];
    tracks: PublicTrack[];
    /** Hospedajes del evento (solo campos públicos) y la página de hospedajes si está publicada: el lienzo dibuja el bloque con ellos. */
    lodgings?: { items: PublicLodgingCard[]; pageUrl: string | null };
    /** Categorías de propuesta del evento (las archivadas, marcadas) con sus convocatorias publicadas: el editor elige entre ellas. */
    categories?: PreviewCategory[];
    /** Patrocinadores del evento por categoría: el lienzo dibuja el bloque con ellos y Ajustes los lista. */
    sponsors?: PreviewSponsors;
    /** Logotipo del evento (si lo tiene), para el encabezado del sitio. */
    logoUrl?: string | null;
    /** `true` si el servidor tiene la clave de la Maps Embed API (nunca la clave): si no, el widget Mapa se muestra como enlace. */
    mapsConfigured?: boolean;
    /** Convocatorias publicadas, para elegir las del menú del encabezado. */
    menuCalls?: { slug: string; title: string }[];
    /** Solo en el editor de una convocatoria (plan 033): lo que sus secciones leen de ella. */
    call?: LandingCallPreview;
}

export interface LandingCallPreview {
    /** La convocatoria como la ve el público (un borrador cuenta como «próximamente»). */
    call: PublicCall;
    logoUrl: string | null;
    /** Los datos reales de la convocatoria con que se arma la misma página automática que ve el público. */
    data: CallLandingData;
    slugs: CallRouteSlugs;
    promos: PublicCallPromoCover[];
    /** Encabezado y pie de la landing del evento (los publicados o, si nadie los editó, los de por defecto). */
    header: SiteHeaderData | null;
    footer?: SiteFooterData | null;
    organizationName: string;
}

export interface LandingEditorProps {
    /** Borrador actual. */
    blocks: LandingBlockDraft[];
    /** Versión optimista de la landing: se envía en cada guardado. */
    version: number;
    /** Idiomas del evento, el primero es el base. */
    locales: string[];
    defaultLocale: string;
    /** Textos de `lang/` (mismo formato que `SharedProps.translations`). */
    translations: Translations;
    preview: LandingPreviewData;
    /** URL de la landing pública, para «Ver landing»; `null` si el evento no está publicado (no se ofrece el enlace). */
    publicUrl: string | null;
    /** `true` si el borrador difiere de la versión publicada al abrir el editor. */
    hasUnpublishedChanges: boolean;
    /** `call` en el editor de la landing de una convocatoria (plan 033): ofrece sus secciones y su plantilla. */
    kind?: 'event' | 'call' | 'page';
    /** En el editor de una convocatoria: dirección del editor del evento, donde se edita el encabezado y el pie. */
    eventEditorUrl?: string | null;
    /** La plantilla de convocatoria, lista para aplicar; `null` en el editor del evento. */
    template?: LandingBlockDraft[] | null;
    /** En el editor de una convocatoria: sus ajustes generales, que la pestaña «Ajustes» muestra sin bloque seleccionado. */
    callSettings?: CallSettings | null;
}

/** Errores de validación del servidor, por ruta de campo (`blocks.2.title.es`). */
export type LandingFieldErrors = Record<string, string[]>;

export type LandingSaveResult =
    | { ok: true; version: number; blocks: LandingBlockDraft[] }
    | {
          ok: false;
          reason: 'conflict';
          version: number;
          blocks: LandingBlockDraft[];
      }
    | { ok: false; reason: 'invalid'; errors: LandingFieldErrors };

export type LandingDiscardResult = {
    ok: true;
    version: number;
    blocks: LandingBlockDraft[];
};

/** Una plantilla guardada de la organización (plan 038, F5): una sección o la landing completa. */
export interface LandingTemplateSummary {
    id: string;
    name: string;
    scope: 'section' | 'landing';
}

/** Una versión del historial de la landing (plan 038, F5): al publicar, al guardar el borrador o justo antes de restaurar otra. */
export interface LandingVersionSummary {
    id: string;
    kind: 'published' | 'draft' | 'restore';
    /** Fecha ISO 8601 (UTC); se muestra con `Intl`. */
    createdAt: string | null;
    author: string | null;
    blockCount: number;
}

export type LandingTemplateListResult = { ok: true; templates: LandingTemplateSummary[] };
export type LandingTemplateSaveResult = { ok: true; template: LandingTemplateSummary } | { ok: false; errors: LandingFieldErrors };
export type LandingTemplateApplyResult = { ok: true; blocks: LandingBlockDraft[] } | { ok: false; errors: LandingFieldErrors };
export type LandingTemplateDeleteResult = { ok: true } | { ok: false; errors: LandingFieldErrors };
export type LandingVersionListResult = { ok: true; versions: LandingVersionSummary[] };

export type LandingUploadResult = { ok: true; image: DraftImageRef } | { ok: false; errors: string[] };

/**
 * Persistencia del editor. El backend la conecta con Livewire (`$wire`). Las promesas rechazadas
 * (red, error 500) se muestran como error y no pierden el trabajo del editor.
 */
export interface LandingEditorApi {
    /** Guarda el borrador sin publicar. */
    saveDraft: (blocks: LandingBlockDraft[], version: number) => Promise<LandingSaveResult>;
    /** «Actualizar»: guarda y publica en una sola operación. */
    publish: (blocks: LandingBlockDraft[], version: number) => Promise<LandingSaveResult>;
    /** Vuelve el borrador a la versión publicada. */
    discard: () => Promise<LandingDiscardResult>;
    /** Sube una imagen (JPEG, PNG o WebP) y devuelve su identificador y la URL con que el editor la ve. */
    uploadImage: (file: File) => Promise<LandingUploadResult>;
    /** Plantillas guardadas (plan 038, F5). Sin estos métodos el editor no las ofrece. La landing de una convocatoria no las tiene. */
    listTemplates?: () => Promise<LandingTemplateListResult>;
    saveTemplate?: (name: string, scope: 'section' | 'landing', blocks: LandingBlockDraft[]) => Promise<LandingTemplateSaveResult>;
    applyTemplate?: (templateId: string) => Promise<LandingTemplateApplyResult>;
    deleteTemplate?: (templateId: string) => Promise<LandingTemplateDeleteResult>;
    /** Historial de versiones (plan 038, F5): listar y restaurar una como borrador. Sin estos métodos no hay pestaña «Historial». */
    listVersions?: () => Promise<LandingVersionListResult>;
    restoreVersion?: (versionId: string, version: number) => Promise<LandingSaveResult>;
    /** Solo en el editor de una convocatoria: guarda sus ajustes generales (categoría, idiomas, textos, fechas y enlaces). */
    saveCallSettings?: (data: CallSettingsPayload) => Promise<CallSettingsResult>;
}

/** Ajustes generales de una convocatoria (pestaña «Ajustes» del editor): fechas en la hora local del evento, `YYYY-MM-DDTHH:mm`. */
export interface CallSettings {
    submissionTypeId: string;
    typeOptions: Array<{ id: string; label: string }>;
    /** Idiomas del evento entre los que la convocatoria elige los suyos. */
    eventLocales: string[];
    locales: string[];
    title: LocalizedText;
    description: LocalizedText;
    opensAt: string;
    closesAt: string;
    resultsAt: string | null;
    showBackLink: boolean;
    extraLinks: Array<{ label: string; url: string }>;
    maxExtraLinks: number;
    timezone: string;
}

export type CallSettingsResult = { ok: true; settings: CallSettings } | { ok: false; errors: LandingFieldErrors };

/** Lo que recibe el servidor al guardar los ajustes: los mismos nombres que el Form Request de la convocatoria. */
export interface CallSettingsPayload {
    submission_type_id: string;
    locales: string[];
    title: LocalizedText;
    description: LocalizedText;
    opens_at: string;
    closes_at: string;
    results_at: string | null;
    show_back_link: boolean;
    extra_links: Array<{ label: string; url: string }>;
}
