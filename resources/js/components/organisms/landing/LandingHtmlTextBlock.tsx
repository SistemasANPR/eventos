import { RichHtml } from '@/components/atoms/RichHtml';
import { deviceClasses, resolveDevices, type DeviceClassTables } from '@/lib/landing-device';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type {
    HtmlTextAlign,
    HtmlTextBlockAlign,
    HtmlTextColor,
    HtmlTextColumns,
    HtmlTextGap,
    HtmlTextLinkColor,
    HtmlTextSize,
    HtmlTextSpace,
    HtmlTextWidth,
    PublicHtmlTextBlock,
} from '@/types/landing';

interface LandingHtmlTextBlockProps {
    block: PublicHtmlTextBlock;
    t: Translate;
}

/*
 * Todas las clases salen de estas tablas cerradas (plan 038, F0): el organizador elige una opción, nunca escribe CSS. Van como
 * cadenas completas para que Tailwind las encuentre.
 */
const ALIGN: DeviceClassTables<HtmlTextAlign> = {
    base: { start: 'text-start', center: 'text-center', end: 'text-end', justify: 'text-justify' },
    tablet: {
        start: 'md:max-lg:text-start',
        center: 'md:max-lg:text-center',
        end: 'md:max-lg:text-end',
        justify: 'md:max-lg:text-justify',
    },
    desktop: { start: 'lg:text-start', center: 'lg:text-center', end: 'lg:text-end', justify: 'lg:text-justify' },
};
const SIZE: DeviceClassTables<HtmlTextSize> = {
    base: { sm: 'text-sm', base: 'text-base', lg: 'text-lg', xl: 'text-xl' },
    tablet: { sm: 'md:max-lg:text-sm', base: 'md:max-lg:text-base', lg: 'md:max-lg:text-lg', xl: 'md:max-lg:text-xl' },
    desktop: { sm: 'lg:text-sm', base: 'lg:text-base', lg: 'lg:text-lg', xl: 'lg:text-xl' },
};
const COLOR: Record<HtmlTextColor, string> = {
    text: 'text-text',
    muted: 'text-text-muted',
    primary: 'text-primary',
    support: 'text-support',
};
const LINK_COLOR: Record<HtmlTextLinkColor, string> = {
    primary: '[&_a]:text-primary',
    text: '[&_a]:text-text',
    support: '[&_a]:text-support',
};
const PARAGRAPH_GAP: Record<HtmlTextGap, string> = { sm: '[&>*+*]:mt-2', md: '[&>*+*]:mt-4', lg: '[&>*+*]:mt-6' };
const COLUMNS: Record<HtmlTextColumns, string> = { '1': '', '2': 'md:columns-2', '3': 'md:columns-3' };
const COLUMN_GAP: Record<HtmlTextGap, string> = { sm: 'md:gap-x-4', md: 'md:gap-x-8', lg: 'md:gap-x-12' };
const WIDTH: Record<HtmlTextWidth, string> = { default: '', narrow: 'max-w-prose', wide: 'max-w-5xl', full: 'w-full max-w-none' };
const BLOCK_ALIGN: Record<HtmlTextBlockAlign, string> = { start: '', center: 'mx-auto', end: 'ms-auto' };

const MARGIN_TOP: Record<HtmlTextSpace, string> = {
    '0': 'mt-0',
    '1': 'mt-1',
    '2': 'mt-2',
    '3': 'mt-3',
    '4': 'mt-4',
    '6': 'mt-6',
    '8': 'mt-8',
};
const MARGIN_RIGHT: Record<HtmlTextSpace, string> = {
    '0': 'mr-0',
    '1': 'mr-1',
    '2': 'mr-2',
    '3': 'mr-3',
    '4': 'mr-4',
    '6': 'mr-6',
    '8': 'mr-8',
};
const MARGIN_BOTTOM: Record<HtmlTextSpace, string> = {
    '0': 'mb-0',
    '1': 'mb-1',
    '2': 'mb-2',
    '3': 'mb-3',
    '4': 'mb-4',
    '6': 'mb-6',
    '8': 'mb-8',
};
const MARGIN_LEFT: Record<HtmlTextSpace, string> = {
    '0': 'ml-0',
    '1': 'ml-1',
    '2': 'ml-2',
    '3': 'ml-3',
    '4': 'ml-4',
    '6': 'ml-6',
    '8': 'ml-8',
};
const PADDING_TOP: Record<HtmlTextSpace, string> = {
    '0': 'pt-0',
    '1': 'pt-1',
    '2': 'pt-2',
    '3': 'pt-3',
    '4': 'pt-4',
    '6': 'pt-6',
    '8': 'pt-8',
};
const PADDING_RIGHT: Record<HtmlTextSpace, string> = {
    '0': 'pr-0',
    '1': 'pr-1',
    '2': 'pr-2',
    '3': 'pr-3',
    '4': 'pr-4',
    '6': 'pr-6',
    '8': 'pr-8',
};
const PADDING_BOTTOM: Record<HtmlTextSpace, string> = {
    '0': 'pb-0',
    '1': 'pb-1',
    '2': 'pb-2',
    '3': 'pb-3',
    '4': 'pb-4',
    '6': 'pb-6',
    '8': 'pb-8',
};
const PADDING_LEFT: Record<HtmlTextSpace, string> = {
    '0': 'pl-0',
    '1': 'pl-1',
    '2': 'pl-2',
    '3': 'pl-3',
    '4': 'pl-4',
    '6': 'pl-6',
    '8': 'pl-8',
};

/** El `0` no emite clase: un `ml-0` pisaría el `mx-auto` de la alineación del bloque. */
function space(table: Record<HtmlTextSpace, string>, value: HtmlTextSpace): string {
    return value === '0' ? '' : table[value];
}

/** Dónde se oculta el bloque: móvil (hasta `md`), tableta (de `md` a `lg`) y escritorio (desde `lg`). */
const HIDE_MOBILE = 'max-md:hidden';
const HIDE_TABLET = 'md:max-lg:hidden';
const HIDE_DESKTOP = 'lg:hidden';

/**
 * Texto con el HTML de la lista blanca amplia (ya saneado en el servidor), con el estilo y los ajustes avanzados que eligió el
 * organizador: alineación, tamaño, colores, espacio entre párrafos, columnas de texto, mayúsculas, margen y relleno, ancho,
 * alineación del bloque, ancla y ocultar por dispositivo. Un bloque sin texto no se dibuja.
 *
 * En el lienzo del editor un bloque oculto en algún dispositivo se sigue viendo (con un aviso `.landing-hidden-badge`, que solo
 * aparece ahí): si no, no habría cómo editarlo. Usar en: `LandingRenderer`.
 */
export function LandingHtmlTextBlock({ block, t }: LandingHtmlTextBlockProps) {
    if (block.html.trim() === '') {
        return null;
    }

    const hidden = [
        block.hideMobile === 'on' ? t('landing_editor.html_text.device.mobile') : null,
        block.hideTablet === 'on' ? t('landing_editor.html_text.device.tablet') : null,
        block.hideDesktop === 'on' ? t('landing_editor.html_text.device.desktop') : null,
    ].filter((label): label is string => label !== null);

    return (
        <div
            id={block.anchor ?? undefined}
            data-hidden-on={hidden.length > 0 ? hidden.join(',') : undefined}
            className={cn(
                'landing-html-text min-w-0',
                block.anchor !== null && 'scroll-mt-24',
                WIDTH[block.width],
                BLOCK_ALIGN[block.blockAlign],
                space(MARGIN_TOP, block.marginTop),
                space(MARGIN_RIGHT, block.marginRight),
                space(MARGIN_BOTTOM, block.marginBottom),
                space(MARGIN_LEFT, block.marginLeft),
                space(PADDING_TOP, block.paddingTop),
                space(PADDING_RIGHT, block.paddingRight),
                space(PADDING_BOTTOM, block.paddingBottom),
                space(PADDING_LEFT, block.paddingLeft),
                block.hideMobile === 'on' && HIDE_MOBILE,
                block.hideTablet === 'on' && HIDE_TABLET,
                block.hideDesktop === 'on' && HIDE_DESKTOP,
            )}
        >
            {hidden.length > 0 && (
                <p className="landing-hidden-badge">{t('landing_editor.html_text.hidden_on', { devices: hidden.join(', ') })}</p>
            )}
            <RichHtml
                html={block.html}
                className={cn(
                    'leading-relaxed',
                    deviceClasses(resolveDevices(block.align, block.alignTablet, block.alignMobile), ALIGN),
                    deviceClasses(resolveDevices(block.size, block.sizeTablet, block.sizeMobile), SIZE),
                    COLOR[block.color],
                    LINK_COLOR[block.linkColor],
                    PARAGRAPH_GAP[block.paragraphGap],
                    COLUMNS[block.textColumns],
                    COLUMN_GAP[block.columnGap],
                    block.uppercase === 'on' && 'uppercase',
                )}
            />
        </div>
    );
}
