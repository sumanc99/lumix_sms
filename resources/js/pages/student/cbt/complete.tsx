import { Head, router } from '@inertiajs/react';
import { CheckCircle2Icon, ClockIcon, LogOutIcon } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { formatDateTime } from '@/lib/cbt/format';
import type { CbtInfo } from '@/lib/cbt/types';
import { logout } from '@/routes/panel';

type Props = {
    cbt: CbtInfo;
    outcome: {
        status: string;
        reason: string | null;
        submitted_at: string | null;
        answered: number;
        total: number;
    };
};

const reasons: Record<string, string> = {
    time_expired:
        'Your time ran out, so your answers were submitted automatically.',
    violation_limit:
        'Your answers were submitted automatically because you left the test window too many times.',
    cbt_closed:
        'The test was closed by the school, so your answers were submitted automatically.',
};

export default function CbtComplete({ cbt, outcome }: Props) {
    const auto = outcome.status === 'auto_submitted';

    return (
        <>
            <Head title="Submitted" />
            <Card className="mx-auto max-w-xl">
                <CardContent className="space-y-5 py-10 text-center">
                    {auto ? (
                        <ClockIcon
                            className="mx-auto size-12 text-amber-600"
                            aria-hidden
                        />
                    ) : (
                        <CheckCircle2Icon
                            className="mx-auto size-12 text-emerald-600"
                            aria-hidden
                        />
                    )}
                    <div className="space-y-1">
                        <h1 className="text-2xl font-semibold">
                            {auto
                                ? 'Your answers were submitted'
                                : 'Submitted successfully'}
                        </h1>
                        <p className="text-muted-foreground">
                            {cbt.title} · {cbt.course_code}
                        </p>
                    </div>
                    {auto && outcome.reason && reasons[outcome.reason] ? (
                        <p className="text-sm">{reasons[outcome.reason]}</p>
                    ) : null}
                    <dl className="mx-auto grid max-w-xs grid-cols-2 gap-3 text-sm">
                        <div className="rounded-lg border p-3">
                            <dt className="text-muted-foreground">Answered</dt>
                            <dd className="text-xl font-semibold">
                                {outcome.answered} / {outcome.total}
                            </dd>
                        </div>
                        <div className="rounded-lg border p-3">
                            <dt className="text-muted-foreground">Submitted</dt>
                            <dd className="text-sm font-medium">
                                {formatDateTime(outcome.submitted_at) ?? '-'}
                            </dd>
                        </div>
                    </dl>
                    <p className="text-muted-foreground text-sm">
                        Your results will be released by your school. You can
                        close this page now.
                    </p>
                    <Button onClick={() => router.post(logout.url())}>
                        <LogOutIcon /> Log out
                    </Button>
                </CardContent>
            </Card>
        </>
    );
}
