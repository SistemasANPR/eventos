import { useCallback, useEffect, useMemo, useState } from 'react';

import { ChoiceField } from '@/components/molecules/ChoiceField';
import { ConfirmBar } from '@/components/molecules/ConfirmBar';
import type { Viewport } from '@/components/molecules/ViewportFrame';
import { BlockLibrary } from '@/components/organisms/landing-editor/BlockLibrary';
import { BlockSettingsPanel } from '@/components/organisms/landing-editor/BlockSettingsPanel';
import { AddContainerControl } from '@/components/organisms/landing-editor/ContainerControls';
import { CallSettingsForm } from '@/components/organisms/landing-editor/CallSettingsForm';
import { EditorCanvas, type FocusRequest } from '@/components/organisms/landing-editor/EditorCanvas';
import { LayersPanel } from '@/components/organisms/landing-editor/LayersPanel';
import { BUTTON_PRIMARY, BUTTON_SECONDARY, FOCUS_RING, HEADING_LG } from '@/lib/classes';
import {
    addToColumn,
    canAddBlock,
    canAddToColumn,
    canDuplicateBlock,
    canNestContainer,
    COLUMN_STRUCTURES,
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
} from '@/types/landing';

export interface LandingEditorComponentProps extends LandingEditorProps {
    /** Persistencia: la conecta quien monta el editor (en el panel, con Livewire). */
    api: LandingEditorApi;
}

type Operation = 'save' | 'publish' | 'discard';

type Status =
    | { kind: 'idle' }
    | { kind: 'busy'; operation: Operation }
    | { kind: 'success'; operation: Operation }
    | { kind: 'error' }
    | { kind: 'invalid' }
    | { kind: 'conflict'; blocks: LandingBlockDraft[]; version: number };

type Confirmation = { kind: 'remove'; blockId: string } | { kind: 'discard' } | { kind: 'template' };

type SidePanel = 'settings' | 'library' | 'layers';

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

    const [blocks, setBlocks] = useState(initialBlocks);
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
    const [addTarget, setAddTarget] = useState<{ columnsId: string; column: number } | null>(null);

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
    };

    const handleMove = (blockId: string, direction: -1 | 1): void => {
        const location = locateBlock(blocks, blockId);

        // Dentro de una columna el bloque sube o baja solo dentro de ella.
        if (location !== null && location.parent !== null) {
            const target = location.index + direction;

            if (target < 0 || target >= location.siblings) {
                return;
            }

            setBlocks(moveInColumn(blocks, blockId, direction));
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

        setBlocks(moveBlock(blocks, index, direction));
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

            setBlocks(next);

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

        setBlocks(next);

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
            setBlocks(next);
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
        setBlocks(next);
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

        setBlocks(addToColumn(blocks, columnsId, column, created));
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

    /** Agrega un widget directamente a una columna vacía (los botones redondos del hueco, como «Botón»). */
    const handleAddWidget = (columnsId: string, column: number, type: LandingBlockType): void => {
        const created = createBlock(type, locales);

        if (!canAddToColumn(blocks, columnsId, column) || !isColumnChild(created) || typesAtLimit(blocks).includes(type)) {
            return;
        }

        insertIntoColumn(created, columnsId, column);
    };

    /** Elegir una estructura en el panel: con un hueco elegido entra anidada en él; sin hueco, como sección tras la seleccionada. */
    const handleAddStructure = (structure: ColumnStructure): void => {
        if (addTarget !== null) {
            handleNestContainer(addTarget.columnsId, addTarget.column, structure);

            return;
        }

        handleAddContainer(structure, selectedIndex === -1 ? null : selectedIndex);
    };

    const handleAdd = (type: LandingBlockType): void => {
        if (!canAdd || typesAtLimit(blocks).includes(type)) {
            return;
        }

        const created = createBlock(type, locales);

        // Un bloque de categoría nuevo parte de la primera categoría activa del evento (el organizador la cambia en Ajustes).
        if (created.type === 'category') {
            created.submissionTypeId = preview.categories?.find((category) => !category.archived)?.id ?? '';
        }

        // Con un hueco elegido, el bloque entra al final de esa columna (solo lo que cabe en una columna).
        if (addTarget !== null) {
            if (addTargetFull || !isColumnChild(created) || (created.type === 'columns' && !canNestContainer(blocks, addTarget.columnsId))) {
                return;
            }

            insertIntoColumn(created, addTarget.columnsId, addTarget.column);

            return;
        }

        // Tras el seleccionado o al final, pero siempre entre el encabezado (arriba) y el pie (abajo), que son fijos.
        const at = insertIndexAfter(blocks, selectedIndex === -1 ? null : selectedIndex);

        setBlocks([...blocks.slice(0, at), created, ...blocks.slice(at)]);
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

        setBlocks([...blocks.slice(0, at), created, ...blocks.slice(at)]);
        setSelectedId(created.id);
        setSidePanel('settings');
        setAddTarget(null);
        focusBlock(created.id);
        announcePosition('landing_editor.announce.added', created, at, blocks.length + 1);
    };

    /** Agrega un contenedor de una columna dentro de la columna de otro (hasta 4 niveles). */
    const handleNestContainer = (columnsId: string, column: number, structure: ColumnStructure | undefined = COLUMN_STRUCTURES[0]): void => {
        if (structure === undefined || !canAddToColumn(blocks, columnsId, column) || !canNestContainer(blocks, columnsId)) {
            return;
        }

        const created = createContainer(structure);

        setBlocks(addToColumn(blocks, columnsId, column, created));
        setAddTarget(null);
        setSelectedId(created.id);
        setSidePanel('settings');
        focusBlock(created.id);
        announcePosition('landing_editor.announce.added', created, 0, 1);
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
        setBlocks(fresh);
        setSelectedId(fresh[0]?.id ?? null);
        setAnnouncement(
            t('landing_editor.announce.template_applied', {
                total: String(fresh.length),
            }),
        );
    };

    const handleChangeBlock = (changed: LandingBlockDraft): void => setBlocks((current) => replaceBlock(current, changed));

    /** «Agregar bloque aquí» de una columna: abre la biblioteca para agregar a ese hueco. */
    const handleAddToColumn = (columnsId: string, column: number): void => {
        if (!canAddToColumn(blocks, columnsId, column)) {
            return;
        }

        setSelectedId(columnsId);
        setAddTarget({ columnsId, column });
        setSidePanel('library');
    };

    /* ---- Persistencia ---- */

    /** Adopta lo que devuelve el servidor (ids definitivos y versión) conservando la selección por posición. */
    const adoptServerState = (serverBlocks: LandingBlockDraft[], serverVersion: number): void => {
        // La selección sigue al LUGAR del bloque (también dentro de una columna): los ids los fija el servidor.
        setSelectedId(idAtPath(serverBlocks, pathOf(blocks, selectedId)));
        setAddTarget(null);
        setBlocks(serverBlocks);
        setVersion(serverVersion);
        setSavedSnapshot(JSON.stringify(serverBlocks));
        setErrors({});
    };

    const runSave = async (operation: 'save' | 'publish'): Promise<void> => {
        setStatus({ kind: 'busy', operation });
        setErrors({});

        try {
            const result: LandingSaveResult =
                operation === 'publish' ? await api.publish(blocks, version) : await api.saveDraft(blocks, version);

            if (result.ok) {
                adoptServerState(result.blocks, result.version);
                setHasUnpublished(operation === 'save');
                setStatus({ kind: 'success', operation });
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

    const hasPendingWork = isDirty || hasUnpublished;

    return (
        <div className="landing-editor-root flex flex-col gap-4 text-text">
            <header className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
                <h1 className={HEADING_LG}>{t('landing_editor.title')}</h1>
                <div role="toolbar" aria-label={t('landing_editor.toolbar')} className="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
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

            <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_24rem]">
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
                                        className={cn(
                                            viewport === option ? BUTTON_PRIMARY : BUTTON_SECONDARY,
                                            FOCUS_RING,
                                            'px-3 text-sm sm:min-h-9',
                                        )}
                                    >
                                        {t(`landing_editor.viewport.${option}`)}
                                    </button>
                                ))}
                            </div>
                        </div>
                    </div>
                    <p className="text-sm text-text-muted">{t('landing_editor.canvas.help')}</p>
                    {kind === 'call' && eventEditorUrl !== null && (
                        <p className="rounded-md border border-border bg-surface p-3 text-sm text-text">
                            {t('landing_editor.canvas.chrome_notice')}{' '}
                            <a href={eventEditorUrl} className={cn('font-semibold text-primary underline underline-offset-4', FOCUS_RING)}>
                                {t('landing_editor.canvas.chrome_link')}
                            </a>
                        </p>
                    )}
                    <div className="min-w-0 rounded-lg border border-border bg-bg p-3 sm:p-6">
                        {blocks.length === 0 ? (
                            <div className="flex flex-col gap-3">
                                <p className="text-base text-text-muted">{t('landing_editor.canvas.empty')}</p>
                                <AddContainerControl variant="zone" isDisabled={!canAdd} onAdd={(structure) => handleAddContainer(structure, null)} t={t} />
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
                                onSelect={handleSelect}
                                onMove={handleMove}
                                onDuplicate={handleDuplicate}
                                onRemove={(blockId) => setConfirmation({ kind: 'remove', blockId })}
                                onAddToColumn={handleAddToColumn}
                                onNestContainer={handleNestContainer}
                                onAddWidget={handleAddWidget}
                                onAddContainer={handleAddContainer}
                                t={t}
                            />
                        )}
                    </div>
                </section>

                <aside
                    aria-label={t('landing_editor.side.label')}
                    className="flex min-w-0 flex-col gap-4 rounded-lg border border-border bg-surface p-4"
                >
                    <div role="group" aria-label={t('landing_editor.side.switch')} className="flex gap-2">
                        {(['settings', 'library', 'layers'] as const).map((option) => (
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
                        <button
                            type="button"
                            onClick={() => setSelectedId(null)}
                            className={cn(BUTTON_SECONDARY, FOCUS_RING, 'self-start')}
                        >
                            {t('landing_editor.call_settings.back')}
                        </button>
                    )}
                    {sidePanel === 'layers' ? (
                        <LayersPanel
                            blocks={blocks}
                            selectedId={selectedId}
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
                            target={addTarget === null ? null : { column: addTarget.column + 1, canNestContainer: canNestContainer(blocks, addTarget.columnsId) }}
                            onCancelTarget={() => setAddTarget(null)}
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
                            errors={errors}
                            t={t}
                        />
                    )}
                </aside>
            </div>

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
