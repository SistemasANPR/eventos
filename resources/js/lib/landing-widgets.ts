import type { WidgetIconName } from '@/components/atoms/WidgetIcon';
import type { LandingIconName } from '@/types/call-landing';
import type { LandingBlockType } from '@/types/landing';

/** El conjunto propio de iconos del widget Icono; el servidor lo repite en `LandingBlockRules::ICONS` y una prueba vigila que coincidan. */
export const LANDING_ICON_NAMES: readonly LandingIconName[] = [
    'hoja',
    'personas',
    'plano',
    'chip',
    'ciudad',
    'monedas',
    'calendario',
    'reloj',
    'premio',
    'pin',
    'check',
    'doc',
    'enviar',
    'lupa',
    'micro',
    'impresora',
    'flecha',
];

/** El icono de cada tipo de bloque en el panel de widgets, en las capas y en el lienzo del constructor (plan 038). */
const ICONS: Record<LandingBlockType, WidgetIconName> = {
    hero: 'hero',
    rich_text: 'text',
    html_text: 'code',
    custom_html: 'html',
    event_info: 'calendar',
    calls: 'megaphone',
    tracks: 'tag',
    category: 'tag',
    sponsors: 'handshake',
    lodgings: 'tag',
    faq: 'question',
    image_gallery: 'image',
    columns: 'container',
    button: 'button',
    video: 'video',
    map: 'map',
    heading: 'heading',
    image: 'image',
    divider: 'divider',
    icon: 'star',
    spacer: 'spacer',
    site_header: 'hero',
    site_footer: 'hero',
    call_hero: 'hero',
    call_dates: 'calendar',
    call_axes: 'tag',
    call_requirements: 'list',
    call_steps: 'steps',
    call_promos: 'megaphone',
};

export function widgetIconFor(type: LandingBlockType): WidgetIconName {
    return ICONS[type];
}

/** Una tarjeta del panel «Elementos»: un tipo de bloque, una estructura de contenedor o un widget que aún no existe. */
export interface WidgetCard {
    id: string;
    icon: WidgetIconName;
    /** Clave de i18n del nombre. */
    labelKey: string;
    /** El tipo de bloque que agrega; sin él (ni `structure`) el widget es «Próximamente». */
    type?: LandingBlockType;
    /** La estructura de contenedor que agrega (`COLUMN_STRUCTURES`). */
    structure?: 'one' | 'three';
}

/** Disposición (plan 038, F2): «Contenedor» es una columna; «Grid» arranca con tres. */
export const LAYOUT_WIDGETS: readonly WidgetCard[] = [
    { id: 'container', icon: 'container', labelKey: 'landing_editor.library.widget.container', structure: 'one' },
    { id: 'grid', icon: 'grid', labelKey: 'landing_editor.library.widget.grid', structure: 'three' },
];

/**
 * Básico (plan 038, F2), en el orden de Elementor. Los widgets sin `type` se muestran deshabilitados con «Próximamente» hasta que
 * lleguen sus fases. Con la F5 ya existen todos los del grupo, pero el mecanismo se conserva para futuros widgets.
 */
export const BASIC_WIDGETS: readonly WidgetCard[] = [
    { id: 'heading', icon: 'heading', labelKey: 'landing_editor.block.heading', type: 'heading' },
    { id: 'image', icon: 'image', labelKey: 'landing_editor.block.image', type: 'image' },
    { id: 'html_text', icon: 'code', labelKey: 'landing_editor.block.html_text', type: 'html_text' },
    { id: 'custom_html', icon: 'html', labelKey: 'landing_editor.block.custom_html', type: 'custom_html' },
    { id: 'video', icon: 'video', labelKey: 'landing_editor.block.video', type: 'video' },
    { id: 'button', icon: 'button', labelKey: 'landing_editor.block.button', type: 'button' },
    { id: 'divider', icon: 'divider', labelKey: 'landing_editor.block.divider', type: 'divider' },
    { id: 'spacer', icon: 'spacer', labelKey: 'landing_editor.block.spacer', type: 'spacer' },
    { id: 'map', icon: 'map', labelKey: 'landing_editor.block.map', type: 'map' },
    { id: 'icon', icon: 'star', labelKey: 'landing_editor.block.icon', type: 'icon' },
];
