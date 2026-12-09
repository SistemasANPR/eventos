import { fireEvent, render, screen, within } from '@testing-library/react';

import { LandingEditor } from '@/components/organisms/landing-editor/LandingEditor';
import type { ColumnChild, DraftColumnsBlock, LandingBlockDraft, LandingEditorApi, LandingPreviewData } from '@/types/landing';

const translations = {
    languages: { es: 'Español', en: 'English' },
    landing_editor: {
        canvas: { block_label: 'Bloque :position de :total: :block', actions: 'Acciones de :block' },
        block: { hero: 'Portada', rich_text: 'Texto', spacer: 'Espacio', columns: 'Columnas', button: 'Botón' },
        announce: { added: ':block añadido en la posición :position de :total' },
        settings: { block_title: 'Ajustes: :block' },
        missing_text: 'Falta el texto en :language',
    },
};

const preview: LandingPreviewData = {
    event: {
        name: 'Congreso Parques',
        description: null,
        startsAt: '2027-03-10T15:00:00Z',
        endsAt: '2027-03-12T23:00:00Z',
        timezone: 'America/Mexico_City',
        timeFormat: '12h',
        venueName: null,
        city: null,
    },
    calls: [],
    tracks: [],
};

function box(id: string, columns: ColumnChild[][]): DraftColumnsBlock {
    return {
        id,
        type: 'columns',
        ratio: '50-50',
        valign: 'start',
        gap: 'md',
        layout: 'grid',
        justify: 'start',
        columns: columns.map((blocks, index) => ({ id: `${id}-c${index}`, blocks })),
    };
}

const hero: LandingBlockDraft = {
    id: 'h1',
    type: 'hero',
    title: { es: 'Bienvenidos', en: '' },
    subtitle: { es: '', en: '' },
    image: null,
    imageAlt: { es: '', en: '' },
    buttonLabel: { es: '', en: '' },
    buttonUrl: '',
    tone: 'light',
    align: 'start',
};

const spacer: LandingBlockDraft = { id: 's1', type: 'spacer', size: 'md' };

function makeApi(): LandingEditorApi {
    return {
        saveDraft: vi.fn((blocks, version) => Promise.resolve({ ok: true as const, version: version + 1, blocks })),
        publish: vi.fn((blocks, version) => Promise.resolve({ ok: true as const, version: version + 1, blocks })),
        discard: vi.fn(() => Promise.resolve({ ok: true as const, version: 9, blocks: [hero] })),
        uploadImage: vi.fn(() => Promise.resolve({ ok: true as const, image: { id: 'i', url: '/i' } })),
    };
}

function setup(blocks: LandingBlockDraft[]) {
    render(
        <LandingEditor
            blocks={blocks}
            version={3}
            locales={['es', 'en']}
            defaultLocale="es"
            translations={translations}
            preview={preview}
            publicUrl={null}
            hasUnpublishedChanges={false}
            api={makeApi()}
        />,
    );
}

describe('clean canvas and floating toolbar (plan 038, simplification)', () => {
    it('CA-038-30: with nothing selected the canvas shows no toolbar and no repeated labels or bars', () => {
        setup([hero, box('k', [[spacer], []])]);

        expect(screen.queryByTestId('canvas-toolbar')).not.toBeInTheDocument();
        // Los botones de antes («Subir», «Bajar», «Quitar») ya no existen en el lienzo.
        expect(screen.queryByRole('button', { name: 'landing_editor.action.move_up' })).not.toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'landing_editor.action.move_down' })).not.toBeInTheDocument();
    });

    it('CA-038-30: selecting an element shows ONE compact toolbar with the five real actions', () => {
        setup([hero, box('k', [[spacer], []])]);

        fireEvent.click(screen.getByTestId('canvas-block-1-0-0'));

        const toolbars = screen.getAllByTestId('canvas-toolbar');

        expect(toolbars).toHaveLength(1);

        const bar = within(toolbars[0] as HTMLElement);

        for (const tool of ['move', 'edit', 'duplicate', 'remove', 'more']) {
            expect(bar.getByTestId(`tool-${tool}`)).toBeEnabled();
        }

        // Solo iconos con ayuda emergente: el nombre sale por `title` y para lectores de pantalla.
        expect(bar.getByTestId('tool-duplicate')).toHaveAttribute('title', 'landing_editor.action.duplicate (D)');
    });

    it('CA-038-32: the toolbar actions work: duplicate, edit opens the settings, move starts the move mode, remove asks first and more opens the menu', () => {
        setup([hero, box('k', [[spacer], []])]);

        fireEvent.click(screen.getByTestId('canvas-block-1-0-0'));
        fireEvent.click(screen.getByTestId('tool-duplicate'));

        // La copia queda justo debajo, en la misma columna.
        expect(screen.getByTestId('canvas-block-1-0-1')).toBeInTheDocument();

        fireEvent.click(screen.getByTestId('canvas-block-1-0-0'));
        fireEvent.click(screen.getByTestId('tool-edit'));

        expect(screen.getByRole('heading', { name: 'Ajustes: Espacio' })).toBeInTheDocument();

        fireEvent.click(screen.getByTestId('tool-move'));

        expect(screen.getByTestId('move-bar')).toBeInTheDocument();

        fireEvent.keyDown(screen.getByTestId('canvas-block-1-0-0'), { key: 'Escape' });
        fireEvent.click(screen.getByTestId('tool-remove'));

        expect(screen.getByText('landing_editor.confirm.remove_title')).toBeInTheDocument();

        fireEvent.click(screen.getByTestId('tool-more'));

        expect(screen.getByRole('menu')).toBeInTheDocument();
    });

    it('CA-038-31: an empty column shows the single «Agregar widget» zone and it goes away when a widget is added', () => {
        setup([hero, box('k', [[], []])]);

        expect(screen.getAllByTestId(/^column-add-1-/)).toHaveLength(2);

        fireEvent.click(screen.getByTestId('column-add-1-0'));
        fireEvent.click(screen.getByTestId('widget-spacer'));

        // La zona vacía desaparece y se ve el contenido real; el «+» pequeño del pie queda aparte.
        expect(screen.getByTestId('canvas-block-1-0-0')).toBeInTheDocument();
        expect(screen.getByTestId('column-add-1-0')).not.toHaveClass('border-dashed');
        expect(screen.getByTestId('column-add-1-1')).toHaveClass('border-dashed');
    });

    it('CA-038-33: the widget library lists its cards in two columns, with the categories, the search and the Widgets and Globales tabs', () => {
        setup([hero]);

        fireEvent.click(screen.getByRole('button', { name: 'landing_editor.side.library' }));

        const panel = within(screen.getByTestId('elements-panel'));
        const grids = panel.getAllByRole('list');

        expect(grids.length).toBeGreaterThan(1);

        for (const grid of grids) {
            expect(grid).toHaveClass('grid-cols-2');
            expect(grid.className).not.toContain('grid-cols-3');
        }

        expect(panel.getByRole('searchbox')).toBeInTheDocument();
        expect(panel.getByRole('button', { name: 'landing_editor.library.tab.widgets' })).toBeInTheDocument();
        expect(panel.getByRole('button', { name: 'landing_editor.library.tab.globals' })).toBeInTheDocument();
        expect(panel.getByText('landing_editor.library.section.layout')).toBeInTheDocument();
        expect(panel.getByText('landing_editor.library.section.basic')).toBeInTheDocument();
        expect(panel.getByText('landing_editor.library.section.event')).toBeInTheDocument();
    });

    it('CA-038-35: the preview mode hides every control and shows only the landing, and «Edición» brings them back', () => {
        setup([hero, box('k', [[spacer], []])]);

        fireEvent.click(screen.getByTestId('canvas-block-1-0-0'));
        expect(screen.getByTestId('canvas-toolbar')).toBeInTheDocument();

        fireEvent.click(screen.getByTestId('preview-toggle'));

        expect(screen.getByTestId('preview-toggle')).toHaveAttribute('aria-pressed', 'true');
        expect(screen.getByTestId('preview-note')).toBeInTheDocument();
        expect(screen.queryByTestId('canvas-toolbar')).not.toBeInTheDocument();
        expect(screen.queryByTestId(/^canvas-block-/)).not.toBeInTheDocument();
        expect(screen.queryByTestId(/^column-add-/)).not.toBeInTheDocument();
        expect(screen.queryByTestId(/^add-section-/)).not.toBeInTheDocument();
        // El lienzo sigue mostrando la landing real.
        expect(screen.getByRole('heading', { level: 1, name: 'Bienvenidos' })).toBeInTheDocument();
        // El panel lateral no estorba.
        expect(screen.getByRole('complementary', { hidden: true })).toHaveClass('hidden');

        fireEvent.click(screen.getByTestId('preview-toggle'));

        expect(screen.getByTestId('canvas-block-1-0-0')).toBeInTheDocument();
        expect(screen.queryByTestId('preview-note')).not.toBeInTheDocument();
    });
});
