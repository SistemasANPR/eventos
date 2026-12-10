import { type DragEvent, useEffect, useMemo, useRef, useState, type KeyboardEvent, type MouseEvent, type ReactNode } from 'react';

import { WidgetIcon } from '@/components/atoms/WidgetIcon';
import { ViewportFrame, type Viewport } from '@/components/molecules/ViewportFrame';
import { buildLandingView, navForBlocks } from '@/components/organisms/call-landing/landing-view';
import { Footer, TopBar } from '@/components/organisms/call-landing/LandingParts';
import { CanvasToolbar } from '@/components/organisms/landing-editor/CanvasToolbar';
import { AddSectionControl, AddWidgetZone, type SectionTemplates } from '@/components/organisms/landing-editor/ContainerControls';
import { LandingRenderer, renderNestedBlock } from '@/components/organisms/LandingRenderer';
import { columnsGridClass, COLUMN_STACK_CLASS, FLEX_COLUMN_CLASS } from '@/components/organisms/landing/LandingColumnsBlock';
import { buildLandingContent } from '@/lib/call-landing-content';
import { FOCUS_RING, PILL_LINK_ACTIVE } from '@/lib/classes';
import { canAddToColumn, chromeBounds, type ColumnStructure, isChromeBlock, LANDING_LIMITS } from '@/lib/landing-blocks';
import { blockLabelKey, resolveDraftBlock } from '@/lib/landing-draft';
import { type DragSource, type DropTarget, sameTarget } from '@/lib/landing-moves';
import { sectionLabel } from '@/lib/landing-structure';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type { DraftColumnsBlock, LandingBlockDraft, LandingPreviewData, PublicColumnsBlock, PublicLandingBlock } from '@/types/landing';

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
    /** Modo vista previa: la landing sin ningún control (ni contornos, ni barras, ni zonas de inserción). */
    isPreview: boolean;
    onSelect: (blockId: string) => void;
    /** «Editar» de la barra flotante: abre los ajustes del elemento. */
    onEdit: (blockId: string) => void;
    onMove: (blockId: string, direction: -1 | 1) => void;
    onDuplicate: (blockId: string) => void;
    onRemove: (blockId: string) => void;
    /** Plantillas guardadas (plan 038, F5): el «+» entre secciones las ofrece y la barra de una sección permite guardarla como plantilla. */
    templates?: Omit<SectionTemplates, 'onInsert'>;
    onInsertTemplate?: (templateId: string, afterIndex: number) => void;
    onSaveTemplate?: (blockId: string) => void;
    /** «Agregar» de una columna del contenedor: abre el panel de widgets para agregar a ese hueco. */
    onAddToColumn: (columnsId: string, column: number) => void;
    /** Agrega una sección con esa estructura tras la sección `afterIndex` (en el nivel superior). */
    onAddContainer: (structure: ColumnStructure, afterIndex: number) => void;
    /** Lo que se está arrastrando (un bloque, un widget o una estructura del panel), o `null` sin arrastre. */
    drag: DragSource | null;
    /** El destino resaltado: el hueco sobre el que va el arrastre o el que eligió el modo «mover». */
    activeDrop: DropTarget | null;
    /** Si el modo «mover» con teclado está activo, el bloque que se mueve. */
    movingId: string | null;
    /** `true` si lo arrastrado puede soltarse en ese hueco. */
    canDrop: (target: DropTarget) => boolean;
    onDragHover: (target: DropTarget | null) => void;
    onDropAt: (target: DropTarget) => void;
    onBlockDragStart: (blockId: string) => void;
    onDragEnd: () => void;
    onStartMove: (blockId: string) => void;
    onMoveStep: (direction: -1 | 1) => void;
    onMoveDrop: () => void;
    onMoveCancel: () => void;
    /** Abre el menú de acciones del bloque en esa posición de la pantalla. */
    onOpenMenu: (blockId: string, x: number, y: number) => void;
    t: Translate;
}

/** Dónde se puede soltar: la lista de nivel superior o la de una columna de un contenedor. */
type ListRef = { kind: 'top' } | { kind: 'column'; columnsId: string; column: number };

/** Línea de destino sobre el borde superior o inferior de un bloque durante un arrastre. */
const DROP_BEFORE = 'shadow-[0_-4px_0_0_var(--color-primary)]';
const DROP_AFTER = 'shadow-[0_4px_0_0_var(--color-primary)]';

/** Atajos de un bloque del lienzo enfocado. */
const BLOCK_SHORTCUTS = 'Alt+ArrowUp Alt+ArrowDown D M Delete Shift+F10';

/**
 * Lienzo del editor: la landing tal como la verá el visitante (el mismo `LandingRenderer`) con cada
 * bloque envuelto para seleccionarlo con clic o Enter. Limpio sin selección; con el cursor encima, un borde suave; el elemento
 * seleccionado lleva UN borde azul y una barra flotante compacta de iconos (mover, editar, duplicar, eliminar, más). Con el bloque
 * enfocado: M lo mueve, Alt + flecha arriba o abajo lo sube o baja, D lo duplica y Suprimir lo quita. En modo vista previa no
 * muestra ningún control.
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
    isPreview,
    onSelect,
    onEdit,
    onMove,
    onDuplicate,
    onRemove,
    templates,
    onInsertTemplate,
    onSaveTemplate,
    onAddToColumn,
    onAddContainer,
    drag,
    activeDrop,
    movingId,
    canDrop,
    onDragHover,
    onDropAt,
    onBlockDragStart,
    onDragEnd,
    onStartMove,
    onMoveStep,
    onMoveDrop,
    onMoveCancel,
    onOpenMenu,
    t,
}: EditorCanvasProps) {
    const elements = useRef(new Map<string, HTMLElement>());
    /** El control de agregar sección que está abierto (solo hay una zona de inserción activa a la vez). */
    const [openInsert, setOpenInsert] = useState<string | null>(null);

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

        // Con el modo «mover» activo, el bloque que se mueve responde solo a sus teclas: flechas para elegir destino, Enter para soltar.
        if (movingId === blockId) {
            if (event.key === 'ArrowDown' || event.key === 'ArrowRight') {
                event.preventDefault();
                onMoveStep(1);
            } else if (event.key === 'ArrowUp' || event.key === 'ArrowLeft') {
                event.preventDefault();
                onMoveStep(-1);
            } else if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                onMoveDrop();
            } else if (event.key === 'Escape') {
                event.preventDefault();
                onMoveCancel();
            }

            return;
        }

        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            onSelect(blockId);
        } else if (blocks.some((block) => block.id === blockId && isChromeBlock(block))) {
            // El encabezado y el pie son fijos: no se mueven, duplican ni quitan.
            return;
        } else if (event.key === 'ContextMenu' || (event.shiftKey && event.key === 'F10')) {
            event.preventDefault();
            const rect = event.currentTarget.getBoundingClientRect();

            onOpenMenu(blockId, rect.left + 16, rect.top + 16);
        } else if (event.key === 'm' || event.key === 'M') {
            event.preventDefault();
            onStartMove(blockId);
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

    // Con el modo «mover» activo, el destino elegido se acerca a la vista.
    useEffect(() => {
        if (movingId !== null) {
            document.querySelector('[data-drop]')?.scrollIntoView({ block: 'nearest' });
        }
    }, [movingId, activeDrop]);

    /* ---- Arrastrar y soltar (plan 038, F3): HTML5 nativo, con la misma lógica que el modo «mover» del teclado ---- */

    const makeTarget = (list: ListRef, index: number): DropTarget =>
        list.kind === 'top'
            ? { kind: 'top', index }
            : {
                  kind: 'column',
                  columnsId: list.columnsId,
                  column: list.column,
                  index,
              };

    /** Con un arrastre en curso, marca el hueco como destino si cabe lo arrastrado; si no, no deja soltar. */
    const acceptDrag = (event: DragEvent<HTMLElement>, target: DropTarget): void => {
        if (drag === null) {
            return;
        }

        event.stopPropagation();

        if (canDrop(target)) {
            event.preventDefault();
            event.dataTransfer.dropEffect = drag.kind === 'block' ? 'move' : 'copy';
            onDragHover(target);
        } else {
            onDragHover(null);
        }
    };

    const acceptDrop = (event: DragEvent<HTMLElement>, target: DropTarget): void => {
        if (drag === null) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        if (canDrop(target)) {
            onDropAt(target);
        }
    };

    /** El hueco de arriba o de abajo del bloque, según de qué mitad esté el puntero. */
    const gapOf = (event: DragEvent<HTMLElement>, list: ListRef, index: number): DropTarget => {
        const rect = event.currentTarget.getBoundingClientRect();

        return makeTarget(list, event.clientY > rect.top + rect.height / 2 ? index + 1 : index);
    };

    /** Eventos para soltar antes o después de un bloque (el que está en `index` de su lista). */
    const itemDrop = (list: ListRef, index: number) => ({
        onDragOver: (event: DragEvent<HTMLElement>) => acceptDrag(event, gapOf(event, list, index)),
        onDrop: (event: DragEvent<HTMLElement>) => acceptDrop(event, gapOf(event, list, index)),
    });

    /** Eventos para soltar al final de una lista (el espacio de una columna o la zona bajo la última sección). */
    const listEndDrop = (list: ListRef, count: number) => ({
        onDragOver: (event: DragEvent<HTMLElement>) => acceptDrag(event, makeTarget(list, count)),
        onDrop: (event: DragEvent<HTMLElement>) => acceptDrop(event, makeTarget(list, count)),
    });

    /** Eventos para empezar a arrastrar un bloque del lienzo. */
    const dragSource = (blockId: string) => ({
        draggable: true,
        onDragStart: (event: DragEvent<HTMLElement>) => {
            event.stopPropagation();
            event.dataTransfer.effectAllowed = 'copyMove';
            // Firefox solo inicia el arrastre si hay datos.
            event.dataTransfer.setData('text/plain', blockId);
            onBlockDragStart(blockId);
        },
        onDragEnd: () => onDragEnd(),
    });

    /** Si el destino resaltado es el hueco antes (o, tras el último, después) del bloque en `index`. */
    const dropMark = (list: ListRef, index: number, count: number): 'before' | 'after' | null => {
        if (sameTarget(activeDrop, makeTarget(list, index))) {
            return 'before';
        }

        return index === count - 1 && sameTarget(activeDrop, makeTarget(list, count)) ? 'after' : null;
    };

    const markClass = (mark: 'before' | 'after' | null): string => (mark === 'before' ? DROP_BEFORE : mark === 'after' ? DROP_AFTER : '');

    /** El bloque que se arrastra o se mueve con el teclado se ve atenuado. */
    const isBeingMoved = (blockId: string): boolean => (drag?.kind === 'block' && drag.id === blockId) || movingId === blockId;

    /** Clic derecho sobre un bloque: abre su menú de acciones (el encabezado y el pie fijos no tienen). */
    const handleContextMenu = (event: MouseEvent<HTMLElement>, blockId: string): void => {
        event.preventDefault();
        event.stopPropagation();
        onOpenMenu(blockId, event.clientX, event.clientY);
    };

    /** Barra flotante del elemento seleccionado: las mismas acciones reales arriba y dentro de una columna. */
    const renderToolbar = (blockId: string, name: string, isDuplicable: boolean, canSaveTemplate = false): ReactNode => (
        <CanvasToolbar
            name={name}
            canDuplicate={isDuplicable}
            onMove={() => onStartMove(blockId)}
            onEdit={() => onEdit(blockId)}
            onDuplicate={() => onDuplicate(blockId)}
            onRemove={() => onRemove(blockId)}
            onSaveTemplate={canSaveTemplate && onSaveTemplate !== undefined ? () => onSaveTemplate(blockId) : undefined}
            onMore={(button) => {
                const rect = button.getBoundingClientRect();

                onOpenMenu(blockId, rect.left, rect.bottom + 4);
            }}
            t={t}
        />
    );

    /** Contorno de un elemento del lienzo: nada sin seleccionar, un borde suave al pasar el cursor y UN borde azul institucional al seleccionarlo. */
    const outlineClass = (isSelected: boolean): string =>
        cn('rounded-lg outline-2 outline-offset-2', isSelected ? 'outline-primary' : 'outline-transparent hover:outline-editor-line');

    /**
     * Un widget de columna: seleccionable con clic o Enter, con su barra flotante cuando está seleccionado. Si es un contenedor guardado
     * dentro de la columna (landings anteriores a la simplificación; el editor ya no los crea) se dibuja con el mismo `renderContainer`,
     * sin capas ni etiquetas extra. `path` es su lugar: el índice de nivel superior seguido de columna y posición por cada nivel
     * (`1-0-2`), que da los `data-testid`.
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
        const list: ListRef = { kind: 'column', columnsId, column };

        if (draft.type === 'columns' && child.type === 'columns') {
            const label = t('landing_editor.canvas.nested_label', {
                block: name,
                position: String(position + 1),
                total: String(total),
                column: String(column + 1),
            });

            return renderContainer(child, draft, path, position, total, label, canDuplicateHere, list);
        }

        const isSelected = child.id === selectedId;
        const mark = dropMark(list, position, total);

        return (
            <div key={child.id} data-drop={mark ?? undefined} {...itemDrop(list, position)} className={cn('relative', markClass(mark))}>
                {isSelected && renderToolbar(child.id, name, canDuplicateHere)}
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
                    aria-keyshortcuts={BLOCK_SHORTCUTS}
                    data-testid={`canvas-block-${path}`}
                    onClick={() => onSelect(child.id)}
                    onKeyDown={(event) => handleKeyDown(event, child.id)}
                    onContextMenu={(event) => handleContextMenu(event, child.id)}
                    {...dragSource(child.id)}
                    className={cn('cursor-pointer', outlineClass(isSelected), FOCUS_RING, isBeingMoved(child.id) && 'opacity-50')}
                >
                    <div inert>{renderNestedBlock(child, locale, t, call)}</div>
                </div>
            </div>
        );
    };

    /**
     * Un contenedor (sección con columnas) en el lienzo: la misma rejilla que la página pública. Sin seleccionar se ve como la página
     * publicada: sin etiquetas, barras ni punteados. Con el cursor encima, un borde suave, el control pequeño con su nombre y las
     * divisiones de las columnas; seleccionado, UN borde azul y la barra flotante. Una columna vacía es la única zona de inserción
     * («+ Agregar widget»); con widgets, un «+» pequeño al pie. El contenido NO va dentro de un `inert` global: hay botones en las
     * columnas.
     */
    const renderContainer = (
        block: PublicColumnsBlock,
        draft: DraftColumnsBlock,
        path: string,
        position: number,
        total: number,
        label: string,
        canDuplicateHere: boolean,
        list: ListRef,
    ): ReactNode => {
        const isSelected = block.id === selectedId;
        const name = t(blockLabelKey('columns'));
        const mark = dropMark(list, position, total);
        const chipLabel = sectionLabel(draft, list.kind === 'top' ? position : 0, t, locale, defaultLocale);

        return (
            <div
                key={block.id}
                data-drop={mark ?? undefined}
                {...itemDrop(list, position)}
                className={cn('group/container relative', markClass(mark))}
            >
                {isSelected && renderToolbar(block.id, name, canDuplicateHere)}
                <div
                    role="group"
                    aria-label={label}
                    onContextMenu={(event) => handleContextMenu(event, block.id)}
                    className={cn('relative', outlineClass(isSelected), isBeingMoved(block.id) && 'opacity-50')}
                >
                    {/* El control pequeño para seleccionar: aparece al pasar el cursor o con el foco y se queda al seleccionar. El `div` es el que se arrastra (Firefox no arrastra botones). */}
                    <div {...dragSource(block.id)} className="absolute left-2 top-0 z-10 -translate-y-1/2">
                        <button
                            ref={register(block.id)}
                            type="button"
                            aria-current={isSelected ? 'true' : undefined}
                            aria-keyshortcuts={BLOCK_SHORTCUTS}
                            data-testid={`canvas-block-${path}`}
                            onClick={() => onSelect(block.id)}
                            onKeyDown={(event) => handleKeyDown(event, block.id)}
                            className={cn(
                                'rounded px-2 py-0.5 text-xs font-semibold shadow-sm transition pointer-coarse:min-h-11',
                                isSelected
                                    ? PILL_LINK_ACTIVE
                                    : 'border border-editor-line bg-surface text-text-muted opacity-0 hover:text-primary group-hover/container:opacity-100 focus-visible:opacity-100 pointer-coarse:opacity-100',
                                FOCUS_RING,
                            )}
                        >
                            {chipLabel}
                        </button>
                    </div>
                    <div className={columnsGridClass(block)}>
                        {block.columns.map((column, side) => {
                            const draftColumn = draft.columns[side];
                            const children = draftColumn?.blocks ?? [];
                            const isFull = children.length >= LANDING_LIMITS.columnBlocks;
                            const canAddHere = canAddToColumn(blocks, draft.id, side);
                            const number = String(side + 1);
                            const columnList: ListRef = {
                                kind: 'column',
                                columnsId: draft.id,
                                column: side,
                            };
                            // Una columna vacía que recibe el arrastre se resalta entera.
                            const isEmptyTarget = children.length === 0 && sameTarget(activeDrop, makeTarget(columnList, 0));

                            return (
                                <div
                                    key={draftColumn?.id ?? side}
                                    role="group"
                                    aria-label={t('landing_editor.canvas.column_label', {
                                        number,
                                    })}
                                    data-testid={`canvas-column-${path}-${side}`}
                                    data-drop={isEmptyTarget ? 'inside' : undefined}
                                    {...listEndDrop(columnList, children.length)}
                                    className={cn(
                                        COLUMN_STACK_CLASS,
                                        block.layout === 'flex' && FLEX_COLUMN_CLASS,
                                        'rounded-md outline-1 outline-dashed',
                                        isSelected ? 'outline-editor-line' : 'outline-transparent group-hover/container:outline-editor-line',
                                        isEmptyTarget && 'bg-primary/10 outline-2 outline-primary',
                                    )}
                                >
                                    {column.blocks.map((child, k) => {
                                        const childDraft = children[k];

                                        return childDraft === undefined
                                            ? null
                                            : renderNested(child, childDraft, `${path}-${side}-${k}`, side, k, children.length, draft.id);
                                    })}
                                    {children.length === 0 ? (
                                        <AddWidgetZone
                                            label={t('landing_editor.canvas.add_widget')}
                                            description={t('landing_editor.field.column', { number })}
                                            isDisabled={!canAddHere}
                                            testId={`column-add-${path}-${side}`}
                                            onClick={() => onAddToColumn(draft.id, side)}
                                        />
                                    ) : (
                                        (
                                            <button
                                                type="button"
                                                disabled={!canAddHere}
                                                data-testid={`column-add-${path}-${side}`}
                                                onClick={() => onAddToColumn(draft.id, side)}
                                                className={cn(
                                                    'inline-flex size-8 items-center justify-center self-center rounded-full border border-editor-line bg-surface text-primary shadow-sm transition hover:border-primary disabled:cursor-not-allowed disabled:opacity-60 pointer-coarse:size-11',
                                                    isSelected
                                                        ? 'opacity-100'
                                                        : 'opacity-0 group-hover/container:opacity-100 pointer-coarse:opacity-100',
                                                    'focus-visible:opacity-100',
                                                    FOCUS_RING,
                                                )}
                                            >
                                                <WidgetIcon name="plus" className="size-4" />
                                                <span className="sr-only">
                                                    {isFull
                                                        ? t('landing_editor.canvas.column_full')
                                                        : `${t('landing_editor.canvas.add_widget')} ${t('landing_editor.field.column', { number })}`}
                                                </span>
                                            </button>
                                        )
                                    )}
                                </div>
                            );
                        })}
                    </div>
                </div>
            </div>
        );
    };

    const topList: ListRef = { kind: 'top' };

    // La última posición editable: antes del pie fijo, que siempre queda abajo.
    const lastEditable = blocks.length - 1 - chromeBounds(blocks).bottom;

    /** Tras cada sección, el «+» para agregar otra (aparece al pasar el cursor); bajo la última, el botón claro «Agregar sección». */
    const withInsert = (node: ReactNode, index: number, draft: LandingBlockDraft): ReactNode => (
        <>
            {node}
            {draft.type !== 'site_footer' && (
                // Soltar sobre el control de agregar sección deja el bloque justo debajo de esta sección.
                <div {...listEndDrop({ kind: 'top' }, index + 1)}>
                    <AddSectionControl
                        variant={index === lastEditable ? 'end' : 'between'}
                        isDisabled={!canDuplicate}
                        isOpen={openInsert === draft.id}
                        onOpenChange={(isOpen) => setOpenInsert(isOpen ? draft.id : null)}
                        onAdd={(structure) => onAddContainer(structure, index)}
                        templates={
                            templates === undefined || onInsertTemplate === undefined
                                ? undefined
                                : { ...templates, onInsert: (templateId) => onInsertTemplate(templateId, index) }
                        }
                        t={t}
                    />
                </div>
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

            return withInsert(renderContainer(block, draft, String(index), index, blocks.length, label, canDuplicate, topList), index, draft);
        }

        const isSelected = block.id === selectedId;
        const mark = dropMark(topList, index, blocks.length);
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
            <div data-drop={mark ?? undefined} {...itemDrop(topList, index)} className={cn('relative', markClass(mark))}>
                {isSelected && isFixed && (
                    <p className="absolute right-2 top-2 z-20 max-w-xs rounded-md bg-primary px-3 py-1.5 text-xs font-medium text-primary-contrast shadow-md">
                        {t('landing_editor.canvas.fixed_note', { block: name })}
                    </p>
                )}
                {isSelected && !isFixed && renderToolbar(block.id, name, canDuplicate, block.type === 'columns')}
                {/* `inert`: los enlaces y botones del bloque no se activan en el editor; el clic llega al contorno. */}
                <div
                    ref={register(block.id)}
                    role="button"
                    tabIndex={0}
                    aria-label={label}
                    aria-current={isSelected ? 'true' : undefined}
                    aria-keyshortcuts={isFixed ? undefined : BLOCK_SHORTCUTS}
                    data-testid={`canvas-block-${index}`}
                    onClick={() => onSelect(block.id)}
                    onKeyDown={(event) => handleKeyDown(event, block.id)}
                    onContextMenu={isFixed ? undefined : (event) => handleContextMenu(event, block.id)}
                    {...(isFixed ? {} : dragSource(block.id))}
                    className={cn('cursor-pointer', outlineClass(isSelected), FOCUS_RING, isBeingMoved(block.id) && 'opacity-50')}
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
            {/* Vista previa: la landing sin envolturas ni controles. */}
            <LandingRenderer blocks={resolved} locale={locale} t={t} call={call} wrapBlock={isPreview ? undefined : wrapBlock} />
            {footer}
        </ViewportFrame>
    );
}
