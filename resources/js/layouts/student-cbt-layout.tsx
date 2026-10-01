import { Link, router, usePage } from '@inertiajs/react';
import { GraduationCapIcon, HomeIcon, LogOutIcon } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useFlashToast } from '@/hooks/use-flash-toast';
import { logout } from '@/routes/panel';
import { index } from '@/routes/student/cbt';

/** The plain frame around the student's CBT list, instructions and completion screens. */
export default function StudentCbtLayout({
    children,
}: {
    children: React.ReactNode;
}) {
    const { auth, name } = usePage().props;

    useFlashToast();

    return (
        <div className="bg-muted/30 min-h-svh">
            <header className="bg-background border-b">
                <div className="mx-auto flex h-14 max-w-4xl items-center justify-between gap-4 px-4">
                    <Link
                        href={index.url()}
                        className="flex items-center gap-2 font-semibold"
                    >
                        <GraduationCapIcon className="size-5" aria-hidden />
                        {name}
                    </Link>
                    {auth.student ? (
                        <div className="flex min-w-0 items-center gap-3">
                            <p className="text-muted-foreground hidden truncate text-sm sm:block">
                                {auth.student.name} ·{' '}
                                {auth.student.matric_number}
                            </p>
                            <Button asChild variant="outline" size="sm">
                                <a href={auth.student.home_url}>
                                    <HomeIcon /> My account
                                </a>
                            </Button>
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() => router.post(logout.url())}
                            >
                                <LogOutIcon />{' '}
                                <span className="hidden sm:inline">
                                    Sign out
                                </span>
                            </Button>
                        </div>
                    ) : null}
                </div>
            </header>
            <main className="mx-auto max-w-4xl px-4 py-8">{children}</main>
        </div>
    );
}
