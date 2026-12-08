import type { WidgetIconName } from '@/components/atoms/WidgetIcon';
import type { LandingBlockType } from '@/types/landing';

/** El icono de cada tipo de bloque en el panel de widgets, en las capas y en el lienzo del constructor (plan 038). */
const ICONS: Record<LandingBlockType, WidgetIconName> = {
    hero: 'hero',
    rich_text: 'text',
    html_text: 'code',
    event_info: 'calendar',
    calls: 'megaphone',
    tracks: 'tag',
    category: 'tag',
    sponsors: 'handshake',
    faq: 'question',
    image_gallery: 'image',
    columns: 'container',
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
