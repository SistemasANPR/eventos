import type { ReactElement } from 'react';

import type { SeoMeta } from '@/types/program';

/**
 * Enlaces de buscadores para el `<Head>`: `canonical` y un `hreflang` por idioma del evento.
 * Solo recibe datos del servidor (URLs absolutas): sin `window` ni `document`, apto para SSR.
 */
export function seoLinks(seo: SeoMeta): ReactElement[] {
    return [
        <link key="canonical" rel="canonical" href={seo.canonicalUrl} />,
        ...seo.alternates.map((alternate) => <link key={`alternate-${alternate.locale}`} rel="alternate" hrefLang={alternate.locale} href={alternate.url} />),
    ];
}
