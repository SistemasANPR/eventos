import { useEffect, useMemo, useRef, type KeyboardEvent, type ReactNode } from 'react';

import { ViewportFrame, type Viewport } from '@/components/molecules/ViewportFrame';
import { buildLandingView, navForBlocks } from '@/components/organisms/call-landing/landing-view';
import { Footer, TopBar } from '@/components/organisms/call-landing/LandingParts';
import { AddContainerControl, ContainerSlot } from '@/components/organisms/landing-editor/ContainerControls';
import { LandingRenderer, renderNestedBlock } from '@/components/organisms/LandingRenderer';
import { columnsGridClass, COLUMN_STACK_CLASS } from '@/components/organisms/landing/LandingColumnsBlock';
import { buildLandingContent } from '@/lib/call-landing-content';
import { BUTTON_SECONDARY, FOCUS_RING } from '@/lib/classes';
import { canAddToColumn, canNestContainer, chromeBounds, type ColumnStructure, isChromeBlock, LANDING_LIMITS } from '@/lib/landing-blocks';
import { blockLabelKey, resolveDraftBlock } from '@/lib/landing-draft';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type { DraftColumnsBlock, LandingBlockDraft, LandingBlockType, LandingPreviewData, PublicColumnsBlock, PublicLandingBlock } from '@/types/landing';

/** Pide llevar el foco a un bloque; `nonce` distingue dos peticiones seguidas al mismo bloque. */
export interface FocusRequest {
    blockId: string;
    nonce: number;
}

interface EditorCanvasProps {
    blocks: LandingBlockDraft[];
    selectedId: string | null;
    /** Idioma con que se dibuja el lienzo (el de la pestaña activa), con respaldo al base. */
    locale: string;
    defaultLocale: string;
    preview: LandingPreviewData;
    viewport: Viewport;
    focusRequest: FocusRequest | null;
    canDuplicate: boolean;
    onSelect: (blockId: string) => void;
    onMove: (blockId: string, direction: -1 | 1) => void;
    onDuplicate: (blockId: string) => void;
    onRemove: (blockId: string) => void;
    /** «Agregar» de una columna del contenedor: abre el panel de widgets para agregar a ese hueco. */
    onAddToColumn: (columnsId: string, column: number) => void;
    /** Agrega un contenedor de una columna dentro de la columna de otro (el botón de contenedor del hueco vacío). */
    onNestContainer: (columnsId: string, column: number) => void;
    /** Agrega un widget directo a una columna vacía (el botón redondo «Botón» del hueco). */
    onAddWidget: (columnsId: string, column: number, type: LandingBlockType) => void;
    /** Agrega un contenedor con esa estructura tras la sección `afterIndex` (en el nivel superior). */
    onAddContainer: (structure: ColumnStructure, afterIndex: number) => void;
    t: Translate;
}

const ACTION_BUTTON = 'min-h-11 px-3 text-sm sm:min-h-9';

/**
 * Lienzo del editor: la landing tal como la verá el visitante (el mismo `LandingRenderer`) con cada
 * bloque envuelto para seleccionarlo con clic o Enter, con contorno visible. El bloque
 * seleccionado muestra su barra de acciones (subir, bajar, duplicar, quitar). Con el bloque
 * enfocado: Alt + flecha arriba o abajo lo mueve, D lo duplica y Suprimir lo quita.
 * Usar en: `LandingEditor`.
 */
export function EditorCanvas({
    blocks,
    selectedId,
    locale,
    defaultLocale,
    preview,
    viewport,
    focusRequest,
    canDuplicate,
    onSelect,
    onMove,
    onDuplicate,
    onRemove,
    onAddToColumn,
    onNestContainer,
    onAddWidget,
    onAddContainer,
    t,
}: EditorCanvasProps) {
    const elements = useRef(new Map<string, HTMLElement>());

    const resolved = useMemo(
        () => blocks.map((block) => resolveDraftBlock(block, locale, defaultLocale, preview)),
        [blocks, locale, defaultLocale, preview],
    );
    // En el editor de una convocatoria, el lienzo dibuja con el diseño de su landing y, donde el bloque está vacío, con la
    // misma página automática que ve el público (sus textos propios y sus datos reales).
    const call = useMemo(() => {
        const live = preview.call;

        return live === undefined
            ? undefined
            : {
                  call: live.call,
                  submitUrl: null,
                  content: buildLandingContent({
                      call: live.call,
                      event: { name: preview.event.name, logoUrl: live.logoUrl },
                      slugs: live.slugs,
                      data: live.data,
                  }),
              };
    }, [preview.call, preview.event.name]);
    // La barra de arriba de la landing de una convocatoria: su menú sigue a las secciones que se van agregando.
    const topBar = useMemo(() => {
        if (call === undefined || preview.call === undefined) {
            return null;
        }

        return (
            <div className="cl" inert>
                <TopBar
                    view={buildLandingView(call.call, call.content, null)}
                    header={preview.call.header}
                    organizationName={preview.call.organizationName}
                    nav={navForBlocks(blocks)}
                />
            </div>
        );
    }, [call, preview.call, blocks]);

    // El pie de la landing de una convocatoria es el del evento: solo se ve (se edita en el evento).
    const footer = useMemo(() => {
        if (call === undefined || preview.call === undefined) {
            return null;
        }

        return (
            <div className="cl" inert>
                <Footer links={[]} chrome={preview.call.footer} />
            </div>
        );
    }, [call, preview.call]);

    useEffect(() => {
        if (focusRequest !== null) {
            elements.current.get(focusRequest.blockId)?.focus();
        }
    }, [focusRequest]);

    const handleKeyDown = (event: KeyboardEvent<HTMLElement>, blockId: string): void => {
        // Solo las teclas pulsadas sobre el propio bloque: dentro de la barra de acciones mandan sus botones.
        if (event.target !== event.currentTarget) {
            return;
        }

        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            onSelect(blockId);
        } else if (blocks.some((block) => block.id === blockId && isChromeBlock(block))) {
            // El encabezado y el pie son fijos: no se mueven, duplican ni quitan.
            return;
        } else if (event.altKey && (event.key === 'ArrowUp' || event.key === 'ArrowDown')) {
            event.preventDefault();
            onMove(blockId, event.key === 'ArrowUp' ? -1 : 1);
        } else if (event.key === 'd' || event.key === 'D') {
            event.preventDefault();
            if (canDuplicate) {
                onDuplicate(blockId);
            }
        } else if (event.key === 'Delete' || event.key === 'Backspace') {
            event.preventDefault();
            onRemove(blockId);
        }
    };

    const register = (blockId: string) => (element: HTMLElement | null) => {
        if (element === null) {
            elements.current.delete(blockId);
        } else {
            elements.current.set(blockId, element);
        }
    };

    /** Barra de acciones del bloque seleccionado (subir, bajar, duplicar, quitar); las mismas arriba y dentro de una columna. */
    const renderToolbar = (blockId: string, name: string, isFirst: boolean, isLast: boolean, isDuplicable: boolean): ReactNode => (
        <div className="flex flex-wrap items-center gap-2 rounded-md bg-primary p-2 text-primary-contrast">
            <span className="px-2 text-sm font-semibold">{name}</span>
            <div role="toolbar" aria-label={t('landing_editor.canvas.actions', { block: name })} className="flex flex-wrap gap-2">
                <ActionButton label={t('landing_editor.action.move_up')} isDisabled={isFirst} onClick={() => onMove(blockId, -1)} />
                <ActionButton label={t('landing_editor.action.move_down')} isDisabled={isLast} onClick={() => onMove(blockId, 1)} />
                <ActionButton
                    label={t('landing_editor.action.duplicate')}
                    isDisabled={!isDuplicable}
                    onClick={() => onDuplicate(blockId)}
                />
                <ActionButton label={t('landing_editor.action.remove')} onClick={() => onRemove(blockId)} />
            </div>
        </div>
    );

    /**
     * Un bloque de columna: seleccionable con clic o Enter, con su barra de acciones cuando está seleccionado. Si es otro contenedor
     * (plan 038, F1) se dibuja con el mismo `renderContainer`, a cualquier profundidad. `path` es su lugar: el índice de nivel
     * superior seguido de columna y posición por cada nivel (`1-0-2`), que da los `data-testid`.
     */
    const renderNested = (
        child: PublicLandingBlock,
        draft: LandingBlockDraft,
        path: string,
        column: number,
        position: number,
        total: number,
        columnsId: string,
    ): ReactNode => {
        const canDuplicateHere = canDuplicate && canAddToColumn(blocks, columnsId, column);
        const name = t(blockLabelKey(draft.type));

        if (draft.type === 'columns' && child.type === 'columns') {
            const label = t('landing_editor.canvas.nested_label', {
                block: name,
                position: String(position + 1),
                total: String(total),
                column: String(column + 1),
            });

            return renderContainer(child, draft, path, position, total, label, canDuplicateHere);
        }

        const isSelected = child.id === selectedId;

        return (
            <div key={child.id} className="flex flex-col gap-2">
                {isSelected && renderToolbar(child.id, name, position === 0, position === total - 1, canDuplicateHere)}
                <div
                    ref={register(child.id)}
                    role="button"
                    tabIndex={0}
                    aria-label={t('landing_editor.canvas.nested_label', {
                        block: name,
                        position: String(position + 1),
                        total: String(total),
                        column: String(column + 1),
                    })}
                    aria-current={isSelected ? 'true' : undefined}
                    aria-keyshortcuts="Alt+ArrowUp Alt+ArrowDown D Delete"
                    data-testid={`canvas-block-${path}`}
                    onClick={() => onSelect(child.id)}
                    onKeyDown={(event) => handleKeyDown(event, child.id)}
                    className={cn(
                        'cursor-pointer rounded-lg outline-2 outline-offset-4',
                        FOCUS_RING,
                        isSelected ? 'outline-primary' : 'outline-transparent hover:outline-border-input',
                    )}
                >
                    <div inert>{renderNestedBlock(child, locale, t, call)}</div>
                </div>
            </div>
        );
    };

    /**
     * Un contenedor en el lienzo (de nivel superior o dentro de la columna de otro): la misma rejilla que la página pública, pero cada
     * columna es un hueco con sus bloques seleccionables. Una columna sin bloques es el hueco punteado con botones redondos
     * (agregar un widget o un contenedor); con bloques, un «Agregar bloque aquí». El contenido NO va dentro de un `inert` global: hay
     * botones en las columnas. Con el bloque enfocado valen las mismas teclas que en los demás.
     */
    const renderContainer = (
        block: PublicColumnsBlock,
        draft: DraftColumnsBlock,
        path: string,
        position: number,
        total: number,
        label: string,
        canDuplicateHere: boolean,
    ): ReactNode => {
        const isSelected = block.id === selectedId;
        const name = t(blockLabelKey('columns'));
        const canNest = canNestContainer(blocks, draft.id);

        return (
            <div key={block.id} className="flex flex-col gap-2">
                {isSelected && renderToolbar(block.id, name, position === 0, position === total - 1, canDuplicateHere)}
                <div
                    role="group"
                    aria-label={label}
                    className={cn(
                        'flex flex-col gap-2 rounded-lg outline-2 outline-offset-4',
                        isSelected ? 'outline-primary' : 'outline-transparent',
                    )}
                >
                    <button
                        ref={register(block.id)}
                        type="button"
                        aria-current={isSelected ? 'true' : undefined}
                        aria-keyshortcuts="Alt+ArrowUp Alt+ArrowDown D Delete"
                        data-testid={`canvas-block-${path}`}
                        onClick={() => onSelect(block.id)}
                        onKeyDown={(event) => handleKeyDown(event, block.id)}
                        className={cn(
                            'self-start rounded-md border border-border-input bg-surface px-3 py-1 text-sm font-semibold text-text hover:border-primary',
                            FOCUS_RING,
                        )}
                    >
                        {name}
                    </button>
                    <div className={columnsGridClass(block)}>
                        {block.columns.map((column, side) => {
                            const draftColumn = draft.columns[side];
                            const children = draftColumn?.blocks ?? [];
                            const isFull = children.length >= LANDING_LIMITS.columnBlocks;
                            const canAddHere = canAddToColumn(blocks, draft.id, side);
                            const number = String(side + 1);

                            return (
                                <div
                                    key={draftColumn?.id ?? side}
                                    role="group"
                                    aria-label={t('landing_editor.canvas.column_label', { number })}
                                    data-testid={`canvas-column-${path}-${side}`}
                                    className={cn(COLUMN_STACK_CLASS, 'rounded-md border border-dashed border-border-input p-2')}
                                >
                                    {column.blocks.map((child, k) => {
                                        const childDraft = children[k];

                                        return childDraft === undefined
                                            ? null
                                            : renderNested(child, childDraft, `${path}-${side}-${k}`, side, k, children.length, draft.id);
                                    })}
                                    {children.length === 0 ? (
                                        <ContainerSlot
                                            testId={`column-slot-${path}-${side}`}
                                            hint={t('landing_editor.canvas.slot_hint')}
                                            actions={[
                                                {
                                                    key: 'widget',
                                                    label: `${t('landing_editor.canvas.column_add')} ${t('landing_editor.field.column', { number })}`,
                                                    icon: 'plus',
                                                    isDisabled: !canAddHere,
                                                    testId: `column-add-${path}-${side}`,
                                                    onClick: () => onAddToColumn(draft.id, side),
                                                },
                                                {
                                                    key: 'button',
                                                    label: t('landing_editor.container.quick_button'),
                                                    icon: 'button',
                                                    isDisabled: !canAddHere,
                                                    testId: `column-button-${path}-${side}`,
                                                    onClick: () => onAddWidget(draft.id, side, 'button'),
                                                },
                                                {
                                                    key: 'container',
                                                    label: t('landing_editor.container.nest'),
                                                    icon: 'container',
                                                    isDisabled: !canAddHere || !canNest,
                                                    testId: `column-nest-${path}-${side}`,
                                                    onClick: () => onNestContainer(draft.id, side),
                                                },
                                            ]}
                                        />
                                    ) : (
                                        <button
                                            type="button"
                                            disabled={!canAddHere}
                                            data-testid={`column-add-${path}-${side}`}
                                            onClick={() => onAddToColumn(draft.id, side)}
                                            className={cn(
                                                'flex w-full flex-col items-center justify-center gap-1 rounded-md border-2 border-dashed border-border-input bg-surface/50 p-3 text-sm font-medium text-text-muted transition hover:border-primary hover:text-primary disabled:cursor-not-allowed disabled:opacity-60',
                                                FOCUS_RING,
                                            )}
                                        >
                                            <span>{isFull ? t('landing_editor.canvas.column_full') : t('landing_editor.canvas.column_add')}</span>
                                            <span className="sr-only"> {t('landing_editor.field.column', { number })}</span>
                                        </button>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                </div>
            </div>
        );
    };

    // La última posición editable: antes del pie fijo, que siempre queda abajo.
    const lastEditable = blocks.length - 1 - chromeBounds(blocks).bottom;

    /** Tras cada sección, el control para agregar un contenedor (línea fina; bajo la última, el área punteada). */
    const withInsert = (node: ReactNode, index: number, draft: LandingBlockDraft): ReactNode => (
        <>
            {node}
            {draft.type !== 'site_footer' && (
                <AddContainerControl
                    variant={index === lastEditable ? 'zone' : 'bar'}
                    isDisabled={!canDuplicate}
                    onAdd={(structure) => onAddContainer(structure, index)}
                    t={t}
                />
            )}
        </>
    );


    const wrapBlock = (block: PublicLandingBlock, index: number, content: ReactNode): ReactNode => {
        const draft = blocks[index];

        if (draft === undefined) {
            return content;
        }

        if (draft.type === 'columns' && block.type === 'columns') {
            const label = t('landing_editor.canvas.block_label', {
                block: t(blockLabelKey('columns')),
                position: String(index + 1),
                total: String(blocks.length),
            });

            return withInsert(renderContainer(block, draft, String(index), index, blocks.length, label, canDuplicate), index, draft);
        }

        const isSelected = block.id === selectedId;
        const name = t(blockLabelKey(draft.type));
        const isFixed = isChromeBlock(draft);
        const label = isFixed
            ? t('landing_editor.canvas.fixed_label.' + draft.type)
            : t('landing_editor.canvas.block_label', {
                  block: name,
                  position: String(index + 1),
                  total: String(blocks.length),
              });

        return withInsert(
            <div className="flex flex-col gap-2">
                {isSelected && isFixed && (
                    <div className="rounded-md bg-primary p-2 px-4 text-sm font-semibold text-primary-contrast">
                        {t('landing_editor.canvas.fixed_note', { block: name })}
                    </div>
                )}
                {isSelected && !isFixed && renderToolbar(block.id, name, index === 0, index === blocks.length - 1, canDuplicate)}
                {/* `inert`: los enlaces y botones del bloque no se activan en el editor; el clic llega al contorno. */}
                <div
                    ref={register(block.id)}
                    role="button"
                    tabIndex={0}
                    aria-label={label}
                    aria-current={isSelected ? 'true' : undefined}
                    aria-keyshortcuts={isFixed ? undefined : 'Alt+ArrowUp Alt+ArrowDown D Delete'}
                    data-testid={`canvas-block-${index}`}
                    onClick={() => onSelect(block.id)}
                    onKeyDown={(event) => handleKeyDown(event, block.id)}
                    className={cn(
                        'cursor-pointer rounded-lg outline-2 outline-offset-4',
                        FOCUS_RING,
                        isSelected ? 'outline-primary' : 'outline-transparent hover:outline-border-input',
                    )}
                >
                    <div inert>{content}</div>
                </div>
            </div>,
            index,
            draft,
        );
    };

    return (
        <ViewportFrame viewport={viewport} title={t(`landing_editor.viewport.frame_${viewport}`)}>
            {topBar}
            <LandingRenderer blocks={resolved} locale={locale} t={t} call={call} wrapBlock={wrapBlock} />
            {footer}
        </ViewportFrame>
    );
}

interface ActionButtonProps {
    label: string;
    onClick: () => void;
    isDisabled?: boolean;
}

function ActionButton({ label, onClick, isDisabled = false }: ActionButtonProps) {
    return (
        <button
            type="button"
            disabled={isDisabled}
            onClick={(event) => {
                event.stopPropagation();
                onClick();
            }}
            className={cn(BUTTON_SECONDARY, ACTION_BUTTON)}
        >
            {label}
        </button>
    );
}
