import { useId } from 'react';

import { FACTS_PANEL, HEADING_MD, LIST_CARD, LINK_ACTION, SECTION_HEADING } from '@/lib/classes';
import type { Translate } from '@/lib/translate';
import type { PublicLodgingsBlock } from '@/types/landing';

interface LandingLodgingsBlockProps {
    block: PublicLodgingsBlock;
    t: Translate;
}

/**
 * Directorio de hospedajes del evento (plan 041): una tarjeta por hospedaje con su categoría en estrellas, dirección, tarifa y
 * enlace de reserva (solo campos públicos). Con la página de hospedajes publicada ofrece «Ver todos». Los datos se leen del
 * evento al mostrar la página. Usar en: `LandingRenderer`.
 */
export function LandingLodgingsBlock({ block, t }: LandingLodgingsBlockProps) {
    const headingId = useId();

    return (
        <section aria-labelledby={headingId} className="flex flex-col gap-4">
            <h2 id={headingId} className={SECTION_HEADING}>
                {block.title ?? t('landing_editor.block.lodgings')}
            </h2>
            {block.lodgings.length === 0 ? (
                <p className="text-base text-text-muted">{t('landing.lodgings_empty')}</p>
            ) : (
                <ul className={FACTS_PANEL}>
                    {block.lodgings.map((lodging, index) => (
                        <li key={`${index}-${lodging.name}`} className={LIST_CARD}>
                            <h3 className={HEADING_MD}>{lodging.name}</h3>
                            {lodging.stars !== null && (
                                <p
                                    className="text-base font-semibold text-text"
                                    aria-label={t('landing.lodgings_stars', {
                                        count: String(lodging.stars),
                                    })}
                                >
                                    <span aria-hidden="true">{'★'.repeat(lodging.stars)}</span>
                                </p>
                            )}
                            {lodging.address !== null && <p className="text-base text-text-muted">{lodging.address}</p>}
                            {lodging.rate !== null && <p className="text-base font-semibold text-text">{lodging.rate}</p>}
                            {lodging.bookingUrl !== null && (
                                <a href={lodging.bookingUrl} target="_blank" rel="noopener noreferrer nofollow" className={LINK_ACTION}>
                                    {t('landing.lodgings_book')}
                                </a>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {block.pageUrl !== null && (
                <a
                    href={block.pageUrl}
                    className="inline-flex min-h-11 items-center self-start text-base font-semibold text-primary underline underline-offset-4"
                >
                    {t('landing.lodgings_all')}
                </a>
            )}
        </section>
    );
}
