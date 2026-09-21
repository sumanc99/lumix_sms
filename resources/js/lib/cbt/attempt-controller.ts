import { AnswerStore } from './answer-store';
import { ApiFailure, NetworkFailure, type AttemptApi } from './api';
import { AttemptClock } from './clock';
import { EventQueue } from './event-queue';
import { clearSnapshot, loadSnapshot, saveSnapshot } from './local-storage';
import { SyncEngine } from './sync-engine';
import type { AttemptState, EventsResponse, Paper, SyncStatus } from './types';

export type Notice =
    | { kind: 'warning'; violations: number; limit: number }
    | { kind: 'time_up' }
    | { kind: 'session_lost'; canTakeOver: boolean };

export type SubmitPhase = 'idle' | 'syncing' | 'sending' | 'offline';

/** Everything the screen needs to draw, as one immutable value. */
/** What the screen needs to know about one question's answer (a copy, so React sees changes). */
export type AnswerView = { optionId: number | null; flagged: boolean };

export type AttemptView = {
    ready: boolean;
    /** the student's answers by question id, as a new object on every change */
    answers: Record<number, AnswerView>;
    version: number;
    syncStatus: SyncStatus;
    pendingCount: number;
    remainingSeconds: number;
    notice: Notice | null;
    locked: boolean;
    submitPhase: SubmitPhase;
    violations: number;
    violationLimit: number;
};

export type ControllerOptions = {
    attemptId: number;
    paper: Paper;
    initial: AttemptState;
    api: AttemptApi;
    /** Where to go once the attempt has ended (the completion page). */
    onFinished(): void;
    /** Storage for answers kept in this browser; injectable for tests. */
    storage?: {
        load: typeof loadSnapshot;
        save: typeof saveSnapshot;
        clear: typeof clearSnapshot;
    };
    sync?: ConstructorParameters<typeof SyncEngine>[4];
    heartbeatMs?: number;
    retryMs?: number;
};

/**
 * Runs the student's side of an attempt. The server stays in charge - it owns
 * the deadline, the session, the violation count and the score - and this
 * class keeps the browser honest and resilient:
 *  - a countdown driven by the server's remaining seconds (never the device clock);
 *  - answers saved locally and synchronised in the background, with retries;
 *  - tab switches reported, and a warning or automatic submission shown when the server says so;
 *  - a submit that first makes sure every answer has reached the server;
 *  - an automatic submit at the deadline, retried until it goes through if the student is offline.
 */
export class AttemptController {
    readonly store = new AnswerStore();
    readonly events = new EventQueue();
    readonly clock = new AttemptClock();
    readonly engine: SyncEngine;

    private listeners = new Set<() => void>();
    private view: AttemptView;
    private version = 0;
    private syncStatus: SyncStatus = 'synced';
    private notice: Notice | null = null;
    private locked = false;
    private submitPhase: SubmitPhase = 'idle';
    private violations: number;
    private violationLimit: number;
    private finished = false;
    private ready = false;
    private teardown: Array<() => void> = [];
    private persistTimer: ReturnType<typeof setTimeout> | null = null;
    private lastBlurAt = 0;
    private leaving = false;

    private readonly storage;
    private readonly heartbeatMs: number;
    private readonly retryMs: number;

    constructor(private readonly options: ControllerOptions) {
        this.storage = options.storage ?? {
            load: loadSnapshot,
            save: saveSnapshot,
            clear: clearSnapshot,
        };
        this.heartbeatMs = options.heartbeatMs ?? 15_000;
        this.retryMs = options.retryMs ?? 5_000;
        this.violations = options.initial.violations;
        this.violationLimit = options.initial.violation_limit;
        this.clock.sync(options.initial.seconds_remaining);

        this.engine = new SyncEngine(
            this.store,
            this.events,
            options.api,
            {
                onStatus: (status) => {
                    this.syncStatus = status;
                    this.emit();
                },
                onState: (state) => this.applyState(state),
                onEvents: (response) => this.applyEvents(response),
                onFatal: (code, payload) => this.handleFatal(code, payload),
            },
            options.sync,
        );

        this.view = this.build();
    }

    // ---- store contract for React (useSyncExternalStore)

    subscribe = (listener: () => void): (() => void) => {
        this.listeners.add(listener);

        return () => this.listeners.delete(listener);
    };

    getSnapshot = (): AttemptView => this.view;

    // ---- lifecycle

    /** Loads what this browser kept, merges it with the server's answers, and starts syncing and listening. */
    async start(): Promise<void> {
        const local = await this.storage.load(this.options.attemptId);

        this.store.hydrate(this.options.paper.answers, local?.answers);
        this.events.restore(local?.events ?? []);
        this.ready = true;
        this.emit();

        this.listen();
        this.every(1000, () => this.tick());
        this.every(this.heartbeatMs, () => void this.heartbeat());

        if (!this.store.allSynced() || this.events.count() > 0) {
            void this.engine.flush();
        }
    }

    destroy(): void {
        this.engine.stop();
        this.teardown.forEach((undo) => undo());
        this.teardown = [];

        if (this.persistTimer) {
            clearTimeout(this.persistTimer);
        }
    }

    // ---- what the student does

    select(questionId: number, optionId: number | null): void {
        if (this.locked || this.finished) {
            return;
        }

        this.store.select(questionId, optionId);
        this.changed();
    }

    toggleFlag(questionId: number): void {
        if (this.locked || this.finished) {
            return;
        }

        this.store.toggleFlag(questionId);
        this.changed();
    }

    /** Moving between questions: make sure what was just answered is on its way. */
    leaveQuestion(): void {
        void this.engine.flush();
    }

    /**
     * The student chose to leave the screen (the timer keeps running on the
     * server). This is not reported as leaving the test window, the answers
     * are sent first, and the session is released so they can come back.
     */
    async leave(destination: string): Promise<void> {
        this.leaving = true;
        this.persistNow();
        await Promise.race([this.engine.flush(), this.pause(3000)]);
        window.location.assign(destination);
    }

    dismissNotice(): void {
        if (this.notice?.kind === 'warning') {
            this.notice = null;
            this.emit();
        }
    }

    /** The student confirmed the submit. */
    async submit(): Promise<void> {
        if (
            this.finished ||
            this.submitPhase === 'syncing' ||
            this.submitPhase === 'sending'
        ) {
            return;
        }

        await this.submitNow();
    }

    // ---- submitting

    private async submitNow(): Promise<void> {
        this.submitPhase = 'syncing';
        this.emit();

        // 1. get every answer to the server (a few tries, waiting for a background flush already running)
        let synced = false;

        for (
            let attempt = 0;
            attempt < 4 && !synced && !this.finished;
            attempt++
        ) {
            synced = await this.engine.flush();

            if (!synced && this.syncStatus === 'offline') {
                break;
            }

            if (!synced) {
                await this.pause(250);
            }
        }

        if (this.finished) {
            return;
        }

        if (!synced) {
            this.submitPhase = 'offline';
            this.emit();

            return;
        }

        // 2. ask the server to finalize, telling it which revisions we believe it holds
        this.submitPhase = 'sending';
        this.emit();

        try {
            await this.options.api.submit(this.store.manifest());
            this.finish();
        } catch (error) {
            await this.handleSubmitFailure(error);
        }
    }

    private async handleSubmitFailure(error: unknown): Promise<void> {
        if (error instanceof ApiFailure && error.code === 'sync_mismatch') {
            // the server is missing some answers: send them again, then submit once more
            this.store.markUnsynced(
                (error.payload.missing as number[] | undefined) ?? [],
            );
            this.submitPhase = 'idle';
            this.emit();
            await this.submitNow();

            return;
        }

        if (
            error instanceof ApiFailure &&
            ['attempt_expired', 'not_in_progress'].includes(error.code)
        ) {
            this.finish();

            return;
        }

        if (error instanceof ApiFailure && error.code === 'session_taken') {
            this.handleFatal(error.code, error.payload);

            return;
        }

        // no connection (or the server is unreachable): stay on the screen and say so
        this.submitPhase = error instanceof NetworkFailure ? 'offline' : 'idle';
        this.emit();
    }

    // ---- server says

    private applyState(state: AttemptState): void {
        this.clock.sync(state.seconds_remaining);
        this.violations = state.violations;
        this.violationLimit = state.violation_limit;

        if (state.status !== 'in_progress') {
            this.finish();

            return;
        }

        this.emit();
    }

    private applyEvents(response: EventsResponse): void {
        if (response.outcome === 'warning' && !this.finished) {
            this.notice = {
                kind: 'warning',
                violations: response.violations,
                limit: response.violation_limit,
            };
            this.emit();
        }
    }

    private handleFatal(code: string, payload: Record<string, unknown>): void {
        if (code === 'session_taken') {
            this.locked = true;
            this.notice = {
                kind: 'session_lost',
                canTakeOver: payload.can_take_over === true,
            };
            this.engine.stop();
            this.emit();

            return;
        }

        // time is up on the server, or the attempt has ended: nothing more can be written
        this.finish();
    }

    private async heartbeat(): Promise<void> {
        if (this.finished || this.locked) {
            return;
        }

        try {
            this.applyState(await this.options.api.heartbeat());
        } catch (error) {
            if (error instanceof ApiFailure) {
                this.handleFatal(error.code, error.payload);
            }
            // a network failure is not fatal: the countdown carries on from the last server time
        }
    }

    // ---- time

    private tick(): void {
        if (this.finished) {
            return;
        }

        if (this.clock.isExpired() && !this.locked) {
            this.locked = true;
            this.notice = { kind: 'time_up' };
            void this.submitAtDeadline();
        }

        this.emit();
    }

    /** Time ran out: submit, and if that cannot get through (offline) keep trying until it does. */
    private async submitAtDeadline(): Promise<void> {
        while (!this.finished) {
            await this.submitNow();

            if (this.finished) {
                return;
            }

            await this.pause(this.retryMs);
        }
    }

    // ---- browser signals

    private listen(): void {
        if (typeof window === 'undefined') {
            return;
        }

        const on = <T extends EventTarget>(
            target: T,
            type: string,
            handler: (event: Event) => void,
        ) => {
            target.addEventListener(type, handler);
            this.teardown.push(() => target.removeEventListener(type, handler));
        };

        on(document, 'visibilitychange', () => {
            if (document.visibilityState === 'hidden') {
                this.report('tab_hidden');
            } else {
                void this.heartbeat();
                void this.engine.flush();
            }
        });

        on(window, 'pagehide', () => {
            this.report('page_hide');
            this.persistNow();
            this.options.api.release();
        });

        on(window, 'blur', () => {
            // logged only (a notification or dev tools also blur the window), and not more than once in a few seconds
            if (
                Date.now() - this.lastBlurAt > 5000 &&
                document.visibilityState === 'visible'
            ) {
                this.lastBlurAt = Date.now();
                this.report('window_blur');
            }
        });

        on(window, 'offline', () => {
            this.events.push('offline');
            this.engine.hintOnline(false);
            this.persistSoon();
        });

        on(window, 'online', () => {
            this.events.push('online');
            this.engine.hintOnline(true);
            void this.heartbeat();
            this.persistSoon();
        });

        // an accidental close or refresh asks first
        on(window, 'beforeunload', (event) => {
            if (!this.finished && !this.leaving) {
                event.preventDefault();
            }
        });
    }

    private report(type: Parameters<EventQueue['push']>[0]): void {
        if (this.finished || this.leaving) {
            return;
        }

        this.events.push(type);
        this.persistSoon();
        this.engine.notifyChange();
    }

    private every(ms: number, callback: () => void): void {
        const handle = setInterval(callback, ms);
        this.teardown.push(() => clearInterval(handle));
    }

    private pause(ms: number): Promise<void> {
        return new Promise((resolve) => setTimeout(resolve, ms));
    }

    // ---- local copy

    private changed(): void {
        this.persistSoon();
        this.engine.notifyChange();
        this.emit();
    }

    private persistSoon(): void {
        if (this.persistTimer) {
            clearTimeout(this.persistTimer);
        }

        this.persistTimer = setTimeout(() => this.persistNow(), 250);
    }

    private persistNow(): void {
        if (this.finished) {
            return;
        }

        void this.storage.save(this.options.attemptId, {
            answers: this.store.snapshot(),
            events: this.events.snapshot(),
            savedAt: Date.now(),
        });
    }

    private finish(): void {
        if (this.finished) {
            return;
        }

        this.finished = true;
        this.engine.stop();
        void this.storage.clear(this.options.attemptId);
        this.emit();
        this.options.onFinished();
    }

    // ---- view

    private build(): AttemptView {
        return {
            ready: this.ready,
            answers: Object.fromEntries(
                Object.entries(this.store.snapshot()).map(([id, entry]) => [
                    id,
                    { optionId: entry.optionId, flagged: entry.flagged },
                ]),
            ),
            version: this.version,
            syncStatus: this.syncStatus,
            pendingCount: this.store.pendingCount() + this.events.count(),
            remainingSeconds: this.clock.remainingSeconds(),
            notice: this.notice,
            locked: this.locked,
            submitPhase: this.submitPhase,
            violations: this.violations,
            violationLimit: this.violationLimit,
        };
    }

    private emit(): void {
        this.version += 1;
        this.view = this.build();
        this.listeners.forEach((listener) => listener());
    }
}
