import { ClockIcon } from 'lucide-react';
import { formatRemaining } from '@/lib/cbt/clock';
import { cn } from '@/lib/utils';

export function CbtTimer({ seconds }: { seconds: number }) {
    const urgent = seconds <= 60;
    const low = seconds <= 300;

    return (
        <div
            role="timer"
            aria-label="Time remaining"
            className={cn(
                'inline-flex items-center gap-2 rounded-md border px-3 py-1.5 font-mono text-lg font-semibold tabular-nums',
                low &&
                    'border-amber-500/50 bg-amber-500/10 text-amber-700 dark:text-amber-400',
                urgent &&
                    'border-destructive/50 bg-destructive/10 text-destructive animate-pulse',
            )}
        >
            <ClockIcon className="size-4" aria-hidden />
            {formatRemaining(seconds)}
        </div>
    );
}
