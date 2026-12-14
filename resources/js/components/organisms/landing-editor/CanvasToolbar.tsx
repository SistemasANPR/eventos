import { WidgetIcon, type WidgetIconName } from '@/components/atoms/WidgetIcon';
import { FOCUS_RING } from '@/lib/classes';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';

interface CanvasToolbarProps {
    /** Nombre del bloque (para el nombre accesible de la barra). */
    name: string;
    /** `false` si la duplicación no cabe (tope de bloques de la landing). */
    canDuplicate: boolean;
    onMove: () => void;
    onEdit: () => void;
    onDuplicate: () => void;
    onRemove: () => void;
    /** «Guardar como plantilla» (plan 038, F5): solo en una sección del nivel superior y si el editor ofrece plantillas. */
    onSaveTemplate?: () => void;
    /** Abre el menú de más acciones, anclado al botón. */
    onMore: (button: HTMLButtonElement) => void;
    t: Translate;
}

const TOOL_BUTTON =
    'inline-flex size-8 items-center justify-center rounded text-primary-contrast transition hover:bg-primary-contrast/20 disabled:cursor-not-allowed disabled:opacity-50 pointer-coarse:size-11';

interface Tool {
    key: string;
    icon: WidgetIconName;
    label: string;
    shortcut?: string;
    isDisabled?: boolean;
    hasMenu?: boolean;
    onClick: (button: HTMLButtonElement) => void;
}

/**
 * Barra flotante compacta del elemento seleccionado en el lienzo: mover, editar, duplicar, eliminar y más acciones, solo con iconos y
 * una ayuda emergente (`title`). Cada botón ejecuta la acción real. Aparece únicamente con un elemento seleccionado, sobre su esquina
 * superior derecha, sin ocupar una fila entera. Usar en: `EditorCanvas`.
 */
export function CanvasToolbar({ name, canDuplicate, onMove, onEdit, onDuplicate, onRemove, onSaveTemplate, onMore, t }: CanvasToolbarProps) {
    const tools: Tool[] = [
        {
            key: 'move',
            icon: 'move',
            label: t('landing_editor.action.move'),
            shortcut: 'M',
            onClick: onMove,
        },
        {
            key: 'edit',
            icon: 'settings',
            label: t('landing_editor.action.edit'),
            onClick: onEdit,
        },
        {
            key: 'duplicate',
            icon: 'copy',
            label: t('landing_editor.action.duplicate'),
            shortcut: 'D',
            isDisabled: !canDuplicate,
            onClick: onDuplicate,
        },
        ...(onSaveTemplate === undefined
            ? []
            : [
                  {
                      key: 'template',
                      icon: 'folder' as const,
                      label: t('landing_editor.action.save_template'),
                      onClick: onSaveTemplate,
                  },
              ]),
        {
            key: 'remove',
            icon: 'trash',
            label: t('landing_editor.action.remove'),
            shortcut: 'Supr',
            onClick: onRemove,
        },
        {
            key: 'more',
            icon: 'more',
            label: t('landing_editor.action.more'),
            hasMenu: true,
            onClick: onMore,
        },
    ];

    return (
        <div
            role="toolbar"
            aria-label={t('landing_editor.canvas.actions', { block: name })}
            data-testid="canvas-toolbar"
            className="absolute right-2 top-2 z-20 flex items-center gap-0.5 rounded-md bg-primary p-1 shadow-md"
        >
            {tools.map((tool) => (
                <button
                    key={tool.key}
                    type="button"
                    title={tool.shortcut === undefined ? tool.label : `${tool.label} (${tool.shortcut})`}
                    disabled={tool.isDisabled}
                    aria-haspopup={tool.hasMenu ? 'menu' : undefined}
                    aria-keyshortcuts={tool.shortcut === undefined ? undefined : tool.shortcut === 'Supr' ? 'Delete' : tool.shortcut}
                    data-testid={`tool-${tool.key}`}
                    onClick={(event) => {
                        event.stopPropagation();
                        tool.onClick(event.currentTarget);
                    }}
                    className={cn(TOOL_BUTTON, FOCUS_RING, 'focus-visible:outline-primary-contrast')}
                >
                    <WidgetIcon name={tool.icon} className="size-4" />
                    <span className="sr-only">{tool.label}</span>
                </button>
            ))}
        </div>
    );
}
