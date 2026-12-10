import { render, screen } from '@testing-library/react';

import { DirectoryList } from '@/components/organisms/DirectoryList';
import type { DirectoryData, DirectoryLodging, DirectorySponsor } from '@/types/directory';

vi.mock('@/hooks/useTranslation', () => ({
    useTranslation: () => ({
        t: (key: string, replacements?: Record<string, string>) => (replacements === undefined ? key : `${key} ${Object.values(replacements).join(' ')}`),
    }),
}));

function data<T>(items: T[], overrides: Partial<DirectoryData<T>> = {}): DirectoryData<T> {
    return {
        items,
        categories: [],
        total: items.length,
        currentPage: 1,
        lastPage: 1,
        filters: { q: '', category: null },
        prevUrl: null,
        nextUrl: null,
        actionUrl: '/org/events/ev/sponsors',
        language: null,
        ...overrides,
    };
}

const sponsor: DirectorySponsor = {
    id: '1',
    name: 'Acme',
    category: 'Oro',
    categoryId: 'c1',
    description: 'Texto',
    websiteUrl: 'https://acme.test',
    logoUrl: '/logo',
};
const lodging: DirectoryLodging = {
    id: '2',
    name: 'Hotel Sol',
    address: 'Calle 1',
    description: null,
    rate: '$900',
    stars: 4,
    bookingUrl: 'https://reserva.test',
    websiteUrl: null,
    mapUrl: null,
    phone: '555 1234',
    email: 'hola@sol.test',
    logoUrl: null,
    imageUrl: null,
};

describe('DirectoryList', () => {
    it('CA-041-1: lists sponsors with their category and an external link that does not leak the opener', () => {
        render(<DirectoryList kind="sponsors" directory={data([sponsor], { categories: [{ id: 'c1', name: 'Oro' }] })} />);

        expect(screen.getByRole('heading', { level: 3, name: 'Acme' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'directory.website' })).toHaveAttribute('rel', 'noopener noreferrer nofollow');
        expect(screen.getByRole('navigation', { name: 'directory.categories_label' })).toBeInTheDocument();
    });

    it('CA-041-2: shows the stars, address, rate, phone, email and a booking link for a lodging', () => {
        render(<DirectoryList kind="lodgings" directory={data([lodging])} />);

        expect(screen.getByText('★★★★')).toBeInTheDocument();
        expect(screen.getByText('Calle 1')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: '555 1234' })).toHaveAttribute('href', 'tel:5551234');
        expect(screen.getByRole('link', { name: 'hola@sol.test' })).toHaveAttribute('href', 'mailto:hola@sol.test');
        expect(screen.getByRole('link', { name: 'directory.book' })).toBeInTheDocument();
    });

    it('CA-041-4: tells the visitor when there is nothing registered and when the search finds nothing', () => {
        const { rerender } = render(<DirectoryList kind="sponsors" directory={data<DirectorySponsor>([])} />);
        expect(screen.getByRole('status')).toHaveTextContent('directory.sponsors.empty');

        rerender(
            <DirectoryList
                kind="sponsors"
                directory={data<DirectorySponsor>([], {
                    filters: { q: 'zzz', category: null },
                })}
            />,
        );
        expect(screen.getByRole('status')).toHaveTextContent('directory.no_results');
    });

    it('CA-041-8: the search is a GET form that keeps the language', () => {
        render(<DirectoryList kind="sponsors" directory={data([sponsor], { language: 'en' })} />);

        expect(screen.getByRole('search')).toHaveAttribute('method', 'get');
        expect(document.querySelector('input[name="lang"]')).toHaveValue('en');
    });
});
