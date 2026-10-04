import { CheckIcon, FlagIcon } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { Question } from '@/lib/cbt/types';
import { cn } from '@/lib/utils';

type Props = {
    question: Question;
    total: number;
    selectedOptionId: number | null;
    flagged: boolean;
    disabled: boolean;
    onSelect: (optionId: number | null) => void;
    onToggleFlag: () => void;
};

export function QuestionView({
    question,
    total,
    selectedOptionId,
    flagged,
    disabled,
    onSelect,
    onToggleFlag,
}: Props) {
    const labelFor = (index: number) => String.fromCharCode(65 + index);

    return (
        <section aria-labelledby="question-heading" className="space-y-6">
            <header className="flex items-start justify-between gap-4">
                <div>
                    <p
                        id="question-heading"
                        className="text-muted-foreground text-sm font-medium"
                    >
                        Question {question.number} of {total}
                        <span className="ml-2">
                            · {question.marks}{' '}
                            {question.marks === 1 ? 'mark' : 'marks'}
                        </span>
                    </p>
                </div>
                <Button
                    type="button"
                    size="sm"
                    variant={flagged ? 'secondary' : 'ghost'}
                    onClick={onToggleFlag}
                    disabled={disabled}
                    aria-pressed={flagged}
                >
                    <FlagIcon
                        className={cn(
                            flagged && 'fill-amber-500 text-amber-600',
                        )}
                    />
                    {flagged ? 'Flagged' : 'Flag for review'}
                </Button>
            </header>

            <p className="text-lg leading-relaxed font-medium whitespace-pre-line select-none">
                {question.text}
            </p>

            <div
                role="radiogroup"
                aria-label="Answer options"
                className="space-y-3"
            >
                {question.options.map((option, index) => {
                    const chosen = option.id === selectedOptionId;

                    return (
                        <button
                            key={option.id}
                            type="button"
                            role="radio"
                            aria-checked={chosen}
                            disabled={disabled}
                            // choosing the chosen option again clears the answer
                            onClick={() => onSelect(chosen ? null : option.id)}
                            className={cn(
                                'focus-visible:ring-ring flex w-full items-start gap-3 rounded-lg border p-4 text-left transition-all focus-visible:ring-2 focus-visible:outline-none disabled:opacity-60',
                                chosen
                                    ? 'border-sky-500 bg-sky-500/15 shadow-sm ring-2 ring-sky-500'
                                    : 'hover:bg-accent',
                            )}
                        >
                            <span
                                className={cn(
                                    'flex size-7 shrink-0 items-center justify-center rounded-full border text-sm font-semibold',
                                    chosen &&
                                        'border-sky-600 bg-sky-600 text-white',
                                )}
                            >
                                {chosen ? (
                                    <CheckIcon
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                ) : question.type === 'true_false' ? (
                                    ''
                                ) : (
                                    labelFor(index)
                                )}
                            </span>
                            <span
                                className={cn(
                                    'flex-1 pt-0.5 select-none',
                                    chosen && 'font-medium',
                                )}
                            >
                                {option.text}
                            </span>
                            {chosen ? (
                                <span className="rounded-full bg-sky-600 px-2 py-0.5 text-xs font-medium text-white">
                                    Your answer
                                </span>
                            ) : null}
                        </button>
                    );
                })}
            </div>
            {selectedOptionId !== null ? (
                <p className="text-muted-foreground text-xs">
                    Select the same option again to clear your answer.
                </p>
            ) : null}
            <p className="text-muted-foreground text-xs">
                Keyboard: {labelFor(0)}–{labelFor(question.options.length - 1)}{' '}
                to answer · N next question · P previous question.
            </p>
        </section>
    );
}
