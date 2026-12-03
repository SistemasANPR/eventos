import { render } from '@testing-library/react';

import { seoLinks } from '@/lib/seo';

describe('seoLinks', () => {
    it('CA-029-18: draws the canonical link and one hreflang alternate per language', () => {
        render(
            <>
                {seoLinks({
                    canonicalUrl: 'https://x.test/p/events/e/program',
                    alternates: [
                        { locale: 'es', url: 'https://x.test/p/events/e/program' },
                        { locale: 'en', url: 'https://x.test/p/events/e/program?lang=en' },
                    ],
                })}
            </>,
        );

        expect(document.querySelector('link[rel="canonical"]')).toHaveAttribute('href', 'https://x.test/p/events/e/program');
        const alternates = [...document.querySelectorAll('link[rel="alternate"]')];

        expect(alternates.map((link) => [link.getAttribute('hreflang'), link.getAttribute('href')])).toEqual([
            ['es', 'https://x.test/p/events/e/program'],
            ['en', 'https://x.test/p/events/e/program?lang=en'],
        ]);
    });
});
