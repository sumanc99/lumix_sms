import { Head, router, usePage } from '@inertiajs/react';
import {
    ChevronLeftIcon,
    ChevronRightIcon,
    LayoutGridIcon,
    LogOutIcon,
    SendIcon,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { AttemptNotices } from '@/components/cbt/attempt-notices';
import { CbtTimer } from '@/components/cbt/cbt-timer';
import { LeaveDialog } from '@/components/cbt/leave-dialog';
import { QuestionNavigator } from '@/components/cbt/question-navigator';
import { QuestionView } from '@/components/cbt/question-view';
import { SubmitDialog } from '@/components/cbt/submit-dialog';
import { SyncIndicator } from '@/components/cbt/sync-indicator';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Skeleton } from '@/components/ui/skeleton';
import { useAttempt } from '@/hooks/cbt/use-attempt';
import type { AttemptState, CbtInfo, Paper } from '@/lib/cbt/types';
import { claim } from '@/routes/student/cbt/attempts';
import { index } from '@/routes/student/cbt';

type Props = {
    cbt: CbtInfo;
    attempt: { id: number } & Partial<AttemptState>;
    conflict?: { can_take_over: boolean };
    token?: string;
    paper?: Paper;
};

export default function CbtTake(props: Props) {
    if (props.conflict || !props.paper || !props.token) {
        return (
            <OpenElsewhere
                cbt={props.cbt}
                attemptId={props.attempt.id}
                canTakeOver={props.conflict?.can_take_over ?? false}
            />
        );
    }

    return (
        <Taking
            cbt={props.cbt}
            attemptId={props.attempt.id}
            state={props.attempt as AttemptState}
            token={props.token}
            paper={props.paper}
        />
    );
}

function OpenElsewhere({
    cbt,
    attemptId,
    canTakeOver,
}: {
    cbt: CbtInfo;
    attemptId: number;
    canTakeOver: boolean;
}) {
    return (
        <>
            <Head title={cbt.title} />
            <div className="bg-muted/30 flex min-h-svh items-center justify-center p-4">
                <Card className="max-w-md">
                    <CardContent className="space-y-4 py-8 text-center">
                        <h1 className="text-xl font-semibold">
                            This {cbt.type} is open in another window
                        </h1>
                        <p className="text-muted-foreground text-sm">
                            Only one window can be used at a time. Your answers
                            are safe.{' '}
                            {canTakeOver
                                ? 'Continue here, and the other window will stop.'
                                : 'Close the other window, wait a moment and check again.'}
                        </p>
                        <div className="flex justify-center gap-2">
                            <Button
                                variant="outline"
                                onClick={() => router.visit(index.url())}
                            >
                                Leave
                            </Button>
                            {canTakeOver ? (
                                <Button
                                    onClick={() =>
                                        router.post(claim.url(attemptId))
                                    }
                                >
                                    Continue here
                                </Button>
                            ) : (
                                <Button onClick={() => router.reload()}>
                                    Check again
                                </Button>
                            )}
                        </div>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

type TakingProps = {
    cbt: CbtInfo;
    attemptId: number;
    state: AttemptState;
    token: string;
    paper: Paper;
};

function Taking({ cbt, attemptId, state, token, paper }: TakingProps) {
    const { controller, view } = useAttempt(attemptId, token, paper, state);
    const [current, setCurrent] = useState(0);
    const [navigatorOpen, setNavigatorOpen] = useState(false);
    const [submitOpen, setSubmitOpen] = useState(false);
    const [leaveOpen, setLeaveOpen] = useState(false);
    const [leaving, setLeaving] = useState(false);
    const { auth } = usePage().props;

    const questions = paper.questions;
    const question = questions[current];

    useEffect(() => {
        if (!controller || !view.ready || view.locked) {
            return;
        }
        if (submitOpen || leaveOpen || navigatorOpen) {
            return;
        }

        const handleKeyDown = (event: KeyboardEvent) => {
            if (event.ctrlKey || event.metaKey || event.altKey) {
                return;
            }

            const target = event.target as HTMLElement | null;
            if (
                target &&
                (target.tagName === 'INPUT' ||
                    target.tagName === 'TEXTAREA' ||
                    target.isContentEditable)
            ) {
                return;
            }

            const key = event.key.toUpperCase();

            if (key === 'N' && current < questions.length - 1) {
                event.preventDefault();
                controller.leaveQuestion();
                setCurrent(current + 1);
                return;
            }

            if (key === 'P' && current > 0) {
                event.preventDefault();
                controller.leaveQuestion();
                setCurrent(current - 1);
                return;
            }

            if (key.length === 1) {
                const option = question.options[key.charCodeAt(0) - 65];
                if (option) {
                    event.preventDefault();
                    const selected =
                        view.answers[question.id]?.optionId ?? null;
                    controller.select(
                        question.id,
                        option.id === selected ? null : option.id,
                    );
                }
            }
        };

        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [
        controller,
        view,
        question,
        current,
        questions.length,
        submitOpen,
        leaveOpen,
        navigatorOpen,
    ]);

    if (!controller || !view.ready) {
        return (
            <div className="mx-auto max-w-3xl space-y-4 p-6" aria-busy="true">
                <Head title={cbt.title} />
                <Skeleton className="h-10 w-full" />
                <Skeleton className="h-40 w-full" />
                <Skeleton className="h-12 w-full" />
            </div>
        );
    }

    const answers = view.answers;
    const answered = questions.filter(
        (item) => answers[item.id]?.optionId != null,
    ).length;
    const flagged = questions.filter(
        (item) => answers[item.id]?.flagged === true,
    ).length;
    const disabled = view.locked;

    const go = (index: number) => {
        controller.leaveQuestion();
        setCurrent(Math.min(Math.max(index, 0), questions.length - 1));
        setNavigatorOpen(false);
    };

    const navigator = (
        <QuestionNavigator
            questions={questions}
            answers={answers}
            current={current}
            onSelect={go}
        />
    );

    return (
        <div className="bg-muted/30 flex min-h-svh flex-col">
            <Head title={cbt.title} />

            <header className="bg-background sticky top-0 z-10 border-b">
                <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-2.5">
                    <div className="min-w-0">
                        <h1 className="truncate text-sm font-semibold sm:text-base">
                            {cbt.title}
                        </h1>
                        <p className="text-muted-foreground truncate text-xs">
                            {cbt.course_code} ·{' '}
                            <span className="capitalize">{cbt.type}</span>
                        </p>
                    </div>
                    <div className="flex items-center gap-3 sm:gap-5">
                        <div className="hidden sm:block">
                            <SyncIndicator
                                status={view.syncStatus}
                                pending={view.pendingCount}
                            />
                        </div>
                        <CbtTimer seconds={view.remainingSeconds} />
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => setLeaveOpen(true)}
                            aria-label="Leave the test for now"
                        >
                            <LogOutIcon />
                            <span className="hidden sm:inline">Exit</span>
                        </Button>
                    </div>
                    <div className="w-full sm:hidden">
                        <SyncIndicator
                            status={view.syncStatus}
                            pending={view.pendingCount}
                        />
                    </div>
                </div>
                <div
                    className="bg-muted h-1"
                    role="progressbar"
                    aria-label="Questions answered"
                    aria-valuemin={0}
                    aria-valuemax={questions.length}
                    aria-valuenow={answered}
                >
                    <div
                        className="bg-primary h-full transition-all"
                        style={{
                            width: `${(answered / Math.max(questions.length, 1)) * 100}%`,
                        }}
                    />
                </div>
            </header>

            <div className="mx-auto grid w-full max-w-6xl flex-1 gap-6 px-4 py-6 lg:grid-cols-[1fr_18rem]">
                <main>
                    <Card>
                        <CardContent className="py-6">
                            <QuestionView
                                key={question.id}
                                question={question}
                                total={questions.length}
                                selectedOptionId={
                                    answers[question.id]?.optionId ?? null
                                }
                                flagged={answers[question.id]?.flagged === true}
                                disabled={disabled}
                                onSelect={(optionId) =>
                                    controller.select(question.id, optionId)
                                }
                                onToggleFlag={() =>
                                    controller.toggleFlag(question.id)
                                }
                            />
                        </CardContent>
                    </Card>

                    <nav
                        className="mt-4 flex items-center justify-between gap-2"
                        aria-label="Question navigation"
                    >
                        <Button
                            variant="outline"
                            onClick={() => go(current - 1)}
                            disabled={current === 0}
                        >
                            <ChevronLeftIcon /> Previous
                        </Button>
                        <Button
                            variant="outline"
                            className="lg:hidden"
                            onClick={() => setNavigatorOpen(true)}
                        >
                            <LayoutGridIcon /> {answered}/{questions.length}
                        </Button>
                        {current < questions.length - 1 ? (
                            <Button onClick={() => go(current + 1)}>
                                Next <ChevronRightIcon />
                            </Button>
                        ) : (
                            <Button
                                onClick={() => setSubmitOpen(true)}
                                disabled={disabled}
                            >
                                <SendIcon /> Submit
                            </Button>
                        )}
                    </nav>
                </main>

                <aside className="hidden lg:block">
                    <Card className="sticky top-24">
                        <CardContent className="space-y-4 py-5">
                            <div>
                                <h2 className="text-sm font-semibold">
                                    Questions
                                </h2>
                                <p className="text-muted-foreground text-xs">
                                    {answered} of {questions.length} answered
                                </p>
                            </div>
                            {navigator}
                            <Button
                                className="w-full"
                                onClick={() => setSubmitOpen(true)}
                                disabled={disabled}
                            >
                                <SendIcon /> Submit {cbt.type}
                            </Button>
                        </CardContent>
                    </Card>
                </aside>
            </div>

            <Sheet open={navigatorOpen} onOpenChange={setNavigatorOpen}>
                <SheetContent
                    side="bottom"
                    className="max-h-[80svh] overflow-y-auto p-4"
                >
                    <SheetHeader className="p-0">
                        <SheetTitle>Questions</SheetTitle>
                        <SheetDescription>
                            {answered} of {questions.length} answered
                        </SheetDescription>
                    </SheetHeader>
                    {navigator}
                    <Button
                        onClick={() => {
                            setNavigatorOpen(false);
                            setSubmitOpen(true);
                        }}
                        disabled={disabled}
                    >
                        <SendIcon /> Submit {cbt.type}
                    </Button>
                </SheetContent>
            </Sheet>

            <SubmitDialog
                open={submitOpen}
                answered={answered}
                total={questions.length}
                flagged={flagged}
                syncStatus={view.syncStatus}
                pending={view.pendingCount}
                phase={view.submitPhase}
                onOpenChange={setSubmitOpen}
                onConfirm={() => void controller.submit()}
            />

            <LeaveDialog
                open={leaveOpen}
                leaving={leaving}
                onOpenChange={setLeaveOpen}
                onConfirm={() => {
                    setLeaving(true);
                    void controller.leave(
                        auth.student?.home_url ?? index.url(),
                    );
                }}
            />

            <AttemptNotices
                notice={view.notice}
                attemptId={attemptId}
                onDismiss={() => controller.dismissNotice()}
            />
        </div>
    );
}
