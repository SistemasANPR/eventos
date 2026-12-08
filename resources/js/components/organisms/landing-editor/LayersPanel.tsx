import { type FormEvent, useEffect, useId, useRef, useState } from 'react';

import { WidgetIcon } from '@/components/atoms/WidgetIcon';
import { FOCUS_RING, HEADING_LG, PILL_LINK_ACTIVE } from '@/lib/classes';
import { localizedText, structureRows } from '@/lib/landing-structure';
import { widgetIconFor } from '@/lib/landing-widgets';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type { LandingBlockDraft } from '@/types/landing';

interface LayersPanelProps {
    blocks: LandingBlockDraft[];
    selectedId: string | null;
    /** Idioma de la vista y base: de ahí salen los nombres de las secciones. */
    locale: string;
    defaultLocale: string;
    onSelect: (blockId: string) => void;
    /** Cambia el nombre de una sección (en el idioma de la vista). */
    onRename: (blockId: string, name: string) => void;
    t: Translate;
}

const ROW = 'flex min-h-11 w-full items-center gap-2 rounded-md border px-2 text-left text-sm font-medium sm:min-h-9';

/**
 * Navegador de estructura: la landing como Sección → Columna → Widget, con nombres descriptivos («Sección: Portada», «Columna
 * izquierda», «Imagen»), sin capas técnicas. Elegir una sección o un widget lo selecciona en el lienzo (y el seleccionado en el lienzo
 * se resalta aquí). Las secciones propias (contenedores) se pueden renombrar con el lápiz.
 * Usar en: `LandingEditor`, pestaña «Estructura» del panel lateral.
 */
export function LayersPanel({ blocks, selectedId, locale, defaultLocale, onSelect, onRename, t }: LayersPanelProps) {
    const headingId = useId();
    const rows = structureRows(blocks, t, locale, defaultLocale);
    const [renamingId, setRenamingId] = useState<string | null>(null);
    const [draftName, setDraftName] = useState('');
    const renameInput = useRef<HTMLInputElement>(null);

    // Al abrir el campo para renombrar, el foco va a él.
    useEffect(() => {
        if (renamingId !== null) {
            renameInput.current?.focus();
        }
    }, [renamingId]);

    const startRename = (blockId: string, current: string): void => {
        setRenamingId(blockId);
        setDraftName(current);
    };

    const submitRename = (event: FormEvent<HTMLFormElement>, blockId: string): void => {
        event.preventDefault();
        onRename(blockId, draftName);
        setRenamingId(null);
    };

    return (
        <section aria-labelledby={headingId} className="flex flex-col gap-3">
            <h2 id={headingId} className={HEADING_LG}>
                {t('landing_editor.layers.title')}
            </h2>
            <p className="text-sm text-text-muted">{t('landing_editor.layers.hint')}</p>
            {rows.length === 0 ? (
                <p className="text-sm text-text-muted">{t('landing_editor.layers.empty')}</p>
            ) : (
                <ul className="flex flex-col gap-1">
                    {rows.map((row) => {
                        const indent = { paddingInlineStart: `${row.depth * 1}rem` };

                        if (row.kind === 'column') {
                            return (
                                <li key={row.id} style={indent} data-testid={`structure-column-${row.id}`}>
                                    <span className="block px-2 py-1 text-xs font-semibold uppercase tracking-wide text-text-muted">{row.label}</span>
                                </li>
                            );
                        }

                        const isSelected = row.id === selectedId;
                        const isRenaming = row.kind === 'section' && renamingId === row.id;
                        const customName =
                            row.kind === 'section' && row.block.type === 'columns' ? localizedText(row.block.name, locale, defaultLocale) : '';

                        return (
                            <li key={row.id} style={indent} className="flex items-center gap-1">
                                {isRenaming ? (
                                    <form onSubmit={(event) => submitRename(event, row.id)} className="flex min-w-0 flex-1 items-center gap-1">
                                        <label htmlFor={`rename-${row.id}`} className="sr-only">
                                            {t('landing_editor.structure.rename_label')}
                                        </label>
                                        <input
                                            id={`rename-${row.id}`}
                                            ref={renameInput}
                                            value={draftName}
                                            maxLength={60}
                                            onChange={(event) => setDraftName(event.target.value)}
                                            onKeyDown={(event) => {
                                                if (event.key === 'Escape') {
                                                    event.preventDefault();
                                                    setRenamingId(null);
                                                }
                                            }}
                                            data-testid={`rename-input-${row.id}`}
                                            className={cn(
                                                'min-h-11 min-w-0 flex-1 rounded-md border border-border-input bg-surface px-2 text-sm sm:min-h-9',
                                                FOCUS_RING,
                                            )}
                                        />
                                        <button
                                            type="submit"
                                            data-testid={`rename-save-${row.id}`}
                                            className={cn(ROW, 'w-auto justify-center border-primary', PILL_LINK_ACTIVE, FOCUS_RING)}
                                        >
                                            {t('landing_editor.structure.rename_save')}
                                        </button>
                                    </form>
                                ) : (
                                    <>
                                        <button
                                            type="button"
                                            aria-current={isSelected ? 'true' : undefined}
                                            onClick={() => onSelect(row.id)}
                                            data-testid={`layer-${row.id}`}
                                            className={cn(
                                                ROW,
                                                isSelected
                                                    ? 'border-primary bg-bg text-primary'
                                                    : 'border-border bg-surface text-text hover:border-primary',
                                                FOCUS_RING,
                                            )}
                                        >
                                            <WidgetIcon name={widgetIconFor(row.block.type)} className="size-5" />
                                            <span>{row.label}</span>
                                        </button>
                                        {row.kind === 'section' && row.isRenamable && (
                                            <button
                                                type="button"
                                                onClick={() => startRename(row.id, customName)}
                                                data-testid={`rename-${row.id}`}
                                                className={cn(
                                                    'inline-flex size-11 shrink-0 items-center justify-center rounded-md border border-border bg-surface text-text-muted hover:border-primary hover:text-primary sm:size-9',
                                                    FOCUS_RING,
                                                )}
                                            >
                                                <WidgetIcon name="pencil" className="size-4" />
                                                <span className="sr-only">
                                                    {t('landing_editor.structure.rename', {
                                                        name: row.label,
                                                    })}
                                                </span>
                                            </button>
                                        )}
                                    </>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
        </section>
    );
}
