import { WidgetFrame } from '@/components/atoms/WidgetFrame';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type { MapHeight, PublicMapBlock } from '@/types/landing';

interface LandingMapBlockProps {
    block: PublicMapBlock;
    t: Translate;
}

/* Alturas de lista cerrada (plan 038, F5); cadenas completas para Tailwind. */
const HEIGHT: Record<MapHeight, string> = { sm: 'h-64', md: 'h-80', lg: 'h-96' };

/** Permisos mínimos del marco: ningún sensor ni cámara; solo el mapa. */
const FRAME_SANDBOX = 'allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox';

/**
 * Mapa de Google Maps (plan 038, F5, DA-3). Con la clave configurada el servidor entrega `embedUrl` (la Maps Embed API) y se dibuja el
 * marco; sin ella solo hay el enlace «Ver en Google Maps», que no necesita clave. En el editor el lienzo muestra siempre el enlace y un
 * aviso: la clave nunca llega al navegador del panel. Usar en: `LandingRenderer`.
 */
export function LandingMapBlock({ block, t }: LandingMapBlockProps) {
    const title = block.title ?? t('landing.map_title');

    return (
        <WidgetFrame
            marginTop={block.marginTop}
            marginBottom={block.marginBottom}
            hideMobile={block.hideMobile}
            hideTablet={block.hideTablet}
            hideDesktop={block.hideDesktop}
            t={t}
        >
            {block.mode === 'embed' && block.embedUrl !== null && (
                <div className={cn('w-full overflow-hidden rounded-lg border border-border bg-bg', HEIGHT[block.height])}>
                    <iframe
                        src={block.embedUrl}
                        title={title}
                        loading="lazy"
                        sandbox={FRAME_SANDBOX}
                        referrerPolicy="no-referrer-when-downgrade"
                        allowFullScreen
                        className="size-full border-0"
                    />
                </div>
            )}
            <p className="mt-2 flex flex-wrap items-center gap-x-2 text-sm text-text-muted">
                {block.mode === 'link' && <span className="font-medium text-text">{block.query}</span>}
                <a href={block.linkUrl} target="_blank" rel="noopener noreferrer" className="underline">
                    {t('landing.map_open')}
                </a>
                <span>{t('landing.opens_new_tab')}</span>
            </p>
            {block.editorNote === 'ready' && (
                <p role="status" className="mt-1 text-sm text-text-muted">
                    {t('landing_editor.map.note_ready')}
                </p>
            )}
            {block.editorNote === 'missing_key' && (
                <p role="status" className="mt-1 text-sm font-medium text-warning">
                    {t('landing_editor.map.note_missing_key')}
                </p>
            )}
        </WidgetFrame>
    );
}
