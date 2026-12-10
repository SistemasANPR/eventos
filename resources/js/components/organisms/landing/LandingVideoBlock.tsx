import { WidgetFrame } from '@/components/atoms/WidgetFrame';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type { PublicVideoBlock, VideoRatio, VideoWidth } from '@/types/landing';

interface LandingVideoBlockProps {
    block: PublicVideoBlock;
    t: Translate;
}

/* Tablas cerradas (plan 038, F5): proporción y ancho de listas fijas; cadenas completas para Tailwind. */
const RATIO: Record<VideoRatio, string> = {
    '16-9': 'aspect-video',
    '4-3': 'aspect-[4/3]',
    '1-1': 'aspect-square',
};
const WIDTH: Record<VideoWidth, string> = {
    full: 'w-full',
    wide: 'mx-auto w-full max-w-4xl',
    narrow: 'mx-auto w-full max-w-2xl',
};

/** Permisos mínimos del marco: reproducir en pantalla completa, sin cámara, micrófono ni ubicación. */
const FRAME_ALLOW = 'encrypted-media; picture-in-picture; fullscreen';
const FRAME_SANDBOX = 'allow-scripts allow-same-origin allow-presentation allow-popups allow-popups-to-escape-sandbox';

/**
 * Video de YouTube o Vimeo (plan 038, F5, DA-11): el marco sale de `embedUrl`, que arma el servidor siempre en modo sin cookies; el
 * texto que escribió el organizador nunca llega al `src`. Carga diferida, título accesible (o uno genérico), `sandbox` y un enlace de
 * respaldo bajo el video. Sin una dirección reconocida (solo en la vista previa del editor) muestra un aviso en lugar del marco.
 * Usar en: `LandingRenderer`.
 */
export function LandingVideoBlock({ block, t }: LandingVideoBlockProps) {
    const provider = block.provider === 'vimeo' ? 'Vimeo' : 'YouTube';
    const hasVideo = block.embedUrl !== '';

    return (
        <WidgetFrame
            marginTop={block.marginTop}
            marginBottom={block.marginBottom}
            hideMobile={block.hideMobile}
            hideTablet={block.hideTablet}
            hideDesktop={block.hideDesktop}
            t={t}
        >
            <div className={WIDTH[block.width]}>
                {hasVideo ? (
                    <>
                        <div className={cn('overflow-hidden rounded-lg bg-bg', RATIO[block.ratio])}>
                            <iframe
                                src={block.embedUrl}
                                title={block.title ?? t('landing.video_title', { provider })}
                                loading="lazy"
                                allow={FRAME_ALLOW}
                                sandbox={FRAME_SANDBOX}
                                referrerPolicy="strict-origin-when-cross-origin"
                                allowFullScreen
                                className="size-full border-0"
                            />
                        </div>
                        <p className="mt-2 text-sm text-text-muted">
                            <a href={block.watchUrl} target="_blank" rel="noopener noreferrer" className="underline">
                                {t('landing.video_open', { provider })}
                            </a>{' '}
                            {t('landing.opens_new_tab')}
                        </p>
                    </>
                ) : (
                    <p
                        role="status"
                        className={cn(
                            'flex items-center justify-center rounded-lg border border-dashed border-border p-6 text-center text-sm text-text-muted',
                            RATIO[block.ratio],
                        )}
                    >
                        {t('landing_editor.video.empty')}
                    </p>
                )}
            </div>
        </WidgetFrame>
    );
}
