import { fireEvent, render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';

import { BlockLibrary } from '@/components/organisms/landing-editor/BlockLibrary';
import { CallLandingPage } from '@/components/organisms/CallLandingPage';
import { LandingEditor } from '@/components/organisms/landing-editor/LandingEditor';
import { LandingRenderer } from '@/components/organisms/LandingRenderer';
import { navForBlocks } from '@/components/organisms/call-landing/landing-view';
import { buildLandingContent } from '@/lib/call-landing-content';
import { blockTypesFor, chromeBounds, createBlock, emptyStepItem, isChromeBlock, moveBlock } from '@/lib/landing-blocks';
import { isSiteLink } from '@/lib/site-link';
import { countMissingTexts, resolveDraftBlock } from '@/lib/landing-draft';
import { createTranslate, type Translate } from '@/lib/translate';
import type { PublicCall } from '@/types/call';
import type { CallLandingData, CallRouteSlugs } from '@/types/call-landing';
import type { LandingBlockDraft, LandingEditorApi, LandingPreviewData, PublicLandingBlock } from '@/types/landing';

vi.mock('@/hooks/useTranslation', () => ({
    useTranslation: () => ({ t: createTranslate({ languages: { es: 'Español', en: 'English' } }), locale: 'es' }),
}));

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title?: string }): ReactNode => <title>{title}</title>,
}));

const t: Translate = (key) => key;

const call: PublicCall = {
    title: 'Convocatoria de ponencias',
    description: 'Envía tu propuesta',
    submissionType: 'Sesión',
    state: 'open',
    opensAt: '2026-11-24T06:00:00Z',
    closesAt: '2027-01-30T23:00:00Z',
    resultsAt: '2027-03-15T18:00:00Z',
    timezone: 'America/Mexico_City',
    timeFormat: '24h',
    locale: 'es',
    locales: ['es', 'en'],
    tracks: [],
};

const event = { name: 'Congreso', logoUrl: '/logo.png' };
const slugs: CallRouteSlugs = { organization: 'parques', event: 'congreso', call: 'ponencias' };
const data: CallLandingData = {
    minParticipants: 1,
    maxParticipants: 3,
    formProposal: [{ name: 'Resumen de la propuesta', isRequired: true }],
    formParticipant: [],
    otherCalls: [{ slug: 'posters', title: 'Pósters', description: 'Comparte tu trabajo', url: '/otra' }],
};

/** La página automática de la convocatoria: lo que muestra una sección cuando el organizador la deja vacía. */
const automatic = buildLandingContent({ call, event, slugs, data });
const submitUrl = '/parques/events/congreso/call/ponencias/submit?lang=es';
const context = { call, submitUrl, content: automatic };

const sections: PublicLandingBlock[] = [
    {
        id: 'h',
        type: 'call_hero',
        title: 'Título propio',
        eventLine: 'Congreso',
        lede: 'Texto',
        notice: 'Sin membresía',
        imageUrl: null,
        imageAlt: null,
    },
    {
        id: 'd',
        type: 'call_dates',
        timezoneLabel: 'CDMX',
        resultsLabel: 'Marzo de 2027',
        venue: { name: 'Parque Central', note: 'Mazatlán' },
    },
    { id: 'a', type: 'call_axes', title: 'Ejes', intro: 'Elige uno' },
    {
        id: 'r',
        type: 'call_requirements',
        title: 'Requisitos',
        intro: null,
        items: ['Participa **solo**'],
        buttonLabel: 'Abrir el formulario',
    },
    { id: 's', type: 'call_steps', title: 'Pasos', steps: [{ icon: 'doc', title: 'Prepara', text: 'Reúne todo' }] },
    { id: 'f', type: 'faq', title: null, items: [{ question: '¿Dónde?', answerHtml: '<p>Aquí</p>' }] },
    {
        id: 'p',
        type: 'call_promos',
        buttonLabel: 'Postular',
        promos: [{ url: '/otra', coverUrl: '/otra.webp' }],
    },
];

/** Los mismos bloques sin ningún texto escrito: el organizador no cambió nada de la plantilla. */
const untouched: PublicLandingBlock[] = [
    { id: 'h', type: 'call_hero', title: '', eventLine: '', lede: '', notice: null, imageUrl: null, imageAlt: null },
    { id: 'd', type: 'call_dates', timezoneLabel: null, resultsLabel: null, venue: null },
    { id: 'a', type: 'call_axes', title: '', intro: '' },
    { id: 'r', type: 'call_requirements', title: '', intro: null, items: [], buttonLabel: '' },
    { id: 's', type: 'call_steps', title: '', steps: [] },
    { id: 'f', type: 'faq', title: null, items: [] },
    { id: 'p', type: 'call_promos', buttonLabel: '', promos: [] },
];

describe('LandingRenderer with a call (plan 033)', () => {
    it('CA-033-15: draws every section with the design of the call landing, reading dates and state from the call', () => {
        const { container } = render(<LandingRenderer blocks={sections} locale="es" t={t} call={context} />);

        expect(container.querySelector('.cl')).not.toBeNull();
        expect(screen.getByRole('heading', { level: 1, name: 'Título propio' })).toBeInTheDocument();
        expect(screen.getByText('24 de noviembre de 2026')).toBeInTheDocument();
        expect(screen.getByText('Marzo de 2027')).toBeInTheDocument();
        expect(screen.getByText('Parque Central')).toBeInTheDocument();
        expect(screen.getByText('Resumen de la propuesta')).toBeInTheDocument();
        expect(screen.getByText('solo').tagName).toBe('STRONG');
        expect(screen.getByText('Prepara')).toBeInTheDocument();
        expect(screen.getByText('¿Dónde?')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Pósters/ })).toHaveAttribute('href', '/otra');
        expect(screen.getByRole('link', { name: /Postular/ })).toBeInTheDocument();
        screen
            .getAllByRole('link', { name: 'Enviar propuesta' })
            .forEach((link) => expect(link).toHaveAttribute('href', context.submitUrl));
    });

    it('CA-033-17: with no text written, every section shows the automatic page of the call (same title, texts, steps and questions)', () => {
        const { container } = render(<LandingRenderer blocks={untouched} locale="es" t={t} call={context} />);

        expect(screen.getByRole('heading', { level: 1, name: 'Convocatoria de ponencias' })).toBeInTheDocument();
        expect(screen.getByText('Envía tu propuesta')).toBeInTheDocument();
        expect(screen.getByText('Resumen de la propuesta')).toBeInTheDocument();
        automatic.steps.forEach((step) => expect(screen.getAllByText(step.title).length).toBeGreaterThan(0));
        expect(screen.getByText('¿Cuándo cierra la convocatoria?')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Pósters/ })).toHaveAttribute('href', '/otra');
        expect(container.querySelector('#requisitos')).not.toBeNull();
    });

    it('CA-033-17: a call with its own curated texts and cover shows them in the empty sections', () => {
        const curated = buildLandingContent({
            call,
            event,
            slugs: { organization: 'convocatorias', event: 'congreso-parques-2027', call: 'registro-de-poster-cientifico' },
            data,
        });
        render(<LandingRenderer blocks={untouched} locale="es" t={t} call={{ call, submitUrl, content: curated }} />);

        expect(screen.getByRole('heading', { level: 1, name: 'Exhibe tu póster científico' })).toBeInTheDocument();
        expect(screen.getByText('No necesitas ser miembro de la ANPR México')).toBeInTheDocument();
        expect(screen.getByRole('img', { name: /Pósters Científicos/ })).toHaveAttribute(
            'src',
            expect.stringContaining('portada-posters-cientificos'),
        );
    });

    it('CA-033-15: uses the logo of the event as the cover when the section has no image, and its own image when it has one', () => {
        const { unmount } = render(<LandingRenderer blocks={sections.slice(0, 1)} locale="es" t={t} call={context} />);

        expect(screen.getByRole('img')).toHaveAttribute('src', '/logo.png');
        unmount();

        const withImage: PublicLandingBlock = {
            ...(sections[0] as PublicLandingBlock),
            imageUrl: '/portada.webp',
            imageAlt: 'Portada',
        } as PublicLandingBlock;
        render(<LandingRenderer blocks={[withImage]} locale="es" t={t} call={context} />);

        expect(screen.getByRole('img', { name: 'Portada' })).toHaveAttribute('src', '/portada.webp');
    });

    it('CA-033-15: locks the button when the call does not receive proposals', () => {
        render(
            <LandingRenderer
                blocks={sections.slice(0, 1)}
                locale="es"
                t={t}
                call={{ call: { ...call, state: 'closed' }, submitUrl: null, content: automatic }}
            />,
        );

        expect(screen.queryByRole('link', { name: 'Enviar propuesta' })).not.toBeInTheDocument();
        screen.getAllByText('Convocatoria cerrada').forEach((button) => {
            expect(button).toHaveAttribute('aria-disabled', 'true');
            expect(button).not.toHaveAttribute('href');
        });
    });

    it('without a call, the sections of a call are not drawn', () => {
        const { container } = render(<LandingRenderer blocks={sections} locale="es" t={t} />);

        expect(container.querySelector('.cl')).toBeNull();
        expect(screen.queryByText('Título propio')).not.toBeInTheDocument();
    });

    it('draws the blocks of the event inside the call landing, centered', () => {
        const { container } = render(
            <LandingRenderer
                blocks={[{ id: 'x', type: 'rich_text', html: '<p>Hola</p>', width: 'wide' }]}
                locale="es"
                t={t}
                call={context}
            />,
        );

        expect(screen.getByText('Hola')).toBeInTheDocument();
        expect(container.querySelector('.cl-libre')).not.toBeNull();
    });
});

describe('CallLandingPage', () => {
    it('wraps the blocks with the bar, the footer and the links of the call', () => {
        render(
            <CallLandingPage
                call={{ ...call, extraLinks: [{ label: 'Bases', url: 'https://example.org/bases' }] }}
                event={{ name: 'Congreso', logoUrl: null }}
                organization={{ name: 'Parques', slug: 'parques' }}
                blocks={sections}
                data={data}
                slugs={slugs}
                eventUrl="/parques/events/congreso?lang=es"
                privacyUrl="/parques/events/congreso/privacy"
                submitUrl={context.submitUrl}
            />,
        );

        expect(screen.getByRole('heading', { level: 1, name: 'Título propio' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Volver al evento' })).toHaveAttribute('href', '/parques/events/congreso?lang=es');
        expect(screen.getByRole('link', { name: 'Bases' })).toHaveAttribute('rel', 'noopener noreferrer nofollow');
        expect(screen.getByRole('link', { name: 'English' })).toHaveAttribute('href', '?lang=en');
    });
});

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
    tracks: [{ name: 'Eje uno', description: null }],
    call: { call, logoUrl: null, data, slugs, promos: [], header: null, organizationName: 'Parques' },
};

describe('call blocks in the draft (plan 033)', () => {
    it('every call section can be created empty and has valid starting values', () => {
        const created = blockTypesFor('call')
            .filter((type) => type.startsWith('call_'))
            .map((type) => createBlock(type, ['es', 'en']));

        expect(created.map((block) => block.type)).toEqual([
            'call_hero',
            'call_dates',
            'call_axes',
            'call_requirements',
            'call_steps',
            'call_promos',
        ]);
    });

    it('CA-033-14: the library of the event does not offer the sections of a call; the one of a call offers them first', () => {
        expect(blockTypesFor('event')).not.toContain('call_hero');
        expect(blockTypesFor('call').slice(0, 2)).toEqual(['call_hero', 'call_dates']);
        expect(blockTypesFor('call')).toContain('hero');
    });

    it('an empty text stays empty (the section then shows the automatic page), a written one wins', () => {
        const hero = createBlock('call_hero', ['es', 'en']);

        expect(resolveDraftBlock(hero, 'es', 'es', preview)).toMatchObject({ title: '', eventLine: '', lede: '' });
        expect(resolveDraftBlock({ ...hero, title: { es: 'Mío', en: '' } } as LandingBlockDraft, 'es', 'es', preview)).toMatchObject({
            title: 'Mío',
        });
    });

    it('requirements keep only the written lines and skip the empty ones', () => {
        const base = createBlock('call_requirements', ['es', 'en']);
        const block = {
            ...base,
            items: [
                { key: 'k1', text: { es: 'Uno', en: '' } },
                { key: 'k2', text: { es: '', en: '' } },
            ],
        } as LandingBlockDraft;

        expect(resolveDraftBlock(block, 'es', 'es', preview)).toMatchObject({ items: ['Uno'] });
    });

    it('counts the required texts that are missing in a language (steps need title and text, a venue-less date none)', () => {
        const steps = { ...createBlock('call_steps', ['es', 'en']), items: [emptyStepItem(['es', 'en'])] } as LandingBlockDraft;
        const dates = createBlock('call_dates', ['es', 'en']);

        expect(countMissingTexts(steps, 'es')).toBe(2);
        expect(countMissingTexts(dates, 'es')).toBe(0);
    });
});

describe('site header and menu of a call (plan 033)', () => {
    const baseProps = {
        call,
        event,
        organization: { name: 'Parques', slug: 'parques' },
        data,
        slugs,
        eventUrl: '/parques/events/congreso?lang=es',
        privacyUrl: null,
        submitUrl,
    };

    it('CA-033-18: the top bar uses the header of the event landing, with its link, and the menu follows the sections of the call', () => {
        render(
            <CallLandingPage
                {...baseProps}
                blocks={sections.filter((block) => block.type === 'call_hero' || block.type === 'call_dates' || block.type === 'faq')}
                header={{ brand: 'ANPR México', tagline: 'Asociación Nacional de Parques', url: 'https://anpr.org.mx' }}
            />,
        );

        const bar = within(screen.getByRole('banner'));
        expect(bar.getByRole('link', { name: /ANPR México/ })).toHaveAttribute('href', 'https://anpr.org.mx');
        expect(bar.getByText('Asociación Nacional de Parques')).toBeInTheDocument();
        expect(bar.getAllByRole('navigation')[0]).toBeDefined();
        expect(bar.getByRole('link', { name: 'Fechas' })).toHaveAttribute('href', '#fechas');
        expect(bar.getByRole('link', { name: 'Preguntas' })).toHaveAttribute('href', '#preguntas');
        expect(bar.queryByRole('link', { name: 'Ejes temáticos' })).not.toBeInTheDocument();
        expect(bar.queryByRole('link', { name: 'Requisitos' })).not.toBeInTheDocument();
    });

    it('CA-033-18: without a header the bar carries the name of the organization, and the menu keeps the order of the sections', () => {
        render(<CallLandingPage {...baseProps} blocks={sections} header={null} />);

        const bar = within(screen.getByRole('banner'));
        expect(bar.getByText('Parques')).toBeInTheDocument();
        expect(bar.queryByRole('link', { name: 'Parques' })).not.toBeInTheDocument();
        expect(navForBlocks(sections).map((item) => item.label)).toEqual(['Fechas', 'Ejes temáticos', 'Requisitos', 'Preguntas']);
    });

    it('CA-033-19: the header and the footer are fixed blocks: the libraries offer neither, and they stay on top and at the bottom', () => {
        expect(blockTypesFor('event')).not.toContain('site_header');
        expect(blockTypesFor('event')).not.toContain('site_footer');
        expect(blockTypesFor('call')).not.toContain('site_header');
        expect(createBlock('site_header', ['es', 'en'])).toMatchObject({
            type: 'site_header',
            url: '',
            logo: 'show',
            style: 'brand',
            callsMode: 'all',
        });
        expect(createBlock('site_footer', ['es', 'en'])).toMatchObject({ type: 'site_footer', links: [], ctaUrl: '' });

        const header = createBlock('site_header', ['es']);
        const footer = createBlock('site_footer', ['es']);
        const middle = [createBlock('spacer', ['es']), createBlock('calls', ['es'])];
        const blocks = [header, ...middle, footer];

        expect(blocks.map(isChromeBlock)).toEqual([true, false, false, true]);
        expect(chromeBounds(blocks)).toEqual({ top: 1, bottom: 1 });
        expect(chromeBounds(middle)).toEqual({ top: 0, bottom: 0 });
        // Ni se mueven ni se pasan por encima.
        expect(moveBlock(blocks, 0, 1)).toBe(blocks);
        expect(moveBlock(blocks, 3, -1)).toBe(blocks);
        expect(moveBlock(blocks, 1, -1)).toBe(blocks);
        expect(moveBlock(blocks, 2, 1)).toBe(blocks);
        expect(moveBlock(blocks, 1, 1).map((block) => block.id)).toEqual([header.id, middle[1]?.id, middle[0]?.id, footer.id]);
    });

    it('CA-033-22: a link of the header or the footer is https or, where allowed, an anchor of the page', () => {
        expect(isSiteLink('https://anpr.org.mx', false)).toBe(true);
        expect(isSiteLink('#fechas', true)).toBe(true);
        expect(isSiteLink('#fechas', false)).toBe(false);
        expect(isSiteLink('http://anpr.org.mx', true)).toBe(false);
        expect(isSiteLink('javascript:alert(1)', true)).toBe(false);
        expect(isSiteLink('#con espacio', true)).toBe(false);
        expect(isSiteLink('', true)).toBe(false);
    });

    it('CA-033-19: the header block draws its name, tagline, logo, menu and button in the page of the event', () => {
        const header: PublicLandingBlock = {
            id: 'x',
            type: 'site_header',
            brand: 'ANPR México',
            tagline: 'Parques',
            url: 'https://anpr.org.mx',
            logoUrl: '/logo.png',
            style: 'light',
            links: [{ label: 'Contacto', url: 'https://anpr.org.mx/contacto' }],
            cta: { label: 'Regístrate', url: '#registro' },
            calls: [{ label: 'Ponencias', url: '/parques/events/congreso/call/ponencias' }],
        };
        const { container } = render(<LandingRenderer blocks={[header]} locale="es" t={t} />);

        expect(screen.getByRole('link', { name: /ANPR México/ })).toHaveAttribute('href', 'https://anpr.org.mx');
        expect(screen.getByText('Parques')).toBeInTheDocument();
        expect(container.querySelector('img')).toHaveAttribute('src', '/logo.png');
        expect(screen.getByRole('navigation', { name: 'landing.site_menu' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Contacto' })).toHaveAttribute('href', 'https://anpr.org.mx/contacto');
        expect(screen.getByRole('link', { name: 'Ponencias' })).toHaveAttribute('href', '/parques/events/congreso/call/ponencias');
        expect(screen.getByRole('link', { name: 'Regístrate' })).toHaveAttribute('href', '#registro');
    });

    it('CA-033-19: the header works with only a name (no menu, no button, no logo)', () => {
        const header: PublicLandingBlock = { id: 'x', type: 'site_header', brand: 'ANPR', tagline: null, url: null };
        const { container } = render(<LandingRenderer blocks={[header]} locale="es" t={t} />);

        expect(screen.getByText('ANPR')).toBeInTheDocument();
        expect(screen.queryByRole('navigation')).not.toBeInTheDocument();
        expect(container.querySelector('img')).toBeNull();
    });

    it('CA-033-24: the footer block draws its title, text, links, button and copyright', () => {
        const footer: PublicLandingBlock = {
            id: 'f',
            type: 'site_footer',
            title: 'ANPR',
            text: 'Plataforma de eventos',
            links: [{ label: 'Privacidad', url: 'https://anpr.org.mx/privacidad' }],
            cta: { label: 'Donar', url: 'https://anpr.org.mx/dona' },
            copyright: '© 2027 ANPR',
        };
        render(<LandingRenderer blocks={[footer]} locale="es" t={t} />);

        expect(screen.getByRole('contentinfo')).toBeInTheDocument();
        expect(screen.getByText('Plataforma de eventos')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Privacidad' })).toHaveAttribute('href', 'https://anpr.org.mx/privacidad');
        expect(screen.getByRole('link', { name: 'Donar' })).toHaveAttribute('href', 'https://anpr.org.mx/dona');
        expect(screen.getByText('© 2027 ANPR')).toBeInTheDocument();
    });

    it('CA-033-23: the bar of a call shows the fixed links of the header before the sections of that call, and the footer of the event its own', () => {
        render(
            <CallLandingPage
                {...baseProps}
                blocks={sections.filter((block) => block.type === 'call_hero' || block.type === 'call_dates')}
                header={{
                    brand: 'ANPR México',
                    tagline: null,
                    url: null,
                    logoUrl: '/logo.png',
                    style: 'light',
                    links: [{ label: 'Contacto', url: 'https://anpr.org.mx/contacto' }],
                }}
                footer={{
                    title: 'ANPR',
                    text: 'Plataforma de eventos',
                    links: [{ label: 'Privacidad', url: 'https://anpr.org.mx/privacidad' }],
                    cta: { label: 'Donar', url: 'https://anpr.org.mx/dona' },
                    copyright: '© 2027 ANPR',
                }}
            />,
        );

        const bar = within(screen.getByRole('banner'));
        const labels = bar.getAllByRole('link').map((link) => link.textContent);
        expect(labels.indexOf('Contacto')).toBeLessThan(labels.indexOf('Fechas'));
        expect(screen.getByRole('banner')).toHaveClass('cl-anpr-bar--clara');

        const footer = within(screen.getByRole('contentinfo'));
        expect(footer.getByText('Plataforma de eventos')).toBeInTheDocument();
        expect(footer.getByRole('link', { name: 'Privacidad' })).toHaveAttribute('href', 'https://anpr.org.mx/privacidad');
        expect(footer.getByRole('link', { name: 'Donar' })).toBeInTheDocument();
        expect(footer.getByText('© 2027 ANPR')).toBeInTheDocument();
    });

    it('CA-033-23: the canvas resolves the menu with the chosen calls in the chosen order', () => {
        const draft = createBlock('site_header', ['es']);
        const withMenu =
            draft.type === 'site_header'
                ? {
                      ...draft,
                      callsMode: 'custom' as const,
                      calls: [
                          { key: 'a', slug: 'posters' },
                          { key: 'b', slug: 'ponencias' },
                      ],
                  }
                : draft;
        const menuPreview = {
            ...preview,
            menuCalls: [
                { slug: 'ponencias', title: 'Ponencias' },
                { slug: 'posters', title: 'Pósters' },
                { slug: 'talleres', title: 'Talleres' },
            ],
        };
        const resolved = resolveDraftBlock(withMenu, 'es', 'es', menuPreview);

        expect(resolved.type === 'site_header' && resolved.calls?.map((item) => item.label)).toEqual(['Pósters', 'Ponencias']);
        expect(resolveDraftBlock(draft, 'es', 'es', menuPreview)).toMatchObject({
            calls: [{ label: 'Ponencias' }, { label: 'Pósters' }, { label: 'Talleres' }],
        });
    });
});

describe('BlockLibrary and template (plan 033)', () => {
    it('CA-033-14: lists the call sections in the call editor and offers the template only when it is available', () => {
        const { unmount } = render(<BlockLibrary kind="event" canAdd onAdd={vi.fn()} t={t} />);

        expect(screen.queryByText('landing_editor.block.call_hero')).not.toBeInTheDocument();
        expect(screen.queryByText('landing_editor.library.template')).not.toBeInTheDocument();
        unmount();

        const onApplyTemplate = vi.fn();
        render(<BlockLibrary kind="call" canAdd onAdd={vi.fn()} onApplyTemplate={onApplyTemplate} t={t} />);

        expect(screen.getByText('landing_editor.block.call_hero')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'landing_editor.library.template' }));
        expect(onApplyTemplate).toHaveBeenCalledOnce();
    });
});

describe('LandingEditor of a call (plan 033)', () => {
    const api: LandingEditorApi = {
        saveDraft: vi.fn(),
        publish: vi.fn(),
        discard: vi.fn(),
        uploadImage: vi.fn(),
    };

    function editor(blocks: LandingBlockDraft[], template: LandingBlockDraft[]) {
        return render(
            <LandingEditor
                blocks={blocks}
                version={1}
                locales={['es', 'en']}
                defaultLocale="es"
                translations={{
                    languages: { es: 'Español' },
                    landing_editor: {
                        side: { label: 'Panel', switch: 'Cambiar', settings: 'Ajustes', library: 'Biblioteca' },
                        confirm: {
                            template_title: 'Usar plantilla',
                            template_body: 'Se reemplaza',
                            template_confirm: 'Sí, usar',
                            cancel: 'Cancelar',
                        },
                        library: { title: 'Añadir', hint: 'Elige', template: 'Usar la plantilla' },
                        block: { call_hero: 'Portada de la convocatoria', call_steps: 'Pasos', spacer: 'Espacio' },
                    },
                }}
                preview={preview}
                publicUrl={null}
                hasUnpublishedChanges={false}
                kind="call"
                template={template}
                api={api}
            />,
        );
    }

    it('CA-033-13: applying the template replaces the blocks after confirming, and cancelling keeps them', () => {
        const own = createBlock('spacer', ['es', 'en']);
        const fromTemplate = [createBlock('call_hero', ['es', 'en']), createBlock('call_steps', ['es', 'en'])];
        editor([own], fromTemplate);

        fireEvent.click(screen.getByRole('button', { name: 'Biblioteca' }));
        fireEvent.click(screen.getByRole('button', { name: 'Usar la plantilla' }));
        const bar = screen.getByText('Usar plantilla').closest('div') as HTMLElement;
        fireEvent.click(within(bar.parentElement ?? bar).getByRole('button', { name: 'Cancelar' }));

        expect(screen.getAllByTestId(/canvas-block-/)).toHaveLength(1);

        fireEvent.click(screen.getByRole('button', { name: 'Usar la plantilla' }));
        fireEvent.click(screen.getByRole('button', { name: 'Sí, usar' }));

        expect(screen.getAllByTestId(/canvas-block-/)).toHaveLength(2);
    });
});
