/**
 * Historial de deshacer y rehacer (plan 038, F3). Guarda estados completos, no operaciones: el borrador se edita siempre con copias
 * nuevas (nunca se muta), así que cada estado comparte casi todo con el anterior y guardar 100 es barato.
 */
export interface History<T> {
    past: T[];
    present: T;
    future: T[];
    /** Clave del último cambio: dos cambios seguidos con la misma clave y poco tiempo entre sí son un solo paso (teclear en un campo). */
    lastKey: string | null;
    lastAt: number;
}

/** Máximo de pasos que se pueden deshacer. */
export const HISTORY_LIMIT = 100;

/** Milisegundos máximos entre dos cambios con la misma clave para que cuenten como uno solo. */
export const COALESCE_MS = 1000;

export function createHistory<T>(present: T): History<T> {
    return { past: [], present, future: [], lastKey: null, lastAt: 0 };
}

/**
 * Registra un cambio nuevo: el estado de antes pasa al pasado y lo que se había deshecho se descarta. Con `key`, un cambio seguido de
 * otro con la misma clave (dentro de `COALESCE_MS`) reemplaza al anterior en vez de sumar un paso. Un estado igual al actual no hace nada.
 */
export function commit<T>(history: History<T>, next: T, key: string | null, at: number): History<T> {
    if (Object.is(next, history.present)) {
        return history;
    }

    const isSameBurst = key !== null && key === history.lastKey && at - history.lastAt < COALESCE_MS;

    return {
        past: isSameBurst ? history.past : [...history.past, history.present].slice(-HISTORY_LIMIT),
        present: next,
        future: [],
        lastKey: key,
        lastAt: at,
    };
}

export function canUndo<T>(history: History<T>): boolean {
    return history.past.length > 0;
}

export function canRedo<T>(history: History<T>): boolean {
    return history.future.length > 0;
}

/** Vuelve al estado anterior; lo de ahora queda para rehacer. Sin pasado, no hace nada. */
export function undo<T>(history: History<T>): History<T> {
    const previous = history.past[history.past.length - 1];

    if (previous === undefined) {
        return history;
    }

    return {
        past: history.past.slice(0, -1),
        present: previous,
        future: [history.present, ...history.future],
        lastKey: null,
        lastAt: 0,
    };
}

/** Reaplica lo último que se deshizo. Sin futuro, no hace nada. */
export function redo<T>(history: History<T>): History<T> {
    const [next, ...rest] = history.future;

    if (next === undefined) {
        return history;
    }

    return {
        past: [...history.past, history.present],
        present: next,
        future: rest,
        lastKey: null,
        lastAt: 0,
    };
}
