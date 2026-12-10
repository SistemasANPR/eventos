import type { ReactNode } from 'react';

import {
    CallAxesSection,
    CallDatesSection,
    CallFaqSection,
    CallHeroSection,
    CallPromosSection,
    CallRequirementsSection,
    CallStepsSection,
    type CallRenderContext,
} from '@/components/organisms/call-landing/CallBlocks';
import { LandingButtonBlock } from '@/components/organisms/landing/LandingButtonBlock';
import { LandingCallsBlock } from '@/components/organisms/landing/LandingCallsBlock';
import { LandingCategoryBlock } from '@/components/organisms/landing/LandingCategoryBlock';
import { LandingColumnsBlock } from '@/components/organisms/landing/LandingColumnsBlock';
import { LandingEventInfoBlock } from '@/components/organisms/landing/LandingEventInfoBlock';
import { LandingFaqBlock } from '@/components/organisms/landing/LandingFaqBlock';
import { LandingGalleryBlock } from '@/components/organisms/landing/LandingGalleryBlock';
import { LandingHeroBlock } from '@/components/organisms/landing/LandingHeroBlock';
import { LandingCustomHtmlBlock } from '@/components/organisms/landing/LandingCustomHtmlBlock';
import { LandingBasicWidget } from '@/components/organisms/landing/LandingBasicWidget';
import { LandingMapBlock } from '@/components/organisms/landing/LandingMapBlock';
import { LandingVideoBlock } from '@/components/organisms/landing/LandingVideoBlock';
import { LandingHtmlTextBlock } from '@/components/organisms/landing/LandingHtmlTextBlock';
import { LandingRichTextBlock } from '@/components/organisms/landing/LandingRichTextBlock';
import { LandingSiteFooter } from '@/components/organisms/landing/LandingSiteFooter';
import { LandingSiteHeader } from '@/components/organisms/landing/LandingSiteHeader';
import { LandingSpacerBlock } from '@/components/organisms/landing/LandingSpacerBlock';
import { LandingLodgingsBlock } from '@/components/organisms/landing/LandingLodgingsBlock';
import { LandingSponsorsBlock } from '@/components/organisms/landing/LandingSponsorsBlock';
import { LandingTracksBlock } from '@/components/organisms/landing/LandingTracksBlock';
import type { Translate } from '@/lib/translate';
import type { PublicLandingBlock } from '@/types/landing';

interface LandingRendererProps {
    blocks: PublicLandingBlock[];
    /** Idioma de los textos y del formato de fechas. */
    locale: string;
    t: Translate;
    /**
     * La convocatoria dueña de la landing (plan 033): con ella los bloques se dibujan con el diseño de la landing de
     * convocatoria y las secciones `call_*` leen de ella sus fechas, su estado y el botón al formulario.
     */
    call?: CallRenderContext;
    /**
     * Envuelve cada bloque ya dibujado. El editor lo usa para hacerlos seleccionables; el sitio
     * público no lo pasa.
     */
    wrapBlock?: (block: PublicLandingBlock, index: number, content: ReactNode) => ReactNode;
}

/**
 * Dibuja los bloques de la landing de un evento, en orden. Es el MISMO renderizador del sitio
 * público y del lienzo del editor (plan 022, ADR-0010): no lee Inertia, recibe `t` y `locale`.
 * El primer `hero` (o, sin portada, el primer `event_info`) lleva el h1 de la página.
 * Usar en: página pública del evento y lienzo del editor.
 */
export function LandingRenderer({ blocks, locale, t, call, wrapBlock }: LandingRendererProps) {
    const mainIndex = mainHeadingIndex(blocks);

    return (
        <div className={call === undefined ? 'flex flex-col gap-10 sm:gap-14' : 'cl'}>
            {blocks.map((block, index) => {
                const content = renderBlock(block, index === mainIndex, locale, t, call);

                return <div key={block.id}>{wrapBlock === undefined ? content : wrapBlock(block, index, content)}</div>;
            })}
        </div>
    );
}

/** Posición del bloque que lleva el h1: el primer `hero`, si no el primer `event_info`, si no ninguno (-1). */
function mainHeadingIndex(blocks: PublicLandingBlock[]): number {
    const hero = blocks.findIndex((block) => block.type === 'hero' || block.type === 'call_hero');

    return hero !== -1 ? hero : blocks.findIndex((block) => block.type === 'event_info');
}

/** Bloque del evento dentro de la landing de una convocatoria: centrado en el ancho de sus secciones. */
function inCall(content: ReactNode): ReactNode {
    return <div className="cl-in cl-libre">{content}</div>;
}

function renderCallBlock(block: PublicLandingBlock, context: CallRenderContext): ReactNode | undefined {
    switch (block.type) {
        case 'call_hero':
            return <CallHeroSection block={block} context={context} />;
        case 'call_dates':
            return <CallDatesSection block={block} context={context} />;
        case 'call_axes':
            return <CallAxesSection block={block} context={context} />;
        case 'call_requirements':
            return <CallRequirementsSection block={block} context={context} />;
        case 'call_steps':
            return <CallStepsSection block={block} context={context} />;
        case 'call_promos':
            return <CallPromosSection block={block} context={context} />;
        case 'faq':
            return <CallFaqSection block={block} context={context} />;
        default:
            return undefined;
    }
}

/**
 * Un bloque que va dentro de una columna de «Dos columnas»: el mismo dibujo que uno de nivel superior, sin el envoltorio centrado
 * de la landing de una convocatoria (la columna ya está dentro de uno) y sin el h1 de la página.
 * Usar en: el renderizador de «Dos columnas» y el lienzo del editor.
 */
export function renderNestedBlock(block: PublicLandingBlock, locale: string, t: Translate, call?: CallRenderContext): ReactNode {
    return (call === undefined ? undefined : renderCallBlock(block, call)) ?? renderEventBlock(block, false, locale, t, call);
}

function renderBlock(block: PublicLandingBlock, isMainHeading: boolean, locale: string, t: Translate, call?: CallRenderContext): ReactNode {
    if (call !== undefined) {
        const section = renderCallBlock(block, call);

        if (section !== undefined) {
            return section;
        }
    }

    return call === undefined
        ? renderEventBlock(block, isMainHeading, locale, t)
        : inCall(renderEventBlock(block, isMainHeading, locale, t, call));
}

function renderEventBlock(
    block: PublicLandingBlock,
    isMainHeading: boolean,
    locale: string,
    t: Translate,
    call?: CallRenderContext,
): ReactNode {
    switch (block.type) {
        case 'site_header':
            return <LandingSiteHeader block={block} t={t} />;
        case 'site_footer':
            return <LandingSiteFooter block={block} t={t} />;
        case 'hero':
            return <LandingHeroBlock block={block} isMainHeading={isMainHeading} />;
        case 'rich_text':
            return <LandingRichTextBlock block={block} />;
        case 'html_text':
            return <LandingHtmlTextBlock block={block} t={t} />;
        case 'custom_html':
            return <LandingCustomHtmlBlock block={block} t={t} />;
        case 'event_info':
            return <LandingEventInfoBlock block={block} locale={locale} t={t} isMainHeading={isMainHeading} />;
        case 'calls':
            return <LandingCallsBlock block={block} locale={locale} t={t} />;
        case 'tracks':
            return <LandingTracksBlock block={block} t={t} />;
        case 'category':
            return <LandingCategoryBlock block={block} locale={locale} t={t} />;
        case 'sponsors':
            return <LandingSponsorsBlock block={block} t={t} />;
        case 'lodgings':
            return <LandingLodgingsBlock block={block} t={t} />;
        case 'faq':
            return <LandingFaqBlock block={block} t={t} />;
        case 'image_gallery':
            return <LandingGalleryBlock block={block} />;
        case 'button':
            return <LandingButtonBlock block={block} t={t} />;
        case 'video':
            return <LandingVideoBlock block={block} t={t} />;
        case 'map':
            return <LandingMapBlock block={block} t={t} />;
        case 'heading':
        case 'image':
        case 'divider':
        case 'icon':
            return <LandingBasicWidget block={block} t={t} />;
        case 'spacer':
            return <LandingSpacerBlock block={block} />;
        case 'columns':
            return <LandingColumnsBlock block={block} renderChild={(child) => renderNestedBlock(child, locale, t, call)} />;
        default:
            // Las secciones `call_*` solo se dibujan con la convocatoria (`renderCallBlock`); sin ella no hay nada que mostrar.
            return null;
    }
}
