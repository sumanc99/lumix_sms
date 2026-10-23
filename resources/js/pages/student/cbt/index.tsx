import { Head, Link } from '@inertiajs/react';
import { ClipboardListIcon } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { formatDateTime } from '@/lib/cbt/format';
import type { CbtCard } from '@/lib/cbt/types';
import { demo, show } from '@/routes/student/cbt';

const statusLabels: Record<
    CbtCard['status'],
    {
        label: string;
        variant: 'default' | 'secondary' | 'outline' | 'destructive';
    }
> = {
    available: { label: 'Available now', variant: 'default' },
    in_progress: { label: 'In progress', variant: 'default' },
    submitted: { label: 'Submitted', variant: 'secondary' },
    upcoming: { label: 'Not open yet', variant: 'outline' },
    ended: { label: 'Closed', variant: 'outline' },
};

export default function CbtIndex({ cbts }: { cbts: CbtCard[] }) {
    return (
        <>
            <Head title="CBT Tests" />
            <div className="space-y-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold">CBT Tests</h1>
                        <p className="text-muted-foreground text-sm">
                            Tests and exams for the courses you are registered
                            for.
                        </p>
                    </div>
                    <Button asChild variant="outline" size="sm">
                        <Link href={demo.url()}>See how it works</Link>
                    </Button>
                </div>

                {cbts.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-2 py-12 text-center">
                            <ClipboardListIcon
                                className="text-muted-foreground size-8"
                                aria-hidden
                            />
                            <p className="font-medium">
                                Nothing to take right now
                            </p>
                            <p className="text-muted-foreground text-sm">
                                When a test or exam for one of your courses
                                opens, it will appear here.
                            </p>
                        </CardContent>
                    </Card>
                ) : (
                    <ul className="grid gap-4 sm:grid-cols-2">
                        {cbts.map((cbt) => {
                            const { label, variant } = statusLabels[cbt.status];

                            return (
                                <li key={cbt.id}>
                                    <Card className="h-full">
                                        <CardHeader>
                                            <div className="flex items-start justify-between gap-2">
                                                <CardTitle className="text-base">
                                                    {cbt.title}
                                                </CardTitle>
                                                <Badge variant={variant}>
                                                    {label}
                                                </Badge>
                                            </div>
                                            <CardDescription>
                                                {cbt.course_code} ·{' '}
                                                {cbt.course_title}
                                            </CardDescription>
                                        </CardHeader>
                                        <CardContent className="space-y-4">
                                            <p className="text-muted-foreground text-sm">
                                                <span className="capitalize">
                                                    {cbt.type}
                                                </span>{' '}
                                                · {cbt.duration_minutes} minutes
                                                {cbt.closes_at &&
                                                cbt.status === 'available'
                                                    ? ` · closes ${formatDateTime(cbt.closes_at)}`
                                                    : null}
                                                {cbt.opens_at &&
                                                cbt.status === 'upcoming'
                                                    ? ` · opens ${formatDateTime(cbt.opens_at)}`
                                                    : null}
                                                {cbt.submitted_at
                                                    ? ` · submitted ${formatDateTime(cbt.submitted_at)}`
                                                    : null}
                                            </p>
                                            {cbt.status !== 'ended' ||
                                            cbt.attempt_id ? (
                                                <Button
                                                    asChild
                                                    variant={
                                                        cbt.can_start
                                                            ? 'default'
                                                            : 'outline'
                                                    }
                                                    size="sm"
                                                >
                                                    <Link
                                                        href={show.url(cbt.id)}
                                                    >
                                                        {cbt.status ===
                                                            'in_progress' &&
                                                        !cbt.needs_code
                                                            ? 'Continue'
                                                            : cbt.can_start
                                                              ? 'View and start'
                                                              : 'View'}
                                                    </Link>
                                                </Button>
                                            ) : null}
                                        </CardContent>
                                    </Card>
                                </li>
                            );
                        })}
                    </ul>
                )}
            </div>
        </>
    );
}
