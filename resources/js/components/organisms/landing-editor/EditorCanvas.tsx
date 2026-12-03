import { useEffect, useMemo, useRef, type KeyboardEvent, type ReactNode } from 'react';

import { ViewportFrame, type Viewport } from '@/components/molecules/ViewportFrame';
import { buildLandingView, navForBlocks } from '@/components/organisms/call-landing/landing-view';
import { Footer, TopBar } from '@/components/organisms/call-landing/LandingParts';
import { LandingRenderer, renderNestedBlock } from '@/components/organisms/LandingRenderer';
import { columnsGridClass, COLUMN_STACK_CLASS } from '@/components/organisms/landing/LandingColumnsBlock';
import { buildLandingContent } from '@/lib/call-landing-content';
import { BUTTON_SECONDARY, FOCUS_RING } from '@/lib/classes';
import { canAddToColumn, isChromeBlock, LANDING_LIMITS } from '@/lib/landing-blocks';
import { blockLabelKey, resolveDraftBlock } from '@/lib/landing-draft';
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
    onSelect: (blockId: string) => void;
    onMove: (blockId: string, direction: -1 | 1) => void;
    onDuplicate: (blockId: string) => void;
    onRemove: (blockId: string) => void;
    /** «Agregar bloque aquí» de una columna de «Dos columnas»: abre la biblioteca para agregar a ese hueco. */
    onAddToColumn: (columnsId: string, column: number) => void;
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

    /** Un bloque de columna: seleccionable con clic o Enter, con su barra de acciones cuando está seleccionado. */
    const renderNested = (
        child: PublicLandingBlock,
        draft: LandingBlockDraft,
        columnsIndex: number,
        column: number,
        position: number,
        total: number,
        columnsId: string,
    ): ReactNode => {
        const isSelected = child.id === selectedId;
        const name = t(blockLabelKey(draft.type));

        return (
            <div key={child.id} className="flex flex-col gap-2">
                {isSelected &&
                    renderToolbar(
                        child.id,
                        name,
                        position === 0,
                        position === total - 1,
                        canDuplicate && canAddToColumn(blocks, columnsId, column),
                    )}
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
                    data-testid={`canvas-block-${columnsIndex}-${column}-${position}`}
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
     * «Dos columnas» en el lienzo: la misma rejilla que la página pública, pero cada columna es un hueco con sus bloques
     * seleccionables y un «Agregar bloque aquí» (área punteada) que abre la biblioteca. El contenido NO va dentro de un `inert`
     * global: hay botones en las columnas. Con el bloque enfocado valen las mismas teclas que en los demás.
     */
    const renderColumns = (block: PublicColumnsBlock, draft: DraftColumnsBlock, index: number): ReactNode => {
        const isSelected = block.id === selectedId;
        const name = t(blockLabelKey('columns'));

        return (
            <div className="flex flex-col gap-2">
                {isSelected && renderToolbar(block.id, name, index === 0, index === blocks.length - 1, canDuplicate)}
                <div
                    role="group"
                    aria-label={t('landing_editor.canvas.block_label', {
                        block: name,
                        position: String(index + 1),
                        total: String(blocks.length),
                    })}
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
                        data-testid={`canvas-block-${index}`}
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
                        {block.columns.map((column, position) => {
                            const side = position;
                            const draftColumn = draft.columns[side];
                            const children = draftColumn?.blocks ?? [];
                            const isFull = children.length >= LANDING_LIMITS.columnBlocks;
                            const canAddHere = canAddToColumn(blocks, draft.id, side);

                            return (
                                <div
                                    key={draftColumn?.id ?? position}
                                    role="group"
                                    aria-label={t('landing_editor.canvas.column_label', { number: String(position + 1) })}
                                    data-testid={`canvas-column-${index}-${side}`}
                                    className={cn(COLUMN_STACK_CLASS, 'rounded-md border border-dashed border-border-input p-2')}
                                >
                                    {column.blocks.map((child, k) => {
                                        const childDraft = children[k];

                                        return childDraft === undefined
                                            ? null
                                            : renderNested(child, childDraft, index, side, k, children.length, draft.id);
                                    })}
                                    <button
                                        type="button"
                                        disabled={!canAddHere}
                                        data-testid={`column-add-${index}-${side}`}
                                        onClick={() => onAddToColumn(draft.id, side)}
                                        className={cn(
                                            'flex w-full flex-col items-center justify-center gap-1 rounded-md border-2 border-dashed border-border-input bg-surface/50 p-3 text-sm font-medium text-text-muted transition hover:border-primary hover:text-primary disabled:cursor-not-allowed disabled:opacity-60',
                                            children.length === 0 && 'min-h-28',
                                            FOCUS_RING,
                                        )}
                                    >
                                        <span>
                                            {isFull ? t('landing_editor.canvas.column_full') : t('landing_editor.canvas.column_add')}
                                        </span>
                                        {children.length === 0 && (
                                            <span className="text-xs">{t('landing_editor.canvas.column_empty')}</span>
                                        )}
                                        <span className="sr-only">
                                            {' '}
                                            {t('landing_editor.field.column', { number: String(position + 1) })}
                                        </span>
                                    </button>
                                </div>
                            );
                        })}
                    </div>
                </div>
            </div>
        );
    };

    const wrapBlock = (block: PublicLandingBlock, index: number, content: ReactNode): ReactNode => {
        const draft = blocks[index];

        if (draft === undefined) {
            return content;
        }

        if (draft.type === 'columns' && block.type === 'columns') {
            return renderColumns(block, draft, index);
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

        return (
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
            </div>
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
