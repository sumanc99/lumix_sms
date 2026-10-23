export type QuestionType = 'mcq' | 'true_false' | 'essay';

export type Option = { id: number; text: string };

export type Question = {
    id: number;
    number: number;
    text: string;
    type: QuestionType;
    marks: number;
    options: Option[];
};

export type SavedAnswer = {
    option_id: number | null;
    revision: number;
    flagged: boolean;
};

export type Paper = {
    questions: Question[];
    answers: Record<number, SavedAnswer>;
};

export type AttemptStatus = 'in_progress' | 'submitted' | 'auto_submitted';

/** What the server tells the browser about the attempt on every response. */
export type AttemptState = {
    status: AttemptStatus;
    finalized_reason: string | null;
    server_now: string;
    expires_at: string | null;
    seconds_remaining: number;
    sync_grace_seconds: number;
    violations: number;
    violation_limit: number;
    cbt_status: string;
};

export type CbtInfo = {
    id: number;
    title: string;
    type: 'test' | 'exam';
    course_code: string;
    course_title: string;
    duration_minutes: number;
};

export type SyncStatus = 'online' | 'offline' | 'syncing' | 'synced' | 'error';

export type AnswerPayload = {
    question_id: number;
    option_id: number | null;
    revision: number;
    flagged: boolean;
};

export type ClientEvent = {
    id: string;
    type:
        | 'tab_hidden'
        | 'page_hide'
        | 'window_blur'
        | 'offline'
        | 'online'
        | 'sync_failed';
    occurred_at: string;
};

export type SaveResponse = AttemptState & {
    acknowledged: Record<string, number>;
    saved: number;
};

export type EventsResponse = AttemptState & {
    outcome: 'ok' | 'warning' | 'submitted';
};

export type SubmitResponse = AttemptState & {
    answered: number;
    total: number;
};

/** A CBT as listed for the student (see Student\CbtController::card). */
export type CbtCard = CbtInfo & {
    opens_at: string | null;
    closes_at: string | null;
    status: 'in_progress' | 'submitted' | 'ended' | 'upcoming' | 'available';
    submitted_at: string | null;
    attempt_id: number | null;
    needs_code: boolean;
    can_start: boolean;
};
