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

type Props = {
    open: boolean;
    leaving: boolean;
    onOpenChange: (open: boolean) => void;
    onConfirm: () => void;
};

/** Leaving does not pause or submit the test: the student is told so before they go. */
export function LeaveDialog({ open, leaving, onOpenChange, onConfirm }: Props) {
    return (
        <Dialog
            open={open}
            onOpenChange={(next) => (leaving ? undefined : onOpenChange(next))}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Leave the test for now?</DialogTitle>
                    <DialogDescription>
                        Your answers are saved, but the timer keeps running and
                        the test is not submitted. You can come back and
                        continue until your time is up. If it runs out while you
                        are away, your answers are submitted for you.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter className="gap-2 sm:gap-0">
                    <Button
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                        disabled={leaving}
                    >
                        Stay on the test
                    </Button>
                    <Button onClick={onConfirm} disabled={leaving}>
                        {leaving ? <Spinner /> : null}
                        Leave to my account
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
