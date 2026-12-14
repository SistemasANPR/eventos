import { fireEvent, render, screen, within } from '@testing-library/react';

import { BlockLibrary } from '@/components/organisms/landing-editor/BlockLibrary';
import { BlockSettingsPanel } from '@/components/organisms/landing-editor/BlockSettingsPanel';
import { LandingEditor } from '@/components/organisms/landing-editor/LandingEditor';
import { createBlock, LANDING_LIMITS, typesAtLimit } from '@/lib/landing-blocks';
import { resolveDraftBlock, shapeSponsorGroups } from '@/lib/landing-draft';
import type { Translate } from '@/lib/translate';
import type { DraftSponsorsBlock, LandingBlockDraft, LandingEditorApi, LandingPreviewData, PreviewSponsorGroup } from '@/types/landing';

const t: Translate = (key, replacements) => (replacements === undefined ? key : `${key} ${Object.values(replacements).join(' ')}`);

const groups: PreviewSponsorGroup[] = [
    { id: 'cat-gold', name: 'Oro', sponsors: [{ name: 'Acme', url: 'https://acme.test', logoUrl: null }] },
    { id: 'cat-silver', name: 'Plata', sponsors: [{ name: 'Beta', url: null, logoUrl: null }] },
    { id: 'cat-empty', name: 'Vacía', sponsors: [] },
    { id: null, name: 'Sin categoría', sponsors: [{ name: 'Gamma', url: null, logoUrl: null }] },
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
    sponsors: { groups, uncategorizedLabel: 'Sin categoría' },
};

function sponsorsBlock(overrides: Partial<DraftSponsorsBlock> = {}): DraftSponsorsBlock {
    return {
        id: 'b1',
        type: 'sponsors',
        title: { es: '', en: '' },
        mode: 'all',
        categories: [],
        showCategoryNames: 'show',
        showUncategorized: 'show',
        tone: 'light',
        align: 'start',
        logoSize: 'md',
        ...overrides,
    };
}

function renderPanel(block: LandingBlockDraft, onChange: (block: LandingBlockDraft) => void = () => undefined, errors = {}) {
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
            sponsorGroups={groups}
            errors={errors}
            t={t}
        />,
    );
}

describe('sponsors block: draft', () => {
    it('CA-033-42: a new block shows all the categories, with their names, light, start-aligned and medium logos', () => {
        expect(createBlock('sponsors', ['es', 'en'])).toMatchObject({
            type: 'sponsors',
            mode: 'all',
            categories: [],
            showCategoryNames: 'show',
            showUncategorized: 'show',
            tone: 'light',
            align: 'start',
            logoSize: 'md',
        });
    });

    it('CA-033-45: all the categories: the empty ones are left out and «no category» goes last', () => {
        expect(shapeSponsorGroups(groups, sponsorsBlock()).map((group) => group.name)).toEqual(['Oro', 'Plata', 'Sin categoría']);
        expect(shapeSponsorGroups(groups, sponsorsBlock({ showUncategorized: 'hide' })).map((group) => group.name)).toEqual([
            'Oro',
            'Plata',
        ]);
    });

    it('CA-033-45: only the chosen categories, in the order of the event, and never «no category»', () => {
        const block = sponsorsBlock({
            mode: 'custom',
            categories: [
                { key: 'k1', categoryId: 'cat-silver' },
                { key: 'k2', categoryId: 'cat-gold' },
                { key: 'k3', categoryId: 'ya-no-existe' },
            ],
        });

        expect(shapeSponsorGroups(groups, block).map((group) => group.name)).toEqual(['Oro', 'Plata']);
    });

    it('CA-033-45: without category names it is a single group with every sponsor', () => {
        const shaped = shapeSponsorGroups(groups, sponsorsBlock({ showCategoryNames: 'hide' }));

        expect(shaped).toHaveLength(1);
        expect(shaped[0]?.name).toBeNull();
        expect(shaped[0]?.sponsors.map((sponsor) => sponsor.name)).toEqual(['Acme', 'Beta', 'Gamma']);
    });

    it('CA-033-44: the canvas draws the block with the same data the public gets', () => {
        const block = resolveDraftBlock(sponsorsBlock({ title: { es: 'Aliados', en: '' }, logoSize: 'lg' }), 'es', 'es', preview);

        expect(block).toMatchObject({ type: 'sponsors', title: 'Aliados', tone: 'light', logoSize: 'lg' });
        expect(block).not.toHaveProperty('empty');
        expect(block.type === 'sponsors' && block.groups).toHaveLength(3);
    });

    it('CA-033-48: with no sponsors to show the canvas block is marked empty (the server leaves it out of the page)', () => {
        const block = resolveDraftBlock(sponsorsBlock(), 'es', 'es', {
            ...preview,
            sponsors: { groups: [], uncategorizedLabel: 'Sin categoría' },
        });

        expect(block).toMatchObject({ type: 'sponsors', groups: [], empty: true });
    });

    it('CA-033-43: a landing offers at most 4 sponsors blocks', () => {
        const blocks = Array.from({ length: LANDING_LIMITS.sponsorsBlocks }, (_, index) => sponsorsBlock({ id: `b${index}` }));

        expect(typesAtLimit(blocks.slice(0, -1))).toEqual([]);
        expect(typesAtLimit(blocks)).toEqual(['sponsors']);
    });
});

describe('sponsors block: library', () => {
    it('CA-033-48: the library offers the block as a card with its description', () => {
        render(<BlockLibrary canAdd onAdd={() => undefined} t={t} />);

        const card = screen.getByRole('button', { name: /landing_editor.block.sponsors/ });

        expect(card).toHaveTextContent('landing_editor.library.description.sponsors');
        expect(card).not.toBeDisabled();
    });

    it('CA-033-48: the call editor offers it too, and at the limit the card is disabled and says why', () => {
        render(<BlockLibrary kind="call" canAdd disabledTypes={['sponsors']} onAdd={() => undefined} t={t} />);

        const card = screen.getByRole('button', { name: /landing_editor.block.sponsors/ });

        expect(card).toBeDisabled();
        expect(card).toHaveTextContent('landing_editor.library.type_full 4');
    });
});

describe('sponsors block: settings', () => {
    it('CA-033-48: lists, read-only, the categories of the event with how many sponsors each one has', () => {
        renderPanel(sponsorsBlock());

        const list = screen.getByText('landing_editor.settings.sponsors_list').parentElement as HTMLElement;
        const items = within(list)
            .getAllByRole('listitem')
            .map((item) => item.textContent);

        expect(items).toEqual([
            'landing_editor.settings.sponsors_group Oro 1',
            'landing_editor.settings.sponsors_group Plata 1',
            'landing_editor.settings.sponsors_group Vacía 0',
            'landing_editor.settings.sponsors_group Sin categoría 1',
        ]);
    });

    it('CA-033-48: with «all» there is no category picker; with «only these» it appears with a checkbox per category', () => {
        const onChange = vi.fn();
        const { rerender } = renderPanel(sponsorsBlock(), onChange);

        expect(screen.queryByRole('group', { name: 'landing_editor.field.sponsors_categories' })).not.toBeInTheDocument();

        fireEvent.change(screen.getByLabelText('landing_editor.field.sponsors_mode'), { target: { value: 'custom' } });

        expect(onChange).toHaveBeenCalledWith(expect.objectContaining({ type: 'sponsors', mode: 'custom' }));

        rerender(
            <BlockSettingsPanel
                block={sponsorsBlock({ mode: 'custom' })}
                index={0}
                locales={['es', 'en']}
                defaultLocale="es"
                activeLocale="es"
                onLocaleChange={() => undefined}
                onChange={onChange}
                onUpload={() => Promise.resolve({ ok: false as const, errors: [] })}
                sponsorGroups={groups}
                errors={{}}
                t={t}
            />,
        );

        const picker = screen.getByRole('group', { name: 'landing_editor.field.sponsors_categories' });

        // «Sin categoría» no es una categoría que se pueda elegir.
        expect(within(picker).getAllByRole('checkbox')).toHaveLength(3);
        expect(screen.queryByLabelText('landing_editor.field.sponsors_show_uncategorized')).not.toBeInTheDocument();
    });

    it('CA-033-43: ticking a category saves its id in the block, and unticking it removes it', () => {
        const onChange = vi.fn();
        renderPanel(sponsorsBlock({ mode: 'custom', categories: [{ key: 'k1', categoryId: 'cat-gold' }] }), onChange);

        fireEvent.click(screen.getByLabelText('landing_editor.settings.sponsors_group Plata 1'));

        expect(onChange).toHaveBeenLastCalledWith(
            expect.objectContaining({
                categories: [expect.objectContaining({ categoryId: 'cat-gold' }), expect.objectContaining({ categoryId: 'cat-silver' })],
            }),
        );

        fireEvent.click(screen.getByLabelText('landing_editor.settings.sponsors_group Oro 1'));

        expect(onChange).toHaveBeenLastCalledWith(expect.objectContaining({ categories: [] }));
    });

    it('CA-033-43: a chosen id that no longer exists is shown as such and can be unticked; the server error shows under the picker', () => {
        const onChange = vi.fn();
        renderPanel(sponsorsBlock({ mode: 'custom', categories: [{ key: 'k1', categoryId: 'borrada' }] }), onChange, {
            categories: ['Elige al menos una categoría.'],
        });

        fireEvent.click(screen.getByLabelText('landing_editor.option.category_gone'));

        expect(onChange).toHaveBeenLastCalledWith(expect.objectContaining({ categories: [] }));
    });

    it('CA-033-42: customizes the names, «no category», the size of the logos, the tone and the alignment', () => {
        const onChange = vi.fn();
        renderPanel(sponsorsBlock(), onChange);

        fireEvent.change(screen.getByLabelText('landing_editor.field.sponsors_show_names'), { target: { value: 'hide' } });
        fireEvent.change(screen.getByLabelText('landing_editor.field.sponsors_show_uncategorized'), { target: { value: 'hide' } });
        fireEvent.change(screen.getByLabelText('landing_editor.field.sponsors_logo_size'), { target: { value: 'lg' } });
        fireEvent.change(screen.getByLabelText('landing_editor.field.tone'), { target: { value: 'accent' } });
        fireEvent.change(screen.getByLabelText('landing_editor.field.align'), { target: { value: 'center' } });

        expect(onChange).toHaveBeenNthCalledWith(1, expect.objectContaining({ showCategoryNames: 'hide' }));
        expect(onChange).toHaveBeenNthCalledWith(2, expect.objectContaining({ showUncategorized: 'hide' }));
        expect(onChange).toHaveBeenNthCalledWith(3, expect.objectContaining({ logoSize: 'lg' }));
        expect(onChange).toHaveBeenNthCalledWith(4, expect.objectContaining({ tone: 'accent' }));
        expect(onChange).toHaveBeenNthCalledWith(5, expect.objectContaining({ align: 'center' }));
    });

    it('CA-033-48: without sponsors the settings say where to add them', () => {
        render(
            <BlockSettingsPanel
                block={sponsorsBlock()}
                index={0}
                locales={['es', 'en']}
                defaultLocale="es"
                activeLocale="es"
                onLocaleChange={() => undefined}
                onChange={() => undefined}
                onUpload={() => Promise.resolve({ ok: false as const, errors: [] })}
                sponsorGroups={[]}
                errors={{}}
                t={t}
            />,
        );

        expect(screen.getByText('landing_editor.settings.sponsors_none')).toBeInTheDocument();
    });
});

describe('sponsors block: editor', () => {
    function api(): LandingEditorApi {
        return {
            saveDraft: vi.fn((blocks, version) => Promise.resolve({ ok: true as const, version: version + 1, blocks })),
            publish: vi.fn((blocks, version) => Promise.resolve({ ok: true as const, version: version + 1, blocks })),
            discard: vi.fn(() => Promise.resolve({ ok: true as const, version: 1, blocks: [] })),
            uploadImage: vi.fn(() => Promise.resolve({ ok: false as const, errors: [] })),
        };
    }

    it('CA-033-48: adding the block from the library draws it on the canvas with the sponsors of the event', () => {
        render(
            <LandingEditor
                blocks={[{ id: 's1', type: 'spacer', size: 'md' }]}
                version={1}
                locales={['es', 'en']}
                defaultLocale="es"
                translations={{
                    languages: { es: 'Español', en: 'English' },
                    landing_editor: { block: { sponsors: 'Patrocinadores', spacer: 'Espacio' } },
                    landing: { sponsors_title: 'Patrocinadores' },
                }}
                preview={preview}
                publicUrl={null}
                hasUnpublishedChanges={false}
                api={api()}
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'landing_editor.side.library' }));
        fireEvent.click(
            within(screen.getByRole('region', { name: 'landing_editor.library.title' })).getByRole('button', { name: /Patrocinadores/ }),
        );

        expect(screen.getAllByRole('heading', { level: 2, name: 'Patrocinadores' }).length).toBeGreaterThan(0);
        expect(screen.getAllByRole('heading', { level: 3, name: 'Oro' }).length).toBeGreaterThan(0);
        expect(screen.getAllByText('Acme').length).toBeGreaterThan(0);
    });
});
