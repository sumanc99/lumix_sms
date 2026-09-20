import type {
    AnswerPayload,
    AttemptState,
    ClientEvent,
    EventsResponse,
    SaveResponse,
    SubmitResponse,
} from './types';

/** An answer from the server that is not a success (or an unreadable one). */
export class ApiFailure extends Error {
    constructor(
        public readonly status: number,
        public readonly code: string,
        message: string,
        public readonly payload: Record<string, unknown> = {},
    ) {
        super(message);
    }
}

/** The request never got an answer (offline, timed out, server unreachable). */
export class NetworkFailure extends Error {}

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

async function post<T>(
    url: string,
    body: unknown,
    token: string | null,
    keepalive = false,
): Promise<T> {
    let response: Response;

    try {
        response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            keepalive,
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrfToken(),
                ...(token ? { 'X-Attempt-Token': token } : {}),
            },
            body: JSON.stringify(body),
        });
    } catch {
        throw new NetworkFailure('Could not reach the server.');
    }

    if (response.ok) {
        return (await response.json()) as T;
    }

    // a gateway or proxy error is a connection problem, not an answer from the app
    if (response.status >= 502 && response.status <= 504) {
        throw new NetworkFailure('The server could not be reached.');
    }

    const payload = (await response.json().catch(() => ({}))) as Record<
        string,
        unknown
    >;

    throw new ApiFailure(
        response.status,
        typeof payload.code === 'string'
            ? payload.code
            : `http_${response.status}`,
        typeof payload.message === 'string'
            ? payload.message
            : 'The request was refused.',
        payload,
    );
}

export type AttemptApi = {
    saveAnswers(answers: AnswerPayload[]): Promise<SaveResponse>;
    recordEvents(events: ClientEvent[]): Promise<EventsResponse>;
    heartbeat(): Promise<AttemptState>;
    submit(manifest: Record<number, number>): Promise<SubmitResponse>;
    release(): void;
};

export type AttemptUrls = {
    answers: string;
    events: string;
    heartbeat: string;
    submit: string;
    release: string;
};

export function createAttemptApi(urls: AttemptUrls, token: string): AttemptApi {
    return {
        saveAnswers: (answers) =>
            post<SaveResponse>(urls.answers, { answers }, token),
        recordEvents: (events) =>
            post<EventsResponse>(urls.events, { events }, token),
        heartbeat: () => post<AttemptState>(urls.heartbeat, {}, token),
        submit: (manifest) =>
            post<SubmitResponse>(urls.submit, { manifest }, token),
        // sent as the page closes, so the next window can continue at once
        release: () => {
            void post(urls.release, { token }, token, true).catch(
                () => undefined,
            );
        },
    };
}
