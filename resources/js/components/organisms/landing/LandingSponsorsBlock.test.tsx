import { render, screen, within } from '@testing-library/react';

import { LandingRenderer } from '@/components/organisms/LandingRenderer';
import type { Translate } from '@/lib/translate';
import type { PublicSponsorsBlock } from '@/types/landing';

/** Traductor de prueba: devuelve la clave (y los valores de sustitución) para comprobar qué texto se pide. */
const t: Translate = (key, replacements) => (replacements === undefined ? key : `${key} ${Object.values(replacements).join(' ')}`);

function sponsors(overrides: Partial<PublicSponsorsBlock> = {}): PublicSponsorsBlock {
    return {
        id: 's1',
        type: 'sponsors',
        title: null,
        tone: 'light',
        align: 'start',
        logoSize: 'md',
        groups: [
            {
                name: 'Oro',
                sponsors: [
                    { name: 'Acme', url: 'https://acme.test', logoUrl: '/org/events/e/sponsors/1/logo?v=abc' },
                    { name: 'Sin sitio', url: null, logoUrl: '/org/events/e/sponsors/2/logo?v=def' },
                ],
            },
            { name: 'Plata', sponsors: [{ name: 'Solo nombre', url: 'https://solo.test', logoUrl: null }] },
        ],
        ...overrides,
    };
}

function renderSponsors(block: PublicSponsorsBlock) {
    return render(<LandingRenderer blocks={[block]} locale="es" t={t} />);
}

describe('LandingSponsorsBlock', () => {
    it('CA-033-44: shows the default title as its heading and one subtitle per category with its sponsors in a list', () => {
        renderSponsors(sponsors());

        expect(screen.getByRole('heading', { level: 2, name: 'landing.sponsors_title' })).toBeInTheDocument();

        const gold = screen.getByRole('list', { name: 'Oro' });
        const silver = screen.getByRole('list', { name: 'Plata' });

        expect(screen.getByRole('heading', { level: 3, name: 'Oro' })).toBeInTheDocument();
        expect(within(gold).getAllByRole('listitem')).toHaveLength(2);
        expect(within(silver).getAllByRole('listitem')).toHaveLength(1);
    });

    it('CA-033-44: uses its own title when it has one', () => {
        renderSponsors(sponsors({ title: 'Nuestros aliados' }));

        expect(screen.getByRole('heading', { level: 2, name: 'Nuestros aliados' })).toBeInTheDocument();
    });

    it('CA-033-46: the logo has the name of the sponsor as alternative text; without a logo the name is shown as text', () => {
        renderSponsors(sponsors());

        expect(screen.getByRole('img', { name: 'Acme' })).toHaveAttribute('src', '/org/events/e/sponsors/1/logo?v=abc');
        expect(screen.getByText('Solo nombre')).toBeInTheDocument();
        expect(screen.queryByRole('img', { name: 'Solo nombre' })).not.toBeInTheDocument();
    });

    it('CA-033-46: a sponsor with a website is a link that opens a new tab safely, named after the sponsor; one without is not a link', () => {
        renderSponsors(sponsors());

        const link = screen.getByRole('link', { name: /Acme/ });

        expect(link).toHaveAttribute('href', 'https://acme.test');
        expect(link).toHaveAttribute('target', '_blank');
        expect(link).toHaveAttribute('rel', 'noopener noreferrer');
        expect(link).toHaveTextContent('landing.opens_new_tab');
        expect(screen.getByRole('link', { name: /Solo nombre/ })).toHaveAttribute('href', 'https://solo.test');
        expect(screen.queryByRole('link', { name: /Sin sitio/ })).not.toBeInTheDocument();
        expect(screen.getByRole('img', { name: 'Sin sitio' })).toBeInTheDocument();
    });

    it('CA-033-45: without category names the sponsors are one list with no subtitles', () => {
        renderSponsors(
            sponsors({
                groups: [
                    {
                        name: null,
                        sponsors: [
                            { name: 'Acme', url: null, logoUrl: null },
                            { name: 'Beta', url: null, logoUrl: null },
                        ],
                    },
                ],
            }),
        );

        expect(screen.queryByRole('heading', { level: 3 })).not.toBeInTheDocument();
        expect(screen.getAllByRole('list')).toHaveLength(1);
        expect(screen.getAllByRole('listitem')).toHaveLength(2);
    });

    it('CA-033-44: the accent tone puts the title on the brand block; the size of the logos sets the box', () => {
        const { container } = renderSponsors(sponsors({ tone: 'accent', align: 'center', logoSize: 'lg' }));

        expect(screen.getByRole('heading', { level: 2, name: 'landing.sponsors_title' }).parentElement?.className).toContain('from-brand');
        expect(container.querySelector('.h-32.w-60')).not.toBeNull();
    });

    it('CA-033-48: on the canvas, without sponsors it shows the notice instead of nothing', () => {
        renderSponsors(sponsors({ groups: [], empty: true }));

        expect(screen.getByRole('heading', { level: 2, name: 'landing_editor.block.sponsors' })).toBeInTheDocument();
        expect(screen.getByRole('status')).toHaveTextContent('landing_editor.canvas.sponsors_empty');
    });
});
