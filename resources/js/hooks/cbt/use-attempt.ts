import { router } from '@inertiajs/react';
import { useEffect, useMemo, useState, useSyncExternalStore } from 'react';
import {
    AttemptController,
    type AttemptView,
} from '@/lib/cbt/attempt-controller';
import { createAttemptApi } from '@/lib/cbt/api';
import type { AttemptState, Paper } from '@/lib/cbt/types';
import {
    answers,
    complete,
    events,
    heartbeat,
    release,
    submit,
} from '@/routes/student/cbt/attempts';

const idle: AttemptView = {
    ready: false,
    answers: {},
    version: 0,
    syncStatus: 'synced',
    pendingCount: 0,
    remainingSeconds: 0,
    notice: null,
    locked: false,
    submitPhase: 'idle',
    violations: 0,
    violationLimit: 0,
};

const noSubscription = () => () => undefined;

/**
 * Runs one attempt for the lifetime of the taking screen and exposes it to
 * React. The controller owns the timer, saving and reporting (see
 * lib/cbt/attempt-controller.ts); this hook only wires it to Inertia.
 */
export function useAttempt(
    attemptId: number,
    token: string,
    paper: Paper,
    initial: AttemptState,
) {
    const [controller, setController] = useState<AttemptController | null>(
        null,
    );
    const urls = useMemo(
        () => ({
            answers: answers.url(attemptId),
            events: events.url(attemptId),
            heartbeat: heartbeat.url(attemptId),
            submit: submit.url(attemptId),
            release: release.url(attemptId),
        }),
        [attemptId],
    );

    useEffect(() => {
        const created = new AttemptController({
            attemptId,
            paper,
            initial,
            api: createAttemptApi(urls, token),
            onFinished: () =>
                router.visit(complete.url(attemptId), { replace: true }),
        });

        void created.start();
        setController(created);

        return () => {
            created.destroy();
            setController(null);
        };
        // one controller per page visit: the paper and token are fixed for it
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [attemptId, token]);

    const view = useSyncExternalStore(
        controller?.subscribe ?? noSubscription,
        controller?.getSnapshot ?? (() => idle),
        () => idle,
    );

    return { controller, view };
}
