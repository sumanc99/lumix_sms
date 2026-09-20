import { router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { Notice } from '@/lib/cbt/attempt-controller';
import { claim, take } from '@/routes/student/cbt/attempts';
import { index } from '@/routes/student/cbt';

type Props = {
    notice: Notice | null;
    attemptId: number;
    onDismiss: () => void;
};

/** Things the student must be told about, which the server (not the browser) decided. */
export function AttemptNotices({ notice, attemptId, onDismiss }: Props) {
    if (!notice) {
        return null;
    }

    if (notice.kind === 'warning') {
        const remaining = Math.max(notice.limit - notice.violations, 0);

        return (
            <Dialog
                open
                onOpenChange={(open) => (open ? undefined : onDismiss())}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Please stay on this page</DialogTitle>
                        <DialogDescription>
                            You left the test window. This has been recorded.
                            Warning {notice.violations} of {notice.limit}.
                        </DialogDescription>
                    </DialogHeader>
                    <p className="text-sm">
                        {remaining > 0
                            ? `If you leave ${remaining} more ${remaining === 1 ? 'time' : 'times'}, your test will be submitted automatically.`
                            : 'Your test will be submitted automatically.'}
                    </p>
                    <DialogFooter>
                        <Button onClick={onDismiss}>
                            Continue with the test
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        );
    }

    if (notice.kind === 'time_up') {
        return (
            <Dialog open>
                <DialogContent
                    className="[&>button:last-child]:hidden"
                    onInteractOutside={(event) => event.preventDefault()}
                    onEscapeKeyDown={(event) => event.preventDefault()}
                >
                    <DialogHeader>
                        <DialogTitle>Time is up</DialogTitle>
                        <DialogDescription>
                            Your answers are being submitted. Please wait…
                        </DialogDescription>
                    </DialogHeader>
                </DialogContent>
            </Dialog>
        );
    }

    return (
        <Dialog open>
            <DialogContent
                className="[&>button:last-child]:hidden"
                onInteractOutside={(event) => event.preventDefault()}
                onEscapeKeyDown={(event) => event.preventDefault()}
            >
                <DialogHeader>
                    <DialogTitle>
                        This test is open in another window
                    </DialogTitle>
                    <DialogDescription>
                        Only one window can be used at a time. Your answers are
                        safe - nothing you did here was lost.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter className="gap-2 sm:gap-0">
                    <Button
                        variant="outline"
                        onClick={() => router.visit(index.url())}
                    >
                        Leave
                    </Button>
                    {notice.canTakeOver ? (
                        <Button
                            onClick={() => router.post(claim.url(attemptId))}
                        >
                            Continue here instead
                        </Button>
                    ) : (
                        <Button
                            onClick={() => router.visit(take.url(attemptId))}
                        >
                            Check again
                        </Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
