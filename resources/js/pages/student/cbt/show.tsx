import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    ArrowLeftIcon,
    ClockIcon,
    ShieldAlertIcon,
    WifiOffIcon,
} from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatDateTime } from '@/lib/cbt/format';
import type { CbtCard } from '@/lib/cbt/types';
import { complete, take } from '@/routes/student/cbt/attempts';
import { index, start } from '@/routes/student/cbt';

type Props = {
    cbt: CbtCard & {
        question_count: number;
        total_marks: number;
        violation_limit: number;
        sync_grace_seconds: number;
    };
    attempt_id: number | null;
};

export default function CbtShow({ cbt }: Props) {
    const errors = usePage().props.errors as Record<string, string | undefined>;
    const [starting, setStarting] = useState(false);
    const [code, setCode] = useState('');
    const isExam = cbt.type === 'exam';

    return (
        <>
            <Head title={cbt.title} />
            <div className="space-y-6">
                <Button asChild variant="ghost" size="sm" className="-ml-2">
                    <Link href={index.url()}>
                        <ArrowLeftIcon /> All tests
                    </Link>
                </Button>

                <Card>
                    <CardHeader>
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge variant="secondary" className="capitalize">
                                {cbt.type}
                            </Badge>
                            <span className="text-muted-foreground text-sm">
                                {cbt.course_code} · {cbt.course_title}
                            </span>
                        </div>
                        <CardTitle className="text-2xl">{cbt.title}</CardTitle>
                        <CardDescription>
                            {cbt.question_count} questions · {cbt.total_marks}{' '}
                            marks · {cbt.duration_minutes} minutes
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-5">
                        <section className="space-y-2 text-sm">
                            <h2 className="font-semibold">Before you start</h2>
                            <ul className="text-muted-foreground list-disc space-y-1.5 pl-5">
                                <li>
                                    <ClockIcon
                                        className="mr-1 inline size-3.5"
                                        aria-hidden
                                    />
                                    You have {cbt.duration_minutes} minutes once
                                    you start. The timer runs on our server -
                                    refreshing the page, closing it or going
                                    offline does not pause or reset it.
                                </li>
                                {cbt.closes_at ? (
                                    <li>
                                        The {cbt.type} closes at{' '}
                                        {formatDateTime(cbt.closes_at)}. If that
                                        is sooner than your{' '}
                                        {cbt.duration_minutes} minutes, you get
                                        less time.
                                    </li>
                                ) : null}
                                <li>
                                    Your answers are saved as you go. If your
                                    connection drops, keep answering: they are
                                    kept on your device and sent when you are
                                    back online.
                                </li>
                                <li>
                                    Open the test in one window only. If it is
                                    open somewhere else, you will be asked to
                                    choose where to continue.
                                </li>
                                <li>
                                    You can move between questions, and flag any
                                    you want to come back to.
                                </li>
                                <li>
                                    Submit when you are done. If time runs out,
                                    your answers are submitted for you.
                                </li>
                            </ul>
                        </section>

                        <Alert>
                            <ShieldAlertIcon aria-hidden />
                            <AlertTitle>Stay on the test page</AlertTitle>
                            <AlertDescription>
                                Switching tabs or leaving the window is recorded
                                and shown to your{' '}
                                {isExam ? 'Exam Officer' : 'lecturer'}. You get
                                warnings first; after {cbt.violation_limit} such{' '}
                                {cbt.violation_limit === 1 ? 'event' : 'events'}{' '}
                                your test is submitted automatically.
                            </AlertDescription>
                        </Alert>

                        <p className="text-muted-foreground flex items-start gap-2 text-sm">
                            <WifiOffIcon
                                className="mt-0.5 size-4 shrink-0"
                                aria-hidden
                            />
                            If you lose connection when time is up, you have up
                            to {cbt.sync_grace_seconds} seconds after the
                            deadline for saved answers to reach the server.
                        </p>

                        {cbt.status === 'submitted' ? (
                            <div className="flex flex-wrap items-center gap-3">
                                <p className="text-sm">
                                    You submitted this {cbt.type}
                                    {cbt.submitted_at
                                        ? ` on ${formatDateTime(cbt.submitted_at)}`
                                        : ''}
                                    .
                                </p>
                                {cbt.attempt_id ? (
                                    <Button asChild variant="outline" size="sm">
                                        <Link
                                            href={complete.url(cbt.attempt_id)}
                                        >
                                            View confirmation
                                        </Link>
                                    </Button>
                                ) : null}
                            </div>
                        ) : cbt.status === 'in_progress' &&
                          cbt.attempt_id &&
                          !cbt.needs_code ? (
                            <Button asChild>
                                <Link href={take.url(cbt.attempt_id)}>
                                    Continue {cbt.type}
                                </Link>
                            </Button>
                        ) : cbt.can_start ? (
                            <div className="space-y-3">
                                {cbt.needs_code ? (
                                    <Alert>
                                        <ShieldAlertIcon aria-hidden />
                                        <AlertTitle>
                                            A retake was allowed
                                        </AlertTitle>
                                        <AlertDescription>
                                            This is a new sitting, so you need
                                            a new access code from your Exam
                                            Officer before you can go back in.
                                        </AlertDescription>
                                    </Alert>
                                ) : null}
                                <div className="max-w-xs space-y-1.5">
                                    <Label htmlFor="access-code">
                                        Access code
                                    </Label>
                                    <Input
                                        id="access-code"
                                        autoComplete="off"
                                        autoCapitalize="characters"
                                        placeholder="Ask your Exam Officer"
                                        className="font-mono tracking-widest uppercase"
                                        value={code}
                                        onChange={(e) =>
                                            setCode(
                                                e.target.value.toUpperCase(),
                                            )
                                        }
                                    />
                                    <p className="text-muted-foreground text-xs">
                                        Get this from your Exam Officer in the
                                        examination hall - it only works once,
                                        for you.
                                    </p>
                                </div>
                                <Button
                                    onClick={() =>
                                        router.post(
                                            start.url(cbt.id),
                                            { code },
                                            {
                                                onStart: () =>
                                                    setStarting(true),
                                                onFinish: () =>
                                                    setStarting(false),
                                            },
                                        )
                                    }
                                    disabled={starting || code.trim() === ''}
                                >
                                    {starting ? <Spinner /> : null}
                                    {cbt.needs_code
                                        ? `Resume ${cbt.type}`
                                        : `Start ${cbt.type}`}
                                </Button>
                                {errors.cbt ? (
                                    <p
                                        role="alert"
                                        className="text-destructive text-sm"
                                    >
                                        {errors.cbt}
                                    </p>
                                ) : null}
                            </div>
                        ) : (
                            <p className="text-muted-foreground text-sm">
                                {cbt.status === 'upcoming'
                                    ? `This ${cbt.type} opens ${formatDateTime(cbt.opens_at) ?? 'soon'}.`
                                    : `This ${cbt.type} is closed.`}
                            </p>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
