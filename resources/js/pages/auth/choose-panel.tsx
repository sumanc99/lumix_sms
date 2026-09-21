import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout, select } from '@/routes/panel';

type Panel = { id: string; label: string; description: string };

export default function ChoosePanel({
    panels,
    name,
}: {
    panels: Panel[];
    name: string | null;
}) {
    const [opening, setOpening] = useState<string | null>(null);

    return (
        <>
            <Head title="Choose where to go" />

            <div className="flex flex-col gap-3">
                {panels.map((panel) => (
                    <button
                        key={panel.id}
                        type="button"
                        disabled={opening !== null}
                        onClick={() =>
                            router.post(
                                select.url(),
                                { panel: panel.id },
                                {
                                    onStart: () => setOpening(panel.id),
                                    onFinish: () => setOpening(null),
                                },
                            )
                        }
                        className="hover:bg-accent focus-visible:ring-ring flex items-center justify-between gap-3 rounded-lg border p-4 text-left transition-colors focus-visible:ring-2 focus-visible:outline-none disabled:opacity-60"
                    >
                        <span>
                            <span className="block font-medium">
                                {panel.label}
                            </span>
                            <span className="text-muted-foreground block text-sm">
                                {panel.description}
                            </span>
                        </span>
                        {opening === panel.id ? <Spinner /> : null}
                    </button>
                ))}
            </div>

            <div className="text-muted-foreground text-center text-sm">
                {name ? <span>Signed in as {name}. </span> : null}
                <Button
                    variant="link"
                    className="h-auto p-0"
                    onClick={() => router.post(logout.url())}
                >
                    Sign out
                </Button>
            </div>
        </>
    );
}

ChoosePanel.layout = {
    title: 'Where would you like to go?',
    description: 'Your account can open more than one area.',
};
