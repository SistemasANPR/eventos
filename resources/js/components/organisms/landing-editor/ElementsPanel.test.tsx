import { fireEvent, render, screen, within } from '@testing-library/react';

import { LandingButtonBlock } from '@/components/organisms/landing/LandingButtonBlock';
import { BlockLibrary } from '@/components/organisms/landing-editor/BlockLibrary';
import { LandingEditor } from '@/components/organisms/landing-editor/LandingEditor';
import { createTranslate } from '@/lib/translate';
import type { DraftColumnsBlock, LandingBlockDraft, LandingEditorApi, LandingPreviewData, PublicButtonBlock } from '@/types/landing';

const translations = {
    languages: { es: 'Español', en: 'English' },
    landing_editor: {
        canvas: { block_label: 'Bloque :position de :total: :block', actions: 'Acciones de :block' },
        block: { hero: 'Portada', rich_text: 'Texto', spacer: 'Espacio', columns: 'Columnas', html_text: 'Editor de texto', button: 'Botón' },
        announce: { added: ':block añadido en la posición :position de :total', added_to_column: ':block en la columna :column' },
        settings: { block_title: 'Ajustes: :block' },
        missing_text: 'Falta el texto en :language',
    },
};

const t = createTranslate(translations);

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

const emptyBox: DraftColumnsBlock = {
    id: 'k',
    type: 'columns',
    ratio: '50-50',
    valign: 'start',
    gap: 'md',
    layout: 'grid',
    justify: 'start',
    columns: [
        { id: 'k-c0', blocks: [] },
        { id: 'k-c1', blocks: [] },
    ],
};

function makeApi(): LandingEditorApi {
    return {
        saveDraft: vi.fn((blocks, version) => Promise.resolve({ ok: true as const, version: version + 1, blocks })),
        publish: vi.fn((blocks, version) => Promise.resolve({ ok: true as const, version: version + 1, blocks })),
        discard: vi.fn(() => Promise.resolve({ ok: true as const, version: 9, blocks: [] })),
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

describe('Elements panel (plan 038, F2)', () => {
    it('CA-038-17: it has a labelled search and cards that are buttons with their name', () => {
        render(<BlockLibrary canAdd onAdd={() => undefined} onAddStructure={() => undefined} t={t} />);

        expect(screen.getByRole('searchbox', { name: 'landing_editor.library.search' })).toBeInTheDocument();
        expect(screen.getByRole('button', { name: /landing_editor.library.widget.container/ })).toBeEnabled();
        expect(screen.getByRole('button', { name: /^Botón/ })).toBeEnabled();
    });

    it('CA-038-2: typing in the search leaves only the matching widgets, and no matches shows an empty state', () => {
        render(<BlockLibrary canAdd onAdd={() => undefined} onAddStructure={() => undefined} t={t} />);
        const search = screen.getByRole('searchbox');

        fireEvent.change(search, { target: { value: 'boton' } });

        expect(screen.getByRole('button', { name: /^Botón/ })).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: /^Portada/ })).toBeNull();

        fireEvent.change(search, { target: { value: 'zzzz' } });

        expect(screen.getByText('landing_editor.library.no_results')).toBeInTheDocument();
    });

    it('CA-038-2: every basic widget exists after F5 (none is left as «Próximamente»); the Globales tab is an empty state', () => {
        render(<BlockLibrary canAdd onAdd={() => undefined} onAddStructure={() => undefined} t={t} />);

        for (const id of ['heading', 'image', 'video', 'divider', 'map', 'icon']) {
            expect(screen.getByTestId(`widget-${id}`)).toBeEnabled();
        }

        expect(screen.queryByText('landing_editor.library.soon')).not.toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: 'landing_editor.library.tab.globals' }));

        expect(screen.getByText('landing_editor.library.globals_empty')).toBeInTheDocument();
    });

    it('CA-038-3: the Contenedor card adds a one-column container and the Grid card one with three', () => {
        const onAddStructure = vi.fn();

        render(<BlockLibrary canAdd onAdd={() => undefined} onAddStructure={onAddStructure} t={t} />);
        fireEvent.click(screen.getByTestId('widget-container'));
        fireEvent.click(screen.getByTestId('widget-grid'));

        expect(onAddStructure).toHaveBeenNthCalledWith(1, expect.objectContaining({ id: 'one' }));
        expect(onAddStructure).toHaveBeenNthCalledWith(2, expect.objectContaining({ id: 'three' }));
    });

    it('CA-038-24: the «Agregar widget» zone of an empty column opens the library and the Botón card adds a button to that column', () => {
        setup([emptyBox]);

        fireEvent.click(screen.getByTestId('column-add-0-0'));
        fireEvent.click(screen.getByTestId('widget-button'));

        const column = screen.getByTestId('canvas-column-0-0');

        expect(within(column).getByTestId('canvas-block-0-0-0')).toBeInTheDocument();
    });
});

describe('Button widget render (plan 038, F2)', () => {
    const block: PublicButtonBlock = {
        id: 'b',
        type: 'button',
        label: 'Inscribirme',
        url: 'https://example.test',
        newTab: 'off',
        variant: 'primary',
        size: 'md',
        sizeTablet: 'inherit',
        sizeMobile: 'inherit',
        align: 'start',
        alignTablet: 'inherit',
        alignMobile: 'inherit',
        fullWidth: 'off',
        marginTop: '0',
        marginBottom: '0',
        hideMobile: 'off',
        hideTablet: 'off',
        hideDesktop: 'off',
    };

    it('CA-038-24: the link opens in the same tab by default', () => {
        render(<LandingButtonBlock block={block} t={t} />);

        const link = screen.getByRole('link', { name: 'Inscribirme' });

        expect(link).toHaveAttribute('href', 'https://example.test');
        expect(link).not.toHaveAttribute('target');
    });

    it('CA-038-24: «new tab» adds target _blank with a safe rel', () => {
        render(<LandingButtonBlock block={{ ...block, newTab: 'on' }} t={t} />);

        const link = screen.getByRole('link', { name: 'Inscribirme' });

        expect(link).toHaveAttribute('target', '_blank');
        expect(link.getAttribute('rel')).toContain('noopener');
        expect(link.getAttribute('rel')).toContain('noreferrer');
    });
});
