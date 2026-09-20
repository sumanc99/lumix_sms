import { describe, expect, it, vi } from 'vitest';
import { AnswerStore } from './answer-store';
import { ApiFailure, NetworkFailure, type AttemptApi } from './api';
import { AttemptClock, formatRemaining } from './clock';
import { EventQueue } from './event-queue';
import { SyncEngine, type SyncHandlers, type Timers } from './sync-engine';
import type {
    AttemptState,
    EventsResponse,
    SaveResponse,
    SyncStatus,
} from './types';

const state = (overrides: Partial<AttemptState> = {}): AttemptState => ({
    status: 'in_progress',
    finalized_reason: null,
    server_now: '2026-01-01T10:00:00Z',
    expires_at: '2026-01-01T10:30:00Z',
    seconds_remaining: 1800,
    sync_grace_seconds: 90,
    violations: 0,
    violation_limit: 3,
    cbt_status: 'live',
    ...overrides,
});

describe('AttemptClock', () => {
    it("counts down from the server's seconds using only the monotonic clock", () => {
        let t = 1000;
        const clock = new AttemptClock(() => t);

        clock.sync(600);
        t += 90_000;

        expect(clock.remainingSeconds()).toBe(510);
        expect(clock.isExpired()).toBe(false);
    });

    it('is unaffected by the device date being changed', () => {
        let t = 0;
        const clock = new AttemptClock(() => t);
        clock.sync(60);

        vi.useFakeTimers();
        vi.setSystemTime(new Date('2999-01-01T00:00:00Z')); // a student sets the clock forward (or back)
        t += 10_000;
        vi.useRealTimers();

        expect(clock.remainingSeconds()).toBe(50);
    });

    it('is corrected by the server on every sync, and never goes below zero', () => {
        let t = 0;
        const clock = new AttemptClock(() => t);

        clock.sync(100);
        t += 30_000;
        clock.sync(40); // the server says less time is left (e.g. it counted while the tab slept)

        expect(clock.remainingSeconds()).toBe(40);

        t += 60_000;

        expect(clock.remainingMs()).toBe(0);
        expect(clock.isExpired()).toBe(true);
    });

    it('formats minutes and hours', () => {
        expect(formatRemaining(75)).toBe('01:15');
        expect(formatRemaining(3725)).toBe('1:02:05');
        expect(formatRemaining(-5)).toBe('00:00');
    });
});

describe('AnswerStore', () => {
    it('bumps a revision on every change and reports what is still to send', () => {
        const store = new AnswerStore();

        store.select(1, 10);
        store.select(1, 11);
        store.select(2, 20);

        expect(store.pending()).toEqual([
            { question_id: 1, option_id: 11, revision: 2, flagged: false },
            { question_id: 2, option_id: 20, revision: 1, flagged: false },
        ]);
        expect(store.answeredCount()).toBe(2);
        expect(store.allSynced()).toBe(false);
    });

    it('only treats what the server acknowledged as saved, so a change made in flight is still sent', () => {
        const store = new AnswerStore();

        store.select(1, 10); // revision 1 goes out ...
        const sent = store.pending();
        store.select(1, 11); // ... and the student changes their mind before the reply
        store.acknowledge({ 1: sent[0].revision });

        expect(store.pending()).toEqual([
            { question_id: 1, option_id: 11, revision: 2, flagged: false },
        ]);

        store.acknowledge({ 1: 2 });

        expect(store.allSynced()).toBe(true);
        expect(store.manifest()).toEqual({ 1: 2 });
    });

    it('merges the server with locally stored answers: the higher revision wins, unsynced local ones stay pending', () => {
        const store = new AnswerStore();

        store.hydrate(
            {
                1: { option_id: 10, revision: 2, flagged: false },
                2: { option_id: 20, revision: 5, flagged: true },
            },
            {
                1: {
                    optionId: 99,
                    flagged: false,
                    revision: 4,
                    syncedRevision: 1,
                }, // made offline, newer than the server's
                2: {
                    optionId: 88,
                    flagged: false,
                    revision: 3,
                    syncedRevision: 3,
                }, // older than the server's
                3: {
                    optionId: 30,
                    flagged: false,
                    revision: 1,
                    syncedRevision: 0,
                }, // only exists locally
            },
        );

        expect(store.selected(1)).toBe(99);
        expect(store.selected(2)).toBe(20);
        expect(store.isFlagged(2)).toBe(true);
        expect(store.selected(3)).toBe(30);
        expect(store.pending().map((p) => p.question_id)).toEqual([1, 3]);
    });

    it('can be told the server is missing answers, and flags a question', () => {
        const store = new AnswerStore();
        store.select(1, 10);
        store.acknowledge({ 1: 1 });
        store.markUnsynced([1]);
        store.toggleFlag(2);

        expect(store.pending().map((p) => p.question_id)).toEqual([1, 2]);
        expect(store.isFlagged(2)).toBe(true);
        expect(store.isAnswered(2)).toBe(false);
    });
});

describe('EventQueue', () => {
    it('gives events ids, drops acknowledged ones, and ignores duplicates when restored', () => {
        let n = 0;
        const queue = new EventQueue(
            () => `e${++n}`,
            () => new Date('2026-01-01T10:00:00Z'),
        );

        queue.push('tab_hidden');
        queue.push('offline');
        queue.acknowledge(['e1']);

        expect(queue.pending().map((e) => e.id)).toEqual(['e2']);

        queue.restore([
            { id: 'e2', type: 'offline', occurred_at: 'x' },
            { id: 'e9', type: 'online', occurred_at: 'x' },
        ]);

        expect(queue.pending().map((e) => e.id)).toEqual(['e2', 'e9']);
    });
});

/** A hand-driven clock for the sync engine's timers. */
class FakeTimers implements Timers {
    private next = 1;
    private tasks = new Map<number, { at: number; run: () => void }>();
    now = 0;

    setTimeout(callback: () => void, ms: number): unknown {
        const id = this.next++;
        this.tasks.set(id, { at: this.now + ms, run: callback });

        return id;
    }

    clearTimeout(handle: unknown): void {
        this.tasks.delete(handle as number);
    }

    async advance(ms: number): Promise<void> {
        const target = this.now + ms;

        for (;;) {
            const due = [...this.tasks.entries()]
                .filter(([, t]) => t.at <= target)
                .sort((a, b) => a[1].at - b[1].at)[0];

            if (!due) {
                break;
            }

            this.now = due[1].at;
            this.tasks.delete(due[0]);
            due[1].run();
            await Promise.resolve();
            await new Promise((r) => setTimeout(r, 0));
        }

        this.now = target;
    }
}

function harness(api: Partial<AttemptApi>) {
    const store = new AnswerStore();
    const events = new EventQueue();
    const timers = new FakeTimers();
    const statuses: SyncStatus[] = [];
    const fatal: string[] = [];
    const eventOutcomes: string[] = [];
    const handlers: SyncHandlers = {
        onStatus: (s) => statuses.push(s),
        onState: () => undefined,
        onEvents: (r) => eventOutcomes.push(r.outcome),
        onFatal: (code) => fatal.push(code),
    };
    const fullApi: AttemptApi = {
        saveAnswers: async () =>
            ({ ...state(), acknowledged: {}, saved: 0 }) as SaveResponse,
        recordEvents: async () =>
            ({ ...state(), outcome: 'ok' }) as EventsResponse,
        heartbeat: async () => state(),
        submit: async () => ({ ...state(), answered: 0, total: 0 }),
        release: () => undefined,
        ...api,
    };
    const engine = new SyncEngine(
        store,
        events,
        fullApi,
        handlers,
        timers,
        400,
    );

    return {
        store,
        events,
        timers,
        statuses,
        fatal,
        eventOutcomes,
        engine,
        api: fullApi,
    };
}

const ack = (
    batch: { question_id: number; revision: number }[],
): SaveResponse =>
    ({
        ...state(),
        acknowledged: Object.fromEntries(
            batch.map((a) => [a.question_id, a.revision]),
        ),
        saved: batch.length,
    }) as SaveResponse;

describe('SyncEngine', () => {
    it('sends changes after a short pause, once, and ends up fully synchronised', async () => {
        const saveAnswers = vi.fn(async (batch) => ack(batch));
        const h = harness({ saveAnswers });

        h.store.select(1, 10);
        h.engine.notifyChange();
        h.store.select(2, 20);
        h.engine.notifyChange();
        await h.timers.advance(500);

        expect(saveAnswers).toHaveBeenCalledTimes(1);
        expect(saveAnswers.mock.calls[0][0]).toHaveLength(2);
        expect(h.store.allSynced()).toBe(true);
        expect(h.engine.getStatus()).toBe('synced');
        expect(h.statuses).toEqual(['syncing', 'synced']);
    });

    it('keeps answering possible offline, backs off, and sends everything (latest revisions) when the connection returns', async () => {
        let online = false;
        const sent: number[][] = [];
        const saveAnswers = vi.fn(
            async (batch: { question_id: number; revision: number }[]) => {
                if (!online) {
                    throw new NetworkFailure('offline');
                }

                sent.push(batch.map((a) => a.revision));

                return ack(batch);
            },
        );
        const h = harness({ saveAnswers });

        h.store.select(1, 10);
        h.engine.notifyChange();
        await h.timers.advance(500);

        expect(h.engine.getStatus()).toBe('offline');
        expect(h.store.pendingCount()).toBe(1);

        h.store.select(1, 11); // answered again while offline
        h.store.select(2, 20);
        await h.timers.advance(2000); // first retry, still offline
        expect(h.engine.getStatus()).toBe('offline');

        online = true;
        await h.timers.advance(4000); // second retry succeeds

        expect(sent).toEqual([[2, 1]]); // one request carrying the latest revision of each answer
        expect(h.store.allSynced()).toBe(true);
        expect(h.engine.getStatus()).toBe('synced');
    });

    it('reports "unable to synchronise" after repeated failures but keeps everything and keeps trying', async () => {
        const h = harness({
            saveAnswers: async () => {
                throw new NetworkFailure('down');
            },
        });

        h.store.select(1, 10);
        h.engine.notifyChange();
        await h.timers.advance(400 + 2000 + 4000);

        expect(h.engine.getStatus()).toBe('error');
        expect(h.store.pendingCount()).toBe(1);
    });

    it('stops for good when the server says this window may no longer write', async () => {
        const saveAnswers = vi.fn(async () => {
            throw new ApiFailure(409, 'session_taken', 'Open elsewhere.', {
                can_take_over: true,
            });
        });
        const h = harness({ saveAnswers });

        h.store.select(1, 10);
        h.engine.notifyChange();
        await h.timers.advance(400);
        await h.timers.advance(60_000);

        expect(h.fatal).toEqual(['session_taken']);
        expect(saveAnswers).toHaveBeenCalledTimes(1);
    });

    it('does not mark a change made while a save was in flight as saved', async () => {
        const h = harness({});
        let calls = 0;
        (h.api as { saveAnswers: AttemptApi['saveAnswers'] }).saveAnswers =
            async (batch) => {
                if (calls++ === 0) {
                    h.store.select(1, 11); // the student changes their answer while the first request is in flight
                }

                return ack(batch);
            };

        h.store.select(1, 10);
        h.engine.notifyChange();
        await h.timers.advance(500);

        // the engine noticed the newer revision and sent it too
        expect(h.store.allSynced()).toBe(true);
        expect(h.store.pending()).toEqual([]);
        expect(h.store.manifest()).toEqual({ 1: 2 });
    });

    it('reports events (with their server-side outcome) and does not resend them once acknowledged', async () => {
        const recordEvents = vi.fn(
            async () =>
                ({
                    ...state({ violations: 1 }),
                    outcome: 'warning',
                }) as EventsResponse,
        );
        const h = harness({ recordEvents });

        h.events.push('tab_hidden');
        h.engine.notifyChange();
        await h.timers.advance(500);
        await h.timers.advance(60_000);

        expect(recordEvents).toHaveBeenCalledTimes(1);
        expect(h.eventOutcomes).toEqual(['warning']);
        expect(h.events.count()).toBe(0);
    });

    it("treats the browser's online/offline signal only as a hint to retry sooner", async () => {
        const saveAnswers = vi.fn(async (batch) => ack(batch));
        const h = harness({ saveAnswers });

        h.store.select(1, 10);
        h.engine.hintOnline(false);
        expect(h.engine.getStatus()).toBe('offline');

        h.engine.hintOnline(true);
        await h.timers.advance(10);

        expect(saveAnswers).toHaveBeenCalledTimes(1);
        expect(h.engine.getStatus()).toBe('synced');
    });

    it('keeps the data and shows a problem when the server refuses for another reason', async () => {
        const h = harness({
            saveAnswers: async () => {
                throw new ApiFailure(422, 'invalid_option', 'Bad option.');
            },
        });

        h.store.select(1, 10);
        h.engine.notifyChange();
        await h.timers.advance(400 + 2000 + 4000);

        expect(h.engine.getStatus()).toBe('error');
        expect(h.store.pendingCount()).toBe(1);
    });
});
