import { render, screen, within } from '@testing-library/react';

import { LandingRenderer } from '@/components/organisms/LandingRenderer';
import type { Translate } from '@/lib/translate';
import type { PublicCategoryBlock, PublicLandingCall } from '@/types/landing';

/** Traductor de prueba: devuelve la clave (y los valores de sustitución) para comprobar qué texto se pide. */
const t: Translate = (key, replacements) => (replacements === undefined ? key : `${key} ${Object.values(replacements).join(' ')}`);

function call(title: string, state: PublicLandingCall['state'], registerUrl: string | null): PublicLandingCall {
    return {
        title,
        submissionType: 'Póster',
        state,
        opensAt: '2027-01-10T15:00:00Z',
        closesAt: '2027-02-15T23:00:00Z',
        timezone: 'America/Mexico_City',
        timeFormat: '12h',
        registerUrl,
    };
}

function category(overrides: Partial<PublicCategoryBlock> = {}): PublicCategoryBlock {
    return {
        id: 'c1',
        type: 'category',
        name: 'Póster',
        title: null,
        bodyHtml: null,
        tone: 'light',
        align: 'start',
        showCalls: true,
        showButton: true,
        calls: [call('Registro de pósteres', 'open', '/enviar')],
        ...overrides,
    };
}

function renderCategory(block: PublicCategoryBlock) {
    return render(<LandingRenderer blocks={[block]} locale="es" t={t} />);
}

describe('LandingCategoryBlock', () => {
    it('CA-033-28: shows the category name as its heading, its calls with state and dates, and the register link', () => {
        renderCategory(category());

        expect(screen.getByRole('heading', { level: 2, name: 'Póster' })).toBeInTheDocument();
        expect(screen.getByRole('heading', { level: 3, name: 'Registro de pósteres' })).toBeInTheDocument();
        expect(screen.getByText('call.opens_at')).toBeInTheDocument();
        expect(screen.getByText('call.closes_at')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'submit.send_action' })).toHaveAttribute('href', '/enviar');
    });

    it('CA-033-28: its own title replaces the name and the text with format is drawn under it', () => {
        renderCategory(category({ title: 'Nuestros pósteres', bodyHtml: '<p>Presenta tu <strong>investigación</strong>.</p>' }));

        expect(screen.getByRole('heading', { level: 2, name: 'Nuestros pósteres' })).toBeInTheDocument();
        expect(screen.queryByRole('heading', { name: 'Póster' })).toBeNull();
        expect(screen.getByText('investigación')).toBeInTheDocument();
    });

    it('CA-033-28: the toggles decide what shows of each call: state and dates, and the register button', () => {
        const { unmount } = renderCategory(category({ showCalls: false }));

        expect(screen.getByRole('heading', { level: 3, name: 'Registro de pósteres' })).toBeInTheDocument();
        expect(screen.queryByText('call.opens_at')).toBeNull();
        expect(screen.getByRole('link', { name: 'submit.send_action' })).toBeInTheDocument();

        unmount();
        renderCategory(category({ showButton: false }));

        expect(screen.getByText('call.opens_at')).toBeInTheDocument();
        expect(screen.queryByRole('link', { name: 'submit.send_action' })).toBeNull();
    });

    it('CA-033-28: a call that is not open shows its register button blocked, never a link', () => {
        renderCategory(category({ calls: [call('Cerrada', 'closed', null)] }));

        expect(screen.queryByRole('link', { name: 'submit.send_action' })).toBeNull();
        expect(screen.getByRole('button', { name: /submit.send_action/ })).toBeDisabled();
    });

    it('CA-033-28: a category without published calls says so; with everything hidden it draws only the heading', () => {
        const { unmount } = renderCategory(category({ calls: [] }));

        expect(screen.getByText('landing.category_empty')).toBeInTheDocument();

        unmount();
        renderCategory(category({ showCalls: false, showButton: false }));

        expect(screen.getByRole('heading', { level: 2, name: 'Póster' })).toBeInTheDocument();
        expect(screen.queryByRole('list')).toBeNull();
        expect(screen.queryByText('landing.category_empty')).toBeNull();
    });

    it('CA-033-28: the accent tone puts the heading on the brand panel and the calls stay readable cards', () => {
        renderCategory(category({ tone: 'accent', align: 'center', bodyHtml: '<p>Texto</p>' }));

        const heading = screen.getByRole('heading', { level: 2, name: 'Póster' });

        expect(heading.parentElement).toHaveClass('text-primary-contrast');
        expect(within(screen.getByRole('list')).getByRole('heading', { level: 3, name: 'Registro de pósteres' })).toBeInTheDocument();
    });

    it('CA-033-29: in the editor canvas a category not chosen, or one that no longer exists, shows a notice instead of breaking', () => {
        const { unmount } = renderCategory(category({ missing: 'unset', name: '', calls: [] }));

        expect(screen.getByRole('status')).toHaveTextContent('landing_editor.canvas.category_unset');

        unmount();
        renderCategory(category({ missing: 'gone', name: '', calls: [] }));

        expect(screen.getByRole('status')).toHaveTextContent('landing_editor.canvas.category_gone');
        expect(screen.queryByRole('heading', { level: 3 })).toBeNull();
    });
});
