import { useEffect, useId, useRef, useState } from 'react';

import { BUTTON_SECONDARY, FOCUS_RING, HEADING_LG } from '@/lib/classes';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type { LandingVersionListResult, LandingVersionSummary } from '@/types/landing';

interface HistoryPanelProps {
    /** Pide la lista de versiones al servidor. */
    onLoad: () => Promise<LandingVersionListResult>;
    /** El organizador pide restaurar una versión (el editor pide la confirmación). */
    onRestore: (version: LandingVersionSummary) => void;
    /** Cambia con cada guardado o publicación, para volver a leer la lista. */
    refreshKey: number;
    /** Idioma de la vista, para dar formato a las fechas. */
    locale: string;
    isBusy: boolean;
    t: Translate;
}

type Load = { kind: 'loading' } | { kind: 'error' } | { kind: 'ready'; versions: LandingVersionSummary[] };

/**
 * Historial de versiones de la landing (plan 038, F5, DA-13): las últimas versiones con su tipo (publicada, borrador guardado o previa
 * a una restauración), la fecha y quién la guardó. «Restaurar» deja el borrador igual a esa versión; lo publicado no cambia hasta que el
 * organizador publique. Muestra los estados de carga, vacío y error. Usar en: `LandingEditor`.
 */
export function HistoryPanel({ onLoad, onRestore, refreshKey, locale, isBusy, t }: HistoryPanelProps) {
    const headingId = useId();
    const [load, setLoad] = useState<Load>({ kind: 'loading' });
    // `onLoad` cambia en cada render del editor: se guarda en una referencia y solo `refreshKey` pide volver a leer.
    const loader = useRef(onLoad);

    useEffect(() => {
        loader.current = onLoad;
    });

    useEffect(() => {
        let isCurrent = true;

        loader
            .current()
            .then((result) => {
                if (isCurrent) {
                    setLoad({ kind: 'ready', versions: result.versions });
                }
            })
            .catch(() => {
                if (isCurrent) {
                    setLoad({ kind: 'error' });
                }
            });

        return () => {
            isCurrent = false;
        };
    }, [refreshKey]);

    const formatDate = (iso: string | null): string =>
        iso === null ? '' : new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso));

    return (
        <section aria-labelledby={headingId} className="flex flex-col gap-3">
            <h2 id={headingId} className={HEADING_LG}>
                {t('landing_editor.history.title')}
            </h2>
            <p className="text-sm text-text-muted">{t('landing_editor.history.hint')}</p>
            {load.kind === 'loading' && (
                <p role="status" className="text-sm text-text-muted">
                    {t('landing_editor.history.loading')}
                </p>
            )}
            {load.kind === 'error' && (
                <p role="alert" className="text-sm font-medium text-error">
                    {t('landing_editor.history.error')}
                </p>
            )}
            {load.kind === 'ready' && load.versions.length === 0 && (
                <p className="text-sm text-text-muted">{t('landing_editor.history.empty')}</p>
            )}
            {load.kind === 'ready' && load.versions.length > 0 && (
                <ul className="flex flex-col gap-2" data-testid="history-list">
                    {load.versions.map((version) => (
                        <li key={version.id} className="flex flex-col gap-2 rounded-md border border-border p-3">
                            <p className="text-sm font-semibold text-text">{t(`landing_editor.history.kind.${version.kind}`)}</p>
                            <p className="text-sm text-text-muted">
                                {formatDate(version.createdAt)}
                                {version.author !== null && ` · ${version.author}`}
                            </p>
                            <p className="text-sm text-text-muted">
                                {t('landing_editor.history.blocks', { count: String(version.blockCount) })}
                            </p>
                            <button
                                type="button"
                                disabled={isBusy}
                                onClick={() => onRestore(version)}
                                data-testid={`history-restore-${version.id}`}
                                className={cn(BUTTON_SECONDARY, FOCUS_RING, 'self-start px-3 text-sm')}
                            >
                                {t('landing_editor.history.restore')}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
