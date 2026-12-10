import { Head } from '@inertiajs/react';

import { TextLink } from '@/components/atoms/TextLink';
import { LocaleSwitcher } from '@/components/molecules/LocaleSwitcher';
import { DirectoryList } from '@/components/organisms/DirectoryList';
import { LandingRenderer } from '@/components/organisms/LandingRenderer';
import { useTranslation } from '@/hooks/useTranslation';
import { PublicLayout } from '@/layouts/PublicLayout';
import { PAGE_FOOTER } from '@/lib/classes';
import { seoLinks } from '@/lib/seo';
import type { DirectoryPageProps } from '@/types/directory';

/**
 * Página pública de patrocinadores o de hospedajes de un evento (plan 041): el encabezado del evento, la landing de la página,
 * el directorio de registrados con búsqueda y paginación, y el pie del evento. Un solo h1: el del hero de la landing.
 */
export default function Directory({ kind, event, organization, header, footer, blocks, showDirectory, directory, nav, seo, privacyUrl }: DirectoryPageProps) {
    const { t } = useTranslation();
    const title = `${seo.title} · ${event.name} · ${organization.name}`;

    return (
        <PublicLayout organizationName={organization.name} isWide>
            <Head title={title}>
                {seo.description !== null && <meta name="description" content={seo.description} />}
                <meta property="og:title" content={title} />
                {seo.description !== null && <meta property="og:description" content={seo.description} />}
                {seoLinks(seo)}
                {(seo.noindex || (showDirectory && directory.total === 0 && blocks.length === 0)) && <meta name="robots" content="noindex" />}
            </Head>
            <div className="flex flex-col gap-8">
                <LandingRenderer blocks={[header, ...blocks]} locale={event.locale} t={t} />
                {showDirectory && <DirectoryList kind={kind} directory={directory} />}
                <LandingRenderer blocks={[footer]} locale={event.locale} t={t} />
                <div className={PAGE_FOOTER}>
                    <div className="flex flex-wrap items-center gap-x-4">
                        <TextLink href={nav.eventUrl}>{t('directory.back_to_event')}</TextLink>
                        {privacyUrl !== null && <TextLink href={privacyUrl}>{t('event.privacy_link')}</TextLink>}
                    </div>
                    <LocaleSwitcher locales={event.locales} currentLocale={event.locale} />
                </div>
            </div>
        </PublicLayout>
    );
}
