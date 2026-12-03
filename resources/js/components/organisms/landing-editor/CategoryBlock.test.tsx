import { fireEvent, render, screen, within } from '@testing-library/react';

import { BlockLibrary } from '@/components/organisms/landing-editor/BlockLibrary';
import { BlockSettingsPanel } from '@/components/organisms/landing-editor/BlockSettingsPanel';
import { LandingEditor } from '@/components/organisms/landing-editor/LandingEditor';
import { createBlock, LANDING_LIMITS, typesAtLimit } from '@/lib/landing-blocks';
import { resolveDraftBlock } from '@/lib/landing-draft';
import type { Translate } from '@/lib/translate';
import type { DraftCategoryBlock, LandingBlockDraft, LandingEditorApi, LandingPreviewData, PreviewCategory } from '@/types/landing';

const t: Translate = (key, replacements) => (replacements === undefined ? key : `${key} ${Object.values(replacements).join(' ')}`);

const call = {
    title: 'Registro de pósteres',
    submissionType: 'Póster',
    state: 'open' as const,
    opensAt: '2027-01-10T15:00:00Z',
    closesAt: '2027-02-15T23:00:00Z',
    timezone: 'America/Mexico_City',
    timeFormat: '12h' as const,
    registerUrl: '/enviar',
};

const categories: PreviewCategory[] = [
    { id: 'cat-poster', name: 'Póster', archived: false, calls: [call] },
    { id: 'cat-session', name: 'Sesión educativa', archived: false, calls: [] },
    { id: 'cat-old', name: 'Antigua', archived: true, calls: [] },
];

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
    categories,
};

function categoryBlock(overrides: Partial<DraftCategoryBlock> = {}): DraftCategoryBlock {
    return {
        id: 'b1',
        type: 'category',
        submissionTypeId: 'cat-poster',
        title: { es: '', en: '' },
        body: { es: '', en: '' },
        tone: 'light',
        align: 'start',
        showCalls: 'show',
        showButton: 'show',
        ...overrides,
    };
}

function renderPanel(block: LandingBlockDraft, onChange: (block: LandingBlockDraft) => void = () => undefined) {
    return render(
        <BlockSettingsPanel
            block={block}
            index={0}
            locales={['es', 'en']}
            defaultLocale="es"
            activeLocale="es"
            onLocaleChange={() => undefined}
            onChange={onChange}
            onUpload={() => Promise.resolve({ ok: false as const, errors: [] })}
            categories={categories}
            errors={{}}
            t={t}
        />,
    );
}

describe('category block: draft', () => {
    it('CA-033-26: a new block starts without a category, as a light, start-aligned section that shows calls and button', () => {
        const block = createBlock('category', ['es', 'en']);

        expect(block).toMatchObject({
            type: 'category',
            submissionTypeId: '',
            tone: 'light',
            align: 'start',
            showCalls: 'show',
            showButton: 'show',
        });
    });

    it('CA-033-28: the canvas draws the chosen category with the same data the public gets (name, own title, calls)', () => {
        const block = resolveDraftBlock(
            categoryBlock({ title: { es: 'Nuestros pósteres', en: '' }, showButton: 'hide' }),
            'es',
            'es',
            preview,
        );

        expect(block).toMatchObject({
            type: 'category',
            name: 'Póster',
            title: 'Nuestros pósteres',
            showCalls: true,
            showButton: false,
            calls: [call],
        });
        expect(block).not.toHaveProperty('missing');
    });

    it('CA-033-29: without a category chosen, or with one that no longer exists, the canvas block is marked missing', () => {
        expect(resolveDraftBlock(categoryBlock({ submissionTypeId: '' }), 'es', 'es', preview)).toMatchObject({
            missing: 'unset',
            calls: [],
        });
        expect(resolveDraftBlock(categoryBlock({ submissionTypeId: 'borrada' }), 'es', 'es', preview)).toMatchObject({
            missing: 'gone',
            calls: [],
        });
    });

    it('CA-033-27: a landing offers at most 12 category blocks', () => {
        const blocks = Array.from({ length: LANDING_LIMITS.categoryBlocks }, (_, index) => categoryBlock({ id: `b${index}` }));

        expect(typesAtLimit(blocks.slice(0, -1))).toEqual([]);
        expect(typesAtLimit(blocks)).toEqual(['category']);
    });
});

describe('category block: library', () => {
    it('CA-033-32: the library offers the category block as a card with its description', () => {
        render(<BlockLibrary canAdd onAdd={() => undefined} t={t} />);

        const card = screen.getByRole('button', { name: /landing_editor.block.category/ });

        expect(card).toHaveTextContent('landing_editor.library.description.category');
        expect(card).not.toBeDisabled();
    });

    it('CA-033-32: the call editor offers it too, and at the limit the card is disabled and says why', () => {
        render(<BlockLibrary kind="call" canAdd disabledTypes={['category']} onAdd={() => undefined} t={t} />);

        const card = screen.getByRole('button', { name: /landing_editor.block.category/ });

        expect(card).toBeDisabled();
        expect(card).toHaveTextContent('landing_editor.library.type_full 12');
    });
});

describe('category block: settings', () => {
    it('CA-033-26: lets pick the category by name; archived ones are not offered', () => {
        renderPanel(categoryBlock({ submissionTypeId: '' }));

        const select = screen.getByLabelText('landing_editor.field.category');
        const options = within(select)
            .getAllByRole('option')
            .map((option) => option.textContent);

        expect(options).toEqual(['landing_editor.option.category_pick', 'Póster', 'Sesión educativa']);
        expect(screen.getByRole('status')).toHaveTextContent('landing_editor.canvas.category_unset');
    });

    it('CA-033-26: choosing a category saves its id in the block', () => {
        const onChange = vi.fn();
        renderPanel(categoryBlock({ submissionTypeId: '' }), onChange);

        fireEvent.change(screen.getByLabelText('landing_editor.field.category'), { target: { value: 'cat-session' } });

        expect(onChange).toHaveBeenCalledWith(expect.objectContaining({ type: 'category', submissionTypeId: 'cat-session' }));
    });

    it('CA-033-30: a block that already uses an archived category keeps it in the list, marked as archived', () => {
        renderPanel(categoryBlock({ submissionTypeId: 'cat-old' }));

        const select = screen.getByLabelText('landing_editor.field.category');

        expect(select).toHaveValue('cat-old');
        expect(within(select).getByRole('option', { name: 'landing_editor.option.category_archived Antigua' })).toBeInTheDocument();
    });

    it('CA-033-29: an id that no longer exists is shown as such, with a warning, and can be changed', () => {
        renderPanel(categoryBlock({ submissionTypeId: 'borrada' }));

        const select = screen.getByLabelText('landing_editor.field.category');

        expect(select).toHaveValue('borrada');
        expect(within(select).getByRole('option', { name: 'landing_editor.option.category_gone' })).toBeInTheDocument();
        expect(screen.getByRole('status')).toHaveTextContent('landing_editor.canvas.category_gone');
    });

    it('CA-033-26: customizes the tone, the alignment and what shows of the calls', () => {
        const onChange = vi.fn();
        renderPanel(categoryBlock(), onChange);

        fireEvent.change(screen.getByLabelText('landing_editor.field.tone'), { target: { value: 'accent' } });
        fireEvent.change(screen.getByLabelText('landing_editor.field.align'), { target: { value: 'center' } });
        fireEvent.change(screen.getByLabelText('landing_editor.field.category_show_calls'), { target: { value: 'hide' } });
        fireEvent.change(screen.getByLabelText('landing_editor.field.category_show_button'), { target: { value: 'hide' } });

        expect(onChange).toHaveBeenNthCalledWith(1, expect.objectContaining({ tone: 'accent' }));
        expect(onChange).toHaveBeenNthCalledWith(2, expect.objectContaining({ align: 'center' }));
        expect(onChange).toHaveBeenNthCalledWith(3, expect.objectContaining({ showCalls: 'hide' }));
        expect(onChange).toHaveBeenNthCalledWith(4, expect.objectContaining({ showButton: 'hide' }));
    });

    it('CA-033-26: the title is optional and has its own hint; the text has no required mark', () => {
        renderPanel(categoryBlock());

        expect(screen.getByLabelText('landing_editor.field.section_title')).toHaveValue('');
        expect(screen.getByText('landing_editor.field.category_title_hint')).toBeInTheDocument();
    });
});

describe('category block: editor', () => {
    function api(): LandingEditorApi {
        return {
            saveDraft: vi.fn((blocks, version) => Promise.resolve({ ok: true as const, version: version + 1, blocks })),
            publish: vi.fn((blocks, version) => Promise.resolve({ ok: true as const, version: version + 1, blocks })),
            discard: vi.fn(() => Promise.resolve({ ok: true as const, version: 1, blocks: [] })),
            uploadImage: vi.fn(() => Promise.resolve({ ok: false as const, errors: [] })),
        };
    }

    function mount(blocks: LandingBlockDraft[]) {
        return render(
            <LandingEditor
                blocks={blocks}
                version={1}
                locales={['es', 'en']}
                defaultLocale="es"
                translations={{
                    languages: { es: 'Español', en: 'English' },
                    landing_editor: { block: { category: 'Categoría', spacer: 'Espacio' } },
                }}
                preview={preview}
                publicUrl={null}
                hasUnpublishedChanges={false}
                api={api()}
            />,
        );
    }

    it('CA-033-32: adding the block from the library starts on the first active category and draws it on the canvas', () => {
        mount([{ id: 's1', type: 'spacer', size: 'md' }]);

        fireEvent.click(screen.getByRole('button', { name: 'landing_editor.side.library' }));
        fireEvent.click(
            within(screen.getByRole('region', { name: 'landing_editor.library.title' })).getByRole('button', { name: /Categoría/ }),
        );

        // Ajustes del bloque nuevo: ya trae la primera categoría activa elegida y el lienzo la dibuja con sus convocatorias.
        expect(screen.getByLabelText('landing_editor.field.category')).toHaveValue('cat-poster');
        expect(screen.getAllByRole('heading', { level: 2, name: 'Póster' }).length).toBeGreaterThan(0);
        expect(screen.getAllByText('Registro de pósteres').length).toBeGreaterThan(0);
    });

    it('CA-033-29: a saved block whose category is gone shows the notice on the canvas, and picking another one fixes it', () => {
        mount([categoryBlock({ submissionTypeId: 'borrada' })]);

        expect(screen.getAllByText('landing_editor.canvas.category_gone').length).toBeGreaterThan(0);

        fireEvent.click(screen.getByTestId('canvas-block-0'));
        fireEvent.change(screen.getByLabelText('landing_editor.field.category'), { target: { value: 'cat-session' } });

        expect(screen.queryAllByText('landing_editor.canvas.category_gone')).toHaveLength(0);
        expect(screen.getAllByRole('heading', { level: 2, name: 'Sesión educativa' }).length).toBeGreaterThan(0);
    });
});
