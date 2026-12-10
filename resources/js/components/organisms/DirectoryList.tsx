import { PageNav } from '@/components/molecules/PageNav';
import { useTranslation } from '@/hooks/useTranslation';
import {
    BUTTON_PRIMARY,
    CATEGORY_CHIP,
    FORM_CONTROL,
    HEADING_MD,
    LIST_CARD,
    NOTICE_DASHED,
    PILL_LINK,
    PILL_LINK_ACTIVE,
    PILL_LINK_IDLE,
    CONTROL_ROW,
    LINK_ACTION,
} from '@/lib/classes';
import { cn } from '@/lib/utils';
import type { DirectoryData, DirectoryKind, DirectoryLodging, DirectorySponsor } from '@/types/directory';

interface DirectoryListProps {
    kind: DirectoryKind;
    directory: DirectoryData<DirectorySponsor> | DirectoryData<DirectoryLodging>;
}

/**
 * Directorio público de patrocinadores o de hospedajes de un evento (plan 041): búsqueda, filtro por categoría (patrocinadores),
 * tarjetas y paginación del servidor. Es un formulario GET: funciona sin JavaScript y el resultado se puede compartir.
 * Usar en la página pública de patrocinadores u hospedajes; no para listas del panel.
 */
export function DirectoryList({ kind, directory }: DirectoryListProps) {
    const { t } = useTranslation();
    const hasFilters = directory.filters.q !== '' || directory.filters.category !== null;
    const isEmpty = directory.items.length === 0;

    return (
        <section aria-labelledby="directory-title" className="flex flex-col gap-6">
            <h2 id="directory-title" className={HEADING_MD}>
                {t(`directory.${kind}.heading`)}
            </h2>

            <form method="get" action={directory.actionUrl} role="search" className={CONTROL_ROW}>
                {directory.language !== null && <input type="hidden" name="lang" value={directory.language} />}
                {directory.filters.category !== null && <input type="hidden" name="category" value={directory.filters.category} />}
                <label className="flex flex-1 flex-col gap-1 text-base font-semibold text-text">
                    {t('directory.search_label')}
                    <input type="search" name="q" maxLength={100} defaultValue={directory.filters.q} className={FORM_CONTROL} />
                </label>
                <button type="submit" className={cn(BUTTON_PRIMARY, 'min-h-11 px-6')}>
                    {t('directory.search_action')}
                </button>
            </form>

            {directory.categories.length > 0 && (
                <nav aria-label={t('directory.categories_label')}>
                    <ul className="flex flex-wrap gap-2">
                        <li>
                            <a
                                href={categoryUrl(directory, null)}
                                aria-current={directory.filters.category === null ? 'true' : undefined}
                                className={cn(PILL_LINK, directory.filters.category === null ? PILL_LINK_ACTIVE : PILL_LINK_IDLE)}
                            >
                                {t('directory.all_categories')}
                            </a>
                        </li>
                        {directory.categories.map((category) => (
                            <li key={category.id}>
                                <a
                                    href={categoryUrl(directory, category.id)}
                                    aria-current={directory.filters.category === category.id ? 'true' : undefined}
                                    className={cn(PILL_LINK, directory.filters.category === category.id ? PILL_LINK_ACTIVE : PILL_LINK_IDLE)}
                                >
                                    {category.name}
                                </a>
                            </li>
                        ))}
                    </ul>
                </nav>
            )}

            {isEmpty ? (
                <div role="status" className={NOTICE_DASHED}>
                    <p className="text-base text-text-muted">{hasFilters ? t('directory.no_results') : t(`directory.${kind}.empty`)}</p>
                </div>
            ) : (
                <>
                    <p className="text-base text-text-muted">{t('directory.total', { count: String(directory.total) })}</p>
                    <ul className="grid gap-4 md:grid-cols-2">
                        {kind === 'sponsors'
                            ? (directory.items as DirectorySponsor[]).map((sponsor) => (
                                  <li key={sponsor.id} className="flex">
                                      <SponsorCard sponsor={sponsor} />
                                  </li>
                              ))
                            : (directory.items as DirectoryLodging[]).map((lodging) => (
                                  <li key={lodging.id} className="flex">
                                      <LodgingCard lodging={lodging} />
                                  </li>
                              ))}
                    </ul>
                    <PageNav page={directory} label={t('directory.pagination_label')} />
                </>
            )}
        </section>
    );
}

function categoryUrl(directory: DirectoryData<unknown>, categoryId: string | null): string {
    const query = new URLSearchParams();

    if (directory.language !== null) {
        query.set('lang', directory.language);
    }

    if (directory.filters.q !== '') {
        query.set('q', directory.filters.q);
    }

    if (categoryId !== null) {
        query.set('category', categoryId);
    }

    const text = query.toString();
    const base = directory.actionUrl.split('?', 1).join('');

    return text === '' ? base : `${base}?${text}`;
}

function SponsorCard({ sponsor }: { sponsor: DirectorySponsor }) {
    const { t } = useTranslation();

    return (
        <article className={cn(LIST_CARD, 'w-full')}>
            {sponsor.logoUrl !== null && (
                <img
                    src={sponsor.logoUrl}
                    alt={t('directory.logo_alt', { name: sponsor.name })}
                    loading="lazy"
                    className="h-20 w-auto max-w-full self-start object-contain"
                />
            )}
            <h3 className={HEADING_MD}>{sponsor.name}</h3>
            {sponsor.category !== null && <span className={cn(CATEGORY_CHIP, 'self-start')}>{sponsor.category}</span>}
            {sponsor.description !== null && <p className="text-base text-text">{sponsor.description}</p>}
            {sponsor.websiteUrl !== null && (
                <a href={sponsor.websiteUrl} target="_blank" rel="noopener noreferrer nofollow" className={LINK_ACTION}>
                    {t('directory.website')}
                </a>
            )}
        </article>
    );
}

function LodgingCard({ lodging }: { lodging: DirectoryLodging }) {
    const { t } = useTranslation();

    return (
        <article className={cn(LIST_CARD, 'w-full')}>
            {lodging.imageUrl !== null && (
                <img
                    src={lodging.imageUrl}
                    alt={t('directory.image_alt', { name: lodging.name })}
                    loading="lazy"
                    className="aspect-video w-full rounded-xl object-cover"
                />
            )}
            <div className="flex items-center gap-3">
                {lodging.logoUrl !== null && (
                    <img src={lodging.logoUrl} alt={t('directory.logo_alt', { name: lodging.name })} loading="lazy" className="h-12 w-auto object-contain" />
                )}
                <h3 className={HEADING_MD}>{lodging.name}</h3>
            </div>
            {lodging.stars !== null && (
                <p
                    className="text-base font-semibold text-text"
                    aria-label={t('directory.stars_label', {
                        count: String(lodging.stars),
                    })}
                >
                    <span aria-hidden="true">{'★'.repeat(lodging.stars)}</span>
                </p>
            )}
            {lodging.address !== null && <p className="text-base text-text">{lodging.address}</p>}
            {lodging.rate !== null && <p className="text-base font-semibold text-text">{t('directory.rate', { rate: lodging.rate })}</p>}
            {lodging.description !== null && <p className="text-base text-text">{lodging.description}</p>}
            <ul className="flex flex-col gap-1 text-base">
                {lodging.phone !== null && (
                    <li>
                        <a className="text-primary underline underline-offset-4" href={`tel:${lodging.phone.replace(/[^\d+]/g, '')}`}>
                            {lodging.phone}
                        </a>
                    </li>
                )}
                {lodging.email !== null && (
                    <li>
                        <a className="text-primary underline underline-offset-4" href={`mailto:${lodging.email}`}>
                            {lodging.email}
                        </a>
                    </li>
                )}
                {lodging.websiteUrl !== null && (
                    <li>
                        <a className="text-primary underline underline-offset-4" href={lodging.websiteUrl} target="_blank" rel="noopener noreferrer nofollow">
                            {t('directory.website')}
                        </a>
                    </li>
                )}
                {lodging.mapUrl !== null && (
                    <li>
                        <a className="text-primary underline underline-offset-4" href={lodging.mapUrl} target="_blank" rel="noopener noreferrer nofollow">
                            {t('directory.location')}
                        </a>
                    </li>
                )}
            </ul>
            {lodging.bookingUrl !== null && (
                <a href={lodging.bookingUrl} target="_blank" rel="noopener noreferrer nofollow" className={cn(BUTTON_PRIMARY, 'min-h-11 self-start px-6')}>
                    {t('directory.book')}
                </a>
            )}
        </article>
    );
}
