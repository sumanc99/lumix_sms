export type Monotonic = () => number;

/**
 * The countdown shown to the student. It never reads the wall clock: it takes
 * the number of seconds the *server* says are left, and counts down from that
 * with a monotonic timer. Changing the device's date or time therefore does
 * nothing to it, and it is corrected from the server again on every response
 * (the server's expiry stays the only real deadline).
 */
export class AttemptClock {
    private remainingAtSync = 0;
    private syncedAt: number;

    constructor(private readonly now: Monotonic = () => performance.now()) {
        this.syncedAt = this.now();
    }

    sync(secondsRemaining: number): void {
        this.remainingAtSync = Math.max(0, secondsRemaining) * 1000;
        this.syncedAt = this.now();
    }

    remainingMs(): number {
        return Math.max(0, this.remainingAtSync - (this.now() - this.syncedAt));
    }

    remainingSeconds(): number {
        return Math.ceil(this.remainingMs() / 1000);
    }

    isExpired(): boolean {
        return this.remainingMs() <= 0;
    }
}

/** 75 -> "01:15", 3725 -> "1:02:05" */
export function formatRemaining(totalSeconds: number): string {
    const seconds = Math.max(0, Math.floor(totalSeconds));
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    const s = seconds % 60;
    const two = (n: number) => String(n).padStart(2, '0');

    return h > 0 ? `${h}:${two(m)}:${two(s)}` : `${two(m)}:${two(s)}`;
}
