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

describe('container builder (plan 038, F1)', () => {
    it('CA-038-3: an empty column is a dotted slot with round icon buttons, not a text button', () => {
        setup([hero, box('k', [[], []])]);

        const slot = screen.getByTestId('column-slot-1-0');

        expect(slot).toHaveTextContent('landing_editor.canvas.slot_hint');
        expect(screen.getByTestId('column-add-1-0')).toBeEnabled();
        expect(screen.getByTestId('column-nest-1-0')).toBeEnabled();
        // Los botones redondos llevan nombre accesible aunque solo muestren un icono.
        expect(screen.getByTestId('column-nest-1-0')).toHaveTextContent('landing_editor.container.nest');
    });

    it('CA-038-3: the structure picker creates a container with that many empty columns', () => {
        setup([hero]);

        fireEvent.click(screen.getByTestId('add-container-structures-zone'));
        fireEvent.click(screen.getByTestId('structure-three'));

        expect(screen.getByTestId('canvas-column-1-0')).toBeInTheDocument();
        expect(screen.getByTestId('canvas-column-1-1')).toBeInTheDocument();
        expect(screen.getByTestId('canvas-column-1-2')).toBeInTheDocument();
        expect(screen.queryByTestId('canvas-column-1-3')).not.toBeInTheDocument();
        // Queda seleccionado y listo para llenarse.
        expect(screen.getByRole('button', { name: 'landing_editor.action.remove' })).toBeInTheDocument();
    });

    it('CA-038-3: the 30/70 structure keeps its two columns and their widths', () => {
        setup([hero]);

        fireEvent.click(screen.getByTestId('add-container-structures-zone'));
        fireEvent.click(screen.getByTestId('structure-thirty_seventy'));

        expect(screen.getByTestId('canvas-column-1-1')).toBeInTheDocument();
        expect(screen.queryByTestId('canvas-column-1-2')).not.toBeInTheDocument();
        expect(screen.getByTestId('canvas-column-1-0').parentElement).toHaveClass('sm:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]');
    });

    it('CA-038-5: «add container» below the last section, between two sections and in an empty landing', () => {
        setup([hero, spacer]);

        // Entre la portada y el espacio hay una línea fina; bajo el último, el área punteada.
        expect(screen.getAllByTestId('add-container-bar-area')).toHaveLength(1);
        expect(screen.getAllByTestId('add-container-zone-area')).toHaveLength(1);

        fireEvent.click(screen.getByTestId('add-container-bar'));

        // El contenedor nuevo entra ENTRE las dos secciones (posición 1) con una columna.
        expect(screen.getByTestId('canvas-block-1')).toHaveTextContent('Columnas');
        expect(screen.getByTestId('canvas-column-1-0')).toBeInTheDocument();
        expect(screen.queryByTestId('canvas-column-1-1')).not.toBeInTheDocument();
        expect(screen.getByTestId('canvas-block-2')).toBeInTheDocument();
    });

    it('CA-038-5: an empty landing offers to add the first container', () => {
        setup([]);

        fireEvent.click(screen.getByTestId('add-container-zone'));

        expect(screen.getByTestId('canvas-block-0')).toHaveTextContent('Columnas');
    });

    it('CA-038-4: the container button of an empty column nests a container inside it', () => {
        setup([hero, box('k', [[], []])]);

        fireEvent.click(screen.getByTestId('column-nest-1-0'));

        expect(screen.getByTestId('canvas-block-1-0-0')).toHaveTextContent('Columnas');
        expect(screen.getByTestId('canvas-column-1-0-0-0')).toBeInTheDocument();
    });

    it('CA-038-4: at the fourth level a column no longer offers to nest another container', () => {
        const fourth = box('l4', [[]]);
        const third = box('l3', [[fourth]]);
        const second = box('l2', [[third]]);

        setup([hero, box('l1', [[second]])]);

        // «l4» es el cuarto nivel: su hueco vacío agrega widgets pero no otro contenedor.
        expect(screen.getByTestId('column-add-1-0-0-0-0-0-0-0')).toBeEnabled();
        expect(screen.getByTestId('column-nest-1-0-0-0-0-0-0-0')).toBeDisabled();
    });

    it('CA-038-4: at the third level a column still offers to nest a fourth container', () => {
        setup([hero, box('l1', [[box('l2', [[box('l3', [[]])]])]])]);

        expect(screen.getByTestId('column-nest-1-0-0-0-0-0')).toBeEnabled();
    });

    it('CA-038-4: the layers panel shows the tree and selecting a layer selects that block', () => {
        setup([hero, box('k', [[spacer], []])]);

        fireEvent.click(screen.getByRole('button', { name: 'landing_editor.side.layers' }));

        expect(screen.getByTestId('layer-h1')).toBeInTheDocument();
        expect(screen.getByTestId('layer-k')).toBeInTheDocument();
        expect(screen.getByTestId('layer-s1')).toBeInTheDocument();

        fireEvent.click(screen.getByTestId('layer-s1'));

        expect(screen.getByTestId('layer-s1')).toHaveAttribute('aria-current', 'true');
        expect(screen.getByTestId('layer-k')).not.toHaveAttribute('aria-current');
    });
});
