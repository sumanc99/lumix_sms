import {
    CheckCircle2Icon,
    CloudOffIcon,
    RefreshCwIcon,
    TriangleAlertIcon,
} from 'lucide-react';
import type { SyncStatus } from '@/lib/cbt/types';
import { cn } from '@/lib/utils';

const states: Record<
    SyncStatus,
    {
        label: string;
        hint: string;
        tone: string;
        Icon: typeof CheckCircle2Icon;
        spin?: boolean;
    }
> = {
    online: {
        label: 'Online',
        hint: '',
        tone: 'text-muted-foreground',
        Icon: CheckCircle2Icon,
    },
    synced: {
        label: 'Fully synchronized',
        hint: 'Every answer is saved.',
        tone: 'text-emerald-700 dark:text-emerald-400',
        Icon: CheckCircle2Icon,
    },
    syncing: {
        label: 'Synchronizing…',
        hint: 'Saving your answers.',
        tone: 'text-sky-700 dark:text-sky-400',
        Icon: RefreshCwIcon,
        spin: true,
    },
    offline: {
        label: 'Offline',
        hint: 'Keep answering - your answers are kept on this device and sent when you are back online.',
        tone: 'text-amber-700 dark:text-amber-400',
        Icon: CloudOffIcon,
    },
    error: {
        label: 'Unable to synchronize',
        hint: 'Your answers are kept on this device. We keep trying - do not close this page.',
        tone: 'text-destructive',
        Icon: TriangleAlertIcon,
    },
};

export function SyncIndicator({
    status,
    pending,
    compact = false,
}: {
    status: SyncStatus;
    pending: number;
    compact?: boolean;
}) {
    const { label, hint, tone, Icon, spin } = states[status];

    return (
        <div
            className={cn('flex items-center gap-2 text-sm font-medium', tone)}
            role="status"
            aria-live="polite"
            title={hint}
        >
            <Icon
                className={cn('size-4 shrink-0', spin && 'animate-spin')}
                aria-hidden
            />
            <span>{label}</span>
            {pending > 0 && status !== 'synced' && !compact ? (
                <span className="text-muted-foreground text-xs font-normal">
                    ({pending} waiting)
                </span>
            ) : null}
        </div>
    );
}

export function syncHint(status: SyncStatus): string {
    return states[status].hint;
}
