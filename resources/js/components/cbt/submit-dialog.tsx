import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { SyncIndicator, syncHint } from '@/components/cbt/sync-indicator';
import type { SubmitPhase } from '@/lib/cbt/attempt-controller';
import type { SyncStatus } from '@/lib/cbt/types';

type Props = {
    open: boolean;
    answered: number;
    total: number;
    flagged: number;
    syncStatus: SyncStatus;
    pending: number;
    phase: SubmitPhase;
    onOpenChange: (open: boolean) => void;
    onConfirm: () => void;
};

export function SubmitDialog({
    open,
    answered,
    total,
    flagged,
    syncStatus,
    pending,
    phase,
    onOpenChange,
    onConfirm,
}: Props) {
    const unanswered = total - answered;
    const busy = phase === 'syncing' || phase === 'sending';

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => (busy ? undefined : onOpenChange(next))}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Submit your answers?</DialogTitle>
                    <DialogDescription>
                        You cannot change your answers after you submit.
                    </DialogDescription>
                </DialogHeader>

                <dl className="grid grid-cols-3 gap-3 text-center">
                    <div className="rounded-lg border p-3">
                        <dt className="text-muted-foreground text-xs">
                            Answered
                        </dt>
                        <dd className="text-2xl font-semibold">{answered}</dd>
                    </div>
                    <div
                        className={
                            unanswered > 0
                                ? 'rounded-lg border border-amber-500/60 bg-amber-500/10 p-3'
                                : 'rounded-lg border p-3'
                        }
                    >
                        <dt className="text-muted-foreground text-xs">
                            Unanswered
                        </dt>
                        <dd className="text-2xl font-semibold">{unanswered}</dd>
                    </div>
                    <div className="rounded-lg border p-3">
                        <dt className="text-muted-foreground text-xs">
                            Flagged
                        </dt>
                        <dd className="text-2xl font-semibold">{flagged}</dd>
                    </div>
                </dl>

                {unanswered > 0 ? (
                    <p className="text-sm text-amber-700 dark:text-amber-400">
                        You have {unanswered} unanswered{' '}
                        {unanswered === 1 ? 'question' : 'questions'}.
                    </p>
                ) : null}

                <div className="bg-muted/50 space-y-1 rounded-lg p-3">
                    <SyncIndicator status={syncStatus} pending={pending} />
                    {syncStatus !== 'synced' ? (
                        <p className="text-muted-foreground text-xs">
                            {syncHint(syncStatus)} We will make sure everything
                            is saved before submitting.
                        </p>
                    ) : null}
                </div>

                {phase === 'offline' ? (
                    <p role="alert" className="text-destructive text-sm">
                        We could not reach the server, so nothing has been
                        submitted yet. Check your connection and try again -
                        your answers are safe on this device.
                    </p>
                ) : null}

                <DialogFooter className="gap-2 sm:gap-0">
                    <Button
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                        disabled={busy}
                    >
                        Go back
                    </Button>
                    <Button onClick={onConfirm} disabled={busy}>
                        {busy ? <Spinner /> : null}
                        {phase === 'syncing'
                            ? 'Saving answers…'
                            : phase === 'sending'
                              ? 'Submitting…'
                              : phase === 'offline'
                                ? 'Try again'
                                : 'Submit'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
