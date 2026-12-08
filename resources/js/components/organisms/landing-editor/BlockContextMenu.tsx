import { type KeyboardEvent, useEffect, useRef } from 'react';

import { FOCUS_RING } from '@/lib/classes';
import { cn } from '@/lib/utils';

/** Una acción del menú de un bloque. */
export interface BlockMenuItem {
    key: string;
    label: string;
    onSelect: () => void;
    isDisabled?: boolean;
}

interface BlockContextMenuProps {
    /** Nombre accesible del menú («Acciones del bloque …»). */
    label: string;
    items: readonly BlockMenuItem[];
    /** Posición en pantalla (coordenadas del visor) donde se abre: el puntero o el botón que lo abrió. */
    x: number;
    y: number;
    /** Se cierra: con `true` (Escape, Tab) el foco vuelve al bloque; con `false` (clic fuera) se queda donde el usuario lo puso. */
    onClose: (restoreFocus: boolean) => void;
}

/** Ancho y alto aproximados del menú, para que no se salga de la pantalla al abrirlo cerca del borde. */
const MENU_WIDTH = 224;
const ITEM_HEIGHT = 44;

/**
 * Menú de acciones de un bloque del lienzo (plan 038, F3): duplicar, mover, copiar y pegar estilos, eliminar. Se abre con clic
 * derecho, con el botón «Más acciones» o con la tecla de menú; las flechas, Inicio y Fin recorren las acciones, Enter elige y Escape lo
 * cierra. Usar en: `LandingEditor`.
 */
export function BlockContextMenu({ label, items, x, y, onClose }: BlockContextMenuProps) {
    const menu = useRef<HTMLDivElement>(null);
    const left = Math.max(8, Math.min(x, window.innerWidth - MENU_WIDTH - 8));
    const top = Math.max(8, Math.min(y, window.innerHeight - items.length * ITEM_HEIGHT - 16));

    useEffect(() => {
        const buttons = menu.current?.querySelectorAll<HTMLButtonElement>('button:not(:disabled)');

        buttons?.[0]?.focus();
    }, []);

    useEffect(() => {
        // Un clic o un toque fuera del menú lo cierra.
        const close = (event: PointerEvent): void => {
            if (event.target instanceof Node && menu.current?.contains(event.target) !== true) {
                onClose(false);
            }
        };

        document.addEventListener('pointerdown', close);

        return () => document.removeEventListener('pointerdown', close);
    }, [onClose]);

    const handleKeyDown = (event: KeyboardEvent<HTMLDivElement>): void => {
        const buttons = Array.from(menu.current?.querySelectorAll<HTMLButtonElement>('button:not(:disabled)') ?? []);
        const current = buttons.findIndex((button) => button === document.activeElement);
        const focusAt = (position: number): void => {
            event.preventDefault();
            buttons[(position + buttons.length) % buttons.length]?.focus();
        };

        if (event.key === 'ArrowDown') {
            focusAt(current + 1);
        } else if (event.key === 'ArrowUp') {
            focusAt(current - 1);
        } else if (event.key === 'Home') {
            focusAt(0);
        } else if (event.key === 'End') {
            focusAt(buttons.length - 1);
        } else if (event.key === 'Escape' || event.key === 'Tab') {
            event.preventDefault();
            onClose(true);
        }
    };

    return (
        <div
            ref={menu}
            role="menu"
            tabIndex={-1}
            aria-label={label}
            data-testid="block-menu"
            onKeyDown={handleKeyDown}
            style={{ position: 'fixed', left, top, width: MENU_WIDTH }}
            className="z-50 flex flex-col gap-1 rounded-lg border border-border bg-surface p-1 shadow-lg"
        >
            {items.map((item) => (
                <button
                    key={item.key}
                    type="button"
                    role="menuitem"
                    disabled={item.isDisabled}
                    data-testid={`block-menu-${item.key}`}
                    onClick={item.onSelect}
                    className={cn(
                        'min-h-11 w-full rounded-md px-3 text-left text-sm font-medium text-text enabled:hover:bg-bg disabled:cursor-not-allowed disabled:opacity-50',
                        FOCUS_RING,
                    )}
                >
                    {item.label}
                </button>
            ))}
        </div>
    );
}
