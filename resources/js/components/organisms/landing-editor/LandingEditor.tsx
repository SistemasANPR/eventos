import { useCallback, useEffect, useMemo, useState } from 'react';

import { ChoiceField } from '@/components/molecules/ChoiceField';
import { ConfirmBar } from '@/components/molecules/ConfirmBar';
import type { Viewport } from '@/components/molecules/ViewportFrame';
import { BlockLibrary } from '@/components/organisms/landing-editor/BlockLibrary';
import { BlockContextMenu, type BlockMenuItem } from '@/components/organisms/landing-editor/BlockContextMenu';
import { BlockSettingsPanel } from '@/components/organisms/landing-editor/BlockSettingsPanel';
import { AddSectionControl } from '@/components/organisms/landing-editor/ContainerControls';
import { CallSettingsForm } from '@/components/organisms/landing-editor/CallSettingsForm';
import { EditorCanvas, type FocusRequest } from '@/components/organisms/landing-editor/EditorCanvas';
import { HistoryPanel } from '@/components/organisms/landing-editor/HistoryPanel';
import { LayersPanel } from '@/components/organisms/landing-editor/LayersPanel';
import { SaveTemplateBar } from '@/components/organisms/landing-editor/SaveTemplateBar';
import { useLandingHistory } from '@/hooks/useLandingHistory';
import { BUTTON_PRIMARY, BUTTON_SECONDARY, FOCUS_RING, HEADING_LG } from '@/lib/classes';
import {
    addToColumn,
    canAddBlock,
    canAddToColumn,
    canDuplicateBlock,
    type ColumnStructure,
    createBlock,
    createContainer,
    duplicateBlock,
    duplicateInColumn,
    errorPathOf,
    idAtPath,
    insertIndexAfter,
    isChromeBlock,
    isColumnChild,
    locateBlock,
    moveBlock,
    moveInColumn,
    newClientId,
    pathOf,
    removeBlock,
    removeFromColumn,
    replaceBlock,
    typesAtLimit,
} from '@/lib/landing-blocks';
import { blockLabelKey } from '@/lib/landing-draft';
import {
    canInsertAt,
    canMoveBlock,
    type DragSource,
    type DropTarget,
    dropTargets,
    insertBlockAt,
    moveBlockTo,
    sameTarget,
    shapeOfContainer,
    shapeOfType,
    targetPlace,
} from '@/lib/landing-moves';
import { canPasteStyle, copyStyle, hasStyles, pasteStyle, type StyleClipboard } from '@/lib/landing-styles';
import { createTranslate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type {
    ColumnChild,
    LandingBlockDraft,
    LandingBlockType,
    LandingEditorApi,
    LandingEditorProps,
    LandingFieldErrors,
    LandingSaveResult,
    LandingTemplateSummary,
    LandingVersionSummary,
} from '@/types/landing';

export interface LandingEditorComponentProps extends LandingEditorProps {
    /** Persistencia: la conecta quien monta el editor (en el panel, con Livewire). */
    api: LandingEditorApi;
}

type Operation = 'save' | 'publish' | 'discard' | 'restore';

type Status =
    | { kind: 'idle' }
    | { kind: 'busy'; operation: Operation }
    | { kind: 'success'; operation: Operation }
    | { kind: 'error' }
    | { kind: 'invalid' }
    | { kind: 'conflict'; blocks: LandingBlockDraft[]; version: number };

type Confirmation = { kind: 'remove'; blockId: string } | { kind: 'discard' } | { kind: 'template' } | { kind: 'restore'; versionId: string };

/** La plantilla que se está guardando: una sección (con su bloque) o la landing completa. */
interface TemplateDraft {
    scope: 'section' | 'landing';
    blockId: string | null;
    isBusy: boolean;
    errors: string[];
}

type SidePanel = 'settings' | 'library' | 'layers' | 'history';

const VIEWPORTS: readonly Viewport[] = ['mobile', 'tablet', 'desktop'];

/**
 * Editor visual de la landing de un evento (plan 022), con dos zonas: el lienzo (la página tal como
 * la verá el visitante) y el panel de ajustes del bloque seleccionado. Es el único dueño del estado
 * del borrador: para persistir llama al `api` inyectado (guardar borrador, actualizar, descartar,
 * subir imagen) y muestra la carga, el error, el éxito y el conflicto de versión.
 * Usar en: la pantalla del editor del panel; no en el sitio público.
 */
export function LandingEditor({
    blocks: initialBlocks,
    version: initialVersion,
    locales,
    defaultLocale,
    translations,
    preview,
    publicUrl,
    hasUnpublishedChanges,
    kind = 'event',
    template = null,
    eventEditorUrl = null,
    callSettings = null,
    api,
}: LandingEditorComponentProps) {
    const t = useMemo(() => createTranslate(translations), [translations]);

    const { blocks, commit, undo, redo, reset, canUndo, canRedo } = useLandingHistory(initialBlocks);
    const [version, setVersion] = useState(initialVersion);
    const [savedSnapshot, setSavedSnapshot] = useState(() => JSON.stringify(initialBlocks));
    const [hasUnpublished, setHasUnpublished] = useState(hasUnpublishedChanges);
    const [selectedId, setSelectedId] = useState<string | null>(null);
    const [locale, setLocale] = useState(defaultLocale);
    const [viewport, setViewport] = useState<Viewport>('desktop');
    const [sidePanel, setSidePanel] = useState<SidePanel>('settings');
    const [status, setStatus] = useState<Status>({ kind: 'idle' });
    const [errors, setErrors] = useState<LandingFieldErrors>({});
    const [confirmation, setConfirmation] = useState<Confirmation | null>(null);
    const [announcement, setAnnouncement] = useState('');
    const [focusRequest, setFocusRequest] = useState<FocusRequest | null>(null);
    /** Hueco de «Dos columnas» al que se agregará el próximo bloque de la biblioteca (plan 033, DA-12). */
    const [addTarget, setAddTarget] = useState<{
        columnsId: string;
        column: number;
    } | null>(null);
    /** Estilos copiados de un bloque, para pegarlos en otro del mismo tipo (plan 038, F3). */
    /** Plantillas guardadas de la organización (plan 038, F5) y la que se está guardando. */
    const [savedTemplates, setSavedTemplates] = useState<LandingTemplateSummary[]>([]);
    const [templateError, setTemplateError] = useState<string | null>(null);
    const [templateDraft, setTemplateDraft] = useState<TemplateDraft | null>(null);
    /** Cambia con cada guardado o publicación para que el historial vuelva a leerse. */
    const [historyKey, setHistoryKey] = useState(0);
    const [styleClipboard, setStyleClipboard] = useState<StyleClipboard | null>(null);
    /** Lo que se arrastra y el hueco sobre el que va (plan 038, F3). */
    const [drag, setDrag] = useState<DragSource | null>(null);
    const [dropHint, setDropHint] = useState<DropTarget | null>(null);
    /** Modo «mover» con teclado: el bloque, los destinos posibles en orden de página y el elegido (alternativa al arrastre). */
    const [moveMode, setMoveMode] = useState<{
        blockId: string;
        targets: DropTarget[];
        position: number;
    } | null>(null);
    /** Modo vista previa: la landing sin controles ni panel lateral. */
    const [isPreview, setIsPreview] = useState(false);
    /** Menú de acciones de un bloque, abierto en esa posición de la pantalla. */
    const [menu, setMenu] = useState<{
        blockId: string;
        x: number;
        y: number;
    } | null>(null);

    const isDirty = useMemo(() => JSON.stringify(blocks) !== savedSnapshot, [blocks, savedSnapshot]);
    const isBusy = status.kind === 'busy';
    const canAdd = canAddBlock(blocks);
    // El seleccionado puede ser de nivel superior o ir dentro de una columna: `selectedIndex` es la posición de nivel superior
    // (la del bloque o la de su «Dos columnas») y `selectedPath` la ruta de los errores del servidor.
    const selectedLocation = locateBlock(blocks, selectedId);
    const selectedBlock = selectedLocation?.block ?? null;
    const selectedIndex = pathOf(blocks, selectedId)?.top ?? -1;
    const selectedErrorPath = errorPathOf(blocks, selectedId) ?? undefined;
    const addTargetFull = addTarget !== null && !canAddToColumn(blocks, addTarget.columnsId, addTarget.column);

    useEffect(() => {
        if (!isDirty) {
            return;
        }

        const warn = (event: BeforeUnloadEvent): void => event.preventDefault();
        window.addEventListener('beforeunload', warn);

        return () => window.removeEventListener('beforeunload', warn);
    }, [isDirty]);

    const focusBlock = useCallback((blockId: string): void => {
        setFocusRequest((previous) => ({
            blockId,
            nonce: (previous?.nonce ?? 0) + 1,
        }));
    }, []);

    const blockName = (block: LandingBlockDraft): string => t(blockLabelKey(block.type));

    const announcePosition = (key: string, block: LandingBlockDraft, position: number, total: number): void =>
        setAnnouncement(
            t(key, {
                block: blockName(block),
                position: String(position + 1),
                total: String(total),
            }),
        );

    /* ---- Edición de la lista ---- */

    const handleSelect = (blockId: string): void => {
        setSelectedId(blockId);
        setSidePanel('settings');
        setAddTarget(null);
        setMoveMode(null);
        setMenu(null);
    };

    /* ---- Deshacer y rehacer (plan 038, F3) ---- */

    const handleUndo = useCallback((): void => {
        if (!canUndo) {
            return;
        }

        setMoveMode(null);
        setMenu(null);
        setAddTarget(null);
        undo();
        setAnnouncement(t('landing_editor.announce.undone'));
    }, [canUndo, undo, t]);

    const handleRedo = useCallback((): void => {
        if (!canRedo) {
            return;
        }

        setMoveMode(null);
        setMenu(null);
        setAddTarget(null);
        redo();
        setAnnouncement(t('landing_editor.announce.redone'));
    }, [canRedo, redo, t]);

    useEffect(() => {
        const handleShortcut = (event: KeyboardEvent): void => {
            if (!(event.ctrlKey || event.metaKey) || event.altKey) {
                return;
            }

            // Dentro de un campo de texto manda el deshacer del propio campo.
            if (
                event.target instanceof Element &&
                event.target.closest('input, textarea, select, [contenteditable]:not([contenteditable="false"])') !== null
            ) {
                return;
            }

            const key = event.key.toLowerCase();

            if (key === 'z' && !event.shiftKey) {
                event.preventDefault();
                handleUndo();
            } else if ((key === 'z' && event.shiftKey) || key === 'y') {
                event.preventDefault();
                handleRedo();
            }
        };

        document.addEventListener('keydown', handleShortcut);

        return () => document.removeEventListener('keydown', handleShortcut);
    }, [handleUndo, handleRedo]);

    const handleMove = (blockId: string, direction: -1 | 1): void => {
        const location = locateBlock(blocks, blockId);

        // Dentro de una columna el bloque sube o baja solo dentro de ella.
        if (location !== null && location.parent !== null) {
            const target = location.index + direction;

            if (target < 0 || target >= location.siblings) {
                return;
            }

            commit(moveInColumn(blocks, blockId, direction));
            setSelectedId(blockId);
            focusBlock(blockId);
            announcePosition('landing_editor.announce.moved', location.block, target, location.siblings);

            return;
        }

        const index = blocks.findIndex((block) => block.id === blockId);
        const block = blocks[index];
        const target = index + direction;

        const neighbour = blocks[target];

        // El encabezado y el pie son fijos: no se mueven ni se pasan por encima.
        if (block === undefined || neighbour === undefined || isChromeBlock(block) || isChromeBlock(neighbour)) {
            return;
        }

        commit(moveBlock(blocks, index, direction));
        setSelectedId(blockId);
        focusBlock(blockId);
        announcePosition('landing_editor.announce.moved', block, target, blocks.length);
    };

    const handleDuplicate = (blockId: string): void => {
        const location = locateBlock(blocks, blockId);

        if (location !== null && location.parent !== null) {
            if (!canAddToColumn(blocks, location.parent.id, location.column) || !canDuplicateBlock(blocks, location.block)) {
                return;
            }

            const next = duplicateInColumn(blocks, blockId);
            // La copia queda justo debajo del original, en su misma columna.
            const parent = locateBlock(next, location.parent.id)?.block;
            const copy = parent?.type === 'columns' ? parent.columns[location.column]?.blocks[location.index + 1] : undefined;

            commit(next);

            if (copy !== undefined) {
                setSelectedId(copy.id);
                focusBlock(copy.id);
                announcePosition('landing_editor.announce.duplicated', copy, location.index + 1, location.siblings + 1);
            }

            return;
        }

        const index = blocks.findIndex((block) => block.id === blockId);
        const source = blocks[index];

        if (source === undefined || !canAdd || isChromeBlock(source) || !canDuplicateBlock(blocks, source)) {
            return;
        }

        const next = duplicateBlock(blocks, index);
        const copy = next[index + 1];

        commit(next);

        if (copy !== undefined) {
            setSelectedId(copy.id);
            focusBlock(copy.id);
            announcePosition('landing_editor.announce.duplicated', copy, index + 1, next.length);
        }
    };

    const handleConfirmRemove = (blockId: string): void => {
        const location = locateBlock(blocks, blockId);

        if (location !== null && location.parent !== null) {
            const parentId = location.parent.id;
            const next = removeFromColumn(blocks, blockId);
            const parent = locateBlock(next, parentId)?.block;
            const siblings = parent?.type === 'columns' ? (parent.columns[location.column]?.blocks ?? []) : [];
            // Tras quitarlo, el foco va al bloque vecino de su columna o, si no queda ninguno, al propio «Dos columnas».
            const neighbourId = siblings[Math.min(location.index, siblings.length - 1)]?.id ?? parentId;

            setConfirmation(null);
            commit(next);
            setSelectedId(neighbourId);
            focusBlock(neighbourId);
            setAnnouncement(
                t('landing_editor.announce.removed_from_column', {
                    block: blockName(location.block),
                    column: String(location.column + 1),
                    total: String(siblings.length),
                }),
            );

            return;
        }

        const index = blocks.findIndex((block) => block.id === blockId);
        const removed = blocks[index];

        // El encabezado y el pie son fijos: no se quitan.
        if (removed === undefined || isChromeBlock(removed)) {
            setConfirmation(null);

            return;
        }

        const next = removeBlock(blocks, index);
        const neighbour = next[Math.min(index, next.length - 1)];

        setConfirmation(null);
        commit(next);
        setSelectedId(neighbour?.id ?? null);

        if (neighbour !== undefined) {
            focusBlock(neighbour.id);
        }

        setAnnouncement(
            t('landing_editor.announce.removed', {
                block: blockName(removed),
                total: String(next.length),
            }),
        );
    };

    const handleCancelConfirmation = (): void => {
        const pending = confirmation;
        setConfirmation(null);

        if (pending?.kind === 'remove') {
            focusBlock(pending.blockId);
        }
    };

    /** Agrega `created` al final de una columna, lo selecciona y anuncia la posición. */
    const insertIntoColumn = (created: ColumnChild, columnsId: string, column: number): void => {
        const parent = locateBlock(blocks, columnsId)?.block;
        const position = parent?.type === 'columns' ? (parent.columns[column]?.blocks.length ?? 0) : 0;

        commit(addToColumn(blocks, columnsId, column, created));
        setAddTarget(null);
        setSelectedId(created.id);
        setSidePanel('settings');
        focusBlock(created.id);
        setAnnouncement(
            t('landing_editor.announce.added_to_column', {
                block: blockName(created),
                column: String(column + 1),
                position: String(position + 1),
                total: String(position + 1),
            }),
        );
    };

    /** Elegir una estructura en el panel: entra como sección nueva tras la seleccionada (o al final); el editor ya no anida contenedores. */
    const handleAddStructure = (structure: ColumnStructure): void => handleAddContainer(structure, selectedIndex === -1 ? null : selectedIndex);

    /** Un bloque nuevo de ese tipo; el de categoría parte de la primera categoría activa del evento (el organizador la cambia en Ajustes). */
    const buildWidget = (type: LandingBlockType): LandingBlockDraft => {
        const created = createBlock(type, locales);

        if (created.type === 'category') {
            created.submissionTypeId = preview.categories?.find((category) => !category.archived)?.id ?? '';
        }

        return created;
    };

    const handleAdd = (type: LandingBlockType): void => {
        if (!canAdd || typesAtLimit(blocks).includes(type)) {
            return;
        }

        const created = buildWidget(type);

        // Con un hueco elegido, el bloque entra al final de esa columna (solo lo que cabe en una columna).
        if (addTarget !== null) {
            if (addTargetFull || !isColumnChild(created) || created.type === 'columns') {
                return;
            }

            insertIntoColumn(created, addTarget.columnsId, addTarget.column);

            return;
        }

        // Tras el seleccionado o al final, pero siempre entre el encabezado (arriba) y el pie (abajo), que son fijos.
        const at = insertIndexAfter(blocks, selectedIndex === -1 ? null : selectedIndex);

        commit([...blocks.slice(0, at), created, ...blocks.slice(at)]);
        setSelectedId(created.id);
        setSidePanel('settings');
        focusBlock(created.id);
        announcePosition('landing_editor.announce.added', created, at, blocks.length + 1);
    };

    /** Agrega un contenedor con esa estructura tras la sección `afterIndex` (o al final), entre el encabezado y el pie fijos. */
    const handleAddContainer = (structure: ColumnStructure, afterIndex: number | null): void => {
        if (!canAdd) {
            return;
        }

        const created = createContainer(structure);
        const at = insertIndexAfter(blocks, afterIndex);

        commit([...blocks.slice(0, at), created, ...blocks.slice(at)]);
        setSelectedId(created.id);
        setSidePanel('settings');
        setAddTarget(null);
        focusBlock(created.id);
        announcePosition('landing_editor.announce.added', created, at, blocks.length + 1);
    };

    /** «Editar» de la barra flotante: selecciona el elemento y abre sus ajustes. */
    const handleEdit = (blockId: string): void => {
        handleSelect(blockId);
        setSidePanel('settings');
    };

    /** Cambia el nombre de una sección en el navegador de estructura (en el idioma de la vista; el resto de idiomas se conserva). */
    const handleRename = (blockId: string, name: string): void => {
        const block = locateBlock(blocks, blockId)?.block;

        if (block === undefined || block.type !== 'columns') {
            return;
        }

        commit(
            replaceBlock(blocks, {
                ...block,
                name: { ...(block.name ?? {}), [locale]: name.trim() },
            }),
            `rename:${blockId}`,
        );
    };

    /** Reemplaza los bloques por la plantilla de convocatoria; queda como cambio sin guardar y «Descartar» lo revierte. */
    const handleConfirmTemplate = (): void => {
        if (template === null) {
            return;
        }

        // Ids propios del cliente: el servidor fija los definitivos al guardar (CA-022-14).
        const fresh = template.map((block) => ({ ...block, id: newClientId() }));

        setConfirmation(null);
        setAddTarget(null);
        commit(fresh);
        setSelectedId(fresh[0]?.id ?? null);
        setAnnouncement(
            t('landing_editor.announce.template_applied', {
                total: String(fresh.length),
            }),
        );
    };

    // Los cambios seguidos de un mismo bloque (teclear en un campo) cuentan como un solo paso del historial.
    const handleChangeBlock = (changed: LandingBlockDraft): void => commit((current) => replaceBlock(current, changed), `edit:${changed.id}`);

    /** «Agregar bloque aquí» de una columna: abre la biblioteca para agregar a ese hueco. */
    const handleAddToColumn = (columnsId: string, column: number): void => {
        if (!canAddToColumn(blocks, columnsId, column)) {
            return;
        }

        setSelectedId(columnsId);
        setAddTarget({ columnsId, column });
        setSidePanel('library');
    };

    /* ---- Arrastrar y soltar, mover con teclado, estilos y menú de un bloque (plan 038, F3) ---- */

    /** Anuncia dónde quedó un bloque movido o agregado, en el nivel superior o en una columna. */
    const announcePlace = (key: 'moved' | 'added', block: LandingBlockDraft, place: ReturnType<typeof targetPlace>): void => {
        const replacements = {
            block: blockName(block),
            position: String(place.position),
            total: String(place.total),
        };

        setAnnouncement(
            place.column === null
                ? t(`landing_editor.announce.${key}`, replacements)
                : t(`landing_editor.announce.${key === 'moved' ? 'moved_to_column' : 'added_to_column'}`, {
                      ...replacements,
                      column: String(place.column),
                  }),
        );
    };

    /** `true` si lo que se arrastra (un bloque del lienzo, un widget o una estructura del panel) cabe en el hueco. */
    const canDrop = (source: DragSource, target: DropTarget): boolean => {
        if (source.kind === 'block') {
            return canMoveBlock(blocks, source.id, target);
        }

        const hasRoom = target.kind === 'top' || canAddToColumn(blocks, target.columnsId, target.column);

        if (!canAdd || !hasRoom) {
            return false;
        }

        if (source.kind === 'widget') {
            return !typesAtLimit(blocks).includes(source.type) && canInsertAt(blocks, target, shapeOfType(source.type));
        }

        return canInsertAt(blocks, target, shapeOfContainer());
    };

    const handleDragHover = (target: DropTarget | null): void => setDropHint((previous) => (sameTarget(previous, target) ? previous : target));

    const handleDragEnd = (): void => {
        setDrag(null);
        setDropHint(null);
    };

    /** Mueve un bloque ya existente al destino y anuncia dónde quedó. */
    const moveBlockHere = (blockId: string, target: DropTarget): void => {
        const block = locateBlock(blocks, blockId)?.block;

        if (block === undefined || !canMoveBlock(blocks, blockId, target)) {
            return;
        }

        const place = targetPlace(blocks, blockId, target);

        commit(moveBlockTo(blocks, blockId, target));
        setSelectedId(blockId);
        focusBlock(blockId);
        announcePlace('moved', block, place);
    };

    /** Suelta lo que se arrastra en el hueco: mueve el bloque, o crea el widget o contenedor nuevo ahí. */
    const handleDropAt = (target: DropTarget): void => {
        const source = drag;

        handleDragEnd();

        if (source === null || !canDrop(source, target)) {
            return;
        }

        if (source.kind === 'block') {
            moveBlockHere(source.id, target);

            return;
        }

        const created = source.kind === 'widget' ? buildWidget(source.type) : createContainer(source.structure);
        const next = insertBlockAt(blocks, target, created);

        if (next === blocks) {
            return;
        }

        const place = targetPlace(blocks, created.id, target);

        commit(next);
        setSelectedId(created.id);
        setSidePanel('settings');
        setAddTarget(null);
        focusBlock(created.id);
        announcePlace('added', created, place);
    };

    const describeTarget = (blockId: string, target: DropTarget): string => {
        const place = targetPlace(blocks, blockId, target);
        const replacements = {
            position: String(place.position),
            total: String(place.total),
        };

        return place.column === null
            ? t('landing_editor.place.top', replacements)
            : t('landing_editor.place.column', {
                  ...replacements,
                  column: String(place.column),
              });
    };

    const announceMoveTarget = (mode: NonNullable<typeof moveMode>, position: number, prefix = ''): void => {
        const target = mode.targets[position];

        if (target !== undefined) {
            setAnnouncement(
                prefix +
                    t('landing_editor.announce.move_target', {
                        current: String(position + 1),
                        total: String(mode.targets.length),
                        place: describeTarget(mode.blockId, target),
                    }),
            );
        }
    };

    /** Entra al modo «mover»: las flechas eligen el destino, Enter suelta y Escape cancela (la alternativa del teclado al arrastre). */
    const handleStartMove = (blockId: string): void => {
        const block = locateBlock(blocks, blockId)?.block;

        setMenu(null);

        if (block === undefined || isChromeBlock(block)) {
            return;
        }

        const targets = dropTargets(blocks, blockId);

        if (targets.length === 0) {
            setAnnouncement(t('landing_editor.announce.move_none', { block: blockName(block) }));

            return;
        }

        const mode = { blockId, targets, position: 0 };

        setMoveMode(mode);
        setSelectedId(blockId);
        setSidePanel('settings');
        focusBlock(blockId);
        announceMoveTarget(mode, 0, `${t('landing_editor.announce.move_started', { block: blockName(block) })} `);
    };

    const handleMoveStep = (direction: -1 | 1): void => {
        if (moveMode === null) {
            return;
        }

        const total = moveMode.targets.length;
        const position = (moveMode.position + direction + total) % total;

        setMoveMode({ ...moveMode, position });
        announceMoveTarget(moveMode, position);
    };

    const handleMoveDrop = (): void => {
        const target = moveMode?.targets[moveMode.position];

        if (moveMode === null || target === undefined) {
            return;
        }

        setMoveMode(null);
        moveBlockHere(moveMode.blockId, target);
    };

    const handleMoveCancel = (): void => {
        if (moveMode === null) {
            return;
        }

        setMoveMode(null);
        focusBlock(moveMode.blockId);
        setAnnouncement(t('landing_editor.announce.move_cancelled'));
    };

    const handleOpenMenu = (blockId: string, x: number, y: number): void => {
        const location = locateBlock(blocks, blockId);

        // El encabezado y el pie fijos no tienen menú.
        if (location === null || isChromeBlock(location.block)) {
            return;
        }

        setSelectedId(blockId);
        setSidePanel('settings');
        setAddTarget(null);
        setMoveMode(null);
        setMenu({ blockId, x, y });
    };

    const closeMenu = (restoreFocus: boolean): void => {
        if (menu !== null && restoreFocus) {
            focusBlock(menu.blockId);
        }

        setMenu(null);
    };

    const handleCopyStyle = (blockId: string): void => {
        const block = locateBlock(blocks, blockId)?.block;
        const copied = block === undefined ? null : copyStyle(block);

        setMenu(null);

        if (block !== undefined && copied !== null) {
            setStyleClipboard(copied);
            focusBlock(blockId);
            setAnnouncement(t('landing_editor.announce.styles_copied', { block: blockName(block) }));
        }
    };

    const handlePasteStyle = (blockId: string): void => {
        const block = locateBlock(blocks, blockId)?.block;

        setMenu(null);

        if (block === undefined || !canPasteStyle(styleClipboard, block)) {
            return;
        }

        commit(replaceBlock(blocks, pasteStyle(block, styleClipboard)));
        focusBlock(blockId);
        setAnnouncement(t('landing_editor.announce.styles_pasted', { block: blockName(block) }));
    };

    /** Las acciones del menú de un bloque; las que no se pueden ahora salen deshabilitadas. */
    const menuItems = (blockId: string): BlockMenuItem[] => {
        const location = locateBlock(blocks, blockId);

        if (location === null) {
            return [];
        }

        const { block } = location;
        const canDuplicateHere =
            canDuplicateBlock(blocks, block) && (location.parent === null ? canAdd : canAddToColumn(blocks, location.parent.id, location.column));

        return [
            {
                key: 'move',
                label: t('landing_editor.action.move'),
                isDisabled: dropTargets(blocks, blockId).length === 0,
                onSelect: () => handleStartMove(blockId),
            },
            {
                key: 'duplicate',
                label: t('landing_editor.action.duplicate'),
                isDisabled: !canDuplicateHere,
                onSelect: () => {
                    setMenu(null);
                    handleDuplicate(blockId);
                },
            },
            {
                key: 'copy_style',
                label: t('landing_editor.action.copy_style'),
                isDisabled: !hasStyles(block.type),
                onSelect: () => handleCopyStyle(blockId),
            },
            {
                key: 'paste_style',
                label: t('landing_editor.action.paste_style'),
                isDisabled: !canPasteStyle(styleClipboard, block),
                onSelect: () => handlePasteStyle(blockId),
            },
            {
                key: 'remove',
                label: t('landing_editor.action.remove'),
                onSelect: () => {
                    setMenu(null);
                    setConfirmation({ kind: 'remove', blockId });
                },
            },
        ];
    };

    const activeDrop = moveMode === null ? dropHint : (moveMode.targets[moveMode.position] ?? null);
    const movingBlock = moveMode === null ? null : (locateBlock(blocks, moveMode.blockId)?.block ?? null);
    const menuBlock = menu === null ? null : (locateBlock(blocks, menu.blockId)?.block ?? null);

    /* ---- Persistencia ---- */

    /** Adopta lo que devuelve el servidor (ids definitivos y versión) conservando la selección por posición. */
    const adoptServerState = (serverBlocks: LandingBlockDraft[], serverVersion: number): void => {
        // La selección sigue al LUGAR del bloque (también dentro de una columna): los ids los fija el servidor.
        setSelectedId(idAtPath(serverBlocks, pathOf(blocks, selectedId)));
        setAddTarget(null);
        reset(serverBlocks);
        setVersion(serverVersion);
        setSavedSnapshot(JSON.stringify(serverBlocks));
        setErrors({});
    };

    const runSave = async (operation: 'save' | 'publish'): Promise<void> => {
        setStatus({ kind: 'busy', operation });
        setErrors({});

        try {
            const result: LandingSaveResult = operation === 'publish' ? await api.publish(blocks, version) : await api.saveDraft(blocks, version);

            if (result.ok) {
                adoptServerState(result.blocks, result.version);
                setHasUnpublished(operation === 'save');
                setStatus({ kind: 'success', operation });
                setHistoryKey((previous) => previous + 1);
            } else if (result.reason === 'conflict') {
                setStatus({
                    kind: 'conflict',
                    blocks: result.blocks,
                    version: result.version,
                });
            } else {
                setErrors(result.errors);
                setStatus({ kind: 'invalid' });
            }
        } catch {
            setStatus({ kind: 'error' });
        }
    };

    const runDiscard = async (): Promise<void> => {
        setConfirmation(null);
        setStatus({ kind: 'busy', operation: 'discard' });

        try {
            const result = await api.discard();

            adoptServerState(result.blocks, result.version);
            setHasUnpublished(false);
            setStatus({ kind: 'success', operation: 'discard' });
        } catch {
            setStatus({ kind: 'error' });
        }
    };

    const handleReloadFromServer = (): void => {
        if (status.kind === 'conflict') {
            adoptServerState(status.blocks, status.version);
            setStatus({ kind: 'idle' });
        }
    };

    const handleKeepMine = (): void => {
        if (status.kind === 'conflict') {
            setVersion(status.version);
            setStatus({ kind: 'idle' });
        }
    };

    /* ---- Plantillas guardadas e historial (plan 038, F5) ---- */

    const { listTemplates, saveTemplate, applyTemplate, deleteTemplate, listVersions, restoreVersion } = api;
    // Las plantillas son de la landing de un evento; la de una convocatoria no las ofrece.
    const hasTemplates = kind === 'event' && listTemplates !== undefined && saveTemplate !== undefined && applyTemplate !== undefined && deleteTemplate !== undefined;
    const hasHistory = listVersions !== undefined && restoreVersion !== undefined;

    useEffect(() => {
        if (!hasTemplates || listTemplates === undefined) {
            return;
        }

        let isCurrent = true;

        listTemplates()
            .then((result) => {
                if (isCurrent) {
                    setSavedTemplates(result.templates);
                }
            })
            .catch(() => {
                if (isCurrent) {
                    setTemplateError(t('landing_editor.templates.error'));
                }
            });

        return () => {
            isCurrent = false;
        };
    }, [hasTemplates, listTemplates, t]);

    const firstError = (errors: LandingFieldErrors): string[] => Object.values(errors).flat();

    /** Inserta los bloques de una plantilla tras la sección `afterIndex`: queda como cambio sin guardar. */
    const handleInsertTemplate = async (templateId: string, afterIndex: number | null): Promise<void> => {
        if (applyTemplate === undefined || !canAdd) {
            return;
        }

        setTemplateError(null);

        try {
            const result = await applyTemplate(templateId);

            if (!result.ok) {
                setTemplateError(firstError(result.errors).join(' '));

                return;
            }

            const at = insertIndexAfter(blocks, afterIndex);

            commit([...blocks.slice(0, at), ...result.blocks, ...blocks.slice(at)]);
            setSelectedId(result.blocks[0]?.id ?? null);
            setSidePanel('settings');
            setAnnouncement(t('landing_editor.templates.inserted', { count: String(result.blocks.length) }));
        } catch {
            setTemplateError(t('landing_editor.templates.error'));
        }
    };

    const handleDeleteTemplate = async (templateId: string): Promise<void> => {
        if (deleteTemplate === undefined) {
            return;
        }

        setTemplateError(null);

        try {
            const result = await deleteTemplate(templateId);

            if (result.ok) {
                setSavedTemplates((previous) => previous.filter((item) => item.id !== templateId));
            } else {
                setTemplateError(firstError(result.errors).join(' '));
            }
        } catch {
            setTemplateError(t('landing_editor.templates.error'));
        }
    };

    const handleSaveTemplate = async (name: string): Promise<void> => {
        if (saveTemplate === undefined || templateDraft === null) {
            return;
        }

        const section = templateDraft.blockId === null ? null : (locateBlock(blocks, templateDraft.blockId)?.block ?? null);
        const payload = templateDraft.scope === 'section' ? (section === null ? [] : [section]) : blocks;

        setTemplateDraft({ ...templateDraft, isBusy: true, errors: [] });

        try {
            const result = await saveTemplate(name, templateDraft.scope, payload);

            if (result.ok) {
                setSavedTemplates((previous) => [result.template, ...previous]);
                setTemplateDraft(null);
                setAnnouncement(t('landing_editor.templates.saved'));
            } else {
                setTemplateDraft({ ...templateDraft, isBusy: false, errors: firstError(result.errors) });
            }
        } catch {
            setTemplateDraft({ ...templateDraft, isBusy: false, errors: [t('landing_editor.templates.error')] });
        }
    };

    /** Restaura una versión del historial como borrador (el organizador ya confirmó). */
    const runRestore = async (versionId: string): Promise<void> => {
        setConfirmation(null);

        if (restoreVersion === undefined) {
            return;
        }

        setStatus({ kind: 'busy', operation: 'restore' });
        setErrors({});

        try {
            const result: LandingSaveResult = await restoreVersion(versionId, version);

            if (result.ok) {
                adoptServerState(result.blocks, result.version);
                setHasUnpublished(true);
                setStatus({ kind: 'success', operation: 'restore' });
                setHistoryKey((previous) => previous + 1);
            } else if (result.reason === 'conflict') {
                setStatus({ kind: 'conflict', blocks: result.blocks, version: result.version });
            } else {
                setErrors(result.errors);
                setStatus({ kind: 'invalid' });
            }
        } catch {
            setStatus({ kind: 'error' });
        }
    };

    const sectionTemplates = hasTemplates
        ? { items: savedTemplates, error: templateError, onDelete: (templateId: string) => void handleDeleteTemplate(templateId) }
        : undefined;

    const hasPendingWork = isDirty || hasUnpublished;

    return (
        <div className="landing-editor-root flex flex-col gap-4 text-text">
            <header className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
                <h1 className={HEADING_LG}>{t('landing_editor.title')}</h1>
                <div role="toolbar" aria-label={t('landing_editor.toolbar')} className="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                    <button
                        type="button"
                        disabled={isBusy || !canUndo}
                        onClick={handleUndo}
                        aria-keyshortcuts="Control+Z"
                        data-testid="undo"
                        className={cn(BUTTON_SECONDARY, FOCUS_RING)}
                    >
                        {t('landing_editor.action.undo')}
                    </button>
                    <button
                        type="button"
                        disabled={isBusy || !canRedo}
                        onClick={handleRedo}
                        aria-keyshortcuts="Control+Shift+Z Control+Y"
                        data-testid="redo"
                        className={cn(BUTTON_SECONDARY, FOCUS_RING)}
                    >
                        {t('landing_editor.action.redo')}
                    </button>
                    <button
                        type="button"
                        aria-pressed={isPreview}
                        onClick={() => setIsPreview((previous) => !previous)}
                        data-testid="preview-toggle"
                        className={cn(isPreview ? BUTTON_PRIMARY : BUTTON_SECONDARY, FOCUS_RING)}
                    >
                        {isPreview ? t('landing_editor.mode.edit') : t('landing_editor.mode.preview')}
                    </button>
                    <button
                        type="button"
                        disabled={isBusy || !isDirty}
                        onClick={() => void runSave('save')}
                        className={cn(BUTTON_SECONDARY, FOCUS_RING)}
                    >
                        {t('landing_editor.action.save_draft')}
                    </button>
                    <button
                        type="button"
                        disabled={isBusy || !hasPendingWork}
                        onClick={() => void runSave('publish')}
                        className={cn(BUTTON_PRIMARY, FOCUS_RING)}
                    >
                        {t('landing_editor.action.publish')}
                    </button>
                    <button
                        type="button"
                        disabled={isBusy || !hasPendingWork}
                        onClick={() => setConfirmation({ kind: 'discard' })}
                        className={cn(BUTTON_SECONDARY, FOCUS_RING)}
                    >
                        {t('landing_editor.action.discard')}
                    </button>
                    {hasTemplates && (
                        <button
                            type="button"
                            disabled={isBusy}
                            onClick={() => setTemplateDraft({ scope: 'landing', blockId: null, isBusy: false, errors: [] })}
                            data-testid="save-landing-template"
                            className={cn(BUTTON_SECONDARY, FOCUS_RING)}
                        >
                            {t('landing_editor.action.save_landing_template')}
                        </button>
                    )}
                    {publicUrl !== null && (
                        <a href={publicUrl} target="_blank" rel="noopener noreferrer" className={cn(BUTTON_SECONDARY, FOCUS_RING)}>
                            {t('landing_editor.action.view')}
                            <span className="sr-only"> {t('landing_editor.action.opens_new_tab')}</span>
                        </a>
                    )}
                </div>
            </header>

            <StatusLine
                status={status.kind === 'success' && isDirty ? { kind: 'idle' } : status}
                isDirty={isDirty}
                hasUnpublished={hasUnpublished}
                t={t}
            />

            {templateDraft !== null && (
                <SaveTemplateBar
                    scope={templateDraft.scope}
                    initialName=""
                    isBusy={templateDraft.isBusy}
                    errors={templateDraft.errors}
                    onSave={(name) => void handleSaveTemplate(name)}
                    onCancel={() => setTemplateDraft(null)}
                    t={t}
                />
            )}

            {status.kind === 'conflict' && (
                <div role="alert" className="flex flex-col gap-3 rounded-lg border border-warning bg-warning-bg p-4 text-warning">
                    <p className="text-base font-semibold">{t('landing_editor.conflict.title')}</p>
                    <p className="text-base">{t('landing_editor.conflict.body')}</p>
                    <div className="flex flex-col gap-2 sm:flex-row">
                        <button type="button" onClick={handleReloadFromServer} className={cn(BUTTON_SECONDARY, FOCUS_RING)}>
                            {t('landing_editor.conflict.reload')}
                        </button>
                        <button type="button" onClick={handleKeepMine} className={cn(BUTTON_SECONDARY, FOCUS_RING)}>
                            {t('landing_editor.conflict.keep_mine')}
                        </button>
                    </div>
                </div>
            )}

            {confirmation?.kind === 'discard' && (
                <ConfirmBar
                    title={t('landing_editor.confirm.discard_title')}
                    description={t('landing_editor.confirm.discard_body')}
                    confirmLabel={t('landing_editor.confirm.discard_confirm')}
                    cancelLabel={t('landing_editor.confirm.cancel')}
                    onConfirm={() => void runDiscard()}
                    onCancel={handleCancelConfirmation}
                />
            )}

            {confirmation?.kind === 'restore' && (
                <ConfirmBar
                    title={t('landing_editor.confirm.restore_title')}
                    description={t('landing_editor.confirm.restore_body')}
                    confirmLabel={t('landing_editor.confirm.restore_confirm')}
                    cancelLabel={t('landing_editor.confirm.cancel')}
                    onConfirm={() => void runRestore(confirmation.versionId)}
                    onCancel={handleCancelConfirmation}
                />
            )}

            {confirmation?.kind === 'template' && (
                <ConfirmBar
                    title={t('landing_editor.confirm.template_title')}
                    description={t('landing_editor.confirm.template_body')}
                    confirmLabel={t('landing_editor.confirm.template_confirm')}
                    cancelLabel={t('landing_editor.confirm.cancel')}
                    onConfirm={handleConfirmTemplate}
                    onCancel={handleCancelConfirmation}
                />
            )}

            {confirmation?.kind === 'remove' && (
                <ConfirmBar
                    title={t('landing_editor.confirm.remove_title')}
                    description={t('landing_editor.confirm.remove_body')}
                    confirmLabel={t('landing_editor.confirm.remove_confirm')}
                    cancelLabel={t('landing_editor.confirm.cancel')}
                    onConfirm={() => handleConfirmRemove(confirmation.blockId)}
                    onCancel={handleCancelConfirmation}
                />
            )}

            <div className={cn('grid gap-6', !isPreview && 'lg:grid-cols-[minmax(0,1fr)_24rem]')}>
                <section aria-labelledby="landing-canvas-title" className="flex min-w-0 flex-col gap-3">
                    <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end sm:justify-between">
                        <h2 id="landing-canvas-title" className={HEADING_LG}>
                            {t('landing_editor.canvas.title')}
                        </h2>
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-end">
                            {locales.length > 1 && (
                                <ChoiceField
                                    id="landing-view-locale"
                                    label={t('landing_editor.canvas.language')}
                                    value={locale}
                                    options={locales.map((code) => ({
                                        value: code,
                                        label: t(`languages.${code}`),
                                    }))}
                                    onChange={setLocale}
                                />
                            )}
                            <div role="group" aria-label={t('landing_editor.viewport.label')} className="flex gap-2">
                                {VIEWPORTS.map((option) => (
                                    <button
                                        key={option}
                                        type="button"
                                        aria-pressed={viewport === option}
                                        onClick={() => setViewport(option)}
                                        className={cn(viewport === option ? BUTTON_PRIMARY : BUTTON_SECONDARY, FOCUS_RING, 'px-3 text-sm sm:min-h-9')}
                                    >
                                        {t(`landing_editor.viewport.${option}`)}
                                    </button>
                                ))}
                            </div>
                        </div>
                    </div>
                    {!isPreview && <p className="text-sm text-text-muted">{t('landing_editor.canvas.help')}</p>}
                    {isPreview && (
                        <p role="status" data-testid="preview-note" className="text-sm text-text-muted">
                            {t('landing_editor.mode.preview_note')}
                        </p>
                    )}
                    {!isPreview && kind === 'call' && eventEditorUrl !== null && (
                        <p className="rounded-md border border-border bg-surface p-3 text-sm text-text">
                            {t('landing_editor.canvas.chrome_notice')}{' '}
                            <a href={eventEditorUrl} className={cn('font-semibold text-primary underline underline-offset-4', FOCUS_RING)}>
                                {t('landing_editor.canvas.chrome_link')}
                            </a>
                        </p>
                    )}
                    {!isPreview && moveMode !== null && movingBlock !== null && (
                        <div
                            role="group"
                            aria-label={t('landing_editor.move.label')}
                            data-testid="move-bar"
                            className="flex flex-col gap-3 rounded-md border border-primary bg-surface p-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between"
                        >
                            <p className="text-sm text-text">
                                {t('landing_editor.move.hint', {
                                    block: blockName(movingBlock),
                                })}
                            </p>
                            <div className="flex flex-col gap-2 sm:flex-row">
                                <button
                                    type="button"
                                    onClick={() => handleMoveStep(-1)}
                                    data-testid="move-prev"
                                    className={cn(BUTTON_SECONDARY, FOCUS_RING, 'px-3 text-sm sm:min-h-9')}
                                >
                                    {t('landing_editor.move.prev')}
                                </button>
                                <button
                                    type="button"
                                    onClick={() => handleMoveStep(1)}
                                    data-testid="move-next"
                                    className={cn(BUTTON_SECONDARY, FOCUS_RING, 'px-3 text-sm sm:min-h-9')}
                                >
                                    {t('landing_editor.move.next')}
                                </button>
                                <button
                                    type="button"
                                    onClick={handleMoveDrop}
                                    data-testid="move-drop"
                                    className={cn(BUTTON_PRIMARY, FOCUS_RING, 'px-3 text-sm sm:min-h-9')}
                                >
                                    {t('landing_editor.move.drop')}
                                </button>
                                <button
                                    type="button"
                                    onClick={handleMoveCancel}
                                    data-testid="move-cancel"
                                    className={cn(BUTTON_SECONDARY, FOCUS_RING, 'px-3 text-sm sm:min-h-9')}
                                >
                                    {t('landing_editor.move.cancel')}
                                </button>
                            </div>
                        </div>
                    )}
                    <div className="min-w-0 rounded-lg border border-editor-line bg-editor-canvas p-3 sm:p-6">
                        {blocks.length === 0 ? (
                            <div className="flex flex-col gap-3">
                                <p className="text-base text-text-muted">{t('landing_editor.canvas.empty')}</p>
                                {/* En una landing vacía también se puede soltar un widget o una estructura del panel. */}
                                <div
                                    onDragOver={(event) => {
                                        if (drag !== null && canDrop(drag, { kind: 'top', index: 0 })) {
                                            event.preventDefault();
                                            event.dataTransfer.dropEffect = 'copy';
                                        }
                                    }}
                                    onDrop={(event) => {
                                        event.preventDefault();
                                        handleDropAt({ kind: 'top', index: 0 });
                                    }}
                                >
                                    <AddSectionControl
                                        variant="end"
                                        isDisabled={!canAdd}
                                        onAdd={(structure) => handleAddContainer(structure, null)}
                                        templates={sectionTemplates === undefined ? undefined : { ...sectionTemplates, onInsert: (templateId) => void handleInsertTemplate(templateId, null) }}
                                        t={t}
                                    />
                                </div>
                            </div>
                        ) : (
                            <EditorCanvas
                                blocks={blocks}
                                selectedId={selectedId}
                                locale={locale}
                                defaultLocale={defaultLocale}
                                preview={preview}
                                viewport={viewport}
                                focusRequest={focusRequest}
                                canDuplicate={canAdd}
                                isPreview={isPreview}
                                onSelect={handleSelect}
                                onEdit={handleEdit}
                                onMove={handleMove}
                                onDuplicate={handleDuplicate}
                                onRemove={(blockId) => setConfirmation({ kind: 'remove', blockId })}
                                templates={sectionTemplates}
                                onInsertTemplate={(templateId, afterIndex) => void handleInsertTemplate(templateId, afterIndex)}
                                onSaveTemplate={
                                    hasTemplates ? (blockId) => setTemplateDraft({ scope: 'section', blockId, isBusy: false, errors: [] }) : undefined
                                }
                                onAddToColumn={handleAddToColumn}
                                onAddContainer={handleAddContainer}
                                drag={drag}
                                activeDrop={activeDrop}
                                movingId={moveMode?.blockId ?? null}
                                canDrop={(target) => drag !== null && canDrop(drag, target)}
                                onDragHover={handleDragHover}
                                onDropAt={handleDropAt}
                                onBlockDragStart={(blockId) => setDrag({ kind: 'block', id: blockId })}
                                onDragEnd={handleDragEnd}
                                onStartMove={handleStartMove}
                                onMoveStep={handleMoveStep}
                                onMoveDrop={handleMoveDrop}
                                onMoveCancel={handleMoveCancel}
                                onOpenMenu={handleOpenMenu}
                                t={t}
                            />
                        )}
                    </div>
                </section>

                <aside
                    aria-label={t('landing_editor.side.label')}
                    className={cn('flex min-w-0 flex-col gap-4 rounded-lg border border-border bg-surface p-4', isPreview && 'hidden')}
                >
                    <div role="group" aria-label={t('landing_editor.side.switch')} className="flex flex-wrap gap-2">
                        {(hasHistory ? (['settings', 'library', 'layers', 'history'] as const) : (['settings', 'library', 'layers'] as const)).map((option) => (
                            <button
                                key={option}
                                type="button"
                                aria-pressed={sidePanel === option}
                                onClick={() => setSidePanel(option)}
                                className={cn(sidePanel === option ? BUTTON_PRIMARY : BUTTON_SECONDARY, FOCUS_RING, 'flex-1 px-3 text-sm')}
                            >
                                {t(`landing_editor.side.${option}`)}
                            </button>
                        ))}
                    </div>
                    {callSettings !== null && api.saveCallSettings !== undefined && sidePanel === 'settings' && (
                        // Siempre montado (oculto con un bloque seleccionado) para no perder lo escrito al cambiar de selección.
                        <div hidden={selectedBlock !== null}>
                            <CallSettingsForm
                                settings={callSettings}
                                defaultLocale={defaultLocale}
                                activeLocale={locale}
                                onLocaleChange={setLocale}
                                onSave={api.saveCallSettings}
                                t={t}
                            />
                        </div>
                    )}
                    {callSettings !== null && sidePanel === 'settings' && selectedBlock !== null && (
                        <button type="button" onClick={() => setSelectedId(null)} className={cn(BUTTON_SECONDARY, FOCUS_RING, 'self-start')}>
                            {t('landing_editor.call_settings.back')}
                        </button>
                    )}
                    {sidePanel === 'history' && hasHistory && listVersions !== undefined ? (
                        <HistoryPanel
                            onLoad={listVersions}
                            onRestore={(item: LandingVersionSummary) => setConfirmation({ kind: 'restore', versionId: item.id })}
                            refreshKey={historyKey}
                            locale={locale}
                            isBusy={isBusy}
                            t={t}
                        />
                    ) : sidePanel === 'layers' ? (
                        <LayersPanel
                            blocks={blocks}
                            selectedId={selectedId}
                            locale={locale}
                            defaultLocale={defaultLocale}
                            onRename={handleRename}
                            onSelect={(blockId) => {
                                setSelectedId(blockId);
                                setAddTarget(null);
                            }}
                            t={t}
                        />
                    ) : sidePanel === 'library' ? (
                        <BlockLibrary
                            kind={kind}
                            canAdd={canAdd && !addTargetFull}
                            disabledTypes={typesAtLimit(blocks)}
                            onAdd={handleAdd}
                            onAddStructure={handleAddStructure}
                            target={addTarget === null ? null : { column: addTarget.column + 1 }}
                            onCancelTarget={() => setAddTarget(null)}
                            onDragStart={setDrag}
                            onDragEnd={handleDragEnd}
                            onApplyTemplate={template === null ? undefined : () => setConfirmation({ kind: 'template' })}
                            t={t}
                        />
                    ) : callSettings !== null && selectedBlock === null ? null : (
                        <BlockSettingsPanel
                            block={selectedBlock}
                            index={selectedIndex}
                            errorPath={selectedErrorPath}
                            onSelectBlock={handleSelect}
                            onAddToColumn={(column) => selectedBlock !== null && handleAddToColumn(selectedBlock.id, column)}
                            canAddMore={canAdd}
                            locales={locales}
                            defaultLocale={defaultLocale}
                            activeLocale={locale}
                            onLocaleChange={setLocale}
                            onChange={handleChangeBlock}
                            onUpload={(file) => api.uploadImage(file)}
                            menuCalls={preview.menuCalls}
                            categories={preview.categories}
                            sponsorGroups={preview.sponsors?.groups}
                            tracks={preview.tracks}
                            isMapConfigured={preview.mapsConfigured === true}
                            errors={errors}
                            viewport={viewport}
                            t={t}
                        />
                    )}
                </aside>
            </div>

            {menu !== null && menuBlock !== null && (
                <BlockContextMenu
                    label={t('landing_editor.menu.label', {
                        block: blockName(menuBlock),
                    })}
                    items={menuItems(menu.blockId)}
                    x={menu.x}
                    y={menu.y}
                    onClose={closeMenu}
                />
            )}

            <p role="status" aria-live="polite" className="sr-only" data-testid="announcer">
                {announcement}
            </p>
        </div>
    );
}

interface StatusLineProps {
    status: Status;
    isDirty: boolean;
    hasUnpublished: boolean;
    t: ReturnType<typeof createTranslate>;
}

/** Estado de la última operación y de los cambios pendientes, anunciado a los lectores de pantalla. */
function StatusLine({ status, isDirty, hasUnpublished, t }: StatusLineProps) {
    const message = statusMessage(status, isDirty, hasUnpublished, t);
    const isProblem = status.kind === 'error' || status.kind === 'invalid';

    return (
        <p
            role={isProblem ? 'alert' : 'status'}
            data-testid="editor-status"
            className={cn('text-base', isProblem ? 'font-semibold text-error' : 'text-text-muted')}
        >
            {message}
        </p>
    );
}

function statusMessage(status: Status, isDirty: boolean, hasUnpublished: boolean, t: StatusLineProps['t']): string {
    switch (status.kind) {
        case 'busy':
            return t(`landing_editor.status.busy_${status.operation}`);
        case 'success':
            return t(`landing_editor.status.success_${status.operation}`);
        case 'error':
            return t('landing_editor.status.error');
        case 'invalid':
            return t('landing_editor.status.invalid');
        case 'conflict':
            return t('landing_editor.status.conflict');
        case 'idle':
            if (isDirty) {
                return t('landing_editor.status.dirty');
            }

            return hasUnpublished ? t('landing_editor.status.unpublished') : t('landing_editor.status.clean');
    }
}
