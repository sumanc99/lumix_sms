import { FlagIcon } from 'lucide-react';
import type { AnswerStore } from '@/lib/cbt/answer-store';
import type { Question } from '@/lib/cbt/types';
import { cn } from '@/lib/utils';

type Props = {
    questions: Question[];
    store: AnswerStore;
    current: number;
    /** changes whenever an answer does, so the grid redraws */
    version: number;
    onSelect: (index: number) => void;
};

export function QuestionNavigator({
    questions,
    store,
    current,
    version,
    onSelect,
}: Props) {
    return (
        <div data-version={version}>
            <div className="grid grid-cols-5 gap-2 sm:grid-cols-6 lg:grid-cols-5">
                {questions.map((question, index) => {
                    const answered = store.isAnswered(question.id);
                    const flagged = store.isFlagged(question.id);
                    const isCurrent = index === current;

                    return (
                        <button
                            key={question.id}
                            type="button"
                            onClick={() => onSelect(index)}
                            aria-label={`Question ${question.number}, ${answered ? 'answered' : 'not answered'}${flagged ? ', flagged for review' : ''}${isCurrent ? ', current' : ''}`}
                            aria-current={isCurrent ? 'true' : undefined}
                            className={cn(
                                'focus-visible:ring-ring relative flex h-10 items-center justify-center rounded-md border text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:outline-none',
                                answered
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'bg-background hover:bg-accent',
                                isCurrent &&
                                    'ring-ring ring-offset-background ring-2 ring-offset-2',
                            )}
                        >
                            {question.number}
                            {flagged ? (
                                <FlagIcon
                                    className="absolute -top-1.5 -right-1.5 size-3.5 fill-amber-500 text-amber-600"
                                    aria-hidden
                                />
                            ) : null}
                        </button>
                    );
                })}
            </div>
            <dl className="text-muted-foreground mt-4 flex flex-wrap gap-x-4 gap-y-1 text-xs">
                <div className="flex items-center gap-1.5">
                    <span className="border-primary bg-primary size-3 rounded-sm border" />{' '}
                    Answered
                </div>
                <div className="flex items-center gap-1.5">
                    <span className="bg-background size-3 rounded-sm border" />{' '}
                    Not answered
                </div>
                <div className="flex items-center gap-1.5">
                    <span className="ring-ring size-3 rounded-sm ring-2" />{' '}
                    Current
                </div>
                <div className="flex items-center gap-1.5">
                    <FlagIcon className="size-3 fill-amber-500 text-amber-600" />{' '}
                    Flagged
                </div>
            </dl>
        </div>
    );
}
