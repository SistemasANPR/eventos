import { canRedo, canUndo, COALESCE_MS, commit, createHistory, HISTORY_LIMIT, redo, undo } from '@/lib/landing-history';

describe('undo and redo history (plan 038, F3)', () => {
    it('CA-038-8: undo returns to the previous state and redo reapplies exactly what was undone', () => {
        let history = createHistory('a');

        history = commit(history, 'b', null, 0);
        history = commit(history, 'c', null, 0);

        expect(history.present).toBe('c');

        history = undo(history);
        expect(history.present).toBe('b');

        history = undo(history);
        expect(history.present).toBe('a');
        expect(canUndo(history)).toBe(false);

        history = redo(history);
        history = redo(history);
        expect(history.present).toBe('c');
        expect(canRedo(history)).toBe(false);
    });

    it('CA-038-8: a new change after undoing drops what could be redone', () => {
        let history = commit(commit(createHistory('a'), 'b', null, 0), 'c', null, 0);

        history = undo(history);
        history = commit(history, 'x', null, 0);

        expect(history.present).toBe('x');
        expect(canRedo(history)).toBe(false);
        expect(undo(history).present).toBe('b');
    });

    it('CA-038-8: with nothing to undo or redo, the history stays the same', () => {
        const history = createHistory('a');

        expect(undo(history)).toBe(history);
        expect(redo(history)).toBe(history);
    });

    it('CA-038-8: committing the same state again adds no step', () => {
        const history = createHistory('a');

        expect(commit(history, 'a', null, 0)).toBe(history);
    });

    it('CA-038-8: quick edits of one block with the same key are a single step; another key or a pause starts a new one', () => {
        let history = createHistory('a');

        history = commit(history, 'b', 'edit:1', 0);
        history = commit(history, 'c', 'edit:1', 200);
        history = commit(history, 'd', 'edit:1', 400);

        expect(undo(history).present).toBe('a');

        history = commit(history, 'e', 'edit:2', 500);
        expect(undo(history).present).toBe('d');

        history = commit(history, 'f', 'edit:2', 500 + COALESCE_MS + 1);
        expect(undo(history).present).toBe('e');
    });

    it('CA-038-8: keeps at most HISTORY_LIMIT steps, dropping the oldest', () => {
        let history = createHistory(0);

        for (let step = 1; step <= HISTORY_LIMIT + 20; step++) {
            history = commit(history, step, null, 0);
        }

        expect(history.past).toHaveLength(HISTORY_LIMIT);
        expect(history.past[0]).toBe(20);
    });
});
