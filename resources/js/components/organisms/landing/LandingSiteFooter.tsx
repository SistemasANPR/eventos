import { FOCUS_RING } from '@/lib/classes';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type { PublicSiteFooterBlock } from '@/types/landing';

interface LandingSiteFooterProps {
    block: PublicSiteFooterBlock;
    t: Translate;
}

/**
 * Pie del sitio en la página del evento (plan 033, DA-10): título y texto, enlaces, un botón opcional y los derechos.
 * Siempre abajo de los bloques. Usar en: `LandingRenderer`.
 */
export function LandingSiteFooter({ block, t }: LandingSiteFooterProps) {
    return (
        <footer className="flex flex-col gap-4 rounded-xl border border-border bg-surface px-4 py-5 text-text sm:px-6">
            <div className="flex flex-col gap-1">
                <strong className="font-display text-lg font-bold">{block.title}</strong>
                {block.text !== null && <p className="text-base text-text-muted">{block.text}</p>}
            </div>
            {(block.links.length > 0 || block.cta !== null) && (
                <div className="flex flex-wrap items-center gap-x-5 gap-y-2">
                    {block.links.length > 0 && (
                        <nav aria-label={t('landing.site_footer_menu')}>
                            <ul className="flex flex-wrap gap-x-5 gap-y-1">
                                {block.links.map((link, index) => (
                                    <li key={`${index}-${link.url}`}>
                                        <a
                                            href={link.url}
                                            className={cn(
                                                'inline-flex min-h-11 items-center rounded-md text-base font-semibold text-primary underline-offset-4 hover:underline',
                                                FOCUS_RING,
                                            )}
                                        >
                                            {link.label}
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        </nav>
                    )}
                    {block.cta !== null && (
                        <a
                            href={block.cta.url}
                            className={cn(
                                'inline-flex min-h-11 items-center justify-center rounded-full bg-cta px-5 text-sm font-extrabold uppercase tracking-wide text-cta-contrast shadow-md hover:brightness-95',
                                FOCUS_RING,
                            )}
                        >
                            {block.cta.label}
                        </a>
                    )}
                </div>
            )}
            <p className="border-t border-border pt-3 text-sm text-text-muted">{block.copyright}</p>
        </footer>
    );
}
