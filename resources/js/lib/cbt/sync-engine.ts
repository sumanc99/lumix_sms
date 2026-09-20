import { AnswerStore } from './answer-store';
import { ApiFailure, NetworkFailure, type AttemptApi } from './api';
import { EventQueue } from './event-queue';
import type { AttemptState, EventsResponse, SyncStatus } from './types';

/** Server answers that mean this window may no longer write to the attempt. */
export const FATAL_CODES = [
    'session_taken',
    'attempt_expired',
    'not_in_progress',
];

export type SyncHandlers = {
    onStatus(status: SyncStatus): void;
    onState(state: AttemptState): void;
    onEvents(response: EventsResponse): void;
    onFatal(code: string, payload: Record<string, unknown>): void;
};

export type Timers = {
    setTimeout(callback: () => void, ms: number): unknown;
    clearTimeout(handle: unknown): void;
};

const defaultTimers: Timers = {
    setTimeout: (callback, ms) => globalThis.setTimeout(callback, ms),
    clearTimeout: (handle) =>
        globalThis.clearTimeout(handle as ReturnType<typeof setTimeout>),
};

const BACKOFF_MS = [2000, 4000, 8000, 16000, 30000];
const ERROR_AFTER_FAILURES = 3;

/**
 * Sends unsaved answers and events to the server and keeps trying until they
 * arrive. It works in the background and never blocks answering:
 *  - a change is sent after a short pause (and periodically as a safety net);
 *  - if the connection drops it reports "offline", keeps everything, and
 *    retries with a growing delay;
 *  - after repeated failures it reports "error" (still retrying, slowly);
 *  - if the server says this window is no longer allowed to write (another
 *    window took over, time is up, the attempt ended) it stops and says so.
 * Repeating a request is always safe because every answer carries a revision.
 */
export class SyncEngine {
    private status: SyncStatus = 'synced';
    private timer: unknown = null;
    private running = false;
    private dirty = false;
    private failures = 0;
    private stopped = false;

    constructor(
        private readonly store: AnswerStore,
        private readonly events: EventQueue,
        private readonly api: AttemptApi,
        private readonly handlers: SyncHandlers,
        private readonly timers: Timers = defaultTimers,
        private readonly debounceMs = 400,
    ) {}

    getStatus(): SyncStatus {
        return this.status;
    }

    /** Something changed locally: send it soon. */
    notifyChange(): void {
        if (this.stopped) {
            return;
        }

        this.schedule(this.debounceMs);
    }

    /** Tries to get everything to the server right now. Resolves true when nothing is left to send. */
    async flush(): Promise<boolean> {
        if (this.stopped) {
            return false;
        }

        if (this.running) {
            this.dirty = true;

            return false;
        }

        this.running = true;
        this.clearTimer();

        try {
            do {
                this.dirty = false;

                if (this.store.allSynced() && this.events.count() === 0) {
                    this.setStatus('synced');

                    return true;
                }

                this.setStatus('syncing');
                await this.sendAnswers();
                await this.sendEvents();
                this.failures = 0;
            } while (
                this.dirty ||
                !this.store.allSynced() ||
                this.events.count() > 0
            );

            this.setStatus('synced');

            return true;
        } catch (error) {
            this.handleFailure(error);

            return false;
        } finally {
            this.running = false;
        }
    }

    stop(): void {
        this.stopped = true;
        this.clearTimer();
    }

    /** The browser's own online/offline signal, used only as a hint to retry sooner. */
    hintOnline(online: boolean): void {
        if (this.stopped) {
            return;
        }

        if (online) {
            this.failures = 0;
            this.schedule(0);
        } else {
            this.setStatus('offline');
        }
    }

    private async sendAnswers(): Promise<void> {
        const batch = this.store.pending();

        if (batch.length === 0) {
            return;
        }

        const response = await this.api.saveAnswers(batch);

        this.store.acknowledge(response.acknowledged);
        this.handlers.onState(response);

        // a reply that accepts none of what was sent must not be retried in a tight loop
        const stillPending = new Map(
            this.store
                .pending()
                .map((answer) => [answer.question_id, answer.revision]),
        );

        if (
            batch.every(
                (sent) => stillPending.get(sent.question_id) === sent.revision,
            )
        ) {
            throw new ApiFailure(
                200,
                'not_acknowledged',
                'The server did not confirm the saved answers.',
            );
        }
    }

    private async sendEvents(): Promise<void> {
        const batch = this.events.pending();

        if (batch.length === 0) {
            return;
        }

        const response = await this.api.recordEvents(batch);

        this.events.acknowledge(batch.map((event) => event.id));
        this.handlers.onState(response);
        this.handlers.onEvents(response);
    }

    private handleFailure(error: unknown): void {
        if (error instanceof ApiFailure && FATAL_CODES.includes(error.code)) {
            this.stop();
            this.handlers.onFatal(error.code, error.payload);

            return;
        }

        this.failures += 1;

        if (error instanceof NetworkFailure) {
            this.setStatus('offline');
        } else {
            // the server refused for some other reason: keep the data and keep trying, but say so
            this.setStatus(
                this.failures >= ERROR_AFTER_FAILURES ? 'error' : 'syncing',
            );
        }

        if (
            this.failures >= ERROR_AFTER_FAILURES &&
            error instanceof NetworkFailure
        ) {
            this.setStatus('error');
        }

        this.schedule(
            BACKOFF_MS[Math.min(this.failures - 1, BACKOFF_MS.length - 1)],
        );
    }

    private schedule(ms: number): void {
        this.clearTimer();
        this.timer = this.timers.setTimeout(() => {
            this.timer = null;
            void this.flush();
        }, ms);
    }

    private clearTimer(): void {
        if (this.timer !== null) {
            this.timers.clearTimeout(this.timer);
            this.timer = null;
        }
    }

    private setStatus(status: SyncStatus): void {
        if (status !== this.status) {
            this.status = status;
            this.handlers.onStatus(status);
        }
    }
}
