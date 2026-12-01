import { useTranslation } from '@/hooks/useTranslation';
import { PILL_LINK, PILL_LINK_ACTIVE, PILL_LINK_IDLE } from '@/lib/classes';
import { cn } from '@/lib/utils';

export type EventSection = 'home' | 'program' | 'speakers';

interface EventSectionNavProps {
    /** Sección que se está viendo; lleva `aria-current="page"`. */
    current: EventSection;
    eventUrl: string;
    /** `null` si el evento no tiene actividades visibles: el enlace no se dibuja. */
    programUrl: string | null;
    /** `null` si el evento no tiene ponentes visibles: el enlace no se dibuja. */
    speakersUrl: string | null;
}

/**
 * Navegación entre las secciones públicas del evento: inicio, programa y ponentes. Solo ofrece las
 * secciones con contenido; sin programa ni ponentes no hay nada que elegir y no se dibuja.
 * Usar en la página del evento; no para los días del programa (usar ProgramDayNav).
 */
export function EventSectionNav({ current, eventUrl, programUrl, speakersUrl }: EventSectionNavProps) {
    const { t } = useTranslation();

    if (programUrl === null && speakersUrl === null) {
        return null;
    }

    const items: { section: EventSection; href: string; label: string }[] = [{ section: 'home', href: eventUrl, label: t('event.section_home') }];

    if (programUrl !== null) {
        items.push({ section: 'program', href: programUrl, label: t('program.title') });
    }

    if (speakersUrl !== null) {
        items.push({ section: 'speakers', href: speakersUrl, label: t('speakers.title') });
    }

    return (
        <nav aria-label={t('event.sections_label')}>
            <ul className="flex flex-wrap gap-2">
                {items.map((item) => (
                    <li key={item.section}>
                        <a
                            href={item.href}
                            aria-current={item.section === current ? 'page' : undefined}
                            className={cn(PILL_LINK, item.section === current ? PILL_LINK_ACTIVE : PILL_LINK_IDLE)}
                        >
                            {item.label}
                        </a>
                    </li>
                ))}
            </ul>
        </nav>
    );
}
