import { useCallback, useReducer } from 'react';

import { canRedo, canUndo, commit, createHistory, type History, redo, undo } from '@/lib/landing-history';
import type { LandingBlockDraft } from '@/types/landing';

type Update = LandingBlockDraft[] | ((current: LandingBlockDraft[]) => LandingBlockDraft[]);

type Action =
    | { type: 'commit'; update: Update; key: string | null; at: number }
    | { type: 'undo' }
    | { type: 'redo' }
    | { type: 'reset'; blocks: LandingBlockDraft[] };

function reduce(history: History<LandingBlockDraft[]>, action: Action): History<LandingBlockDraft[]> {
    switch (action.type) {
        case 'commit':
            return commit(
                history,
                typeof action.update === 'function' ? action.update(history.present) : action.update,
                action.key,
                action.at,
            );
        case 'undo':
            return undo(history);
        case 'redo':
            return redo(history);
        case 'reset':
            return createHistory(action.blocks);
    }
}

/**
 * Borrador del editor de landings con deshacer y rehacer (plan 038, F3). `commit` registra un cambio (con una clave, los cambios
 * seguidos de un mismo bloque cuentan como un solo paso); `reset` adopta lo que devuelve el servidor y borra el historial, porque
 * el servidor cambia los ids de los bloques al guardar.
 */
export function useLandingHistory(initial: LandingBlockDraft[]) {
    const [history, dispatch] = useReducer(reduce, initial, createHistory);

    const commitBlocks = useCallback(
        (update: Update, key: string | null = null): void => dispatch({ type: 'commit', update, key, at: Date.now() }),
        [],
    );
    const undoBlocks = useCallback((): void => dispatch({ type: 'undo' }), []);
    const redoBlocks = useCallback((): void => dispatch({ type: 'redo' }), []);
    const reset = useCallback((blocks: LandingBlockDraft[]): void => dispatch({ type: 'reset', blocks }), []);

    return {
        blocks: history.present,
        commit: commitBlocks,
        undo: undoBlocks,
        redo: redoBlocks,
        reset,
        canUndo: canUndo(history),
        canRedo: canRedo(history),
    };
}
