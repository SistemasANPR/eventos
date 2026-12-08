import { useId } from 'react';

import { WidgetIcon } from '@/components/atoms/WidgetIcon';
import { FOCUS_RING, HEADING_LG } from '@/lib/classes';
import { layerRows } from '@/lib/landing-blocks';
import { blockLabelKey } from '@/lib/landing-draft';
import { widgetIconFor } from '@/lib/landing-widgets';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type { LandingBlockDraft } from '@/types/landing';

interface LayersPanelProps {
    blocks: LandingBlockDraft[];
    selectedId: string | null;
    onSelect: (blockId: string) => void;
    t: Translate;
}

/**
 * Navegador de capas: el árbol de la landing (contenedores dentro de contenedores incluidos) como una lista con sangría por nivel.
 * Elegir una capa selecciona su bloque en el lienzo y abre sus ajustes.
 * Usar en: `LandingEditor`, pestaña «Capas» del panel lateral.
 */
export function LayersPanel({ blocks, selectedId, onSelect, t }: LayersPanelProps) {
    const headingId = useId();
    const rows = layerRows(blocks);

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
                    {rows.map(({ block, depth }) => (
                        <li key={block.id} style={{ paddingInlineStart: `${depth * 1}rem` }}>
                            <button
                                type="button"
                                aria-current={block.id === selectedId ? 'true' : undefined}
                                onClick={() => onSelect(block.id)}
                                data-testid={`layer-${block.id}`}
                                className={cn(
                                    'flex min-h-11 w-full items-center gap-2 rounded-md border px-2 text-left text-sm font-medium',
                                    block.id === selectedId
                                        ? 'border-primary bg-bg text-primary'
                                        : 'border-border bg-surface text-text hover:border-primary',
                                    FOCUS_RING,
                                )}
                            >
                                <WidgetIcon name={widgetIconFor(block.type)} className="size-5" />
                                <span>{t(blockLabelKey(block.type))}</span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
