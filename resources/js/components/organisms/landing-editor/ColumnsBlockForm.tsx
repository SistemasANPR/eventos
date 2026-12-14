import { useState } from 'react';

import { ChoiceField } from '@/components/molecules/ChoiceField';
import { BUTTON_SECONDARY, EDITOR_ITEM_FIELDSET, FOCUS_RING } from '@/lib/classes';
import { blocksToMove, LANDING_LIMITS, resizeColumns } from '@/lib/landing-blocks';
import { blockLabelKey } from '@/lib/landing-draft';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type { DraftColumnsBlock, LandingAlign, LandingColumnRatio, LandingGap, LandingJustify, LandingLayout } from '@/types/landing';

interface ColumnsBlockFormProps {
    block: DraftColumnsBlock;
    onChange: (block: DraftColumnsBlock) => void;
    /** Selecciona un bloque de una columna: sus ajustes se editan en este mismo panel. */
    onSelectBlock: (blockId: string) => void;
    /** Abre la biblioteca para agregar un bloque a esa columna (desde 0). */
    onAddToColumn: (column: number) => void;
    /** `false` si la landing llegó a su máximo de bloques. */
    canAddMore: boolean;
    fieldId: (name: string) => string;
    t: Translate;
}

type ResizeNotice = { kind: 'moved'; count: number; column: number } | { kind: 'blocked'; count: number } | null;

/**
 * Ajustes del contenedor «Columnas / Contenedor» (plan 033, DA-12): número de columnas (1 a 4), relación de anchos (solo con dos),
 * alineación vertical y espacio entre columnas, y la lista de los bloques de cada columna para seleccionarlos o agregar uno.
 * Al bajar el número de columnas, los bloques de las que sobran pasan a la última (nunca se borran); si no caben, el cambio se
 * rechaza y se avisa. Los textos y datos de cada bloque se editan seleccionándolo. Usar en: `BlockSettingsPanel`.
 */
export function ColumnsBlockForm({ block, onChange, onSelectBlock, onAddToColumn, canAddMore, fieldId, t }: ColumnsBlockFormProps) {
    const [notice, setNotice] = useState<ResizeNotice>(null);

    const handleCount = (value: string): void => {
        const count = Number(value);
        const moving = blocksToMove(block, count);
        const next = resizeColumns(block, count);

        if (next === null) {
            setNotice({ kind: 'blocked', count: moving });

            return;
        }

        setNotice(moving > 0 ? { kind: 'moved', count: moving, column: count } : null);
        onChange(next);
    };

    return (
        <>
            <p className="text-base text-text-muted">{t('landing_editor.settings.columns_note')}</p>
            <ChoiceField
                id={fieldId('count')}
                label={t('landing_editor.field.columns_count')}
                value={String(block.columns.length)}
                options={Array.from({ length: LANDING_LIMITS.maxColumns - LANDING_LIMITS.minColumns + 1 }, (_, offset) => {
                    const count = LANDING_LIMITS.minColumns + offset;

                    return { value: String(count), label: t('landing_editor.option.columns_count', { count: String(count) }) };
                })}
                onChange={handleCount}
            />
            <div role="status" aria-live="polite">
                {notice?.kind === 'moved' && (
                    <p className="text-sm text-text-muted">
                        {t('landing_editor.field.columns_moved', { count: String(notice.count), column: String(notice.column) })}
                    </p>
                )}
                {notice?.kind === 'blocked' && (
                    <p role="alert" className="text-sm font-medium text-error">
                        {t('landing_editor.field.columns_blocked', {
                            count: String(notice.count),
                            max: String(LANDING_LIMITS.columnBlocks),
                        })}
                    </p>
                )}
            </div>
            <ChoiceField<LandingLayout>
                id={fieldId('layout')}
                label={t('landing_editor.field.columns_layout')}
                value={block.layout}
                options={[
                    { value: 'grid', label: t('landing_editor.option.layout_grid') },
                    { value: 'flex', label: t('landing_editor.option.layout_flex') },
                ]}
                onChange={(layout) => onChange({ ...block, layout })}
            />
            {block.layout === 'flex' && (
                <ChoiceField<LandingJustify>
                    id={fieldId('justify')}
                    label={t('landing_editor.field.columns_justify')}
                    value={block.justify}
                    options={[
                        { value: 'start', label: t('landing_editor.option.justify_start') },
                        { value: 'center', label: t('landing_editor.option.justify_center') },
                        { value: 'end', label: t('landing_editor.option.justify_end') },
                        { value: 'between', label: t('landing_editor.option.justify_between') },
                    ]}
                    onChange={(justify) => onChange({ ...block, justify })}
                />
            )}
            {block.layout === 'grid' && block.columns.length === 2 && (
                <ChoiceField<LandingColumnRatio>
                    id={fieldId('ratio')}
                    label={t('landing_editor.field.columns_ratio')}
                    value={block.ratio}
                    options={[
                        { value: '50-50', label: t('landing_editor.option.ratio_50_50') },
                        { value: '33-67', label: t('landing_editor.option.ratio_33_67') },
                        { value: '67-33', label: t('landing_editor.option.ratio_67_33') },
                    ]}
                    onChange={(ratio) => onChange({ ...block, ratio })}
                />
            )}
            <ChoiceField<LandingAlign>
                id={fieldId('valign')}
                label={t('landing_editor.field.columns_valign')}
                value={block.valign}
                options={[
                    { value: 'start', label: t('landing_editor.option.valign_start') },
                    { value: 'center', label: t('landing_editor.option.valign_center') },
                ]}
                onChange={(valign) => onChange({ ...block, valign })}
            />
            <ChoiceField<LandingGap>
                id={fieldId('gap')}
                label={t('landing_editor.field.columns_gap')}
                value={block.gap}
                options={[
                    { value: 'sm', label: t('landing_editor.option.size_sm') },
                    { value: 'md', label: t('landing_editor.option.size_md') },
                    { value: 'lg', label: t('landing_editor.option.size_lg') },
                ]}
                onChange={(gap) => onChange({ ...block, gap })}
            />
            {block.columns.map((column, position) => {
                const number = position + 1;
                const isFull = column.blocks.length >= LANDING_LIMITS.columnBlocks;

                return (
                    <fieldset key={column.id} className={EDITOR_ITEM_FIELDSET}>
                        <legend className="px-1 text-sm font-semibold text-text">
                            {t('landing_editor.field.column', { number: String(number) })}
                        </legend>
                        {column.blocks.length === 0 ? (
                            <p className="text-sm text-text-muted">{t('landing_editor.field.column_empty')}</p>
                        ) : (
                            <ul className="flex flex-col gap-2">
                                {column.blocks.map((child) => (
                                    <li key={child.id}>
                                        <button
                                            type="button"
                                            onClick={() => onSelectBlock(child.id)}
                                            className={cn(BUTTON_SECONDARY, FOCUS_RING, 'w-full justify-start px-3 text-sm')}
                                        >
                                            {t('landing_editor.field.column_pick', { block: t(blockLabelKey(child.type)) })}
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                        <button
                            type="button"
                            disabled={isFull || !canAddMore}
                            onClick={() => onAddToColumn(position)}
                            className={cn(BUTTON_SECONDARY, FOCUS_RING, 'self-start px-3 text-sm')}
                        >
                            {t('landing_editor.field.column_add', { number: String(number) })}
                        </button>
                        {isFull && (
                            <p className="text-sm text-text-muted">
                                {t('landing_editor.field.column_full', { max: String(LANDING_LIMITS.columnBlocks) })}
                            </p>
                        )}
                    </fieldset>
                );
            })}
        </>
    );
}
