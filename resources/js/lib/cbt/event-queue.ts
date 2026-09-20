import type { ClientEvent } from './types';

/**
 * Events to report to the server (tab switches, connection changes). Each has
 * its own id, so reporting one twice - after a failed request, say - is
 * recognised and never counted twice.
 */
export class EventQueue {
    private queue: ClientEvent[] = [];

    constructor(
        private readonly newId: () => string = () => crypto.randomUUID(),
        private readonly now: () => Date = () => new Date(),
    ) {}

    push(type: ClientEvent['type']): void {
        this.queue.push({
            id: this.newId(),
            type,
            occurred_at: this.now().toISOString(),
        });
    }

    pending(limit = 50): ClientEvent[] {
        return this.queue.slice(0, limit);
    }

    acknowledge(ids: string[]): void {
        const sent = new Set(ids);
        this.queue = this.queue.filter((event) => !sent.has(event.id));
    }

    count(): number {
        return this.queue.length;
    }

    snapshot(): ClientEvent[] {
        return [...this.queue];
    }

    restore(events: ClientEvent[]): void {
        const known = new Set(this.queue.map((event) => event.id));
        this.queue.push(...events.filter((event) => !known.has(event.id)));
    }
}
