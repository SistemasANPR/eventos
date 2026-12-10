import { WidgetFrame } from '@/components/atoms/WidgetFrame';
import { Icon } from '@/components/organisms/call-landing/Icon';
import { deviceClasses, resolveDevices, type DeviceClassTables } from '@/lib/landing-device';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type {
    DividerLine,
    HeadingLevel,
    IconColor,
    IconSize,
    PublicDividerBlock,
    PublicHeadingBlock,
    PublicIconBlock,
    PublicImageBlock,
    WidgetAlign,
    WidgetWidth,
} from '@/types/landing';

import '../../../../css/call-landing.css';

type BasicWidgetBlock = PublicHeadingBlock | PublicImageBlock | PublicDividerBlock | PublicIconBlock;

interface LandingBasicWidgetProps {
    block: BasicWidgetBlock;
    t: Translate;
}

/* Tablas cerradas (plan 038, F5): el organizador elige una opción, nunca escribe CSS. Cadenas completas para Tailwind. */
const TEXT_ALIGN: DeviceClassTables<WidgetAlign> = {
    base: { start: 'text-start', center: 'text-center', end: 'text-end' },
    tablet: { start: 'md:max-lg:text-start', center: 'md:max-lg:text-center', end: 'md:max-lg:text-end' },
    desktop: { start: 'lg:text-start', center: 'lg:text-center', end: 'lg:text-end' },
};
const LEVEL: Record<HeadingLevel, string> = {
    h1: 'text-4xl md:text-5xl',
    h2: 'text-3xl md:text-4xl',
    h3: 'text-2xl md:text-3xl',
    h4: 'text-xl md:text-2xl',
    h5: 'text-lg md:text-xl',
    h6: 'text-base md:text-lg',
};
const FLEX_ALIGN: Record<WidgetAlign, string> = { start: 'justify-start', center: 'justify-center', end: 'justify-end' };
const WIDTH: Record<WidgetWidth, string> = { full: 'w-full', wide: 'w-full max-w-5xl', narrow: 'w-full max-w-prose' };
const LINE: Record<DividerLine, string> = { solid: 'border-solid', dashed: 'border-dashed', dotted: 'border-dotted' };
const ICON_SIZE: Record<IconSize, string> = { sm: 'size-6', md: 'size-10', lg: 'size-14' };
const ICON_COLOR: Record<IconColor, string> = {
    primary: 'text-primary',
    text: 'text-text',
    muted: 'text-text-muted',
    support: 'text-support',
};

/**
 * Los widgets sencillos de la landing (plan 038, F5): encabezado h1–h6 con alineación por dispositivo, imagen suelta con su texto
 * alternativo, separador e icono del conjunto propio. Todos van dentro del marco común (margen y ocultar por dispositivo). Usar en:
 * `LandingRenderer`.
 */
export function LandingBasicWidget({ block, t }: LandingBasicWidgetProps) {
    return (
        <WidgetFrame
            marginTop={block.marginTop}
            marginBottom={block.marginBottom}
            hideMobile={block.hideMobile}
            hideTablet={block.hideTablet}
            hideDesktop={block.hideDesktop}
            t={t}
        >
            {renderContent(block, t)}
        </WidgetFrame>
    );
}

function renderContent(block: BasicWidgetBlock, t: Translate) {
    switch (block.type) {
        case 'heading': {
            const Tag: HeadingLevel = block.level;
            const align = deviceClasses(resolveDevices(block.align, block.alignTablet, block.alignMobile), TEXT_ALIGN);

            return <Tag className={cn('font-display font-bold text-text', LEVEL[block.level], align)}>{block.text}</Tag>;
        }
        case 'image':
            return block.imageUrl === '' ? (
                <p className="text-sm text-text-muted">{t('landing_editor.basic.image.empty')}</p>
            ) : (
                <div className={cn('flex', FLEX_ALIGN[block.align])}>
                    <img src={block.imageUrl} alt={block.alt} loading="lazy" className={cn('h-auto rounded-lg', WIDTH[block.width])} />
                </div>
            );
        case 'divider':
            return (
                <div className="flex justify-center">
                    <hr className={cn('border-0 border-t-2 border-border', LINE[block.line], WIDTH[block.width])} />
                </div>
            );
        case 'icon':
            return (
                <div className={cn('flex', FLEX_ALIGN[block.align])}>
                    <span
                        role={block.label === null ? undefined : 'img'}
                        aria-label={block.label ?? undefined}
                        aria-hidden={block.label === null ? true : undefined}
                        className={cn('inline-flex [&_svg]:size-full', ICON_SIZE[block.size], ICON_COLOR[block.color])}
                    >
                        <Icon name={block.icon} />
                    </span>
                </div>
            );
    }
}
