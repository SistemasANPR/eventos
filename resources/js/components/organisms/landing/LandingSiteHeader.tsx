import { FOCUS_RING, FOCUS_RING_ON_DARK } from '@/lib/classes';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type { PublicSiteHeaderBlock } from '@/types/landing';

interface LandingSiteHeaderProps {
    block: PublicSiteHeaderBlock;
    t: Translate;
}

/**
 * Encabezado del sitio en la página del evento (plan 033, DA-10): logotipo opcional, nombre y subtítulo (con enlace si se
 * indicó), el menú (enlaces fijos y convocatorias) y un botón destacado opcional. Siempre arriba; con el estilo `brand`
 * lleva el color de la marca y con `light`, el fondo claro. Usar en: `LandingRenderer`.
 */
export function LandingSiteHeader({ block, t }: LandingSiteHeaderProps) {
    const isBrand = (block.style ?? 'brand') === 'brand';
    const links = [...(block.links ?? []), ...(block.calls ?? [])];
    const focus = isBrand ? FOCUS_RING_ON_DARK : FOCUS_RING;
    const mark = (
        <>
            {block.logoUrl != null && (
                <img src={block.logoUrl} alt="" className="h-10 w-auto max-w-32 rounded-md bg-surface object-contain p-1" />
            )}
            <span className="flex flex-col">
                <span className="font-display text-lg font-extrabold leading-tight">{block.brand}</span>
                {block.tagline !== null && (
                    <span className={cn('text-sm', isBrand ? 'text-primary-contrast/80' : 'text-text-muted')}>{block.tagline}</span>
                )}
            </span>
        </>
    );

    return (
        <header
            className={cn(
                'rounded-xl px-4 py-3 sm:px-6',
                isBrand ? 'bg-linear-to-br from-brand to-brand-deep text-primary-contrast' : 'border border-border bg-surface text-text',
            )}
        >
            <div className="flex flex-wrap items-center gap-x-6 gap-y-3">
                {block.url === null ? (
                    <span className="flex items-center gap-3">{mark}</span>
                ) : (
                    <a href={block.url} className={cn('flex items-center gap-3 rounded-md', focus)}>
                        {mark}
                    </a>
                )}
                {links.length > 0 && (
                    <nav aria-label={t('landing.site_menu')} className="flex-1">
                        <ul className="flex flex-wrap gap-x-5 gap-y-1">
                            {links.map((link, index) => (
                                <li key={`${index}-${link.url}`}>
                                    <a
                                        href={link.url}
                                        className={cn(
                                            'inline-flex min-h-11 items-center rounded-md text-base font-semibold underline-offset-4 hover:underline',
                                            focus,
                                        )}
                                    >
                                        {link.label}
                                    </a>
                                </li>
                            ))}
                        </ul>
                    </nav>
                )}
                {block.cta != null && (
                    <a
                        href={block.cta.url}
                        className={cn(
                            'ml-auto inline-flex min-h-11 items-center justify-center rounded-full bg-cta px-5 text-sm font-extrabold uppercase tracking-wide text-cta-contrast shadow-md hover:brightness-95',
                            focus,
                        )}
                    >
                        {block.cta.label}
                    </a>
                )}
            </div>
        </header>
    );
}
