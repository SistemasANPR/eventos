import { useId } from 'react';

import { RichText } from '@/components/atoms/RichText';
import { CallRegisterButton } from '@/components/molecules/CallRegisterButton';
import { CallStateBadge } from '@/components/molecules/CallStateBadge';
import { EventFact } from '@/components/molecules/EventFact';
import { HEADING_MD, HERO_PANEL, HERO_TITLE, LIST_CARD, SECTION_HEADING } from '@/lib/classes';
import { formatEventInstant } from '@/lib/date-format';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type { PublicCategoryBlock } from '@/types/landing';

interface LandingCategoryBlockProps {
    block: PublicCategoryBlock;
    locale: string;
    t: Translate;
}

/**
 * Una categoría de propuesta del evento (plan 033, DA-11): su nombre (o el título propio), un texto opcional y las
 * convocatorias publicadas de esa categoría, con su estado, sus fechas y el botón de enviar propuesta según lo que el
 * organizador deje visible. El nombre y las convocatorias se leen de la categoría al mostrar la página. Con `tone`
 * `accent` el encabezado va sobre el bloque de color de la marca. En el lienzo del editor, una categoría sin elegir o
 * borrada muestra un aviso en lugar de romper. Usar en: `LandingRenderer`.
 */
export function LandingCategoryBlock({ block, locale, t }: LandingCategoryBlockProps) {
    const headingId = useId();
    const isAccent = block.tone === 'accent';
    const isCentered = block.align === 'center';

    if (block.missing !== undefined) {
        return (
            <section aria-labelledby={headingId} className="rounded-2xl border border-dashed border-border-input bg-surface p-5">
                <h2 id={headingId} className={HEADING_MD}>
                    {t('landing_editor.block.category')}
                </h2>
                <p role="status" className="mt-2 text-base text-text-muted">
                    {t(block.missing === 'unset' ? 'landing_editor.canvas.category_unset' : 'landing_editor.canvas.category_gone')}
                </p>
            </section>
        );
    }

    const title = block.title ?? block.name;

    return (
        <section aria-labelledby={headingId} className={cn('flex flex-col gap-4', isCentered && 'items-center text-center')}>
            {isAccent ? (
                <div className={cn(HERO_PANEL, 'flex w-full flex-col gap-3 p-6 sm:p-10', isCentered ? 'items-center' : 'items-start')}>
                    <h2 id={headingId} className={cn(HERO_TITLE, 'text-2xl sm:text-3xl')}>
                        {title}
                    </h2>
                    {block.bodyHtml !== null && (
                        <RichText html={block.bodyHtml} className="max-w-prose text-primary-contrast [&_a]:text-primary-contrast" />
                    )}
                </div>
            ) : (
                <>
                    <h2 id={headingId} className={SECTION_HEADING}>
                        {title}
                    </h2>
                    {block.bodyHtml !== null && <RichText html={block.bodyHtml} className="max-w-prose" />}
                </>
            )}
            {(block.showCalls || block.showButton) &&
                (block.calls.length === 0 ? (
                    <p className="text-base text-text-muted">{t('landing.category_empty')}</p>
                ) : (
                    <ul className="grid w-full gap-4 text-left lg:grid-cols-2">
                        {block.calls.map((call, index) => (
                            <li key={`${index}-${call.title}`} className={LIST_CARD}>
                                <h3 className={HEADING_MD}>{call.title}</h3>
                                {block.showCalls && (
                                    <>
                                        <div className="flex flex-col items-start gap-2">
                                            <CallStateBadge state={call.state} t={t} />
                                            <p className="text-base text-text-muted">{t(`call.state_hint.${call.state}`)}</p>
                                        </div>
                                        <dl className="grid gap-3 sm:grid-cols-2">
                                            <EventFact label={t('call.opens_at')} variant="plain">
                                                {formatEventInstant(call.opensAt, call.timezone, locale, call.timeFormat)}
                                            </EventFact>
                                            <EventFact label={t('call.closes_at')} variant="plain">
                                                {formatEventInstant(call.closesAt, call.timezone, locale, call.timeFormat)}
                                            </EventFact>
                                        </dl>
                                    </>
                                )}
                                {block.showButton && (
                                    <div>
                                        <CallRegisterButton registerUrl={call.registerUrl} state={call.state} t={t} />
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                ))}
        </section>
    );
}
