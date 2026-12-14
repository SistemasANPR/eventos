import type { ReactNode } from 'react';

import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type { HtmlTextSpace, WidgetBasicOptions } from '@/types/landing';

interface WidgetFrameProps extends WidgetBasicOptions {
    t: Translate;
    /** Clases extra para el contenedor. */
    className?: string;
    children: ReactNode;
}

/* Cadenas completas para Tailwind: el organizador elige una opción de la escala, nunca escribe CSS. */
const MARGIN_TOP: Record<HtmlTextSpace, string> = {
    '0': '',
    '1': 'mt-1',
    '2': 'mt-2',
    '3': 'mt-3',
    '4': 'mt-4',
    '6': 'mt-6',
    '8': 'mt-8',
};
const MARGIN_BOTTOM: Record<HtmlTextSpace, string> = {
    '0': '',
    '1': 'mb-1',
    '2': 'mb-2',
    '3': 'mb-3',
    '4': 'mb-4',
    '6': 'mb-6',
    '8': 'mb-8',
};

/**
 * El marco común de los widgets sencillos de la landing (plan 038, F5): margen superior e inferior de la escala cerrada y ocultar por
 * dispositivo. En el editor un widget oculto en el dispositivo que se ve muestra una etiqueta, para no perderlo de vista.
 * Usar en: `LandingVideoBlock`, `LandingMapBlock` y los demás widgets sencillos.
 */
export function WidgetFrame({ marginTop, marginBottom, hideMobile, hideTablet, hideDesktop, t, className, children }: WidgetFrameProps) {
    const hidden = [
        hideMobile === 'on' ? t('landing_editor.html_text.device.mobile') : null,
        hideTablet === 'on' ? t('landing_editor.html_text.device.tablet') : null,
        hideDesktop === 'on' ? t('landing_editor.html_text.device.desktop') : null,
    ].filter((label): label is string => label !== null);

    return (
        <div
            data-hidden-on={hidden.length > 0 ? hidden.join(',') : undefined}
            className={cn(
                'min-w-0',
                MARGIN_TOP[marginTop],
                MARGIN_BOTTOM[marginBottom],
                hideMobile === 'on' && 'max-md:hidden',
                hideTablet === 'on' && 'md:max-lg:hidden',
                hideDesktop === 'on' && 'lg:hidden',
                className,
            )}
        >
            {hidden.length > 0 && (
                <p className="landing-hidden-badge">
                    {t('landing_editor.html_text.hidden_on', {
                        devices: hidden.join(', '),
                    })}
                </p>
            )}
            {children}
        </div>
    );
}
