import type {
    DraftColumn,
    DraftSponsorsBlock,
    LandingBlockDraft,
    LandingBlockType,
    LandingPreviewData,
    LocalizedText,
    PreviewSponsorGroup,
    PublicColumn,
    PublicLandingBlock,
    PublicSponsorGroup,
} from '@/types/landing';
import { mapLinkUrl } from '@/lib/map-embed';
import { parseVideoUrl, videoEmbedUrl, videoWatchUrl } from '@/lib/video-embed';

/** Texto en el idioma pedido; si falta o está vacío, el del idioma base (plan 022, DA-5); si tampoco, vacío. */
export function pickText(text: LocalizedText, locale: string, defaultLocale: string): string {
    const wanted = text[locale]?.trim() ?? '';

    return wanted !== '' ? (text[locale] ?? '') : (text[defaultLocale] ?? '');
}

/** Como `pickText`, pero `null` cuando no hay texto en ningún idioma (las secciones usan su título predeterminado). */
export function pickOptionalText(text: LocalizedText, locale: string, defaultLocale: string): string | null {
    const value = pickText(text, locale, defaultLocale);

    return value.trim() === '' ? null : value;
}

/** Idiomas de `locales` en que el texto está vacío. */
export function missingLocales(text: LocalizedText, locales: string[]): string[] {
    return locales.filter((locale) => (text[locale] ?? '').trim() === '');
}

/** Todos los textos por idioma de un bloque, con la ruta de su campo (`title`, `items.0.question`...). */
export function localizedFields(block: LandingBlockDraft): Array<{ path: string; text: LocalizedText; isRequired: boolean }> {
    switch (block.type) {
        case 'hero':
            return [
                { path: 'title', text: block.title, isRequired: true },
                { path: 'subtitle', text: block.subtitle, isRequired: false },
                ...(block.image === null ? [] : [{ path: 'imageAlt', text: block.imageAlt, isRequired: true }]),
                ...(block.buttonUrl === ''
                    ? []
                    : [
                          {
                              path: 'buttonLabel',
                              text: block.buttonLabel,
                              isRequired: true,
                          },
                      ]),
            ];
        case 'rich_text':
        case 'html_text':
        case 'custom_html':
            return [{ path: 'html', text: block.html, isRequired: true }];
        case 'calls':
        case 'tracks':
        case 'sponsors':
        case 'lodgings':
            return [{ path: 'title', text: block.title, isRequired: false }];
        case 'category':
            return [
                { path: 'title', text: block.title, isRequired: false },
                { path: 'body', text: block.body, isRequired: false },
            ];
        case 'faq':
            return [
                { path: 'title', text: block.title, isRequired: false },
                ...block.items.flatMap((item, index) => [
                    {
                        path: `items.${index}.question`,
                        text: item.question,
                        isRequired: true,
                    },
                    {
                        path: `items.${index}.answer`,
                        text: item.answer,
                        isRequired: true,
                    },
                ]),
            ];
        case 'image_gallery':
            return [
                { path: 'title', text: block.title, isRequired: false },
                ...block.images.map((image, index) => ({
                    path: `images.${index}.alt`,
                    text: image.alt,
                    isRequired: true,
                })),
            ];
        case 'columns':
            // «Dos columnas» no tiene textos propios: los de sus bloques se editan seleccionando cada bloque.
            return [];
        case 'call_hero':
            return [
                { path: 'title', text: block.title, isRequired: false },
                { path: 'eventLine', text: block.eventLine, isRequired: false },
                { path: 'lede', text: block.lede, isRequired: false },
                { path: 'notice', text: block.notice, isRequired: false },
                ...(block.image === null ? [] : [{ path: 'imageAlt', text: block.imageAlt, isRequired: true }]),
            ];
        case 'call_dates':
            return [
                { path: 'timezoneLabel', text: block.timezoneLabel, isRequired: false },
                { path: 'resultsLabel', text: block.resultsLabel, isRequired: false },
                { path: 'venueName', text: block.venueName, isRequired: false },
                { path: 'venueNote', text: block.venueNote, isRequired: false },
            ];
        case 'call_axes':
            return [
                { path: 'title', text: block.title, isRequired: false },
                { path: 'intro', text: block.intro, isRequired: false },
            ];
        case 'call_requirements':
            return [
                { path: 'title', text: block.title, isRequired: false },
                { path: 'intro', text: block.intro, isRequired: false },
                ...block.items.map((item, index) => ({
                    path: `items.${index}.text`,
                    text: item.text,
                    isRequired: true,
                })),
                { path: 'buttonLabel', text: block.buttonLabel, isRequired: false },
            ];
        case 'call_steps':
            return [
                { path: 'title', text: block.title, isRequired: false },
                ...block.items.flatMap((item, index) => [
                    { path: `items.${index}.title`, text: item.title, isRequired: true },
                    { path: `items.${index}.text`, text: item.text, isRequired: true },
                ]),
            ];
        case 'call_promos':
            return [{ path: 'buttonLabel', text: block.buttonLabel, isRequired: false }];
        case 'site_header':
            return [
                { path: 'brand', text: block.brand, isRequired: true },
                { path: 'tagline', text: block.tagline, isRequired: false },
                ...block.links.map((link, index) => ({
                    path: `links.${index}.label`,
                    text: link.label,
                    isRequired: true,
                })),
                ...(block.ctaUrl === '' ? [] : [{ path: 'ctaLabel', text: block.ctaLabel, isRequired: true }]),
            ];
        case 'site_footer':
            return [
                { path: 'title', text: block.title, isRequired: false },
                { path: 'text', text: block.text, isRequired: false },
                ...block.links.map((link, index) => ({
                    path: `links.${index}.label`,
                    text: link.label,
                    isRequired: true,
                })),
                ...(block.ctaUrl === '' ? [] : [{ path: 'ctaLabel', text: block.ctaLabel, isRequired: true }]),
                { path: 'copyright', text: block.copyright, isRequired: false },
            ];
        case 'button':
            return [{ path: 'label', text: block.label, isRequired: block.url !== '' }];
        case 'video':
        case 'map':
            return [{ path: 'title', text: block.title, isRequired: false }];
        case 'heading':
            return [{ path: 'text', text: block.text, isRequired: true }];
        case 'image':
            return [{ path: 'alt', text: block.alt, isRequired: true }];
        case 'icon':
            return [{ path: 'label', text: block.label, isRequired: false }];
        case 'divider':
            return [];
        case 'event_info':
        case 'spacer':
            return [];
    }
}

/** Cuántos textos obligatorios faltan en el idioma `locale` de un bloque. */
export function countMissingTexts(block: LandingBlockDraft, locale: string): number {
    return localizedFields(block).filter(({ text, isRequired }) => isRequired && (text[locale] ?? '').trim() === '').length;
}

/**
 * Los grupos que muestra un bloque de patrocinadores según sus ajustes (plan 033, DA-13): todas las categorías o solo las elegidas
 * (un id que ya no existe se ignora), sin los grupos vacíos; «Sin categoría» solo con «todas» y si no está oculto; y, con los
 * nombres ocultos, un solo grupo sin subtítulo. Es la misma regla que aplica el servidor (`SponsorsBlockResolver::shape`).
 */
export function shapeSponsorGroups(groups: PreviewSponsorGroup[], block: DraftSponsorsBlock): PublicSponsorGroup[] {
    const custom = block.mode === 'custom';
    const chosen = new Set(block.categories.map((category) => category.categoryId.toLowerCase()));

    const shown = groups.filter((group) => {
        if (group.sponsors.length === 0) {
            return false;
        }

        return group.id === null ? !custom && block.showUncategorized === 'show' : !custom || chosen.has(group.id.toLowerCase());
    });

    if (block.showCategoryNames === 'hide') {
        const sponsors = shown.flatMap((group) => group.sponsors);

        return sponsors.length === 0 ? [] : [{ name: null, sponsors }];
    }

    return shown.map((group) => ({ name: group.name, sponsors: group.sponsors }));
}

/**
 * Convierte un bloque del borrador en el bloque público que dibuja `LandingRenderer`, en el idioma
 * pedido con respaldo al base. Es lo que hace el servidor al publicar; aquí solo alimenta el lienzo.
 */
export function resolveDraftBlock(
    block: LandingBlockDraft,
    locale: string,
    defaultLocale: string,
    preview: LandingPreviewData,
): PublicLandingBlock {
    const text = (value: LocalizedText): string => pickText(value, locale, defaultLocale);
    const optional = (value: LocalizedText): string | null => pickOptionalText(value, locale, defaultLocale);

    switch (block.type) {
        case 'hero': {
            const label = text(block.buttonLabel);

            return {
                id: block.id,
                type: 'hero',
                title: text(block.title),
                subtitle: optional(block.subtitle),
                imageUrl: block.image?.url ?? null,
                imageAlt: block.image === null ? null : text(block.imageAlt),
                button: block.buttonUrl !== '' && label !== '' ? { label, url: block.buttonUrl } : null,
                tone: block.tone,
                align: block.align,
            };
        }
        case 'rich_text':
            return {
                id: block.id,
                type: 'rich_text',
                html: text(block.html),
                width: block.width,
            };
        case 'html_text': {
            const { html, anchor, ...options } = block;

            return {
                ...options,
                id: block.id,
                type: 'html_text',
                html: text(html),
                anchor: anchor === '' ? null : anchor,
            };
        }
        case 'custom_html': {
            const { html, css, anchor, ...options } = block;

            // Sin ámbito: en el lienzo el HTML y el CSS se muestran dentro de un marco aislado (`LandingCustomHtmlBlock`).
            return { ...options, id: block.id, type: 'custom_html', html: text(html), css, scope: '', anchor: anchor === '' ? null : anchor };
        }
        case 'event_info':
            return { id: block.id, type: 'event_info', ...preview.event };
        case 'calls':
            return {
                id: block.id,
                type: 'calls',
                title: optional(block.title),
                calls: preview.calls,
            };
        case 'lodgings':
            return {
                id: block.id,
                type: 'lodgings',
                title: optional(block.title),
                lodgings: preview.lodgings?.items ?? [],
                pageUrl: preview.lodgings?.pageUrl ?? null,
            };
        case 'tracks':
            return {
                id: block.id,
                type: 'tracks',
                title: optional(block.title),
                tracks: preview.tracks,
            };
        case 'category': {
            const category = preview.categories?.find((item) => item.id === block.submissionTypeId);
            const body = optional(block.body);

            // Mismos datos que verá el público; sin categoría elegida o ya borrada, el lienzo avisa (el servidor omite el bloque).
            return {
                id: block.id,
                type: 'category',
                name: category?.name ?? '',
                title: optional(block.title),
                bodyHtml: body,
                tone: block.tone,
                align: block.align,
                showCalls: block.showCalls === 'show',
                showButton: block.showButton === 'show',
                calls: category?.calls ?? [],
                ...(category === undefined ? { missing: block.submissionTypeId === '' ? ('unset' as const) : ('gone' as const) } : {}),
            };
        }
        case 'sponsors': {
            const groups = shapeSponsorGroups(preview.sponsors?.groups ?? [], block);

            // Mismos datos que verá el público; sin patrocinadores que mostrar el servidor omite el bloque y el lienzo avisa.
            return {
                id: block.id,
                type: 'sponsors',
                title: optional(block.title),
                tone: block.tone,
                align: block.align,
                logoSize: block.logoSize,
                groups,
                ...(groups.length === 0 ? { empty: true } : {}),
            };
        }
        case 'faq':
            return {
                id: block.id,
                type: 'faq',
                title: optional(block.title),
                items: block.items.map((item) => ({
                    question: text(item.question),
                    answerHtml: text(item.answer),
                })),
            };
        case 'image_gallery':
            return {
                id: block.id,
                type: 'image_gallery',
                title: optional(block.title),
                images: block.images.map((image) => ({
                    url: image.image.url,
                    alt: text(image.alt),
                })),
            };
        case 'button': {
            const { label, ...options } = block;

            return { ...options, id: block.id, type: 'button', label: text(label) };
        }
        case 'video': {
            const { url, title, ...options } = block;
            const video = parseVideoUrl(url);

            // Sin una dirección reconocida el lienzo muestra el aviso de «pega una dirección»; el servidor omite un video así al publicar.
            return {
                ...options,
                id: block.id,
                type: 'video',
                provider: video?.provider ?? 'youtube',
                embedUrl: video === null ? '' : videoEmbedUrl(video),
                watchUrl: video === null ? '' : videoWatchUrl(video),
                title: optional(title),
            };
        }
        case 'heading': {
            const { text: headingText, ...options } = block;

            return { ...options, id: block.id, type: 'heading', text: text(headingText) };
        }
        case 'image': {
            const { image, alt, ...options } = block;

            return { ...options, id: block.id, type: 'image', imageUrl: image?.url ?? '', alt: text(alt) };
        }
        case 'divider':
            return { ...block };
        case 'icon': {
            const { label, ...options } = block;

            return { ...options, id: block.id, type: 'icon', label: optional(label) };
        }
        case 'map': {
            const { query, title, ...options } = block;
            const text = query.trim();

            // El lienzo nunca recibe la clave: muestra el enlace y un aviso de si la página publicada tendrá el mapa incrustado.
            return {
                ...options,
                id: block.id,
                type: 'map',
                mode: 'link',
                embedUrl: null,
                linkUrl: mapLinkUrl(text),
                query: text,
                title: optional(title),
                editorNote: preview.mapsConfigured === true ? 'ready' : 'missing_key',
            };
        }
        case 'spacer':
            return { id: block.id, type: 'spacer', size: block.size };
        case 'columns': {
            const resolveColumn = (column: DraftColumn): PublicColumn => ({
                blocks: column.blocks.map((child) => resolveDraftBlock(child, locale, defaultLocale, preview)),
            });

            return {
                id: block.id,
                type: 'columns',
                ratio: block.ratio,
                valign: block.valign,
                gap: block.gap,
                layout: block.layout,
                justify: block.justify,
                columns: block.columns.map(resolveColumn),
            };
        }
        case 'site_header': {
            const cta = text(block.ctaLabel);
            const chosen = preview.menuCalls ?? [];
            const menu =
                block.callsMode === 'custom' ? block.calls.flatMap((item) => chosen.filter((call) => call.slug === item.slug)) : chosen;

            return {
                id: block.id,
                type: 'site_header',
                brand: text(block.brand),
                tagline: optional(block.tagline),
                url: block.url === '' ? null : block.url,
                logoUrl: block.logo === 'hide' ? null : (preview.logoUrl ?? null),
                style: block.style,
                links: block.links.flatMap((link) =>
                    text(link.label) !== '' && link.url !== '' ? [{ label: text(link.label), url: link.url }] : [],
                ),
                cta: block.ctaUrl !== '' && cta !== '' ? { label: cta, url: block.ctaUrl } : null,
                // En el lienzo el enlace de cada convocatoria no se usa (todo está inerte): basta su título.
                calls: menu.map((call) => ({ label: call.title, url: '#' })),
            };
        }
        case 'site_footer': {
            const cta = text(block.ctaLabel);
            const title = text(block.title);

            return {
                id: block.id,
                type: 'site_footer',
                title,
                text: optional(block.text),
                links: block.links.flatMap((link) =>
                    text(link.label) !== '' && link.url !== '' ? [{ label: text(link.label), url: link.url }] : [],
                ),
                cta: block.ctaUrl !== '' && cta !== '' ? { label: cta, url: block.ctaUrl } : null,
                copyright: text(block.copyright) !== '' ? text(block.copyright) : `© ${new Date().getFullYear()} ${title}`,
            };
        }
        case 'call_hero':
            return {
                id: block.id,
                type: 'call_hero',
                // Vacío = lo de la página automática de la convocatoria: lo completa `CallBlocks`.
                title: text(block.title),
                eventLine: text(block.eventLine),
                lede: text(block.lede),
                notice: optional(block.notice),
                imageUrl: block.image?.url ?? null,
                imageAlt: block.image === null ? null : optional(block.imageAlt),
            };
        case 'call_dates': {
            const venue = text(block.venueName);

            return {
                id: block.id,
                type: 'call_dates',
                timezoneLabel: optional(block.timezoneLabel),
                resultsLabel: optional(block.resultsLabel),
                venue: venue === '' ? null : { name: venue, note: text(block.venueNote) },
            };
        }
        case 'call_axes':
            return {
                id: block.id,
                type: 'call_axes',
                title: text(block.title),
                intro: text(block.intro),
            };
        case 'call_requirements':
            return {
                id: block.id,
                type: 'call_requirements',
                title: text(block.title),
                intro: optional(block.intro),
                items: block.items.map((item) => text(item.text)).filter((item) => item !== ''),
                buttonLabel: text(block.buttonLabel),
            };
        case 'call_steps':
            return {
                id: block.id,
                type: 'call_steps',
                title: text(block.title),
                steps: block.items.map((item) => ({
                    icon: item.icon,
                    title: text(item.title),
                    text: text(item.text),
                })),
            };
        case 'call_promos':
            return {
                id: block.id,
                type: 'call_promos',
                buttonLabel: text(block.buttonLabel),
                promos: preview.call?.promos ?? [],
            };
    }
}

/** Tipo del bloque como clave de i18n del editor: `landing_editor.block.hero`. */
export function blockLabelKey(type: LandingBlockType): string {
    return `landing_editor.block.${type}`;
}
