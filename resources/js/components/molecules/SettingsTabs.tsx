import { useState, type KeyboardEvent, type ReactNode } from 'react';

import { FOCUS_RING, TAB_BUTTON, TAB_LIST } from '@/lib/classes';
import { cn } from '@/lib/utils';

export interface SettingsTab {
    id: string;
    label: string;
    /** El contenido de la pestaña; solo se monta el de la pestaña activa. */
    panel: ReactNode;
}

interface SettingsTabsProps {
    /** Prefijo único: de él salen los `id` de las pestañas y de sus paneles. */
    id: string;
    /** Nombre accesible del grupo de pestañas. */
    label: string;
    tabs: SettingsTab[];
    /** Pestaña con que se abre; por omisión, la primera. */
    initial?: string;
}

/**
 * Pestañas de los ajustes de un bloque (Contenido, Estilo, Avanzado), con el patrón WAI-ARIA: `tablist`, `tab` y `tabpanel`, flechas
 * izquierda y derecha, Inicio y Fin. Solo se monta el panel de la pestaña activa.
 * Usar en: los formularios de ajustes de `BlockSettingsPanel`. Para cambiar de idioma, `LocaleTabs`.
 */
export function SettingsTabs({ id, label, tabs, initial }: SettingsTabsProps) {
    const [activeId, setActiveId] = useState(initial ?? tabs[0]?.id ?? '');
    const active = tabs.find((tab) => tab.id === activeId) ?? tabs[0];

    const select = (tabId: string): void => {
        setActiveId(tabId);
        document.getElementById(`${id}-tab-${tabId}`)?.focus();
    };

    const handleKeyDown = (event: KeyboardEvent<HTMLButtonElement>, index: number): void => {
        const last = tabs.length - 1;
        const target =
            event.key === 'ArrowRight'
                ? (index + 1) % tabs.length
                : event.key === 'ArrowLeft'
                  ? (index - 1 + tabs.length) % tabs.length
                  : event.key === 'Home'
                    ? 0
                    : event.key === 'End'
                      ? last
                      : null;

        if (target === null) {
            return;
        }

        event.preventDefault();
        const next = tabs[target];

        if (next !== undefined) {
            select(next.id);
        }
    };

    if (active === undefined) {
        return null;
    }

    return (
        <div className="flex flex-col gap-4">
            <div role="tablist" aria-label={label} className={TAB_LIST}>
                {tabs.map((tab, index) => {
                    const isActive = tab.id === active.id;

                    return (
                        <button
                            key={tab.id}
                            id={`${id}-tab-${tab.id}`}
                            type="button"
                            role="tab"
                            aria-selected={isActive}
                            aria-controls={`${id}-panel-${tab.id}`}
                            tabIndex={isActive ? 0 : -1}
                            onClick={() => setActiveId(tab.id)}
                            onKeyDown={(event) => handleKeyDown(event, index)}
                            className={cn(
                                TAB_BUTTON,
                                FOCUS_RING,
                                isActive ? 'border-primary text-primary' : 'border-transparent text-text-muted hover:text-text',
                            )}
                        >
                            {tab.label}
                        </button>
                    );
                })}
            </div>
            <div
                id={`${id}-panel-${active.id}`}
                role="tabpanel"
                aria-labelledby={`${id}-tab-${active.id}`}
                tabIndex={0}
                className={cn('flex flex-col gap-4', FOCUS_RING)}
            >
                {active.panel}
            </div>
        </div>
    );
}
