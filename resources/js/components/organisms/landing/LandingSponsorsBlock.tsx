import { useId } from 'react';

import { FOCUS_RING, HEADING_MD, HERO_PANEL, HERO_TITLE, NOTICE_DASHED, SECTION_HEADING } from '@/lib/classes';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type { PublicSponsor, PublicSponsorsBlock, SponsorLogoSize } from '@/types/landing';

interface LandingSponsorsBlockProps {
    block: PublicSponsorsBlock;
    t: Translate;
}

/** Caja de cada patrocinador según el tamaño de logotipos elegido: el logotipo cabe entero, sin deformarse. */
const TILE_SIZE: Record<SponsorLogoSize, string> = {
    sm: 'h-16 w-32',
    md: 'h-24 w-44',
    lg: 'h-32 w-60',
};

const TILE = 'flex items-center justify-center rounded-2xl border border-border bg-surface p-3 text-center shadow-sm';

/**
 * Los patrocinadores del evento agrupados por su categoría (plan 033, DA-13): un grupo por categoría con su nombre como
 * subtítulo (si el bloque no lo oculta) y, en cada uno, el logotipo de cada patrocinador (su nombre si no tiene) como enlace a su
 * sitio web cuando lo tiene. Los datos se leen del evento al mostrar la página. Con `tone` `accent` el título va sobre el bloque de
 * color de la marca. En el lienzo del editor, sin patrocinadores muestra un aviso en lugar de nada. Usar en: `LandingRenderer`.
 */
export function LandingSponsorsBlock({ block, t }: LandingSponsorsBlockProps) {
    const headingId = useId();
    const isAccent = block.tone === 'accent';
    const isCentered = block.align === 'center';
    const title = block.title ?? t('landing.sponsors_title');

    if (block.empty === true) {
        return (
            <section aria-labelledby={headingId} className={NOTICE_DASHED}>
                <h2 id={headingId} className={HEADING_MD}>
                    {t('landing_editor.block.sponsors')}
                </h2>
                <p role="status" className="mt-2 text-base text-text-muted">
                    {t('landing_editor.canvas.sponsors_empty')}
                </p>
            </section>
        );
    }

    return (
        <section aria-labelledby={headingId} className={cn('flex flex-col gap-6', isCentered && 'items-center text-center')}>
            {isAccent ? (
                <div className={cn(HERO_PANEL, 'flex w-full flex-col gap-3 p-6 sm:p-10', isCentered ? 'items-center' : 'items-start')}>
                    <h2 id={headingId} className={cn(HERO_TITLE, 'text-2xl sm:text-3xl')}>
                        {title}
                    </h2>
                </div>
            ) : (
                <h2 id={headingId} className={SECTION_HEADING}>
                    {title}
                </h2>
            )}
            {block.groups.map((group, groupIndex) => (
                <SponsorGroup key={`${groupIndex}-${group.name ?? ''}`} name={group.name} sponsors={group.sponsors} block={block} t={t} />
            ))}
        </section>
    );
}

interface SponsorGroupProps {
    name: string | null;
    sponsors: PublicSponsor[];
    block: PublicSponsorsBlock;
    t: Translate;
}

/** Un grupo de patrocinadores: su subtítulo (h3, si lo tiene) y la lista de patrocinadores. */
function SponsorGroup({ name, sponsors, block, t }: SponsorGroupProps) {
    const labelId = useId();
    const isCentered = block.align === 'center';

    return (
        <div className={cn('flex w-full flex-col gap-3', isCentered && 'items-center')}>
            {name !== null && (
                <h3 id={labelId} className={HEADING_MD}>
                    {name}
                </h3>
            )}
            <ul
                aria-labelledby={name === null ? undefined : labelId}
                className={cn('flex flex-wrap gap-4', isCentered && 'justify-center')}
            >
                {sponsors.map((sponsor, index) => (
                    <li key={`${index}-${sponsor.name}`}>
                        <SponsorTile sponsor={sponsor} size={block.logoSize} t={t} />
                    </li>
                ))}
            </ul>
        </div>
    );
}

interface SponsorTileProps {
    sponsor: PublicSponsor;
    size: SponsorLogoSize;
    t: Translate;
}

/** Un patrocinador: su logotipo (con su nombre como texto alternativo) o, sin logotipo, su nombre; con enlace si tiene sitio web. */
function SponsorTile({ sponsor, size, t }: SponsorTileProps) {
    const content =
        sponsor.logoUrl === null ? (
            <span className="font-display text-base font-bold text-text">{sponsor.name}</span>
        ) : (
            <img src={sponsor.logoUrl} alt={sponsor.name} loading="lazy" className="max-h-full max-w-full object-contain" />
        );

    if (sponsor.url === null) {
        return <div className={cn(TILE, TILE_SIZE[size])}>{content}</div>;
    }

    return (
        <a
            href={sponsor.url}
            target="_blank"
            rel="noopener noreferrer"
            className={cn(TILE, TILE_SIZE[size], FOCUS_RING, 'transition-shadow hover:shadow-md')}
        >
            {content}
            <span className="sr-only"> {t('landing.opens_new_tab')}</span>
        </a>
    );
}
