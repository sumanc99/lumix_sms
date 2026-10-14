import { Head, router } from '@inertiajs/react';
import {
    ChevronLeftIcon,
    ChevronRightIcon,
    LayoutGridIcon,
    LogOutIcon,
    RotateCcwIcon,
    SendIcon,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { CbtTimer } from '@/components/cbt/cbt-timer';
import { QuestionNavigator } from '@/components/cbt/question-navigator';
import { QuestionView } from '@/components/cbt/question-view';
import { SubmitDialog } from '@/components/cbt/submit-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type { Question } from '@/lib/cbt/types';
import { index } from '@/routes/student/cbt';

type AnswerView = { optionId: number | null; flagged: boolean };

type QuestionSpec =
    | { text: string; type: 'mcq'; options: string[] }
    | { text: string; type: 'true_false' };

/** Fixed sample questions - nothing here is ever sent to the server. */
const DEMO_QUESTION_SPECS: QuestionSpec[] = [
    {
        text: 'What is the capital of Nigeria?',
        type: 'mcq',
        options: ['Abuja', 'Lagos', 'Kano', 'Enugu'],
    },
    { text: 'A triangle has three sides.', type: 'true_false' },
    {
        text: 'Which of these is a programming language?',
        type: 'mcq',
        options: ['Python', 'Photoshop', 'Excel', 'Chrome'],
    },
    { text: 'Water boils at 100°C at sea level.', type: 'true_false' },
    {
        text: 'Which planet is known as the Red Planet?',
        type: 'mcq',
        options: ['Mars', 'Venus', 'Jupiter', 'Saturn'],
    },
    { text: 'The sun rises in the west.', type: 'true_false' },
    {
        text: 'How many continents are there?',
        type: 'mcq',
        options: ['5', '6', '7', '8'],
    },
    {
        text: 'Which of these is a mammal?',
        type: 'mcq',
        options: ['Shark', 'Dolphin', 'Eagle', 'Frog'],
    },
    { text: 'The Great Wall is located in China.', type: 'true_false' },
    {
        text: 'What is the chemical symbol for water?',
        type: 'mcq',
        options: ['H2O', 'CO2', 'O2', 'NaCl'],
    },
    {
        text: 'Which organ pumps blood around the body?',
        type: 'mcq',
        options: ['Heart', 'Liver', 'Kidney', 'Lungs'],
    },
    { text: 'A leap year has 365 days.', type: 'true_false' },
    {
        text: 'Which language is primarily spoken in Brazil?',
        type: 'mcq',
        options: ['Portuguese', 'Spanish', 'French', 'English'],
    },
    {
        text: 'Who wrote Romeo and Juliet?',
        type: 'mcq',
        options: ['Shakespeare', 'Dickens', 'Hemingway', 'Austen'],
    },
    { text: 'The human body has 206 bones.', type: 'true_false' },
    {
        text: 'Which gas do plants absorb from the air to grow?',
        type: 'mcq',
        options: ['Carbon dioxide', 'Oxygen', 'Nitrogen', 'Hydrogen'],
    },
    {
        text: 'What is the largest ocean on Earth?',
        type: 'mcq',
        options: ['Pacific', 'Atlantic', 'Indian', 'Arctic'],
    },
    {
        text: 'Mount Everest is the tallest mountain in the world.',
        type: 'true_false',
    },
    {
        text: 'Which of these numbers is a prime number?',
        type: 'mcq',
        options: ['7', '8', '9', '10'],
    },
    { text: 'The Earth revolves around the sun.', type: 'true_false' },
];

const DEMO_QUESTIONS: Question[] = (() => {
    let nextOptionId = 1;

    return DEMO_QUESTION_SPECS.map((spec, index) => ({
        id: index + 1,
        number: index + 1,
        text: spec.text,
        type: spec.type,
        marks: 1,
        options: (spec.type === 'true_false'
            ? ['True', 'False']
            : spec.options
        ).map((text) => ({ id: nextOptionId++, text })),
    }));
})();

const DEMO_DURATION_SECONDS = 50 * 60;

function initialState() {
    return {
        current: 0,
        answers: {} as Record<number, AnswerView>,
        remainingSeconds: DEMO_DURATION_SECONDS,
    };
}

export default function CbtDemo() {
    const [{ current, answers, remainingSeconds }, setState] =
        useState(initialState);
    const [navigatorOpen, setNavigatorOpen] = useState(false);
    const [submitOpen, setSubmitOpen] = useState(false);
    const [finished, setFinished] = useState<'submitted' | 'time_up' | null>(
        null,
    );

    useEffect(() => {
        if (finished) {
            return;
        }

        const interval = setInterval(() => {
            setState((prev) => {
                if (prev.remainingSeconds <= 1) {
                    setFinished('time_up');
                    return { ...prev, remainingSeconds: 0 };
                }

                return {
                    ...prev,
                    remainingSeconds: prev.remainingSeconds - 1,
                };
            });
        }, 1000);

        return () => clearInterval(interval);
    }, [finished]);

    const questions = DEMO_QUESTIONS;
    const question = questions[current];
    const answered = questions.filter(
        (item) => answers[item.id]?.optionId != null,
    ).length;
    const flaggedCount = questions.filter(
        (item) => answers[item.id]?.flagged === true,
    ).length;

    const select = (optionId: number | null) => {
        setState((prev) => ({
            ...prev,
            answers: {
                ...prev.answers,
                [question.id]: {
                    optionId,
                    flagged: prev.answers[question.id]?.flagged ?? false,
                },
            },
        }));
    };

    const toggleFlag = () => {
        setState((prev) => ({
            ...prev,
            answers: {
                ...prev.answers,
                [question.id]: {
                    optionId: prev.answers[question.id]?.optionId ?? null,
                    flagged: !(prev.answers[question.id]?.flagged ?? false),
                },
            },
        }));
    };

    const go = (next: number) => {
        setState((prev) => ({
            ...prev,
            current: Math.min(Math.max(next, 0), questions.length - 1),
        }));
        setNavigatorOpen(false);
    };

    const restart = () => {
        setState(initialState());
        setFinished(null);
        setSubmitOpen(false);
    };

    useEffect(() => {
        if (finished || submitOpen || navigatorOpen) {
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
                go(current + 1);
                return;
            }

            if (key === 'P' && current > 0) {
                event.preventDefault();
                go(current - 1);
                return;
            }

            if (key.length === 1) {
                const option = question.options[key.charCodeAt(0) - 65];
                if (option) {
                    event.preventDefault();
                    const selected = answers[question.id]?.optionId ?? null;
                    select(option.id === selected ? null : option.id);
                }
            }
        };

        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [
        question,
        current,
        questions.length,
        submitOpen,
        navigatorOpen,
        answers,
        finished,
    ]);

    if (finished) {
        return (
            <div className="bg-muted/30 flex min-h-svh items-center justify-center p-4">
                <Head title="CBT Demo" />
                <Card className="max-w-md">
                    <CardContent className="space-y-4 py-8 text-center">
                        <Badge variant="secondary">Demo</Badge>
                        <h1 className="text-xl font-semibold">
                            {finished === 'time_up'
                                ? "Time's up - that's what an auto-submit looks like"
                                : 'This was just a demo'}
                        </h1>
                        <p className="text-muted-foreground text-sm">
                            Nothing you did here was saved or scored - a real
                            test or exam works exactly like this, except your
                            answers really count. You answered {answered} of{' '}
                            {questions.length} sample question
                            {questions.length === 1 ? '' : 's'}.
                        </p>
                        <div className="flex justify-center gap-2">
                            <Button
                                variant="outline"
                                onClick={() => router.visit(index.url())}
                            >
                                Back to CBT Tests
                            </Button>
                            <Button onClick={restart}>
                                <RotateCcwIcon /> Try again
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            </div>
        );
    }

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
            <Head title="CBT Demo" />

            <header className="bg-background sticky top-0 z-10 border-b">
                <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-2.5">
                    <div className="min-w-0">
                        <div className="flex items-center gap-2">
                            <h1 className="truncate text-sm font-semibold sm:text-base">
                                Sample Test
                            </h1>
                            <Badge variant="secondary">Demo</Badge>
                        </div>
                        <p className="text-muted-foreground truncate text-xs">
                            Nothing here is saved or scored - just a preview
                        </p>
                    </div>
                    <div className="flex items-center gap-3 sm:gap-5">
                        <CbtTimer seconds={remainingSeconds} />
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => router.visit(index.url())}
                            aria-label="Exit the demo"
                        >
                            <LogOutIcon />
                            <span className="hidden sm:inline">Exit</span>
                        </Button>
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
                                disabled={false}
                                onSelect={select}
                                onToggleFlag={toggleFlag}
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
                            <Button onClick={() => setSubmitOpen(true)}>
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
                            >
                                <SendIcon /> Submit test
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
                    >
                        <SendIcon /> Submit test
                    </Button>
                </SheetContent>
            </Sheet>

            <SubmitDialog
                open={submitOpen}
                answered={answered}
                total={questions.length}
                flagged={flaggedCount}
                syncStatus="synced"
                pending={0}
                phase="idle"
                onOpenChange={setSubmitOpen}
                onConfirm={() => setFinished('submitted')}
            />
        </div>
    );
}
