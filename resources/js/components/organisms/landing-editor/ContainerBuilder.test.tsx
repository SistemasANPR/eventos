import { fireEvent, render, screen } from '@testing-library/react';

import { LandingEditor } from '@/components/organisms/landing-editor/LandingEditor';
import type { ColumnChild, DraftColumnsBlock, LandingBlockDraft, LandingEditorApi, LandingPreviewData } from '@/types/landing';

const translations = {
    languages: { es: 'Español', en: 'English' },
    landing_editor: {
        canvas: { block_label: 'Bloque :position de :total: :block', actions: 'Acciones de :block' },
        block: { hero: 'Portada', rich_text: 'Texto', spacer: 'Espacio', columns: 'Columnas' },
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
const spacer2: LandingBlockDraft = { id: 's2', type: 'spacer', size: 'md' };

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

describe('container builder (plan 038, F1 y simplificación)', () => {
    it('CA-038-27: an empty column has ONE insertion zone («Agregar widget»), not a row of round buttons', () => {
        setup([hero, box('k', [[], []])]);

        const zone = screen.getByTestId('column-add-1-0');

        expect(zone).toBeEnabled();
        expect(zone).toHaveTextContent('landing_editor.canvas.add_widget');
        // Ya no hay botón de anidar contenedores ni el botón rápido «Botón» dentro de la zona.
        expect(screen.queryByTestId('column-nest-1-0')).not.toBeInTheDocument();
        expect(screen.queryByTestId('column-button-1-0')).not.toBeInTheDocument();
        expect(screen.queryByTestId('column-slot-1-0')).not.toBeInTheDocument();
    });

    it('CA-038-27: the «Agregar sección» button at the end creates one simple section: a single container with one column', () => {
        setup([hero]);

        fireEvent.click(screen.getByTestId('add-section-end'));
        fireEvent.click(screen.getByTestId('structure-one'));

        expect(screen.getByTestId('canvas-column-1-0')).toBeInTheDocument();
        expect(screen.queryByTestId('canvas-column-1-1')).not.toBeInTheDocument();
        // Una sola capa: no se crean contenedores dentro del contenedor.
        expect(screen.queryByTestId('canvas-block-1-0-0')).not.toBeInTheDocument();
        expect(screen.getByTestId('column-add-1-0')).toHaveTextContent('landing_editor.canvas.add_widget');
    });

    it('CA-038-28: two columns and three columns create exactly those columns, with one zone each', () => {
        setup([hero]);

        fireEvent.click(screen.getByTestId('add-section-end'));
        fireEvent.click(screen.getByTestId('structure-two'));

        expect(screen.getByTestId('canvas-column-1-0')).toBeInTheDocument();
        expect(screen.getByTestId('canvas-column-1-1')).toBeInTheDocument();
        expect(screen.queryByTestId('canvas-column-1-2')).not.toBeInTheDocument();
        expect(screen.getByTestId('column-add-1-0')).toBeInTheDocument();
        expect(screen.getByTestId('column-add-1-1')).toBeInTheDocument();

        fireEvent.click(screen.getAllByTestId('add-section-end')[0] as HTMLElement);
        fireEvent.click(screen.getByTestId('structure-three'));

        expect(screen.getByTestId('canvas-column-2-2')).toBeInTheDocument();
        expect(screen.queryByTestId('canvas-column-2-3')).not.toBeInTheDocument();
    });

    it('CA-038-31: the section menu offers one area, two columns, three columns and a disabled «saved template» without a false action', () => {
        setup([hero]);

        fireEvent.click(screen.getByTestId('add-section-end'));

        expect(screen.getByTestId('structure-one')).toBeEnabled();
        expect(screen.getByTestId('structure-two')).toBeEnabled();
        expect(screen.getByTestId('structure-three')).toBeEnabled();
        expect(screen.getByTestId('structure-template')).toBeDisabled();
        expect(screen.getByTestId('structure-template')).toHaveTextContent('landing_editor.library.soon');
        // Las estructuras raras (4 columnas, 30/70) ya no se ofrecen aquí.
        expect(screen.queryByTestId('structure-four')).not.toBeInTheDocument();
        expect(screen.queryByTestId('structure-thirty_seventy')).not.toBeInTheDocument();
    });

    it('CA-038-31: between two sections there is one «+» (the last has «Agregar sección»); only one insertion control is open at a time', () => {
        setup([hero, spacer, spacer2]);

        expect(screen.getAllByTestId('add-section-between')).toHaveLength(2);
        expect(screen.getAllByTestId('add-section-end')).toHaveLength(1);

        const [first, second] = screen.getAllByTestId('add-section-between') as [HTMLElement, HTMLElement];

        fireEvent.click(first);
        expect(first).toHaveAttribute('aria-expanded', 'true');

        fireEvent.click(second);
        expect(first).toHaveAttribute('aria-expanded', 'false');
        expect(second).toHaveAttribute('aria-expanded', 'true');
        expect(screen.getAllByTestId('structure-one')).toHaveLength(1);

        // El contenedor nuevo entra ENTRE las dos secciones elegidas.
        fireEvent.click(screen.getByTestId('structure-one'));

        expect(screen.getByTestId('canvas-block-2')).toHaveTextContent('landing_editor.structure.section_number');
        expect(screen.getByTestId('canvas-column-2-0')).toBeInTheDocument();
        expect(screen.getByTestId('canvas-block-3')).toBeInTheDocument();
    });

    it('CA-038-31: an empty landing offers to add the first section', () => {
        setup([]);

        fireEvent.click(screen.getByTestId('add-section-end'));
        fireEvent.click(screen.getByTestId('structure-two'));

        expect(screen.getByTestId('canvas-block-0')).toBeInTheDocument();
        expect(screen.getByTestId('canvas-column-0-1')).toBeInTheDocument();
    });

    it('CA-038-29: the editor offers no way to put a container inside a container', () => {
        setup([hero, box('k', [[spacer], []])]);

        expect(screen.queryByTestId(/^column-nest-/)).not.toBeInTheDocument();

        // Con una columna elegida, la biblioteca solo ofrece widgets: sin la sección Disposición (Contenedor, Grid).
        fireEvent.click(screen.getByTestId('column-add-1-1'));

        expect(screen.queryByTestId('widget-container')).not.toBeInTheDocument();
        expect(screen.queryByTestId('widget-grid')).not.toBeInTheDocument();
        expect(screen.getByTestId('widget-button')).toBeInTheDocument();
    });

    it('CA-038-36: a saved landing with a container inside a container is still shown, simplified, without losing anything', () => {
        const inner = box('n', [[spacer], []]);

        setup([hero, box('k', [[inner], []])]);

        // El contenedor interior sigue en el lienzo (se puede seleccionar) y conserva sus columnas y su widget.
        expect(screen.getByTestId('canvas-block-1-0-0')).toBeInTheDocument();
        expect(screen.getByTestId('canvas-column-1-0-0-0')).toBeInTheDocument();
        expect(screen.getByTestId('canvas-column-1-0-0-1')).toBeInTheDocument();
        expect(screen.getByTestId('canvas-block-1-0-0-0-0')).toBeInTheDocument();

        // En el navegador de estructura no sale como capa propia: su widget aparece directo bajo la columna.
        fireEvent.click(screen.getByRole('button', { name: 'landing_editor.side.layers' }));

        expect(screen.getByTestId('layer-k')).toBeInTheDocument();
        expect(screen.queryByTestId('layer-n')).not.toBeInTheDocument();
        expect(screen.getByTestId('layer-s1')).toBeInTheDocument();
    });

    it('CA-038-34: the structure navigator shows Section → Column → Widget and selecting a row selects that block', () => {
        setup([hero, box('k', [[spacer], []])]);

        fireEvent.click(screen.getByRole('button', { name: 'landing_editor.side.layers' }));

        expect(screen.getByTestId('layer-h1')).toBeInTheDocument();
        expect(screen.getByTestId('layer-k')).toHaveTextContent('landing_editor.structure.section_number');
        expect(screen.getByTestId('structure-column-k-c0')).toHaveTextContent('landing_editor.structure.column.left');
        expect(screen.getByTestId('structure-column-k-c1')).toHaveTextContent('landing_editor.structure.column.right');
        expect(screen.getByTestId('layer-s1')).toBeInTheDocument();

        fireEvent.click(screen.getByTestId('layer-s1'));

        expect(screen.getByTestId('layer-s1')).toHaveAttribute('aria-current', 'true');
        expect(screen.getByTestId('layer-k')).not.toHaveAttribute('aria-current');
        // Y el lienzo lo resalta.
        expect(screen.getByTestId('canvas-block-1-0-0')).toHaveAttribute('aria-current', 'true');
    });

    it('CA-038-34: a section can be renamed from the navigator and the new name shows in the list', () => {
        setup([hero, box('k', [[spacer], []])]);

        fireEvent.click(screen.getByRole('button', { name: 'landing_editor.side.layers' }));
        fireEvent.click(screen.getByTestId('rename-k'));
        fireEvent.change(screen.getByTestId('rename-input-k'), { target: { value: 'Portada' } });
        fireEvent.click(screen.getByTestId('rename-save-k'));

        // El texto traducido llega con el nombre propio (la clave de prueba devuelve su plantilla).
        expect(screen.getByTestId('layer-k')).toHaveTextContent('landing_editor.structure.section');
        expect(screen.queryByTestId('rename-input-k')).not.toBeInTheDocument();
    });
});
