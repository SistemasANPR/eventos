import { BUTTON_PRIMARY, BUTTON_SECONDARY, FOCUS_RING } from '@/lib/classes';
import { deviceClasses, resolveDevices, type DeviceClassTables } from '@/lib/landing-device';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type { ButtonSize, HtmlTextBlockAlign, HtmlTextSpace, PublicButtonBlock } from '@/types/landing';

interface LandingButtonBlockProps {
    block: PublicButtonBlock;
    t: Translate;
}

/* Tablas cerradas (plan 038, F2): el organizador elige una opción, nunca escribe CSS. Cadenas completas para Tailwind. */
const SIZE: DeviceClassTables<ButtonSize> = {
    base: { sm: 'min-h-10 px-4 text-sm', md: '', lg: 'min-h-14 px-10 text-lg' },
    tablet: {
        sm: 'md:max-lg:min-h-10 md:max-lg:px-4 md:max-lg:text-sm',
        md: 'md:max-lg:min-h-12 md:max-lg:px-8 md:max-lg:text-base',
        lg: 'md:max-lg:min-h-14 md:max-lg:px-10 md:max-lg:text-lg',
    },
    desktop: { sm: 'lg:min-h-10 lg:px-4 lg:text-sm', md: 'lg:min-h-12 lg:px-8 lg:text-base', lg: 'lg:min-h-14 lg:px-10 lg:text-lg' },
};
const ALIGN: DeviceClassTables<HtmlTextBlockAlign> = {
    base: { start: 'justify-start', center: 'justify-center', end: 'justify-end' },
    tablet: { start: 'md:max-lg:justify-start', center: 'md:max-lg:justify-center', end: 'md:max-lg:justify-end' },
    desktop: { start: 'lg:justify-start', center: 'lg:justify-center', end: 'lg:justify-end' },
};
const MARGIN_TOP: Record<HtmlTextSpace, string> = { '0': '', '1': 'mt-1', '2': 'mt-2', '3': 'mt-3', '4': 'mt-4', '6': 'mt-6', '8': 'mt-8' };
const MARGIN_BOTTOM: Record<HtmlTextSpace, string> = {
    '0': '',
    '1': 'mb-1',
    '2': 'mb-2',
    '3': 'mb-3',
    '4': 'mb-4',
    '6': 'mb-6',
    '8': 'mb-8',
};

/** El enlace nunca da acceso al `window.opener` ni pasa el origen (plan 038, F2). */
const NEW_TAB_REL = 'noopener noreferrer';

/**
 * Botón con enlace (plan 038, F2): texto, enlace, estilo (principal o secundario), tamaño, alineación, ancho completo, margen
 * superior e inferior y ocultar por dispositivo. Con «Abrir en pestaña nueva» lleva `target="_blank"` y `rel="noopener noreferrer"`.
 * Sin texto ni enlace (solo pasa en la vista previa del editor) muestra un texto de ayuda. Usar en: `LandingRenderer`.
 */
export function LandingButtonBlock({ block, t }: LandingButtonBlockProps) {
    const isNewTab = block.newTab === 'on';
    const hidden = [
        block.hideMobile === 'on' ? t('landing_editor.html_text.device.mobile') : null,
        block.hideTablet === 'on' ? t('landing_editor.html_text.device.tablet') : null,
        block.hideDesktop === 'on' ? t('landing_editor.html_text.device.desktop') : null,
    ].filter((label): label is string => label !== null);

    return (
        <div
            data-hidden-on={hidden.length > 0 ? hidden.join(',') : undefined}
            className={cn(
                'min-w-0',
                MARGIN_TOP[block.marginTop],
                MARGIN_BOTTOM[block.marginBottom],
                block.hideMobile === 'on' && 'max-md:hidden',
                block.hideTablet === 'on' && 'md:max-lg:hidden',
                block.hideDesktop === 'on' && 'lg:hidden',
            )}
        >
            {hidden.length > 0 && (
                <p className="landing-hidden-badge">{t('landing_editor.html_text.hidden_on', { devices: hidden.join(', ') })}</p>
            )}
            <div className={cn('flex', deviceClasses(resolveDevices(block.align, block.alignTablet, block.alignMobile), ALIGN))}>
                <a
                    href={block.url === '' ? '#' : block.url}
                    target={isNewTab ? '_blank' : undefined}
                    rel={isNewTab ? NEW_TAB_REL : undefined}
                    className={cn(
                        block.variant === 'secondary' ? BUTTON_SECONDARY : BUTTON_PRIMARY,
                        deviceClasses(resolveDevices(block.size, block.sizeTablet, block.sizeMobile), SIZE),
                        block.fullWidth === 'on' && 'w-full',
                        FOCUS_RING,
                    )}
                >
                    {block.label === '' ? t('landing_editor.button.empty_label') : block.label}
                </a>
            </div>
        </div>
    );
}
