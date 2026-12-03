import type { ReactNode } from 'react';

import { Axes, Dates, Faqs, Hero, Promo, Requirements, Steps } from '@/components/organisms/call-landing/LandingParts';
import { buildLandingView } from '@/components/organisms/call-landing/landing-view';
import type { PublicCall } from '@/types/call';
import type { CallLandingContent } from '@/types/call-landing';
import type {
    PublicCallAxesBlock,
    PublicCallDatesBlock,
    PublicCallHeroBlock,
    PublicCallPromosBlock,
    PublicCallRequirementsBlock,
    PublicCallStepsBlock,
    PublicFaqBlock,
} from '@/types/landing';

import '../../../../css/call-landing.css';

/**
 * La convocatoria a la que pertenece la landing. `content` es la página AUTOMÁTICA de esa convocatoria (sus textos
 * propios, si los tiene, y sus datos reales, `buildLandingContent`): cada sección muestra lo que el organizador
 * escribió en su bloque y, donde lo dejó vacío, lo mismo que esa página. Así el editor y el sitio público coinciden.
 */
export interface CallRenderContext {
    call: PublicCall;
    /** Dirección del formulario; `null` si la convocatoria no recibe propuestas (el botón queda bloqueado). */
    submitUrl: string | null;
    content: CallLandingContent;
}

/** El texto escrito, o, si está vacío, el de la página automática. */
function pick(written: string | null | undefined, automatic: string): string {
    return written === null || written === undefined || written.trim() === '' ? automatic : written;
}

function coverOf(block: PublicCallHeroBlock, content: CallLandingContent): CallLandingContent['cover'] {
    return block.imageUrl === null ? content.cover : { url: block.imageUrl, alt: block.imageAlt ?? '' };
}

/** Portada de la convocatoria: título, estado con cuenta regresiva, texto y botón al formulario. */
export function CallHeroSection({ block, context }: { block: PublicCallHeroBlock; context: CallRenderContext }) {
    const { content } = context;
    const view = buildLandingView(context.call, content, context.submitUrl);

    return (
        <Hero
            view={view}
            content={{
                title: pick(block.title, content.title),
                eventLine: pick(block.eventLine, content.eventLine),
                lede: pick(block.lede, content.lede),
                notice: block.notice ?? content.notice,
                cover: coverOf(block, content),
            }}
        />
    );
}

/** Fechas clave: apertura, cierre, resultados y, si se indica, la sede. */
export function CallDatesSection({ block, context }: { block: PublicCallDatesBlock; context: CallRenderContext }) {
    const { content } = context;
    const view = buildLandingView(
        context.call,
        { timezoneLabel: block.timezoneLabel ?? content.timezoneLabel, resultsLabel: block.resultsLabel ?? content.resultsLabel },
        context.submitUrl,
    );

    return <Dates venue={block.venue ?? content.venue} view={view} />;
}

/** Ejes temáticos de la convocatoria, con un icono por eje. */
export function CallAxesSection({ block, context }: { block: PublicCallAxesBlock; context: CallRenderContext }) {
    const { axes } = context.content;

    return <Axes axes={{ heading: pick(block.title, axes.heading), intro: pick(block.intro, axes.intro), items: axes.items }} />;
}

/** Requisitos y vista previa de lo que pide el formulario. */
export function CallRequirementsSection({ block, context }: { block: PublicCallRequirementsBlock; context: CallRenderContext }) {
    const { requirements } = context.content;
    const view = buildLandingView(context.call, context.content, context.submitUrl);

    return (
        <Requirements
            view={view}
            requirements={{
                heading: pick(block.title, requirements.heading),
                intro: block.intro ?? requirements.intro,
                items: block.items.length > 0 ? block.items : requirements.items,
                formButton: pick(block.buttonLabel, requirements.formButton),
                aside: requirements.aside,
            }}
        />
    );
}

export function CallStepsSection({ block, context }: { block: PublicCallStepsBlock; context: CallRenderContext }) {
    const { steps } = context.content;

    return <Steps heading={block.title.trim() === '' ? undefined : block.title} steps={block.steps.length > 0 ? block.steps : steps} />;
}

/** Preguntas frecuentes con el diseño de la landing de convocatoria (la respuesta de lo escrito es texto con formato ya saneado). */
export function CallFaqSection({ block, context }: { block: PublicFaqBlock; context: CallRenderContext }) {
    const faqs =
        block.items.length > 0
            ? block.items.map((item) => ({ question: item.question, answer: [{ html: item.answerHtml }] }))
            : context.content.faqs;

    return <Faqs heading={block.title ?? undefined} faqs={faqs} />;
}

/** Anuncios de las demás convocatorias del evento: el texto de la página automática y, si hay, la portada de su propia landing. */
export function CallPromosSection({ block, context }: { block: PublicCallPromosBlock; context: CallRenderContext }): ReactNode {
    return context.content.promos.map((promo, index) => (
        <Promo
            key={promo.url}
            headingId={`t-otra-${block.id}-${index}`}
            promo={{
                ...promo,
                button: pick(block.buttonLabel, promo.button),
                coverUrl: block.promos.find((own) => own.url === promo.url)?.coverUrl ?? promo.coverUrl,
            }}
        />
    ));
}
