import type { LandingView, NavItem } from '@/components/organisms/call-landing/LandingParts';
import { countdownText, ctaLabel, formatLandingDate, formatLandingTime, landingStatus, statusLabel } from '@/lib/call-landing-view';
import type { PublicCall } from '@/types/call';
import type { LandingBlockType } from '@/types/landing';

/** Los dos textos que cambian lo que muestran las fechas: la etiqueta de la zona horaria y la ficha de resultados. */
interface ViewTexts {
    timezoneLabel: string;
    /** Texto de la ficha de resultados; sin él, se usa la fecha de resultados de la convocatoria (si la hay). */
    resultsLabel?: string;
}

/** Sección de la página a la que lleva cada tipo de bloque en el menú del encabezado, y el nombre del enlace. */
const NAV_BY_BLOCK: Partial<Record<LandingBlockType, NavItem>> = {
    call_dates: { href: '#fechas', label: 'Fechas' },
    call_axes: { href: '#ejes', label: 'Ejes temáticos' },
    call_requirements: { href: '#requisitos', label: 'Requisitos' },
    faq: { href: '#preguntas', label: 'Preguntas' },
};

/** El menú del encabezado de una landing de convocatoria: un enlace por cada sección que tiene, en el orden en que están. */
export function navForBlocks(blocks: { type: LandingBlockType }[]): NavItem[] {
    const seen = new Set<string>();

    return blocks.flatMap(({ type }) => {
        const item = NAV_BY_BLOCK[type];

        if (item === undefined || seen.has(item.href)) {
            return [];
        }

        seen.add(item.href);

        return [item];
    });
}

/** Lo que se calcula con los datos reales de la convocatoria: estado, fechas y botón al formulario. */
export function buildLandingView(call: PublicCall, texts: ViewTexts, submitUrl: string | null): LandingView {
    return {
        status: landingStatus(call.state),
        statusText: statusLabel(call.state),
        countdown: countdownText(call.state, call.opensAt, call.closesAt, call.timezone),
        opensOn: formatLandingDate(call.opensAt, call.timezone),
        closesOn: formatLandingDate(call.closesAt, call.timezone),
        closesAt: formatLandingTime(call.closesAt, call.timezone, texts.timezoneLabel),
        resultsOn: texts.resultsLabel ?? (call.resultsAt === undefined ? undefined : formatLandingDate(call.resultsAt, call.timezone)),
        submitUrl,
        ctaLabel: ctaLabel(call.state),
    };
}
