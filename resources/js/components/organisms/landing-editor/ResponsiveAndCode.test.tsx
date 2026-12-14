import { fireEvent, render, screen } from '@testing-library/react';

import { BlockSettingsPanel } from '@/components/organisms/landing-editor/BlockSettingsPanel';
import { LandingCustomHtmlBlock } from '@/components/organisms/landing/LandingCustomHtmlBlock';
import { LandingButtonBlock } from '@/components/organisms/landing/LandingButtonBlock';
import { LandingHtmlTextBlock } from '@/components/organisms/landing/LandingHtmlTextBlock';
import { columnsGridClass } from '@/components/organisms/landing/LandingColumnsBlock';
import type { Viewport } from '@/components/molecules/ViewportFrame';
import { createBlock } from '@/lib/landing-blocks';
import { resolveDraftBlock } from '@/lib/landing-draft';
import type { Translate } from '@/lib/translate';
import type {
    DraftButtonBlock,
    DraftColumnsBlock,
    DraftCustomHtmlBlock,
    DraftHtmlTextBlock,
    LandingBlockDraft,
    LandingPreviewData,
    PublicButtonBlock,
    PublicCustomHtmlBlock,
    PublicHtmlTextBlock,
} from '@/types/landing';

const t: Translate = (key, replacements) => (replacements === undefined ? key : `${key} ${Object.values(replacements).join(' ')}`);

const preview: LandingPreviewData = {
    event: {
        name: 'Congreso',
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

function renderPanel(block: LandingBlockDraft, onChange: (block: LandingBlockDraft) => void, viewport: Viewport = 'desktop') {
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
            errors={{}}
            viewport={viewport}
            t={t}
        />,
    );
}

function htmlText(): DraftHtmlTextBlock {
    const block = createBlock('html_text', ['es', 'en']);

    if (block.type !== 'html_text') {
        throw new Error('html_text');
    }

    return { ...block, html: { es: '<p>Hola</p>', en: '' } };
}

describe('responsive settings by device (plan 038, F4)', () => {
    it('CA-038-38: on desktop the alignment edits the desktop value and offers no inherit option', () => {
        const onChange = vi.fn();
        renderPanel(htmlText(), onChange);
        fireEvent.click(screen.getByRole('tab', { name: 'landing_editor.html_text.tabs.style' }));

        const select = screen.getByLabelText(/landing_editor.html_text.style.align \(landing_editor.responsive.device_desktop\)/);

        expect(Array.from((select as HTMLSelectElement).options).map((option) => option.value)).toEqual([
            'start',
            'center',
            'end',
            'justify',
        ]);

        fireEvent.change(select, { target: { value: 'center' } });

        expect(onChange).toHaveBeenCalledWith(expect.objectContaining({ align: 'center', alignTablet: 'inherit', alignMobile: 'inherit' }));
    });

    it('CA-038-9: with the tablet view only the tablet value changes and desktop and mobile stay as they were', () => {
        const onChange = vi.fn();
        renderPanel(htmlText(), onChange, 'tablet');
        fireEvent.click(screen.getByRole('tab', { name: 'landing_editor.html_text.tabs.style' }));

        const select = screen.getByLabelText(/landing_editor.html_text.style.size \(landing_editor.responsive.device_tablet\)/);

        expect(Array.from((select as HTMLSelectElement).options)[0]?.value).toBe('inherit');

        fireEvent.change(select, { target: { value: 'xl' } });

        expect(onChange).toHaveBeenCalledWith(expect.objectContaining({ size: 'base', sizeTablet: 'xl', sizeMobile: 'inherit' }));
    });

    it('CA-038-9: the button takes mobile values too, and «same as desktop» goes back to inherit', () => {
        const onChange = vi.fn();
        const block = createBlock('button', ['es', 'en']);

        if (block.type !== 'button') {
            throw new Error('button');
        }

        const withMobile: DraftButtonBlock = { ...block, alignMobile: 'center' };
        renderPanel(withMobile, onChange, 'mobile');
        fireEvent.click(screen.getByRole('tab', { name: 'landing_editor.html_text.tabs.style' }));

        const select = screen.getByLabelText(/landing_editor.button.style.align \(landing_editor.responsive.device_mobile\)/);

        expect((select as HTMLSelectElement).value).toBe('center');

        fireEvent.change(select, { target: { value: 'inherit' } });

        expect(onChange).toHaveBeenCalledWith(expect.objectContaining({ align: 'start', alignMobile: 'inherit' }));
    });

    it('CA-038-9: the published text and button apply each device with its own breakpoint class', () => {
        const text: PublicHtmlTextBlock = {
            ...(resolveDraftBlock(htmlText(), 'es', 'es', preview) as PublicHtmlTextBlock),
            alignTablet: 'center',
            sizeMobile: 'sm',
        };
        const { container, rerender } = render(<LandingHtmlTextBlock block={text} t={t} />);
        const html = container.innerHTML;

        expect(html).toContain('text-start');
        expect(html).toContain('md:max-lg:text-center');
        expect(html).toContain('lg:text-start');
        expect(html).toContain('text-sm');
        expect(html).toContain('md:max-lg:text-base');

        const button = {
            ...(resolveDraftBlock(
                { ...(createBlock('button', ['es']) as DraftButtonBlock), label: { es: 'Ir' }, url: 'https://example.test' },
                'es',
                'es',
                preview,
            ) as PublicButtonBlock),
            alignMobile: 'center' as const,
        };
        rerender(<LandingButtonBlock block={button} t={t} />);

        expect(container.innerHTML).toContain('justify-center');
        expect(container.innerHTML).toContain('md:max-lg:justify-start');
    });
});

describe('container layout (plan 038, F4)', () => {
    const base = { ratio: '50-50' as const, valign: 'start' as const, gap: 'md' as const, columns: [{}, {}] };

    it('CA-038-39: the grid layout keeps the ratio and the flexible layout uses wrapping flex rows with the justify value', () => {
        const grid = columnsGridClass({ ...base, layout: 'grid', justify: 'start' });
        const flex = columnsGridClass({ ...base, layout: 'flex', justify: 'between' });

        expect(grid).toContain('grid');
        expect(grid).toContain('sm:grid-cols-2');
        expect(flex).toContain('sm:flex-row');
        expect(flex).toContain('sm:flex-wrap');
        expect(flex).toContain('sm:justify-between');
        expect(flex).not.toContain('grid-cols');
    });

    it('CA-038-39: the container settings offer the layout, and the justify value only with the flexible one', () => {
        const container = createBlock('columns', ['es', 'en']) as DraftColumnsBlock;
        const onChange = vi.fn();
        const { rerender } = renderPanel(container, onChange);

        expect(screen.queryByLabelText('landing_editor.field.columns_justify')).toBeNull();

        fireEvent.change(screen.getByLabelText('landing_editor.field.columns_layout'), { target: { value: 'flex' } });

        expect(onChange).toHaveBeenCalledWith(expect.objectContaining({ layout: 'flex', justify: 'start' }));

        rerender(
            <BlockSettingsPanel
                block={{ ...container, layout: 'flex' }}
                index={0}
                locales={['es', 'en']}
                defaultLocale="es"
                activeLocale="es"
                onLocaleChange={() => undefined}
                onChange={onChange}
                onUpload={() => Promise.resolve({ ok: false as const, errors: [] })}
                errors={{}}
                t={t}
            />,
        );

        expect(screen.getByLabelText('landing_editor.field.columns_justify')).toBeInTheDocument();
        expect(screen.queryByLabelText('landing_editor.field.columns_ratio')).toBeNull();
    });
});

describe('custom HTML widget (plan 038, F4)', () => {
    function customHtml(): DraftCustomHtmlBlock {
        const block = createBlock('custom_html', ['es', 'en']);

        if (block.type !== 'custom_html') {
            throw new Error('custom_html');
        }

        return block;
    }

    it('CA-038-40: the settings have a code field per language, a CSS field with counters, a preview tab and an advanced tab', () => {
        const onChange = vi.fn();
        renderPanel(customHtml(), onChange);

        const html = screen.getByLabelText(/landing_editor.custom_html.field.html/);

        fireEvent.change(html, { target: { value: '<div class="a">Hola</div>' } });
        expect(onChange).toHaveBeenCalledWith(
            expect.objectContaining({ html: expect.objectContaining({ es: '<div class="a">Hola</div>' }) }),
        );

        fireEvent.change(screen.getByLabelText('landing_editor.custom_html.field.css'), { target: { value: '.a { color: red; }' } });
        expect(onChange).toHaveBeenLastCalledWith(expect.objectContaining({ css: '.a { color: red; }' }));

        expect(screen.getByRole('tab', { name: 'landing_editor.custom_html.tabs_preview' })).toBeInTheDocument();
        expect(screen.getByRole('tab', { name: 'landing_editor.html_text.tabs.advanced' })).toBeInTheDocument();
        expect(screen.getAllByText(/landing_editor.custom_html.field.count/)).toHaveLength(2);
    });

    it('CA-038-40: the preview runs inside an isolated frame with no permissions (no scripts) and a restrictive content policy', () => {
        const onChange = vi.fn();
        renderPanel({ ...customHtml(), html: { es: '<p>Hola</p><script>alert(1)</script>', en: '' }, css: '.a { color: red; }' }, onChange);
        fireEvent.click(screen.getByRole('tab', { name: 'landing_editor.custom_html.tabs_preview' }));

        const frame = document.querySelector('iframe');

        expect(frame).not.toBeNull();
        expect(frame?.getAttribute('sandbox')).toBe('');
        expect(frame?.getAttribute('srcdoc')).toContain("default-src 'none'");
        expect(document.querySelector('script')).toBeNull();
    });

    it('CA-038-40: with no HTML the preview says so and draws no frame', () => {
        renderPanel(customHtml(), vi.fn());
        fireEvent.click(screen.getByRole('tab', { name: 'landing_editor.custom_html.tabs_preview' }));

        expect(screen.getByText('landing_editor.custom_html.preview.empty')).toBeInTheDocument();
        expect(document.querySelector('iframe')).toBeNull();
    });

    it('CA-038-10: the canvas draws the draft in the isolated frame, and the page injects the server-sanitized HTML with its scoped CSS', () => {
        const draft = { ...customHtml(), html: { es: '<div class="a">Hola</div>', en: '' }, css: '.a { color: red; }' };
        const shown = resolveDraftBlock(draft, 'es', 'es', preview) as PublicCustomHtmlBlock;

        expect(shown.scope).toBe('');

        const canvas = render(<LandingCustomHtmlBlock block={shown} t={t} />);

        expect(canvas.container.querySelector('iframe')?.getAttribute('sandbox')).toBe('');
        canvas.unmount();

        const published: PublicCustomHtmlBlock = {
            ...shown,
            html: '<div class="lwc-a">Hola</div>',
            css: '.lw1 .lwc-a {\n  color: red;\n}',
            scope: 'lw1',
        };
        const page = render(<LandingCustomHtmlBlock block={published} t={t} />);

        expect(page.container.querySelector('iframe')).toBeNull();
        expect(page.container.querySelector('.lw1 .lwc-a')?.textContent).toBe('Hola');
        expect(page.container.querySelector('style')?.innerHTML).toContain('.lw1 .lwc-a');
    });

    it('CA-038-10: a custom HTML without HTML draws nothing, and an anchor and the hidden devices are applied', () => {
        const empty: PublicCustomHtmlBlock = {
            id: 'c',
            type: 'custom_html',
            html: '',
            css: '',
            scope: 'lw1',
            anchor: null,
            marginTop: '0',
            marginBottom: '0',
            hideMobile: 'off',
            hideTablet: 'off',
            hideDesktop: 'off',
        };

        expect(render(<LandingCustomHtmlBlock block={empty} t={t} />).container.innerHTML).toBe('');

        const hidden = render(
            <LandingCustomHtmlBlock block={{ ...empty, html: '<p>x</p>', anchor: 'mapa', hideMobile: 'on', marginTop: '4' }} t={t} />,
        );
        const root = hidden.container.firstElementChild;

        expect(root?.id).toBe('mapa');
        expect(root?.className).toContain('max-md:hidden');
        expect(root?.className).toContain('mt-4');
    });
});
