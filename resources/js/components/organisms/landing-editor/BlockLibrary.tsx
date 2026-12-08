import { useId } from 'react';

import { BUTTON_SECONDARY, FOCUS_RING, HEADING_LG } from '@/lib/classes';
import { blockTypesFor, LANDING_LIMITS, nestableTypesFor, TYPE_LIMITS } from '@/lib/landing-blocks';
import { blockLabelKey } from '@/lib/landing-draft';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type { LandingBlockType } from '@/types/landing';

interface BlockLibraryProps {
    /** Editor del evento o de una convocatoria: esta última suma las secciones de su plantilla (plan 033). */
    kind?: 'event' | 'call';
    /** Con la plantilla disponible (editor de una convocatoria), ofrece aplicarla; sin ella no hay botón. */
    onApplyTemplate?: () => void;
    /** `false` al llegar al máximo de bloques de la landing. */
    canAdd: boolean;
    /** Tipos que ya llegaron a su máximo por landing: se muestran deshabilitados, con el motivo. */
    disabledTypes?: readonly LandingBlockType[];
    onAdd: (type: LandingBlockType) => void;
    /**
     * Con un hueco elegido («Agregar bloque aquí» de una columna de «Dos columnas»), la biblioteca ofrece solo lo que cabe en una
     * columna y avisa a cuál se agregará. `column` es el número (desde 1).
     */
    target?: { column: number; canNestContainer: boolean } | null;
    onCancelTarget?: () => void;
    t: Translate;
}

/**
 * Tarjeta de un tipo de bloque: rectángulo de radio moderado con el título y su descripción apilados a la izquierda. No usa
 * `BUTTON_SECONDARY`: su radio completo y su centrado la deformaban en píldora.
 */
const LIBRARY_CARD =
    'flex h-full min-h-20 w-full flex-col items-start gap-1 rounded-lg border-2 border-border bg-surface p-3 text-left transition hover:border-primary hover:bg-bg disabled:cursor-not-allowed disabled:opacity-60';

/**
 * Biblioteca de bloques: un botón por tipo de la lista blanca, con su descripción. El bloque nuevo
 * se añade tras el seleccionado (o al final). Usar en: `LandingEditor`.
 */
export function BlockLibrary({
    kind = 'event',
    onApplyTemplate,
    canAdd,
    disabledTypes = [],
    onAdd,
    target = null,
    onCancelTarget,
    t,
}: BlockLibraryProps) {
    const headingId = useId();
    const types = target === null ? blockTypesFor(kind) : nestableTypesFor(kind, target.canNestContainer);

    return (
        <section aria-labelledby={headingId} className="@container flex flex-col gap-3">
            <h2 id={headingId} className={HEADING_LG}>
                {t('landing_editor.library.title')}
            </h2>
            {target !== null && (
                <div role="status" className="flex flex-col gap-2 rounded-md border border-primary bg-bg p-3 text-sm text-text">
                    <p>{t('landing_editor.library.target', { column: String(target.column) })}</p>
                    {onCancelTarget !== undefined && (
                        <button
                            type="button"
                            onClick={onCancelTarget}
                            className={cn(BUTTON_SECONDARY, FOCUS_RING, 'self-start px-3 text-sm')}
                        >
                            {t('landing_editor.library.target_cancel')}
                        </button>
                    )}
                </div>
            )}
            <p className="text-sm text-text-muted">
                {canAdd
                    ? t('landing_editor.library.hint')
                    : t('landing_editor.library.full', {
                          max: String(LANDING_LIMITS.blocks),
                      })}
            </p>
            {onApplyTemplate !== undefined && target === null && (
                <div className="flex flex-col gap-1">
                    <button type="button" onClick={onApplyTemplate} className={cn(BUTTON_SECONDARY, FOCUS_RING, 'w-full px-3 text-sm')}>
                        {t('landing_editor.library.template')}
                    </button>
                    <p className="text-sm text-text-muted">{t('landing_editor.library.template_hint')}</p>
                </div>
            )}
            <ul className="grid grid-cols-1 gap-3 @md:grid-cols-2">
                {types.map((type) => {
                    const atLimit = disabledTypes.includes(type);

                    return (
                        <li key={type}>
                            <button
                                type="button"
                                disabled={!canAdd || atLimit}
                                onClick={() => onAdd(type)}
                                className={cn(LIBRARY_CARD, FOCUS_RING)}
                            >
                                <span className="text-base font-semibold text-primary">{t(blockLabelKey(type))}</span>
                                <span className="text-sm leading-snug text-text-muted">
                                    {atLimit
                                        ? t('landing_editor.library.type_full', { max: String(TYPE_LIMITS[type] ?? LANDING_LIMITS.blocks) })
                                        : t(`landing_editor.library.description.${type}`)}
                                </span>
                            </button>
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}
