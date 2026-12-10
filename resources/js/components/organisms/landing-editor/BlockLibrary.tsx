import { useId, useState } from 'react';

import { WidgetIcon } from '@/components/atoms/WidgetIcon';
import {
    COLUMN_STRUCTURES,
    type ColumnStructure,
    blockTypesFor,
    CALL_BLOCK_TYPES,
    LANDING_LIMITS,
    nestableTypesFor,
    TYPE_LIMITS,
} from '@/lib/landing-blocks';
import { blockLabelKey } from '@/lib/landing-draft';
import type { DragSource } from '@/lib/landing-moves';
import { BASIC_WIDGETS, LAYOUT_WIDGETS, type WidgetCard, widgetIconFor } from '@/lib/landing-widgets';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type { LandingBlockType } from '@/types/landing';

interface BlockLibraryProps {
    /** Editor del evento o de una convocatoria: esta última suma las secciones de su plantilla (plan 033). */
    kind?: 'event' | 'call' | 'page';
    /** Con la plantilla disponible (editor de una convocatoria), ofrece aplicarla; sin ella no hay botón. */
    onApplyTemplate?: () => void;
    /** `false` al llegar al máximo de bloques de la landing. */
    canAdd: boolean;
    /** Tipos que ya llegaron a su máximo por landing: se muestran deshabilitados, con el motivo. */
    disabledTypes?: readonly LandingBlockType[];
    onAdd: (type: LandingBlockType) => void;
    /** Agrega un contenedor con esa estructura (las tarjetas de Disposición); sin él no se ofrece esa sección. */
    onAddStructure?: (structure: ColumnStructure) => void;
    /**
     * Con un hueco elegido («Agregar bloque aquí» de una columna de un contenedor), el panel ofrece solo lo que cabe en una columna y
     * avisa a cuál se agregará. `column` es el número (desde 1).
     */
    target?: { column: number } | null;
    onCancelTarget?: () => void;
    /** Empieza a arrastrar una tarjeta (un widget o una estructura) hacia el lienzo; sin él las tarjetas no se arrastran. */
    onDragStart?: (source: DragSource) => void;
    onDragEnd?: () => void;
    t: Translate;
}

/*
 * Panel «Elementos» (plan 038, F2), como el de Elementor: oscuro, con búsqueda, pestañas Widgets/Globales y tarjetas con su icono.
 * Los colores `editor-*` son la excepción acotada del plan (DA-7): solo este panel los usa.
 */
const FOCUS = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-editor-accent';
const CARD =
    'flex min-h-24 w-full flex-col items-center justify-center gap-2 rounded-md border border-editor-border bg-editor-surface p-3 text-center text-sm font-medium text-editor-text transition enabled:hover:border-editor-accent enabled:hover:bg-editor-surface-hover enabled:hover:text-editor-accent enabled:active:border-editor-accent disabled:cursor-not-allowed disabled:opacity-60';
const TAB = 'min-h-11 flex-1 border-b-2 px-3 text-sm font-semibold transition sm:min-h-9';
const SMALL_BUTTON =
    'inline-flex min-h-11 items-center justify-center rounded-md border border-editor-border bg-editor-surface px-3 text-sm font-semibold text-editor-text hover:border-editor-accent sm:min-h-9';

/** Sin tildes y en minúsculas, para que «grid» encuentre «Grid» y «categoria» encuentre «Categoría». */
function normalize(value: string): string {
    return value.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
}

interface Section {
    id: string;
    titleKey: string;
    cards: readonly WidgetCard[];
}

/**
 * Panel de elementos: Disposición (contenedores), Básico (widgets de uso común) y las secciones propias del evento o de la
 * convocatoria, cada una con tarjetas de icono. El elemento nuevo se añade tras el seleccionado (o al final). Usar en: `LandingEditor`.
 */
export function BlockLibrary({
    kind = 'event',
    onApplyTemplate,
    canAdd,
    disabledTypes = [],
    onAdd,
    onAddStructure,
    target = null,
    onCancelTarget,
    onDragStart,
    onDragEnd,
    t,
}: BlockLibraryProps) {
    const headingId = useId();
    const searchId = useId();
    const [tab, setTab] = useState<'widgets' | 'globals'>('widgets');
    const [query, setQuery] = useState('');
    const types = target === null ? blockTypesFor(kind) : nestableTypesFor(kind);
    // El editor no anida contenedores: con un hueco elegido solo se ofrecen widgets, sin la sección Disposición.
    const showLayout = onAddStructure !== undefined && target === null;
    const basicTypes = BASIC_WIDGETS.flatMap((card) => (card.type === undefined ? [] : [card.type]));
    const cardOf = (type: LandingBlockType): WidgetCard => ({
        id: type,
        icon: widgetIconFor(type),
        labelKey: blockLabelKey(type),
        type,
    });

    const sections: Section[] = [
        ...(showLayout
            ? [
                  {
                      id: 'layout',
                      titleKey: 'landing_editor.library.section.layout',
                      cards: LAYOUT_WIDGETS,
                  },
              ]
            : []),
        {
            id: 'basic',
            titleKey: 'landing_editor.library.section.basic',
            cards: BASIC_WIDGETS.filter((card) => card.type === undefined || types.includes(card.type)),
        },
        {
            id: 'event',
            titleKey: 'landing_editor.library.section.event',
            cards: types.filter((type) => type !== 'columns' && !basicTypes.includes(type) && !CALL_BLOCK_TYPES.includes(type as never)).map(cardOf),
        },
        {
            id: 'call',
            titleKey: 'landing_editor.library.section.call',
            cards: types.filter((type) => CALL_BLOCK_TYPES.includes(type as never)).map(cardOf),
        },
    ];
    const needle = normalize(query.trim());
    const visible = sections
        .map((section) => ({
            ...section,
            cards: section.cards.filter((card) => needle === '' || normalize(t(card.labelKey)).includes(needle)),
        }))
        .filter((section) => section.cards.length > 0);

    const structureOf = (card: WidgetCard): ColumnStructure | undefined =>
        card.structure === undefined
            ? undefined
            : COLUMN_STRUCTURES.find((candidate) => candidate.id === (card.structure === 'one' ? 'one' : 'three'));

    const pick = (card: WidgetCard): void => {
        const structure = structureOf(card);

        if (structure !== undefined) {
            onAddStructure?.(structure);
        } else if (card.type !== undefined) {
            onAdd(card.type);
        }
    };

    /** Lo que se arrastra al lienzo desde una tarjeta: su estructura o su tipo de bloque; `null` si la tarjeta aún no existe. */
    const dragSourceOf = (card: WidgetCard): DragSource | null => {
        const structure = structureOf(card);

        if (structure !== undefined) {
            return { kind: 'structure', structure };
        }

        return card.type === undefined ? null : { kind: 'widget', type: card.type };
    };

    return (
        <section
            aria-labelledby={headingId}
            className="@container flex flex-col gap-3 rounded-lg bg-editor-bg p-3 text-editor-text"
            data-testid="elements-panel"
        >
            <h2 id={headingId} className="font-display text-lg font-bold text-editor-text">
                {t('landing_editor.library.title')}
            </h2>
            <div className="flex flex-col gap-1">
                <label htmlFor={searchId} className="sr-only">
                    {t('landing_editor.library.search')}
                </label>
                <input
                    id={searchId}
                    type="search"
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    placeholder={t('landing_editor.library.search_placeholder')}
                    autoComplete="off"
                    className={cn(
                        'min-h-11 w-full rounded-md border border-editor-border bg-editor-surface px-3 text-base text-editor-text placeholder:text-editor-muted sm:min-h-9',
                        FOCUS,
                    )}
                />
            </div>
            <div role="group" aria-label={t('landing_editor.library.tabs')} className="flex border-b border-editor-border">
                {(['widgets', 'globals'] as const).map((option) => (
                    <button
                        key={option}
                        type="button"
                        aria-pressed={tab === option}
                        onClick={() => setTab(option)}
                        className={cn(
                            TAB,
                            FOCUS,
                            tab === option
                                ? 'border-editor-accent text-editor-accent'
                                : 'border-transparent text-editor-muted hover:text-editor-text',
                        )}
                    >
                        {t(`landing_editor.library.tab.${option}`)}
                    </button>
                ))}
            </div>
            {target !== null && (
                <div role="status" className="flex flex-col gap-2 rounded-md border border-editor-accent p-3 text-sm text-editor-text">
                    <p>
                        {t('landing_editor.library.target', {
                            column: String(target.column),
                        })}
                    </p>
                    {onCancelTarget !== undefined && (
                        <button type="button" onClick={onCancelTarget} className={cn(SMALL_BUTTON, FOCUS, 'self-start')}>
                            {t('landing_editor.library.target_cancel')}
                        </button>
                    )}
                </div>
            )}
            {tab === 'globals' ? (
                <p role="status" className="rounded-md border border-dashed border-editor-border p-4 text-sm text-editor-muted">
                    {t('landing_editor.library.globals_empty')}
                </p>
            ) : (
                <>
                    <p className="text-sm text-editor-muted">
                        {canAdd
                            ? t('landing_editor.library.hint')
                            : t('landing_editor.library.full', {
                                  max: String(LANDING_LIMITS.blocks),
                              })}
                    </p>
                    {onApplyTemplate !== undefined && target === null && (
                        <div className="flex flex-col gap-1">
                            <button type="button" onClick={onApplyTemplate} className={cn(SMALL_BUTTON, FOCUS, 'w-full')}>
                                {t('landing_editor.library.template')}
                            </button>
                            <p className="text-sm text-editor-muted">{t('landing_editor.library.template_hint')}</p>
                        </div>
                    )}
                    {visible.length === 0 && (
                        <p role="status" className="text-sm text-editor-muted">
                            {t('landing_editor.library.no_results')}
                        </p>
                    )}
                    {visible.map((section) => (
                        <section key={section.id} aria-label={t(section.titleKey)} className="flex flex-col gap-2">
                            <h3 className="text-sm font-semibold uppercase tracking-wide text-editor-muted">{t(section.titleKey)}</h3>
                            <ul className="grid grid-cols-2 gap-2">
                                {section.cards.map((card) => {
                                    const isSoon = card.type === undefined && card.structure === undefined;
                                    const atLimit = card.type !== undefined && disabledTypes.includes(card.type);
                                    const description =
                                        card.type === undefined
                                            ? null
                                            : atLimit
                                              ? t('landing_editor.library.type_full', {
                                                    max: String(TYPE_LIMITS[card.type] ?? LANDING_LIMITS.blocks),
                                                })
                                              : t(`landing_editor.library.description.${card.type}`);

                                    const canDrag = onDragStart !== undefined && !isSoon && canAdd && !atLimit;

                                    return (
                                        <li
                                            key={card.id}
                                            draggable={canDrag}
                                            onDragStart={(event) => {
                                                const source = dragSourceOf(card);

                                                if (!canDrag || source === null) {
                                                    return;
                                                }

                                                event.dataTransfer.effectAllowed = 'copyMove';
                                                // Firefox solo inicia el arrastre si hay datos.
                                                event.dataTransfer.setData('text/plain', card.id);
                                                onDragStart(source);
                                            }}
                                            onDragEnd={() => onDragEnd?.()}
                                        >
                                            <button
                                                type="button"
                                                disabled={isSoon || !canAdd || atLimit}
                                                onClick={() => pick(card)}
                                                data-testid={`widget-${card.id}`}
                                                className={cn(CARD, FOCUS)}
                                            >
                                                <WidgetIcon name={card.icon} className="size-7" />
                                                <span>{t(card.labelKey)}</span>
                                                {isSoon && (
                                                    <span className="text-xs font-normal text-editor-muted">{t('landing_editor.library.soon')}</span>
                                                )}
                                                {description !== null && <span className="sr-only">{description}</span>}
                                            </button>
                                        </li>
                                    );
                                })}
                            </ul>
                        </section>
                    ))}
                </>
            )}
        </section>
    );
}
