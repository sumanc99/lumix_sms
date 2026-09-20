import type { AnswerPayload, SavedAnswer } from './types';

type Entry = {
    optionId: number | null;
    flagged: boolean;
    revision: number;
    syncedRevision: number;
};

export type AnswerSnapshot = Record<number, Entry>;

/**
 * The student's answers as the browser holds them. Every change bumps a
 * per-question revision; the server keeps only the highest revision it has
 * seen, so a save can be retried, repeated or arrive out of order without
 * doing harm. `syncedRevision` is the highest revision the server has
 * acknowledged, which is how the browser knows what is still to send.
 */
export class AnswerStore {
    private entries = new Map<number, Entry>();

    /**
     * Combines what the server holds with what this browser stored locally
     * (e.g. answers made while offline before a refresh): for each question
     * the higher revision wins, and a local one the server has not seen stays
     * pending.
     */
    hydrate(
        server: Record<number, SavedAnswer>,
        local: AnswerSnapshot = {},
    ): void {
        this.entries.clear();

        const ids = new Set(
            [...Object.keys(server), ...Object.keys(local)].map(Number),
        );

        for (const id of ids) {
            const remote = server[id];
            const stored = local[id];
            const remoteRevision = remote?.revision ?? 0;

            if (stored && stored.revision > remoteRevision) {
                this.entries.set(id, {
                    ...stored,
                    syncedRevision: remoteRevision,
                });
            } else if (remote) {
                this.entries.set(id, {
                    optionId: remote.option_id,
                    flagged: remote.flagged,
                    revision: remote.revision,
                    syncedRevision: remote.revision,
                });
            }
        }
    }

    select(questionId: number, optionId: number | null): void {
        const entry = this.entries.get(questionId);
        this.entries.set(questionId, {
            optionId,
            flagged: entry?.flagged ?? false,
            revision: (entry?.revision ?? 0) + 1,
            syncedRevision: entry?.syncedRevision ?? 0,
        });
    }

    toggleFlag(questionId: number): void {
        const entry = this.entries.get(questionId);
        this.entries.set(questionId, {
            optionId: entry?.optionId ?? null,
            flagged: !(entry?.flagged ?? false),
            revision: (entry?.revision ?? 0) + 1,
            syncedRevision: entry?.syncedRevision ?? 0,
        });
    }

    selected(questionId: number): number | null {
        return this.entries.get(questionId)?.optionId ?? null;
    }

    isFlagged(questionId: number): boolean {
        return this.entries.get(questionId)?.flagged ?? false;
    }

    isAnswered(questionId: number): boolean {
        return this.selected(questionId) !== null;
    }

    answeredCount(): number {
        return [...this.entries.values()].filter(
            (entry) => entry.optionId !== null,
        ).length;
    }

    /** Answers with a revision the server has not acknowledged yet. */
    pending(limit = 100): AnswerPayload[] {
        return [...this.entries.entries()]
            .filter(([, entry]) => entry.revision > entry.syncedRevision)
            .slice(0, limit)
            .map(([questionId, entry]) => ({
                question_id: questionId,
                option_id: entry.optionId,
                revision: entry.revision,
                flagged: entry.flagged,
            }));
    }

    pendingCount(): number {
        return this.pending(Number.MAX_SAFE_INTEGER).length;
    }

    allSynced(): boolean {
        return this.pendingCount() === 0;
    }

    /** The server said it now holds these revisions. */
    acknowledge(acknowledged: Record<string, number>): void {
        for (const [id, revision] of Object.entries(acknowledged)) {
            const entry = this.entries.get(Number(id));

            if (entry) {
                entry.syncedRevision = Math.max(entry.syncedRevision, revision);
            }
        }
    }

    /** The server says it is missing these; send them again. */
    markUnsynced(questionIds: number[]): void {
        for (const id of questionIds) {
            const entry = this.entries.get(id);

            if (entry) {
                entry.syncedRevision = 0;
            }
        }
    }

    /** question id -> the revision the browser believes is saved; the server checks it holds at least this. */
    manifest(): Record<number, number> {
        return Object.fromEntries(
            [...this.entries.entries()].map(([id, entry]) => [
                id,
                entry.revision,
            ]),
        );
    }

    snapshot(): AnswerSnapshot {
        return Object.fromEntries(
            [...this.entries.entries()].map(([id, entry]) => [
                id,
                { ...entry },
            ]),
        );
    }
}
