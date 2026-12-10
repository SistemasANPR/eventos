import { render, screen } from '@testing-library/react';

import { LandingRenderer } from '@/components/organisms/LandingRenderer';
import type { Translate } from '@/lib/translate';
import type { PublicLodgingsBlock } from '@/types/landing';

const t: Translate = (key, replacements) => (replacements === undefined ? key : `${key} ${Object.values(replacements).join(' ')}`);

function lodgings(overrides: Partial<PublicLodgingsBlock> = {}): PublicLodgingsBlock {
    return {
        id: 'l1',
        type: 'lodgings',
        title: null,
        lodgings: [
            {
                name: 'Hotel Sol',
                address: 'Calle 1',
                stars: 5,
                rate: '$900',
                bookingUrl: 'https://reserva.test',
            },
        ],
        pageUrl: '/org/events/ev/lodgings',
        ...overrides,
    };
}

describe('LandingLodgingsBlock', () => {
    it('CA-041-11: shows one card per lodging and the link to the full page', () => {
        render(<LandingRenderer blocks={[lodgings()]} locale="es" t={t} />);

        expect(screen.getByRole('heading', { level: 3, name: 'Hotel Sol' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'landing.lodgings_all' })).toHaveAttribute('href', '/org/events/ev/lodgings');
        expect(screen.getByRole('link', { name: 'landing.lodgings_book' })).toHaveAttribute('rel', 'noopener noreferrer nofollow');
    });

    it('CA-041-11: without lodging it says so and offers no link to a page that does not exist', () => {
        render(<LandingRenderer blocks={[lodgings({ lodgings: [], pageUrl: null })]} locale="es" t={t} />);

        expect(screen.getByText('landing.lodgings_empty')).toBeInTheDocument();
        expect(screen.queryByRole('link')).toBeNull();
    });
});
