import { fireEvent, render, screen } from '@testing-library/react';

import { LandingEditor } from '@/components/organisms/landing-editor/LandingEditor';
import type { DraftColumnsBlock, LandingBlockDraft, LandingEditorApi, LandingPreviewData } from '@/types/landing';

const translations = {
    languages: { es: 'Español', en: 'English' },
    landing_editor: {
        canvas: { block_label: 'Bloque :position de :total: :block', actions: 'Acciones de :block' },
        block: { hero: 'Portada', rich_text: 'Texto', spacer: 'Espacio', columns: 'Columnas', button: 'Botón' },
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

const large: LandingBlockDraft = { id: 's1', type: 'spacer', size: 'lg' };
const small: LandingBlockDraft = { id: 's2', type: 'spacer', size: 'sm' };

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

/** El `dataTransfer` mínimo que usa el editor al arrastrar. */
function transfer() {
    return { setData: vi.fn(), effectAllowed: '', dropEffect: '' };
}

function openLibrary(): void {
    fireEvent.click(screen.getByRole('button', { name: 'landing_editor.side.library' }));
}

const labelOf = (testId: string): string | null => screen.getByTestId(testId).getAttribute('aria-label');

describe('drag and drop (plan 038, F3)', () => {
    it('CA-038-7: dragging a widget card from the panel onto an empty column puts the widget there', () => {
        setup([hero, emptyBox]);
        openLibrary();

        const dataTransfer = transfer();
        const card = screen.getByTestId('widget-button').closest('li');
        const column = screen.getByTestId('canvas-column-1-0');

        expect(card).toHaveAttribute('draggable', 'true');

        fireEvent.dragStart(card as HTMLElement, { dataTransfer });
        fireEvent.dragOver(column, { dataTransfer });

        // El hueco destino se resalta mientras el puntero está encima.
        expect(column).toHaveAttribute('data-drop', 'inside');

        fireEvent.drop(column, { dataTransfer });

        expect(screen.getByTestId('canvas-block-1-0-0')).toBeInTheDocument();
        expect(screen.queryByTestId('column-slot-1-0')).not.toBeInTheDocument();
    });

    it('CA-038-7: a widget card that does not exist yet (Próximamente) cannot be dragged', () => {
        setup([hero]);
        openLibrary();

        expect(screen.getByTestId('widget-heading').closest('li')).toHaveAttribute('draggable', 'false');
    });

    it('CA-038-7: dragging a block of the canvas above another one reorders the page', () => {
        setup([hero, large, small]);

        const dataTransfer = transfer();

        fireEvent.dragStart(screen.getByTestId('canvas-block-2'), { dataTransfer });
        fireEvent.dragOver(screen.getByTestId('canvas-block-1'), { dataTransfer, clientY: 0 });
        fireEvent.drop(screen.getByTestId('canvas-block-1'), { dataTransfer, clientY: 0 });

        // El segundo espacio quedó antes del primero: ahora el de abajo es el grande.
        expect(labelOf('canvas-block-1')).toBe('Bloque 2 de 3: Espacio');
        expect(screen.getByTestId('undo')).toBeEnabled();

        fireEvent.click(screen.getByTestId('undo'));

        expect(screen.getByTestId('undo')).toBeDisabled();
    });

    it('CA-038-7: a drop on a gap that does not fit does nothing (a container never goes inside itself)', () => {
        setup([hero, emptyBox]);

        const dataTransfer = transfer();
        const column = screen.getByTestId('canvas-column-1-0');

        fireEvent.dragStart(screen.getByTestId('canvas-block-1'), { dataTransfer });
        fireEvent.dragOver(column, { dataTransfer });
        fireEvent.drop(column, { dataTransfer });

        expect(column).not.toHaveAttribute('data-drop');
        expect(screen.getByTestId('undo')).toBeDisabled();
    });
});

describe('move mode with the keyboard (plan 038, F3)', () => {
    it('CA-038-7: M, the arrow keys and Enter move a block to the chosen place, the same result as dragging', () => {
        setup([hero, large, emptyBox]);

        const block = screen.getByTestId('canvas-block-1');

        fireEvent.keyDown(block, { key: 'm' });

        expect(screen.getByTestId('move-bar')).toBeInTheDocument();
        // Destinos de «Espacio»: antes de la portada, columna 1, columna 2 y tras el contenedor.
        expect(screen.getByTestId('announcer')).toHaveTextContent('landing_editor.announce.move_target');

        fireEvent.keyDown(block, { key: 'ArrowDown' });
        fireEvent.keyDown(block, { key: 'Enter' });

        expect(screen.queryByTestId('move-bar')).not.toBeInTheDocument();
        expect(screen.getByTestId('canvas-block-1-0-0')).toBeInTheDocument();
    });

    it('CA-038-7: Escape cancels the move without changing anything', () => {
        setup([hero, large, emptyBox]);

        const block = screen.getByTestId('canvas-block-1');

        fireEvent.keyDown(block, { key: 'm' });
        fireEvent.keyDown(block, { key: 'ArrowDown' });
        fireEvent.keyDown(block, { key: 'Escape' });

        expect(screen.queryByTestId('move-bar')).not.toBeInTheDocument();
        expect(screen.getByTestId('undo')).toBeDisabled();
        expect(screen.getByTestId('announcer')).toHaveTextContent('landing_editor.announce.move_cancelled');
    });

    it('CA-038-17: the move bar offers buttons for the next destination and for dropping, so it works without arrow keys', () => {
        setup([hero, large, emptyBox]);

        fireEvent.keyDown(screen.getByTestId('canvas-block-1'), { key: 'm' });
        fireEvent.click(screen.getByTestId('move-next'));
        fireEvent.click(screen.getByTestId('move-drop'));

        expect(screen.getByTestId('canvas-block-1-0-0')).toBeInTheDocument();
    });
});

describe('undo and redo (plan 038, F3)', () => {
    it('CA-038-8: undo and redo bring a duplicated block back and forth, from the buttons and from Ctrl+Z', () => {
        setup([hero, large, emptyBox]);

        expect(screen.getByTestId('undo')).toBeDisabled();
        expect(screen.getByTestId('redo')).toBeDisabled();

        fireEvent.keyDown(screen.getByTestId('canvas-block-1'), { key: 'd' });

        expect(screen.getByTestId('canvas-block-3')).toBeInTheDocument();

        fireEvent.click(screen.getByTestId('undo'));
        expect(screen.queryByTestId('canvas-block-3')).not.toBeInTheDocument();
        expect(screen.getByTestId('redo')).toBeEnabled();

        fireEvent.click(screen.getByTestId('redo'));
        expect(screen.getByTestId('canvas-block-3')).toBeInTheDocument();

        fireEvent.keyDown(document, { key: 'z', ctrlKey: true });
        expect(screen.queryByTestId('canvas-block-3')).not.toBeInTheDocument();

        fireEvent.keyDown(document, { key: 'z', ctrlKey: true, shiftKey: true });
        expect(screen.getByTestId('canvas-block-3')).toBeInTheDocument();

        fireEvent.keyDown(document, { key: 'z', ctrlKey: true });
        fireEvent.keyDown(document, { key: 'y', ctrlKey: true });
        expect(screen.getByTestId('canvas-block-3')).toBeInTheDocument();
    });

    it('CA-038-8: inside a text field Ctrl+Z is left to the field and the editor does not undo', () => {
        setup([hero, large, emptyBox]);

        fireEvent.keyDown(screen.getByTestId('canvas-block-1'), { key: 'd' });
        openLibrary();
        fireEvent.keyDown(screen.getByRole('searchbox', { name: 'landing_editor.library.search' }), { key: 'z', ctrlKey: true });

        expect(screen.getByTestId('canvas-block-3')).toBeInTheDocument();
    });

    it('CA-038-8: a change made after undoing drops what could be redone', () => {
        setup([hero, large, emptyBox]);

        fireEvent.keyDown(screen.getByTestId('canvas-block-1'), { key: 'd' });
        fireEvent.click(screen.getByTestId('undo'));
        fireEvent.keyDown(screen.getByTestId('canvas-block-1'), { key: 'd' });

        expect(screen.getByTestId('redo')).toBeDisabled();
    });
});

describe('block menu and styles (plan 038, F3)', () => {
    it('CA-038-26: right click opens the menu of the block; Escape closes it', () => {
        setup([hero, large, small]);

        fireEvent.contextMenu(screen.getByTestId('canvas-block-1'));

        expect(screen.getByRole('menu', { name: /landing_editor.menu.label/ })).toBeInTheDocument();
        expect(screen.getByTestId('block-menu-duplicate')).toBeEnabled();
        expect(screen.getByTestId('block-menu-paste_style')).toBeDisabled();

        fireEvent.keyDown(screen.getByTestId('block-menu'), { key: 'Escape' });

        expect(screen.queryByTestId('block-menu')).not.toBeInTheDocument();
    });

    it('CA-038-26: the “more actions” button of the selected block opens the same menu, with the keyboard too', () => {
        setup([hero, large, small]);

        fireEvent.click(screen.getByTestId('canvas-block-1'));
        fireEvent.click(screen.getByRole('button', { name: 'landing_editor.action.more' }));

        expect(screen.getByTestId('block-menu')).toBeInTheDocument();

        fireEvent.keyDown(screen.getByTestId('block-menu'), { key: 'Escape' });
        fireEvent.keyDown(screen.getByTestId('canvas-block-2'), { key: 'F10', shiftKey: true });

        expect(screen.getByTestId('block-menu')).toBeInTheDocument();
    });

    it('CA-038-26: duplicate from the menu adds the copy and is one step to undo', () => {
        setup([hero, large, small]);

        fireEvent.contextMenu(screen.getByTestId('canvas-block-1'));
        fireEvent.click(screen.getByTestId('block-menu-duplicate'));

        expect(screen.getByTestId('canvas-block-3')).toBeInTheDocument();

        fireEvent.click(screen.getByTestId('undo'));

        expect(screen.queryByTestId('canvas-block-3')).not.toBeInTheDocument();
    });

    it('CA-038-25: copy styles from one block and paste them into another of the same type, as one undoable step', () => {
        setup([hero, large, small]);

        fireEvent.contextMenu(screen.getByTestId('canvas-block-1'));
        fireEvent.click(screen.getByTestId('block-menu-copy_style'));

        expect(screen.getByTestId('announcer')).toHaveTextContent('landing_editor.announce.styles_copied');
        expect(screen.getByTestId('undo')).toBeDisabled();

        fireEvent.contextMenu(screen.getByTestId('canvas-block-2'));
        expect(screen.getByTestId('block-menu-paste_style')).toBeEnabled();
        fireEvent.click(screen.getByTestId('block-menu-paste_style'));

        expect(screen.getByTestId('announcer')).toHaveTextContent('landing_editor.announce.styles_pasted');
        expect(screen.getByTestId('undo')).toBeEnabled();

        fireEvent.click(screen.getByTestId('undo'));
        expect(screen.getByTestId('undo')).toBeDisabled();
    });

    it('CA-038-25: styles are not offered for a block of another type', () => {
        setup([hero, large, small]);

        fireEvent.contextMenu(screen.getByTestId('canvas-block-1'));
        fireEvent.click(screen.getByTestId('block-menu-copy_style'));
        fireEvent.contextMenu(screen.getByTestId('canvas-block-0'));

        expect(screen.getByTestId('block-menu-paste_style')).toBeDisabled();
    });

    it('CA-038-26: “Mover…” in the menu starts the move mode', () => {
        setup([hero, large, emptyBox]);

        fireEvent.contextMenu(screen.getByTestId('canvas-block-1'));
        fireEvent.click(screen.getByTestId('block-menu-move'));

        expect(screen.getByTestId('move-bar')).toBeInTheDocument();
        expect(screen.queryByTestId('block-menu')).not.toBeInTheDocument();
    });
});
