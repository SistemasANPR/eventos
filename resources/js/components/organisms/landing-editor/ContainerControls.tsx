import { useId, useState } from 'react';

import { WidgetIcon } from '@/components/atoms/WidgetIcon';
import { FOCUS_RING } from '@/lib/classes';
import { COLUMN_STRUCTURES, type ColumnStructure } from '@/lib/landing-blocks';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';

/** Ancho relativo de cada columna de una estructura, para dibujar su vista en miniatura. */
const STRUCTURE_WIDTHS: Record<ColumnStructure['id'], readonly number[]> = {
    one: [1],
    two: [1, 1],
    three: [1, 1, 1],
    four: [1, 1, 1, 1],
    thirty_seventy: [1, 2],
    seventy_thirty: [2, 1],
};

/** Las estructuras que ofrece el «+» entre secciones: una zona, dos columnas y tres columnas (la simplificación del plan 038). */
const SECTION_STRUCTURES: readonly ColumnStructure['id'][] = ['one', 'two', 'three'];

/** Botón redondo y pequeño del lienzo (el «+» entre secciones): objetivo táctil de 44 px en pantallas táctiles. */
const ROUND_BUTTON =
    'inline-flex size-8 items-center justify-center rounded-full border border-editor-line bg-surface text-primary shadow-sm transition hover:border-primary hover:bg-primary hover:text-primary-contrast pointer-coarse:size-11';

/** Vista en miniatura de una estructura: tantas cajas como columnas, con sus anchos. */
function StructureIcon({ structure }: { structure: ColumnStructure }) {
    const widths = STRUCTURE_WIDTHS[structure.id];
    const total = widths.reduce((sum, width) => sum + width, 0);
    const space = 2;
    const usable = 24 - space * (widths.length + 1);
    // Cada caja empieza donde termina la anterior más el espacio: se calcula sin reasignar variables durante el dibujo.
    const boxes = widths.map((width, position) => {
        const before = widths.slice(0, position).reduce((sum, previous) => sum + previous, 0);

        return {
            position,
            x: space + (usable * before) / total + space * position,
            width: (usable * width) / total,
        };
    });

    return (
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" className="h-8 w-12 shrink-0 text-text-muted" fill="currentColor">
            {boxes.map((box) => (
                <rect key={box.position} x={box.x} y={5} width={box.width} height={14} rx={1.5} />
            ))}
        </svg>
    );
}

interface SectionOptionsProps {
    onPick: (structure: ColumnStructure) => void;
    t: Translate;
}

/**
 * Las opciones de una sección nueva: una zona, dos columnas, tres columnas y, más adelante, una plantilla guardada (hoy deshabilitada con
 * «Próximamente»: no hay plantillas guardadas todavía, así que no ofrece una acción falsa). Usar en: `AddSectionControl`.
 */
function SectionOptions({ onPick, t }: SectionOptionsProps) {
    return (
        <ul className="flex flex-wrap items-stretch justify-center gap-2" aria-label={t('landing_editor.container.structures')}>
            {SECTION_STRUCTURES.map((id) => {
                const structure = COLUMN_STRUCTURES.find((candidate) => candidate.id === id);

                return structure === undefined ? null : (
                    <li key={id}>
                        <button
                            type="button"
                            onClick={() => onPick(structure)}
                            data-testid={`structure-${id}`}
                            className={cn(
                                'flex h-full min-w-24 flex-col items-center gap-1 rounded-md border border-editor-line bg-surface p-2 text-xs font-medium text-text hover:border-primary',
                                FOCUS_RING,
                            )}
                        >
                            <StructureIcon structure={structure} />
                            <span>{t(`landing_editor.container.option.${id}`)}</span>
                        </button>
                    </li>
                );
            })}
            <li>
                <button
                    type="button"
                    disabled
                    data-testid="structure-template"
                    className="flex h-full min-w-24 cursor-not-allowed flex-col items-center gap-1 rounded-md border border-dashed border-editor-line bg-surface/60 p-2 text-xs font-medium text-text-muted"
                >
                    <WidgetIcon name="folder" className="h-8 w-12" />
                    <span>{t('landing_editor.container.option.template')}</span>
                    <span className="text-[0.7rem] font-normal">{t('landing_editor.library.soon')}</span>
                </button>
            </li>
        </ul>
    );
}

interface AddSectionControlProps {
    /** `between`: el «+» que aparece al pasar el cursor entre dos secciones; `end`: el botón claro «Agregar sección» al final de la landing. */
    variant: 'between' | 'end';
    /** Agrega una sección con la estructura elegida. */
    onAdd: (structure: ColumnStructure) => void;
    isDisabled: boolean;
    /** Con estos dos el padre controla cuál control está abierto (solo hay una zona de inserción activa); sin ellos el control lo decide solo. */
    isOpen?: boolean;
    onOpenChange?: (isOpen: boolean) => void;
    t: Translate;
}

/**
 * Control para agregar una sección en el lienzo: entre dos secciones, un «+» discreto que aparece al pasar el cursor (siempre visible
 * en pantallas táctiles); al final de la landing, un botón claro «Agregar sección». Ambos abren las mismas opciones (una zona, dos
 * columnas, tres columnas). Usar en: `EditorCanvas`, `LandingEditor` (landing vacía).
 */
export function AddSectionControl({ variant, onAdd, isDisabled, isOpen, onOpenChange, t }: AddSectionControlProps) {
    const [ownOpen, setOwnOpen] = useState(false);
    const panelId = useId();
    const open = isOpen ?? ownOpen;
    const setOpen = (next: boolean): void => (onOpenChange === undefined ? setOwnOpen(next) : onOpenChange(next));

    const handlePick = (structure: ColumnStructure): void => {
        setOpen(false);
        onAdd(structure);
    };

    const panel = (
        <div id={panelId} hidden={!open} className="w-full max-w-lg self-center">
            {open && <SectionOptions onPick={handlePick} t={t} />}
        </div>
    );

    if (variant === 'between') {
        return (
            <div className="group/insert flex flex-col gap-2 py-1" data-testid="add-section-between-area">
                <div className="flex items-center gap-3">
                    <span
                        className={cn(
                            'h-px flex-1 bg-editor-line opacity-0 transition group-focus-within/insert:opacity-100 group-hover/insert:opacity-100 pointer-coarse:opacity-100',
                            open && 'opacity-100',
                        )}
                        aria-hidden="true"
                    />
                    <button
                        type="button"
                        disabled={isDisabled}
                        aria-expanded={open}
                        aria-controls={panelId}
                        onClick={() => setOpen(!open)}
                        data-testid="add-section-between"
                        className={cn(
                            ROUND_BUTTON,
                            'opacity-0 group-hover/insert:opacity-100 focus-visible:opacity-100 pointer-coarse:opacity-100 disabled:cursor-not-allowed disabled:opacity-60',
                            open && 'opacity-100',
                            FOCUS_RING,
                        )}
                    >
                        <WidgetIcon name="plus" className="size-4" />
                        <span className="sr-only">{t('landing_editor.container.add_section')}</span>
                    </button>
                    <span
                        className={cn(
                            'h-px flex-1 bg-editor-line opacity-0 transition group-focus-within/insert:opacity-100 group-hover/insert:opacity-100 pointer-coarse:opacity-100',
                            open && 'opacity-100',
                        )}
                        aria-hidden="true"
                    />
                </div>
                {panel}
            </div>
        );
    }

    return (
        <div className="flex flex-col gap-3 py-3" data-testid="add-section-end-area">
            <div className="flex items-center gap-3">
                <span className="h-px flex-1 bg-editor-line" aria-hidden="true" />
                <button
                    type="button"
                    disabled={isDisabled}
                    aria-expanded={open}
                    aria-controls={panelId}
                    onClick={() => setOpen(!open)}
                    data-testid="add-section-end"
                    className={cn(
                        'inline-flex min-h-11 items-center gap-2 rounded-full border border-editor-line bg-surface px-4 text-sm font-semibold text-primary shadow-sm transition hover:border-primary disabled:cursor-not-allowed disabled:opacity-60 sm:min-h-9',
                        FOCUS_RING,
                    )}
                >
                    <WidgetIcon name="plus" className="size-4" />
                    {t('landing_editor.container.add_section')}
                </button>
                <span className="h-px flex-1 bg-editor-line" aria-hidden="true" />
            </div>
            {panel}
        </div>
    );
}

interface AddWidgetZoneProps {
    label: string;
    /** Texto solo para lectores de pantalla (a qué columna se agrega). */
    description?: string;
    isDisabled?: boolean;
    testId?: string;
    onClick: () => void;
}

/**
 * La única zona de inserción de una columna vacía: un «+ Agregar widget» (como en Elementor) que abre la biblioteca y que también recibe
 * un widget arrastrado desde ella. Cuando la columna ya tiene un widget esta zona desaparece. Usar en: `EditorCanvas`, columnas sin bloques.
 */
export function AddWidgetZone({ label, description, isDisabled, testId, onClick }: AddWidgetZoneProps) {
    return (
        <button
            type="button"
            disabled={isDisabled}
            onClick={onClick}
            data-testid={testId}
            className={cn(
                'flex min-h-24 w-full flex-col items-center justify-center gap-1 rounded-md border border-dashed border-editor-line bg-surface/70 p-4 text-sm font-medium text-text-muted transition hover:border-primary hover:text-primary disabled:cursor-not-allowed disabled:opacity-60',
                FOCUS_RING,
            )}
        >
            <WidgetIcon name="plus" className="size-5" />
            <span>{label}</span>
            {description !== undefined && <span className="sr-only">{description}</span>}
        </button>
    );
}
