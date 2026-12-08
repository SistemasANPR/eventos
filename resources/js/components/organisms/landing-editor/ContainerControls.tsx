import { useId, useState } from 'react';

import { WidgetIcon, type WidgetIconName } from '@/components/atoms/WidgetIcon';
import { FOCUS_RING } from '@/lib/classes';
import { COLUMN_STRUCTURES, type ColumnStructure } from '@/lib/landing-blocks';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';

/** Botón redondo de un icono en el lienzo (agregar, estructuras, widgets rápidos): objetivo táctil de 44 px. */
const CIRCLE_BUTTON =
    'inline-flex size-11 items-center justify-center rounded-full border border-border-input bg-surface text-text transition hover:border-primary hover:text-primary disabled:cursor-not-allowed disabled:opacity-60';

/** Hueco punteado del lienzo (columna vacía, zona para agregar un contenedor). */
const DASHED_SLOT =
    'flex flex-col items-center justify-center gap-3 rounded-md border border-dashed border-border-input bg-surface/60 p-4 text-center';

/** Ancho relativo de cada columna de una estructura, para dibujar su vista en miniatura. */
const STRUCTURE_WIDTHS: Record<ColumnStructure['id'], readonly number[]> = {
    one: [1],
    two: [1, 1],
    three: [1, 1, 1],
    four: [1, 1, 1, 1],
    thirty_seventy: [1, 2],
    seventy_thirty: [2, 1],
};

/** Vista en miniatura de una estructura: tantas cajas como columnas, con sus anchos. */
function StructureIcon({ structure }: { structure: ColumnStructure }) {
    const widths = STRUCTURE_WIDTHS[structure.id];
    const total = widths.reduce((sum, width) => sum + width, 0);
    const space = 2;
    const usable = 24 - space * (widths.length + 1);
    // Cada caja empieza donde termina la anterior más el espacio: se calcula sin reasignar variables durante el dibujo.
    const boxes = widths.map((width, position) => {
        const before = widths.slice(0, position).reduce((sum, previous) => sum + previous, 0);

        return { position, x: space + (usable * before) / total + space * position, width: (usable * width) / total };
    });

    return (
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" className="h-8 w-12 shrink-0 text-text-muted" fill="currentColor">
            {boxes.map((box) => (
                <rect key={box.position} x={box.x} y={5} width={box.width} height={14} rx={1.5} />
            ))}
        </svg>
    );
}

interface StructurePickerProps {
    onPick: (structure: ColumnStructure) => void;
    t: Translate;
}

/**
 * Selector de estructura de un contenedor nuevo (como en Elementor): una columna, dos iguales, tres, cuatro, 30/70 y 70/30, cada una
 * con su vista en miniatura. Usar en: `AddContainerControl`.
 */
export function StructurePicker({ onPick, t }: StructurePickerProps) {
    return (
        <ul className="grid grid-cols-3 gap-2" aria-label={t('landing_editor.container.structures')}>
            {COLUMN_STRUCTURES.map((structure) => (
                <li key={structure.id}>
                    <button
                        type="button"
                        onClick={() => onPick(structure)}
                        data-testid={`structure-${structure.id}`}
                        className={cn(
                            'flex w-full flex-col items-center gap-1 rounded-md border border-border-input bg-surface p-2 text-xs font-medium text-text hover:border-primary',
                            FOCUS_RING,
                        )}
                    >
                        <StructureIcon structure={structure} />
                        <span>{t(`landing_editor.container.structure.${structure.id}`)}</span>
                    </button>
                </li>
            ))}
        </ul>
    );
}

interface AddContainerControlProps {
    /** `zone`: el área punteada grande bajo la última sección; `bar`: la línea fina entre dos secciones. */
    variant: 'zone' | 'bar';
    /** Agrega un contenedor con la estructura elegida (una columna con el «+»). */
    onAdd: (structure: ColumnStructure) => void;
    isDisabled: boolean;
    t: Translate;
}

/**
 * Control para agregar un contenedor en el lienzo: el «+» agrega uno de una columna y la carpeta abre el selector de estructuras.
 * Se ofrece debajo de cada sección (línea fina) y, bajo la última, como un área punteada con los dos botones redondos.
 * Usar en: `EditorCanvas`, `LandingEditor` (landing vacía).
 */
export function AddContainerControl({ variant, onAdd, isDisabled, t }: AddContainerControlProps) {
    const [isOpen, setIsOpen] = useState(false);
    const panelId = useId();
    const single = COLUMN_STRUCTURES[0];

    const handlePick = (structure: ColumnStructure): void => {
        setIsOpen(false);
        onAdd(structure);
    };

    const buttons = (
        <div className="flex items-center justify-center gap-3">
            <button
                type="button"
                disabled={isDisabled || single === undefined}
                onClick={() => single !== undefined && handlePick(single)}
                data-testid={`add-container-${variant}`}
                className={cn(CIRCLE_BUTTON, FOCUS_RING)}
            >
                <WidgetIcon name="plus" />
                <span className="sr-only">{t('landing_editor.container.add')}</span>
            </button>
            <button
                type="button"
                disabled={isDisabled}
                aria-expanded={isOpen}
                aria-controls={panelId}
                onClick={() => setIsOpen((open) => !open)}
                data-testid={`add-container-structures-${variant}`}
                className={cn(CIRCLE_BUTTON, FOCUS_RING)}
            >
                <WidgetIcon name="folder" />
                <span className="sr-only">{t('landing_editor.container.choose_structure')}</span>
            </button>
        </div>
    );

    const picker = (
        <div id={panelId} hidden={!isOpen} className="w-full max-w-md">
            {isOpen && <StructurePicker onPick={handlePick} t={t} />}
        </div>
    );

    if (variant === 'bar') {
        return (
            <div className="flex flex-col items-center gap-2 py-2" data-testid="add-container-bar-area">
                <div className="flex w-full items-center gap-3 text-text-muted">
                    <span className="h-px flex-1 border-t border-dashed border-border-input" aria-hidden="true" />
                    {buttons}
                    <span className="h-px flex-1 border-t border-dashed border-border-input" aria-hidden="true" />
                </div>
                {picker}
            </div>
        );
    }

    return (
        <div className={cn(DASHED_SLOT, 'min-h-32')} data-testid="add-container-zone-area">
            <p className="text-sm font-medium text-text-muted">{t('landing_editor.container.zone_hint')}</p>
            {buttons}
            {picker}
        </div>
    );
}

/** Una acción redonda del hueco vacío de una columna. */
export interface SlotAction {
    key: string;
    label: string;
    icon: WidgetIconName;
    onClick: () => void;
    isDisabled?: boolean;
    testId?: string;
}

interface ContainerSlotProps {
    actions: readonly SlotAction[];
    hint: string;
    testId?: string;
}

/**
 * Hueco vacío de una columna, como el de Elementor: un área punteada con botones redondos de icono (agregar un widget, un botón, un
 * contenedor) y una línea de ayuda.
 * Usar en: `EditorCanvas`, dentro de cada columna sin bloques.
 */
export function ContainerSlot({ actions, hint, testId }: ContainerSlotProps) {
    return (
        <div className={cn(DASHED_SLOT, 'min-h-28')} data-testid={testId}>
            <div className="flex flex-wrap items-center justify-center gap-3">
                {actions.map((action) => (
                    <button
                        key={action.key}
                        type="button"
                        disabled={action.isDisabled}
                        onClick={action.onClick}
                        data-testid={action.testId}
                        className={cn(CIRCLE_BUTTON, FOCUS_RING)}
                    >
                        <WidgetIcon name={action.icon} />
                        <span className="sr-only">{action.label}</span>
                    </button>
                ))}
            </div>
            <p className="text-xs text-text-muted">{hint}</p>
        </div>
    );
}
