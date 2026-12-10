import { useId, useState } from 'react';

import { WidgetIcon } from '@/components/atoms/WidgetIcon';
import { FOCUS_RING } from '@/lib/classes';
import { COLUMN_STRUCTURES, type ColumnStructure } from '@/lib/landing-blocks';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type { LandingTemplateSummary } from '@/types/landing';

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

/** Botón pequeño de la lista de plantillas: objetivo táctil de 44 px en pantallas táctiles. */
const TEMPLATE_BUTTON = 'inline-flex min-h-9 items-center rounded-md border border-editor-line bg-surface px-2 text-sm font-medium text-text pointer-coarse:min-h-11';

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

/** Las plantillas guardadas que ofrece el «+» (plan 038, F5): la lista, insertar una y eliminar una. */
export interface SectionTemplates {
    items: LandingTemplateSummary[];
    /** Hay un error al leer o usar las plantillas (se muestra junto a la lista). */
    error: string | null;
    onInsert: (templateId: string) => void;
    onDelete: (templateId: string) => void;
}

interface SectionOptionsProps {
    onPick: (structure: ColumnStructure) => void;
    templates?: SectionTemplates;
    t: Translate;
}

/** La lista de plantillas guardadas: insertar con un clic y eliminar con una confirmación en línea. */
function TemplateList({ templates, t }: { templates: SectionTemplates; t: Translate }) {
    const [pendingDelete, setPendingDelete] = useState<string | null>(null);

    return (
        <div data-testid="template-list" className="flex w-full flex-col gap-2 rounded-md border border-editor-line bg-surface p-2">
            {templates.error !== null && (
                <p role="alert" className="text-sm font-medium text-error">
                    {templates.error}
                </p>
            )}
            {templates.items.length === 0 ? (
                <p className="text-sm text-text-muted">{t('landing_editor.templates.empty')}</p>
            ) : (
                <ul className="flex flex-col gap-1">
                    {templates.items.map((item) => (
                        <li key={item.id} className="flex flex-wrap items-center gap-2 text-sm">
                            <span className="min-w-0 flex-1 truncate font-medium text-text">{item.name}</span>
                            <span className="text-xs text-text-muted">{t(`landing_editor.templates.scope_${item.scope}`)}</span>
                            {pendingDelete === item.id ? (
                                <>
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setPendingDelete(null);
                                            templates.onDelete(item.id);
                                        }}
                                        data-testid={`template-delete-confirm-${item.id}`}
                                        className={cn(TEMPLATE_BUTTON, 'border-error text-error', FOCUS_RING)}
                                    >
                                        {t('landing_editor.templates.delete_confirm')}
                                    </button>
                                    <button type="button" onClick={() => setPendingDelete(null)} className={cn(TEMPLATE_BUTTON, FOCUS_RING)}>
                                        {t('landing_editor.confirm.cancel')}
                                    </button>
                                </>
                            ) : (
                                <>
                                    <button
                                        type="button"
                                        onClick={() => templates.onInsert(item.id)}
                                        data-testid={`template-insert-${item.id}`}
                                        className={cn(TEMPLATE_BUTTON, 'text-primary', FOCUS_RING)}
                                    >
                                        {t('landing_editor.templates.insert')}
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setPendingDelete(item.id)}
                                        data-testid={`template-delete-${item.id}`}
                                        className={cn(TEMPLATE_BUTTON, FOCUS_RING)}
                                    >
                                        {t('landing_editor.templates.delete')}
                                    </button>
                                </>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

/**
 * Las opciones de una sección nueva: una zona, dos columnas, tres columnas y, si el editor ofrece plantillas (landing de un evento), una
 * plantilla guardada de la organización. Sin plantillas disponibles (landing de una convocatoria) no hay tarjeta. Usar en: `AddSectionControl`.
 */
function SectionOptions({ onPick, templates, t }: SectionOptionsProps) {
    const [showTemplates, setShowTemplates] = useState(false);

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
            {templates !== undefined && (
                <>
                    <li>
                        <button
                            type="button"
                            aria-expanded={showTemplates}
                            onClick={() => setShowTemplates(!showTemplates)}
                            data-testid="structure-template"
                            className={cn(
                                'flex h-full min-w-24 flex-col items-center gap-1 rounded-md border border-editor-line bg-surface p-2 text-xs font-medium text-text hover:border-primary',
                                FOCUS_RING,
                            )}
                        >
                            <WidgetIcon name="folder" className="h-8 w-12" />
                            <span>{t('landing_editor.container.option.template')}</span>
                        </button>
                    </li>
                    {showTemplates && (
                        <li className="basis-full">
                            <TemplateList templates={templates} t={t} />
                        </li>
                    )}
                </>
            )}
        </ul>
    );
}

interface AddSectionControlProps {
    /** `between`: el «+» que aparece al pasar el cursor entre dos secciones; `end`: el botón claro «Agregar sección» al final de la landing. */
    variant: 'between' | 'end';
    /** Agrega una sección con la estructura elegida. */
    onAdd: (structure: ColumnStructure) => void;
    isDisabled: boolean;
    /** Plantillas guardadas de la organización (plan 038, F5); sin ellas no se ofrece la tarjeta «Plantilla guardada». */
    templates?: SectionTemplates;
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
export function AddSectionControl({ variant, onAdd, isDisabled, templates, isOpen, onOpenChange, t }: AddSectionControlProps) {
    const [ownOpen, setOwnOpen] = useState(false);
    const panelId = useId();
    const open = isOpen ?? ownOpen;
    const setOpen = (next: boolean): void => (onOpenChange === undefined ? setOwnOpen(next) : onOpenChange(next));

    const handlePick = (structure: ColumnStructure): void => {
        setOpen(false);
        onAdd(structure);
    };

    const handleInsert = (templateId: string): void => {
        setOpen(false);
        templates?.onInsert(templateId);
    };

    const panel = (
        <div id={panelId} hidden={!open} className="w-full max-w-lg self-center">
            {open && <SectionOptions onPick={handlePick} templates={templates === undefined ? undefined : { ...templates, onInsert: handleInsert }} t={t} />}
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
