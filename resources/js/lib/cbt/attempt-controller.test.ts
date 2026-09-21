import { describe, expect, it, vi } from 'vitest';
import { ApiFailure, NetworkFailure, type AttemptApi } from './api';
import { AttemptController } from './attempt-controller';
import type {
    AttemptState,
    EventsResponse,
    Paper,
    SaveResponse,
    SubmitResponse,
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

const paper: Paper = {
    questions: [
        {
            id: 1,
            number: 1,
            text: 'Q1',
            type: 'mcq',
            marks: 1,
            options: [
                { id: 10, text: 'a' },
                { id: 11, text: 'b' },
            ],
        },
        {
            id: 2,
            number: 2,
            text: 'Q2',
            type: 'mcq',
            marks: 1,
            options: [
                { id: 20, text: 'a' },
                { id: 21, text: 'b' },
            ],
        },
    ],
    answers: {},
};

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

function setup(api: Partial<AttemptApi> = {}, initial: AttemptState = state()) {
    const finished = vi.fn();
    const storage = {
        load: vi.fn(async () => null),
        save: vi.fn(async () => undefined),
        clear: vi.fn(async () => undefined),
    };
    const fullApi: AttemptApi = {
        saveAnswers: async (batch) => ack(batch),
        recordEvents: async () =>
            ({ ...state(), outcome: 'ok' }) as EventsResponse,
        heartbeat: async () => state(),
        submit: async () =>
            ({
                ...state({ status: 'submitted' }),
                answered: 0,
                total: 2,
            }) as SubmitResponse,
        release: () => undefined,
        ...api,
    };
    const controller = new AttemptController({
        attemptId: 5,
        paper,
        initial,
        api: fullApi,
        onFinished: finished,
        storage,
        retryMs: 5,
    });

    return { controller, finished, storage, api: fullApi };
}

describe('AttemptController', () => {
    it('shows a changed answer straight away: every change gives the screen a new answers object', async () => {
        const { controller } = setup();
        await controller.start();
        const seen: Array<number | null | undefined> = [];
        controller.subscribe(() =>
            seen.push(controller.getSnapshot().answers[1]?.optionId),
        );

        const before = controller.getSnapshot().answers;
        controller.select(1, 10);
        controller.select(1, 11); // changing the answer must show at once
        controller.select(1, null); // and so must clearing it
        controller.toggleFlag(1);

        expect(seen).toEqual([10, 11, null, null]);
        expect(controller.getSnapshot().answers).not.toBe(before);
        expect(controller.getSnapshot().answers[1]).toEqual({
            optionId: null,
            flagged: true,
        });
        controller.destroy();
    });

    it('saves everything, then submits with the manifest of what the server holds, then finishes and clears the local copy', async () => {
        const submit = vi.fn(
            async () =>
                ({
                    ...state({ status: 'submitted' }),
                    answered: 2,
                    total: 2,
                }) as SubmitResponse,
        );
        const { controller, finished, storage } = setup({ submit });
        await controller.start();

        controller.select(1, 10);
        controller.select(2, 21);
        await controller.submit();

        expect(submit).toHaveBeenCalledWith({ 1: 1, 2: 1 });
        expect(finished).toHaveBeenCalledTimes(1);
        expect(storage.clear).toHaveBeenCalledWith(5);
        controller.destroy();
    });

    it('does not submit while answers cannot reach the server, and says so, keeping the answers', async () => {
        const submit = vi.fn();
        const { controller, finished } = setup({
            saveAnswers: async () => {
                throw new NetworkFailure('offline');
            },
            submit,
        });
        await controller.start();

        controller.select(1, 10);
        await controller.submit();

        expect(submit).not.toHaveBeenCalled();
        expect(finished).not.toHaveBeenCalled();
        expect(controller.getSnapshot().submitPhase).toBe('offline');
        expect(controller.store.pendingCount()).toBe(1);
        controller.destroy();
    });

    it('resends what the server says it is missing, and submits again', async () => {
        let calls = 0;
        const submit = vi.fn(async () => {
            if (calls++ === 0) {
                throw new ApiFailure(409, 'sync_mismatch', 'Missing', {
                    missing: [1],
                });
            }

            return {
                ...state({ status: 'submitted' }),
                answered: 1,
                total: 2,
            } as SubmitResponse;
        });
        const saveAnswers = vi.fn(
            async (batch: { question_id: number; revision: number }[]) =>
                ack(batch),
        );
        const { controller, finished } = setup({ submit, saveAnswers });
        await controller.start();

        controller.select(1, 10);
        await controller.submit();

        expect(saveAnswers).toHaveBeenCalledTimes(2);
        expect(submit).toHaveBeenCalledTimes(2);
        expect(finished).toHaveBeenCalledTimes(1);
        controller.destroy();
    });

    it('finishes when the server says the attempt has already ended', async () => {
        const { controller, finished } = setup({
            submit: async () => {
                throw new ApiFailure(
                    409,
                    'not_in_progress',
                    'Already submitted',
                );
            },
        });
        await controller.start();

        await controller.submit();

        expect(finished).toHaveBeenCalledTimes(1);
        controller.destroy();
    });

    it('shows a warning when the server counts a violation, and finishes when it auto-submits', async () => {
        let outcome: EventsResponse = {
            ...state({ violations: 1 }),
            outcome: 'warning',
        };
        const { controller, finished } = setup({
            recordEvents: async () => outcome,
        });
        await controller.start();

        controller.events.push('tab_hidden');
        await controller.engine.flush();

        expect(controller.getSnapshot().notice).toEqual({
            kind: 'warning',
            violations: 1,
            limit: 3,
        });

        controller.dismissNotice();
        expect(controller.getSnapshot().notice).toBeNull();

        outcome = {
            ...state({ status: 'auto_submitted', violations: 3 }),
            outcome: 'submitted',
        };
        controller.events.push('tab_hidden');
        await controller.engine.flush();

        expect(finished).toHaveBeenCalledTimes(1);
        controller.destroy();
    });

    it('locks the screen when another window takes the attempt over', async () => {
        const { controller, finished } = setup({
            saveAnswers: async () => {
                throw new ApiFailure(409, 'session_taken', 'Open elsewhere', {
                    can_take_over: true,
                });
            },
        });
        await controller.start();

        controller.select(1, 10);
        await controller.engine.flush();

        expect(controller.getSnapshot()).toMatchObject({
            locked: true,
            notice: { kind: 'session_lost', canTakeOver: true },
        });

        controller.select(2, 20); // ignored once locked
        expect(controller.store.isAnswered(2)).toBe(false);
        expect(finished).not.toHaveBeenCalled();
        controller.destroy();
    });

    it('submits by itself when the server-given time runs out, retrying until it gets through', async () => {
        let attempts = 0;
        const submit = vi.fn(async () => {
            if (attempts++ < 2) {
                throw new NetworkFailure('offline');
            }

            return {
                ...state({ status: 'auto_submitted' }),
                answered: 0,
                total: 2,
            } as SubmitResponse;
        });
        const { controller, finished } = setup(
            { submit },
            state({ seconds_remaining: 0 }),
        );
        await controller.start();

        await vi.waitFor(() => expect(finished).toHaveBeenCalledTimes(1), {
            timeout: 5000,
        });

        expect(submit).toHaveBeenCalledTimes(3);
        controller.destroy();
    });
});
