import type { AnswerSnapshot } from './answer-store';
import type { ClientEvent } from './types';

export type AttemptSnapshot = {
    answers: AnswerSnapshot;
    events: ClientEvent[];
    savedAt: number;
};

const DB_NAME = 'lumix-cbt';
const STORE = 'attempts';
const memory = new Map<number, AttemptSnapshot>();

function open(): Promise<IDBDatabase> {
    return new Promise((resolve, reject) => {
        if (typeof indexedDB === 'undefined') {
            reject(new Error('IndexedDB is not available'));

            return;
        }

        const request = indexedDB.open(DB_NAME, 1);

        request.onupgradeneeded = () => request.result.createObjectStore(STORE);
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

async function run<T>(
    mode: IDBTransactionMode,
    work: (store: IDBObjectStore) => IDBRequest<T>,
): Promise<T> {
    const db = await open();

    return new Promise<T>((resolve, reject) => {
        const request = work(db.transaction(STORE, mode).objectStore(STORE));

        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    }).finally(() => db.close());
}

/**
 * The answers and unreported events of an attempt, kept in this browser
 * (IndexedDB) so they survive a refresh or a dropped connection. It holds
 * only the student's own choices - never questions' correct answers, which
 * the browser is never sent - and is removed once the attempt is submitted.
 * If IndexedDB is unavailable (some private modes) it falls back to memory,
 * which still protects against a lost connection but not a refresh.
 */
export async function loadSnapshot(
    attemptId: number,
): Promise<AttemptSnapshot | null> {
    try {
        return (
            ((await run('readonly', (store) => store.get(attemptId))) as
                | AttemptSnapshot
                | undefined) ?? null
        );
    } catch {
        return memory.get(attemptId) ?? null;
    }
}

export async function saveSnapshot(
    attemptId: number,
    snapshot: AttemptSnapshot,
): Promise<void> {
    memory.set(attemptId, snapshot);

    try {
        await run('readwrite', (store) => store.put(snapshot, attemptId));
    } catch {
        // memory copy above is the fallback
    }
}

export async function clearSnapshot(attemptId: number): Promise<void> {
    memory.delete(attemptId);

    try {
        await run('readwrite', (store) => store.delete(attemptId));
    } catch {
        // nothing more to do
    }
}
