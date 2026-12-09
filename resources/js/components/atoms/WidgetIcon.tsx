import type { ReactNode } from 'react';

import { cn } from '@/lib/utils';

/** Los iconos del constructor de landings (plan 038, DA-6): SVG propios en línea, sin librería de iconos. */
export type WidgetIconName =
    | 'plus'
    | 'folder'
    | 'layers'
    | 'container'
    | 'grid'
    | 'heading'
    | 'image'
    | 'text'
    | 'code'
    | 'html'
    | 'video'
    | 'button'
    | 'divider'
    | 'spacer'
    | 'map'
    | 'star'
    | 'search'
    | 'calendar'
    | 'megaphone'
    | 'tag'
    | 'handshake'
    | 'question'
    | 'hero'
    | 'list'
    | 'steps'
    | 'check'
    | 'chevron-down'
    | 'chevron-left'
    | 'move'
    | 'settings'
    | 'copy'
    | 'trash'
    | 'more'
    | 'eye'
    | 'pencil';

interface WidgetIconProps {
    name: WidgetIconName;
    className?: string;
}

/** Trazos de cada icono en una cuadrícula de 24 × 24. */
const PATHS: Record<WidgetIconName, ReactNode> = {
    plus: <path d="M12 5v14M5 12h14" />,
    folder: <path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Z" />,
    layers: <path d="m12 3 9 5-9 5-9-5 9-5Zm-9 9 9 5 9-5M3 16l9 5 9-5" />,
    container: <rect x="3" y="5" width="18" height="14" rx="1.5" strokeDasharray="3 2" />,
    grid: (
        <>
            <rect x="3" y="4" width="18" height="16" rx="1.5" />
            <path d="M3 12h18M12 4v16" />
        </>
    ),
    heading: <path d="M6 5v14M18 5v14M6 12h12" />,
    image: (
        <>
            <rect x="3" y="4" width="18" height="16" rx="2" />
            <circle cx="9" cy="10" r="1.5" />
            <path d="m21 16-5-5-8 8" />
        </>
    ),
    text: <path d="M4 6h16M4 10h16M4 14h10M4 18h13" />,
    code: <path d="m8 7-5 5 5 5m8-10 5 5-5 5M14 5l-4 14" />,
    html: <path d="m4 3 1.6 17L12 22l6.4-2L20 3zM8 8h8m-7.4 4H15l-.4 4L12 17l-2.6-1" />,
    video: (
        <>
            <rect x="3" y="5" width="18" height="14" rx="2" />
            <path d="m10 9 5 3-5 3V9Z" />
        </>
    ),
    button: (
        <>
            <rect x="3" y="8" width="18" height="8" rx="3" />
            <path d="M8 12h8" />
        </>
    ),
    divider: <path d="M4 12h16M9 6l3-3 3 3M9 18l3 3 3-3" />,
    spacer: <path d="M5 4h14M5 20h14M12 8v8m-3-6 3-3 3 3m-6 4 3 3 3-3" />,
    map: (
        <>
            <path d="M12 21s7-6.2 7-11a7 7 0 0 0-14 0c0 4.8 7 11 7 11Z" />
            <circle cx="12" cy="10" r="2.5" />
        </>
    ),
    star: <path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1-5.4-2.9-5.4 2.9 1-6.1L3.2 9.5l6.1-.9L12 3Z" />,
    search: (
        <>
            <circle cx="11" cy="11" r="6" />
            <path d="m20 20-4.2-4.2" />
        </>
    ),
    calendar: (
        <>
            <rect x="3" y="5" width="18" height="16" rx="2" />
            <path d="M3 10h18M8 3v4m8-4v4" />
        </>
    ),
    megaphone: <path d="M4 10v4h3l8 4V6L7 10H4Zm14-1a4 4 0 0 1 0 6" />,
    tag: (
        <>
            <path d="M3 12V4h8l10 10-8 8L3 12Z" />
            <circle cx="7.5" cy="8.5" r="1.2" />
        </>
    ),
    handshake: <path d="m3 12 4-4 4 3 4-3 6 6-3 3-3-1-3 3-3-1-4 1-2-2 1-5Z" />,
    question: (
        <>
            <circle cx="12" cy="12" r="9" />
            <path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.4-1 .9-1 1.7M12 17v.01" />
        </>
    ),
    hero: (
        <>
            <rect x="3" y="4" width="18" height="16" rx="2" />
            <path d="M7 10h10M7 14h6" />
        </>
    ),
    list: <path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01" />,
    steps: (
        <>
            <circle cx="5" cy="6" r="2" />
            <circle cx="5" cy="18" r="2" />
            <path d="M5 8v8M11 6h9M11 18h9" />
        </>
    ),
    check: <path d="m5 12 5 5 9-10" />,
    'chevron-down': <path d="m6 9 6 6 6-6" />,
    'chevron-left': <path d="m15 6-6 6 6 6" />,
    move: <path d="M9 5h.01M15 5h.01M9 12h.01M15 12h.01M9 19h.01M15 19h.01" strokeWidth={3} />,
    settings: <path d="M4 7h9m4 0h3M4 17h3m4 0h9M15 5v4M9 15v4" />,
    copy: (
        <>
            <rect x="8" y="8" width="12" height="12" rx="2" />
            <path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2" />
        </>
    ),
    trash: <path d="M4 7h16M9 7V4h6v3m-8 0 1 13h8l1-13M10 11v6m4-6v6" />,
    more: <path d="M5 12h.01M12 12h.01M19 12h.01" strokeWidth={3} />,
    eye: (
        <>
            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" />
            <circle cx="12" cy="12" r="3" />
        </>
    ),
    pencil: <path d="m4 20 4-1 11-11-3-3L5 16l-1 4Zm10-13 3 3" />,
};

/**
 * Icono de 24 × 24 de un widget o de una acción del constructor de landings. Decorativo: lleva `aria-hidden`; quien lo usa pone el
 * nombre accesible en su botón. Hereda el color del texto (`currentColor`).
 * Usar en: el panel de widgets, el lienzo y las capas del editor de landings.
 */
export function WidgetIcon({ name, className }: WidgetIconProps) {
    return (
        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth={1.8}
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
            focusable="false"
            className={cn('size-6 shrink-0', className)}
        >
            {PATHS[name]}
        </svg>
    );
}
