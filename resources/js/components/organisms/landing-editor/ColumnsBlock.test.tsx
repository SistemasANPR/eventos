import { fireEvent, render, screen, within } from '@testing-library/react';

import { LandingEditor } from '@/components/organisms/landing-editor/LandingEditor';
import { LandingColumnsBlock } from '@/components/organisms/landing/LandingColumnsBlock';
import { LANDING_LIMITS } from '@/lib/landing-blocks';
import type {
    DraftColumnsBlock,
    LandingBlockDraft,
    LandingEditorApi,
    LandingPreviewData,
    NestableBlockDraft,
    PublicColumnsBlock,
} from '@/types/landing';

const translations = {
    languages: { es: 'Español', en: 'English' },
    landing_editor: {
        canvas: { block_label: 'Bloque :position de :total: :block', actions: 'Acciones de :block' },
        block: { hero: 'Portada', rich_text: 'Texto', spacer: 'Espacio', columns: 'Columnas', calls: 'Convocatorias' },
        announce: {
            added_to_column: ':block añadido a la columna :column, posición :position de :total',
            removed_from_column: ':block quitado de la columna :column, quedan :total',
            moved: ':block movido a la posición :position de :total',
            duplicated: ':block duplicado en la posición :position de :total',
        },
        settings: { block_title: 'Ajustes: :block' },
        field: {
            columns_count: 'Número de columnas',
            columns_ratio: 'Anchos de las columnas',
            columns_moved: 'Se movieron :count bloques a la columna :column',
            columns_blocked: 'No caben :count bloques (máximo :max)',
        },
        option: { columns_count: ':count columna(s)' },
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

const text = (id: string, html: string): NestableBlockDraft => ({ id, type: 'rich_text', html: { es: html, en: '' }, width: 'wide' });

function container(columns: NestableBlockDraft[][], overrides: Partial<DraftColumnsBlock> = {}): DraftColumnsBlock {
    return {
        id: 'k',
        type: 'columns',
        ratio: '50-50',
        valign: 'start',
        layout: 'grid',
        justify: 'start',
        gap: 'md',
        columns: columns.map((blocks, index) => ({ id: `k-c${index}`, blocks })),
        ...overrides,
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

function makeApi(): LandingEditorApi {
    return {
        saveDraft: vi.fn((blocks, version) => Promise.resolve({ ok: true as const, version: version + 1, blocks })),
        publish: vi.fn((blocks, version) => Promise.resolve({ ok: true as const, version: version + 1, blocks })),
        discard: vi.fn(() => Promise.resolve({ ok: true as const, version: 9, blocks: [hero] })),
        uploadImage: vi.fn(() => Promise.resolve({ ok: true as const, image: { id: 'i', url: '/i' } })),
    };
}

function setup(blocks: LandingBlockDraft[], api: LandingEditorApi = makeApi()) {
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
            api={api}
        />,
    );

    return api;
}

const gap = (side: number): HTMLElement => screen.getByTestId(`column-add-1-${side}`);
const nested = (side: number, position: number): HTMLElement => screen.getByTestId(`canvas-block-1-${side}-${position}`);

describe('columns container: editor', () => {
    it('CA-033-33: a new container shows its columns as holes with «Agregar widget», reachable by keyboard', () => {
        setup([hero, container([[], []])]);

        expect(screen.getAllByRole('group', { name: /canvas.column_label/ })).toHaveLength(2);
        expect(gap(0)).toHaveTextContent('landing_editor.canvas.add_widget');
        expect(gap(1)).toBeEnabled();
        gap(0).focus();
        expect(gap(0)).toHaveFocus();
    });

    it('CA-033-33: the hole opens the library for THAT column, offering only what fits in a column', () => {
        setup([hero, container([[], []])]);

        fireEvent.click(gap(1));

        expect(screen.getByText('landing_editor.library.target')).toBeInTheDocument();
        const library = within(screen.getByRole('region', { name: 'landing_editor.library.title' }));

        expect(library.getByRole('button', { name: /^Texto/ })).toBeInTheDocument();
        // La portada no cabe en una columna y, desde la simplificación del plan 038, tampoco otro contenedor.
        expect(library.queryByRole('button', { name: /^Portada/ })).toBeNull();
        expect(library.queryByTestId('widget-container')).toBeNull();

        fireEvent.click(screen.getByRole('button', { name: 'landing_editor.library.target_cancel' }));

        expect(screen.queryByText('landing_editor.library.target')).toBeNull();
    });

    it('CA-033-33: picking a type adds the block to the column, selects it and announces it', () => {
        setup([hero, container([[], []])]);

        fireEvent.click(gap(0));
        fireEvent.click(screen.getByRole('button', { name: /^Texto/ }));

        expect(nested(0, 0)).toHaveAttribute('aria-current', 'true');
        expect(screen.getByTestId('announcer')).toHaveTextContent('Texto añadido a la columna 1, posición 1 de 1');
        // Sus ajustes se editan en el mismo panel.
        expect(screen.getByRole('heading', { name: 'Ajustes: Texto' })).toBeInTheDocument();
        // Se pueden apilar varios en la misma columna.
        fireEvent.click(gap(0));
        fireEvent.click(screen.getByRole('button', { name: /^Espacio/ }));

        expect(nested(0, 1)).toHaveAttribute('aria-current', 'true');
        expect(screen.getByTestId('announcer')).toHaveTextContent('Espacio añadido a la columna 1, posición 2 de 2');
    });

    it('CA-033-35: a block of a column is selected with a click and edited in the settings panel', () => {
        setup([hero, container([[text('a', 'Uno')], [text('b', 'Dos')]])]);

        fireEvent.click(nested(1, 0));

        expect(nested(1, 0)).toHaveAttribute('aria-current', 'true');
        expect(screen.getByRole('heading', { name: 'Ajustes: Texto' })).toBeInTheDocument();
        expect(screen.getByRole('toolbar', { name: 'Acciones de Texto' })).toBeInTheDocument();
    });

    it('CA-033-35: moves a block up and down inside its column with Alt + arrow, and the ends do nothing', () => {
        setup([hero, container([[text('a', 'Uno'), text('b', 'Dos')], []])]);

        fireEvent.click(nested(0, 0));
        // En el extremo de arriba, subir no cambia nada.
        fireEvent.keyDown(nested(0, 0), { key: 'ArrowUp', altKey: true });

        expect(within(nested(0, 0)).getByText('Uno')).toBeInTheDocument();

        fireEvent.keyDown(nested(0, 0), { key: 'ArrowDown', altKey: true });

        expect(screen.getByTestId('announcer')).toHaveTextContent('Texto movido a la posición 2 de 2');
        expect(within(nested(0, 1)).getByText('Uno')).toBeInTheDocument();
        // Y en el de abajo, bajar tampoco.
        fireEvent.keyDown(nested(0, 1), { key: 'ArrowDown', altKey: true });

        expect(within(nested(0, 1)).getByText('Uno')).toBeInTheDocument();
    });

    it('CA-033-35: duplicates a block of a column right below it', () => {
        setup([hero, container([[text('a', 'Uno')], []])]);

        fireEvent.click(nested(0, 0));
        fireEvent.click(screen.getByRole('button', { name: 'landing_editor.action.duplicate' }));

        expect(screen.getByTestId('announcer')).toHaveTextContent('Texto duplicado en la posición 2 de 2');
        expect(within(nested(0, 0)).getByText('Uno')).toBeInTheDocument();
        expect(within(nested(0, 1)).getByText('Uno')).toBeInTheDocument();
    });

    it('CA-033-35: removes a block of a column after the confirmation, and keeps the others', () => {
        setup([hero, container([[text('a', 'Uno'), text('b', 'Dos')], []])]);

        fireEvent.click(nested(0, 0));
        fireEvent.click(screen.getByRole('button', { name: 'landing_editor.action.remove' }));
        fireEvent.click(screen.getByRole('button', { name: 'landing_editor.confirm.remove_confirm' }));

        expect(screen.getByTestId('announcer')).toHaveTextContent('Texto quitado de la columna 1, quedan 1');
        expect(screen.queryByText('Uno')).toBeNull();
        expect(within(nested(0, 0)).getByText('Dos')).toBeInTheDocument();
    });

    it('CA-033-37: a column with six blocks takes no more: its «+» is disabled and says it is full', () => {
        const six = Array.from({ length: LANDING_LIMITS.columnBlocks }, (_, index) => text(`t${index}`, `Texto ${index}`));

        setup([hero, container([six, []])]);

        expect(gap(0)).toBeDisabled();
        expect(gap(0)).toHaveTextContent('landing_editor.canvas.column_full');
        expect(gap(1)).toBeEnabled();
    });

    it('CA-033-41: the number of columns is chosen in Settings: more columns are born empty', () => {
        setup([hero, container([[text('a', 'Uno')], []])]);

        fireEvent.click(screen.getByTestId('canvas-block-1'));
        fireEvent.change(screen.getByLabelText('Número de columnas'), { target: { value: '4' } });

        expect(screen.getAllByRole('group', { name: /canvas.column_label/ })).toHaveLength(4);
        expect(gap(3)).toBeEnabled();
        // Los anchos solo cuentan con dos columnas.
        expect(screen.queryByLabelText('Anchos de las columnas')).toBeNull();

        fireEvent.change(screen.getByLabelText('Número de columnas'), { target: { value: '2' } });

        expect(screen.getByLabelText('Anchos de las columnas')).toBeInTheDocument();
    });

    it('CA-033-41: fewer columns move the blocks of the removed ones to the last kept column, with a notice and nothing deleted', () => {
        setup([hero, container([[text('a', 'Uno')], [text('b', 'Dos')], [text('c', 'Tres')]])]);

        fireEvent.click(screen.getByTestId('canvas-block-1'));
        fireEvent.change(screen.getByLabelText('Número de columnas'), { target: { value: '1' } });

        expect(screen.getAllByRole('group', { name: /canvas.column_label/ })).toHaveLength(1);
        expect(screen.getByText('Se movieron 2 bloques a la columna 1')).toBeInTheDocument();
        expect(within(nested(0, 0)).getByText('Uno')).toBeInTheDocument();
        expect(within(nested(0, 1)).getByText('Dos')).toBeInTheDocument();
        expect(within(nested(0, 2)).getByText('Tres')).toBeInTheDocument();
    });

    it('CA-033-41: fewer columns are refused, with a message, when the blocks would not fit in the last one', () => {
        const six = (prefix: string): NestableBlockDraft[] =>
            Array.from({ length: LANDING_LIMITS.columnBlocks }, (_, index) => text(`${prefix}${index}`, `${prefix}${index}`));

        setup([hero, container([six('a'), six('b')])]);

        fireEvent.click(screen.getByTestId('canvas-block-1'));
        fireEvent.change(screen.getByLabelText('Número de columnas'), { target: { value: '1' } });

        expect(screen.getByRole('alert')).toHaveTextContent('No caben 6 bloques (máximo 6)');
        expect(screen.getAllByRole('group', { name: /canvas.column_label/ })).toHaveLength(2);
    });

    it('CA-033-40: saving sends the container with the blocks of each column', async () => {
        const api = setup([hero, container([[], []])]);

        fireEvent.click(gap(1));
        fireEvent.click(screen.getByRole('button', { name: /^Espacio/ }));
        fireEvent.click(screen.getByRole('button', { name: 'landing_editor.action.save_draft' }));

        await vi.waitFor(() => expect(api.saveDraft).toHaveBeenCalled());

        const sent = vi.mocked(api.saveDraft).mock.calls[0]?.[0] ?? [];
        const box = sent[1];

        expect(box?.type).toBe('columns');
        expect(box?.type === 'columns' ? box.columns.map((column) => column.blocks.map((block) => block.type)) : null).toEqual([
            [],
            ['spacer'],
        ]);
    });

    it('CA-033-40: the errors of the server for a block inside a column show in its own settings', async () => {
        const api = makeApi();
        vi.mocked(api.saveDraft).mockResolvedValue({
            ok: false,
            reason: 'invalid',
            errors: { 'blocks.1.columns.0.blocks.0.html.es': ['Falta el texto'] },
        });
        setup([hero, container([[text('a', '')], []])], api);

        // Un cambio (agregar un espacio al hueco 2) deja el borrador sin guardar; luego se guarda y el servidor lo rechaza.
        fireEvent.click(gap(1));
        fireEvent.click(screen.getByRole('button', { name: /^Espacio/ }));
        fireEvent.click(screen.getByRole('button', { name: 'landing_editor.action.save_draft' }));
        await vi.waitFor(() => expect(api.saveDraft).toHaveBeenCalled());
        fireEvent.click(nested(0, 0));

        expect(await screen.findByText('Falta el texto')).toBeInTheDocument();
    });
});

describe('columns container: public page', () => {
    const column = (blocks: PublicColumnsBlock['columns'][number]['blocks']) => ({ blocks });
    const page = (columns: PublicColumnsBlock['columns'], ratio: PublicColumnsBlock['ratio'] = '50-50'): PublicColumnsBlock => ({
        id: 'k',
        type: 'columns',
        ratio,
        valign: 'start',
        layout: 'grid',
        justify: 'start',
        gap: 'md',
        columns,
    });
    const renderChild = (child: { id: string }) => <p>{`hijo ${child.id}`}</p>;

    it('CA-033-39: draws the blocks of every column with the look chosen, stacking on mobile', () => {
        const { container: root } = render(
            <LandingColumnsBlock
                block={{
                    ...page(
                        [column([{ id: 'a', type: 'spacer', size: 'sm' }]), column([{ id: 'b', type: 'spacer', size: 'sm' }])],
                        '33-67',
                    ),
                    valign: 'center',
                    layout: 'grid',
                    justify: 'start',
                    gap: 'lg',
                }}
                renderChild={renderChild}
            />,
        );

        expect(screen.getByText('hijo a')).toBeInTheDocument();
        expect(screen.getByText('hijo b')).toBeInTheDocument();
        expect(root.firstElementChild?.className).toContain('grid-cols-1');
        expect(root.firstElementChild?.className).toContain('sm:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]');
        expect(root.firstElementChild?.className).toContain('items-center');
        expect(root.firstElementChild?.className).toContain('gap-10');
    });

    it('CA-033-41: the grid follows the number of columns: 1, 3 and 4 (the ratio only counts with two)', () => {
        const spacer = (id: string) => column([{ id, type: 'spacer' as const, size: 'sm' as const }]);
        const classOf = (columns: PublicColumnsBlock['columns'], ratio: PublicColumnsBlock['ratio'] = '33-67'): string => {
            const { container: root, unmount } = render(<LandingColumnsBlock block={page(columns, ratio)} renderChild={renderChild} />);
            const className = root.firstElementChild?.className ?? '';
            unmount();

            return className;
        };

        expect(classOf([spacer('a')])).not.toContain('sm:grid-cols');
        expect(classOf([spacer('a'), spacer('b'), spacer('c')])).toContain('sm:grid-cols-3');
        expect(classOf([spacer('a'), spacer('b'), spacer('c'), spacer('d')])).toContain('lg:grid-cols-4');
        expect(classOf([spacer('a'), spacer('b'), spacer('c')])).not.toContain('1fr');
    });

    it('CA-033-39: an empty column leaves no marks and is hidden on mobile; with no blocks at all nothing is drawn', () => {
        const { container: root, unmount } = render(
            <LandingColumnsBlock block={page([column([{ id: 'a', type: 'spacer', size: 'sm' }]), column([])])} renderChild={renderChild} />,
        );

        expect(root.firstElementChild?.children[1]?.className).toContain('hidden');
        expect(root.firstElementChild?.children[1]?.textContent).toBe('');
        unmount();

        const empty = render(<LandingColumnsBlock block={page([column([]), column([])])} renderChild={renderChild} />);

        expect(empty.container).toBeEmptyDOMElement();
    });
});
