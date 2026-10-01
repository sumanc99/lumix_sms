import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRightIcon } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { login } from '@/routes';
import { choose } from '@/routes/panel';

export default function Welcome() {
    const { auth, name } = usePage().props;
    const signedIn = Boolean(auth.user || auth.student);

    return (
        <>
            <Head title="Log in">
                <meta
                    name="description"
                    content="Sign in to Lumix, your school's management platform."
                />
            </Head>

            <div className="bg-background text-foreground flex min-h-svh flex-col">
                <div className="flex flex-1 flex-col items-center justify-center px-4 py-16 sm:px-6">
                    <div className="flex w-full max-w-sm flex-col items-center text-center">
                        <span className="bg-foreground text-background flex size-14 items-center justify-center rounded-2xl">
                            <AppLogoIcon className="size-8" />
                        </span>

                        <h1 className="mt-6 text-2xl font-semibold tracking-tight">
                            {name}
                        </h1>
                        {/* <p className="text-muted-foreground mt-2 text-sm">
                            School management platform
                        </p> */}

                        <Button asChild size="lg" className="mt-8 w-full">
                            {signedIn ? (
                                <a href={choose.url()}>
                                    Open Lumix <ArrowRightIcon />
                                </a>
                            ) : (
                                <Link href={login()}>
                                    Log in <ArrowRightIcon />
                                </Link>
                            )}
                        </Button>

                        {/* {!signedIn && (
                            <p className="text-muted-foreground mt-4 text-sm">
                                Accounts are created by your school&rsquo;s
                                administrator.
                            </p>
                        )} */}
                    </div>
                </div>

                <footer className="border-t">
                    <div className="text-muted-foreground mx-auto max-w-6xl px-4 py-6 text-center text-xs sm:px-6">
                        &copy; {new Date().getFullYear()} {name}. All rights
                        reserved.
                    </div>
                </footer>
            </div>
        </>
    );
}
