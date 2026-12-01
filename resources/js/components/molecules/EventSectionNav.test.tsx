import { render, screen } from '@testing-library/react';

import { EventSectionNav } from '@/components/molecules/EventSectionNav';
import { createTranslate } from '@/lib/translate';

vi.mock('@/hooks/useTranslation', () => ({
    useTranslation: () => ({
        t: createTranslate({ event: { sections_label: 'Secciones del evento', section_home: 'Inicio del evento' }, program: { title: 'Programa' }, speakers: { title: 'Ponentes' } }),
        locale: 'es',
    }),
}));

const urls = { eventUrl: '/p/events/e', programUrl: '/p/events/e/program', speakersUrl: '/p/events/e/speakers' };

describe('EventSectionNav', () => {
    it('CA-029-19: links home, program and speakers inside a labelled navigation', () => {
        render(<EventSectionNav current="home" {...urls} />);

        const nav = screen.getByRole('navigation', { name: 'Secciones del evento' });

        expect(nav.querySelectorAll('a')).toHaveLength(3);
        expect(screen.getByRole('link', { name: 'Programa' })).toHaveAttribute('href', '/p/events/e/program');
        expect(screen.getByRole('link', { name: 'Ponentes' })).toHaveAttribute('href', '/p/events/e/speakers');
    });

    it('marks only the current section with aria-current', () => {
        render(<EventSectionNav current="program" {...urls} />);

        expect(screen.getAllByRole('link').map((link) => link.getAttribute('aria-current'))).toEqual([null, 'page', null]);
    });

    it('CA-029-19: hides the links whose url is null', () => {
        render(<EventSectionNav current="home" {...urls} speakersUrl={null} />);

        expect(screen.queryByRole('link', { name: 'Ponentes' })).not.toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Programa' })).toBeInTheDocument();
    });

    it('renders nothing when there is no program and no speakers', () => {
        const { container } = render(<EventSectionNav current="home" {...urls} programUrl={null} speakersUrl={null} />);

        expect(container).toBeEmptyDOMElement();
    });

    it('gives each link a touch target of at least 44 px', () => {
        render(<EventSectionNav current="home" {...urls} />);

        for (const link of screen.getAllByRole('link')) {
            expect(link.className).toContain('min-h-11');
        }
    });
});
