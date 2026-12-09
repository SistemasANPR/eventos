import { CustomHtml } from '@/components/atoms/CustomHtml';
import { cn } from '@/lib/utils';
import type { Translate } from '@/lib/translate';
import type { HtmlTextSpace, PublicCustomHtmlBlock } from '@/types/landing';

interface LandingCustomHtmlBlockProps {
    block: PublicCustomHtmlBlock;
    t: Translate;
}

/* Tablas cerradas (plan 038, F4): cadenas completas para que Tailwind las encuentre. */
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

/**
 * Lo que el marco aislado de la vista previa permite: nada de scripts (el marco no tiene `allow-scripts`), solo estilos en línea e
 * imágenes `https`. Es la misma política que el servidor aplica al guardar.
 */
const FRAME_POLICY = "default-src 'none'; style-src 'unsafe-inline'; img-src https:";

/** El documento de la vista previa: el HTML y el CSS tal como están en el borrador, dentro de un marco sin permisos. */
function previewDocument(html: string, css: string): string {
    return `<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="${FRAME_POLICY}"><base target="_blank"><style>body{margin:0;font-family:system-ui,sans-serif}${css}</style>${html}`;
}

/**
 * Widget «HTML personalizado» (plan 038, F4): el HTML y el CSS propios del organizador.
 *
 * - **Página pública** (`scope` con valor): el servidor ya saneó el HTML (lista blanca, clases `lwc-`) y el CSS (acotado a `.scope`,
 *   sin `@import`, `url()` ni selectores globales). El HTML se dibuja con `CustomHtml` (elementos de React desde una lista blanca,
 *   sin inyectar HTML) y el CSS como texto de un `<style>`. No hay JavaScript.
 * - **Lienzo del editor** (`scope` vacío): el borrador aún no pasó por el servidor, así que se muestra dentro de un `iframe`
 *   con `sandbox` vacío (sin scripts, sin acceso a la página) y una política de contenido que solo admite estilos e imágenes https.
 *
 * Sin HTML no se dibuja nada. Con ocultar por dispositivo en el editor se sigue viendo, con un aviso. Usar en: `LandingRenderer`.
 */
export function LandingCustomHtmlBlock({ block, t }: LandingCustomHtmlBlockProps) {
    if (block.html.trim() === '') {
        return null;
    }

    const hidden = [
        block.hideMobile === 'on' ? t('landing_editor.html_text.device.mobile') : null,
        block.hideTablet === 'on' ? t('landing_editor.html_text.device.tablet') : null,
        block.hideDesktop === 'on' ? t('landing_editor.html_text.device.desktop') : null,
    ].filter((label): label is string => label !== null);
    const isPreview = block.scope === '';

    return (
        <div
            id={block.anchor ?? undefined}
            data-hidden-on={hidden.length > 0 ? hidden.join(',') : undefined}
            className={cn(
                'landing-custom-html min-w-0',
                block.anchor !== null && 'scroll-mt-24',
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
            {isPreview ? (
                <iframe
                    title={t('landing_editor.custom_html.frame_title')}
                    sandbox=""
                    srcDoc={previewDocument(block.html, block.css)}
                    className="h-64 w-full rounded border border-border bg-white"
                />
            ) : (
                <>
                    {block.css !== '' && <style>{block.css}</style>}
                    <CustomHtml html={block.html} className={cn(block.scope, 'min-w-0')} />
                </>
            )}
        </div>
    );
}
