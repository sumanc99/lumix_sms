import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRightIcon,
    BookOpenIcon,
    Building2Icon,
    CheckCircle2Icon,
    ClipboardCheckIcon,
    FileSpreadsheetIcon,
    GraduationCapIcon,
    LayersIcon,
    MonitorCheckIcon,
    ShieldCheckIcon,
} from 'lucide-react';
import type { ComponentType, SVGProps } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { login } from '@/routes';
import { choose } from '@/routes/panel';

type Icon = ComponentType<SVGProps<SVGSVGElement>>;

const features: { icon: Icon; title: string; text: string }[] = [
    {
        icon: Building2Icon,
        title: 'Many schools, one platform',
        text: 'Every school has its own faculties, departments, levels, staff and students. What belongs to one school is never visible to another.',
    },
    {
        icon: LayersIcon,
        title: 'Academic structure',
        text: 'Model faculties, departments, levels and semester-based academic sessions the way each school actually runs.',
    },
    {
        icon: BookOpenIcon,
        title: 'Courses and lecturers',
        text: 'Department courses, electives shared across a faculty and electives open to the whole school, with one or several lecturers on each course.',
    },
    {
        icon: ClipboardCheckIcon,
        title: 'Course registration',
        text: 'Students build and submit their course list, carry-overs included. Heads of department review and approve it, and approved lists can be printed.',
    },
    {
        icon: FileSpreadsheetIcon,
        title: 'Assessments and results',
        text: 'Record continuous assessment and exam marks, upload marks from Excel, print attendance and CA sheets, and lock results once they are final.',
    },
    {
        icon: MonitorCheckIcon,
        title: 'Computer-based tests',
        text: 'Write or import multiple-choice and true/false questions, run a timed test that saves as students go, and have scores flow straight into results.',
    },
];

const audiences: { title: string; text: string }[] = [
    {
        title: 'Platform administrators',
        text: 'Set up schools and the people who run them.',
    },
    {
        title: 'School administrators',
        text: 'Manage staff, students, courses and academic sessions.',
    },
    {
        title: 'Heads of department',
        text: 'Review and approve students’ course registrations.',
    },
    {
        title: 'Lecturers',
        text: 'Teach assigned courses, record marks and write tests.',
    },
    {
        title: 'Exam officers',
        text: 'Review, approve and oversee computer-based tests.',
    },
    {
        title: 'Students',
        text: 'Register courses and take tests from any modern browser.',
    },
];

const cbtSteps: { name: string; text: string }[] = [
    {
        name: 'Draft',
        text: 'A lecturer writes questions or imports them from a spreadsheet.',
    },
    {
        name: 'Pending review',
        text: 'The exam officer checks the test before anyone sees it.',
    },
    {
        name: 'Live',
        text: 'Registered students take it, with a server-kept timer and automatic saving.',
    },
    {
        name: 'Closed',
        text: 'Answers are graded and scores become official results.',
    },
];

const assurances: string[] = [
    'Each school’s data is kept separate from every other school’s',
    'Access is checked on the server for every role, every time',
    'Test timing is kept by the server, so refreshing or changing the clock changes nothing',
    'Answers are saved as students go and survive an unstable connection',
];

export default function Welcome() {
    const { auth, name } = usePage().props;
    const signedIn = Boolean(auth.user || auth.student);

    return (
        <>
            <Head title="School management platform">
                <meta
                    name="description"
                    content="Lumix is a school management platform for many schools: academic structure, courses, course registration, assessments, results and computer-based tests in one place."
                />
            </Head>

            <a
                href="#main"
                className="bg-primary text-primary-foreground sr-only rounded-md px-4 py-2 focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50"
            >
                Skip to content
            </a>

            <div className="bg-background text-foreground min-h-svh">
                <header className="bg-background/85 sticky top-0 z-40 border-b backdrop-blur">
                    <div className="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6">
                        <Link
                            href="/"
                            className="focus-visible:ring-ring flex items-center gap-2.5 rounded-md focus-visible:ring-2 focus-visible:outline-none"
                        >
                            <span className="bg-foreground text-background flex size-8 items-center justify-center rounded-lg">
                                <AppLogoIcon className="size-5" />
                            </span>
                            <span className="text-lg font-semibold tracking-tight">
                                Lumix
                            </span>
                        </Link>

                        <nav
                            aria-label="Main"
                            className="text-muted-foreground hidden items-center gap-6 text-sm md:flex"
                        >
                            <a
                                href="#features"
                                className="hover:text-foreground focus-visible:ring-ring rounded-sm focus-visible:ring-2 focus-visible:outline-none"
                            >
                                Features
                            </a>
                            <a
                                href="#schools"
                                className="hover:text-foreground focus-visible:ring-ring rounded-sm focus-visible:ring-2 focus-visible:outline-none"
                            >
                                For schools
                            </a>
                            <a
                                href="#tests"
                                className="hover:text-foreground focus-visible:ring-ring rounded-sm focus-visible:ring-2 focus-visible:outline-none"
                            >
                                Computer-based tests
                            </a>
                        </nav>

                        <Button asChild size="sm">
                            {signedIn ? (
                                <a href={choose.url()}>Open Lumix</a>
                            ) : (
                                <Link href={login()}>Log in</Link>
                            )}
                        </Button>
                    </div>
                </header>

                <main id="main">
                    {/* hero */}
                    <section
                        aria-labelledby="hero-heading"
                        className="relative overflow-hidden border-b"
                    >
                        <div
                            aria-hidden="true"
                            className="pointer-events-none absolute inset-0 bg-[linear-gradient(to_right,var(--border)_1px,transparent_1px),linear-gradient(to_bottom,var(--border)_1px,transparent_1px)] [mask-image:radial-gradient(ellipse_at_top,black,transparent_72%)] bg-[size:56px_56px] opacity-60"
                        />
                        <div className="relative mx-auto grid max-w-6xl items-center gap-12 px-4 py-16 sm:px-6 sm:py-24 lg:grid-cols-[1.1fr_0.9fr]">
                            <div>
                                <p className="bg-background text-muted-foreground mb-4 inline-flex items-center gap-2 rounded-full border px-3 py-1 text-xs font-medium">
                                    <span
                                        className="size-1.5 rounded-full bg-amber-500"
                                        aria-hidden="true"
                                    />
                                    School management platform
                                </p>
                                <h1
                                    id="hero-heading"
                                    className="text-4xl font-semibold tracking-tight text-balance sm:text-5xl lg:text-6xl"
                                >
                                    One platform for every school.
                                </h1>
                                <p className="text-muted-foreground mt-6 max-w-xl text-lg leading-relaxed">
                                    Lumix brings school administration, courses,
                                    course registration, assessments and
                                    computer-based tests together in one secure
                                    workspace, with each school&rsquo;s data
                                    kept entirely its own.
                                </p>
                                <div className="mt-8 flex flex-wrap items-center gap-3">
                                    <Button asChild size="lg">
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
                                    <Button asChild size="lg" variant="outline">
                                        <a href="#features">
                                            See what&rsquo;s inside
                                        </a>
                                    </Button>
                                </div>
                                <p className="text-muted-foreground mt-4 text-sm">
                                    Accounts are created by your school&rsquo;s
                                    administrator.
                                </p>
                            </div>

                            <HeroPreview />
                        </div>
                    </section>

                    {/* features */}
                    <section
                        id="features"
                        aria-labelledby="features-heading"
                        className="scroll-mt-16 border-b"
                    >
                        <div className="mx-auto max-w-6xl px-4 py-16 sm:px-6 sm:py-24">
                            <div className="max-w-2xl">
                                <h2
                                    id="features-heading"
                                    className="text-3xl font-semibold tracking-tight text-balance"
                                >
                                    Everything a school runs on, in one place
                                </h2>
                                <p className="text-muted-foreground mt-3">
                                    From the structure of the school to the
                                    marks students earn, each part of the
                                    academic year works with the rest.
                                </p>
                            </div>
                            <ul className="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                {features.map(
                                    ({ icon: FeatureIcon, title, text }) => (
                                        <li
                                            key={title}
                                            className="bg-card text-card-foreground rounded-xl border p-6 transition-shadow hover:shadow-sm"
                                        >
                                            <span className="bg-muted mb-4 flex size-10 items-center justify-center rounded-lg">
                                                <FeatureIcon
                                                    className="size-5"
                                                    aria-hidden="true"
                                                />
                                            </span>
                                            <h3 className="font-semibold">
                                                {title}
                                            </h3>
                                            <p className="text-muted-foreground mt-2 text-sm leading-relaxed">
                                                {text}
                                            </p>
                                        </li>
                                    ),
                                )}
                            </ul>
                        </div>
                    </section>

                    {/* multi-school and roles */}
                    <section
                        id="schools"
                        aria-labelledby="schools-heading"
                        className="bg-muted/40 scroll-mt-16 border-b"
                    >
                        <div className="mx-auto grid max-w-6xl gap-12 px-4 py-16 sm:px-6 sm:py-24 lg:grid-cols-2">
                            <div>
                                <h2
                                    id="schools-heading"
                                    className="text-3xl font-semibold tracking-tight text-balance"
                                >
                                    Built for many schools, and for everyone in
                                    them
                                </h2>
                                <p className="text-muted-foreground mt-3">
                                    Lumix is the platform; each school is its
                                    own space on it. People sign in once and go
                                    straight to the workspace that fits their
                                    role.
                                </p>
                                <ul className="mt-8 space-y-3">
                                    {assurances.map((item) => (
                                        <li
                                            key={item}
                                            className="flex gap-3 text-sm"
                                        >
                                            <ShieldCheckIcon
                                                className="text-muted-foreground mt-0.5 size-4 shrink-0"
                                                aria-hidden="true"
                                            />
                                            <span>{item}</span>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                            <ul className="grid gap-3 sm:grid-cols-2">
                                {audiences.map(({ title, text }) => (
                                    <li
                                        key={title}
                                        className="bg-background rounded-lg border p-4"
                                    >
                                        <h3 className="text-sm font-semibold">
                                            {title}
                                        </h3>
                                        <p className="text-muted-foreground mt-1 text-sm">
                                            {text}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </section>

                    {/* CBT lifecycle */}
                    <section
                        id="tests"
                        aria-labelledby="tests-heading"
                        className="scroll-mt-16 border-b"
                    >
                        <div className="mx-auto max-w-6xl px-4 py-16 sm:px-6 sm:py-24">
                            <div className="max-w-2xl">
                                <h2
                                    id="tests-heading"
                                    className="text-3xl font-semibold tracking-tight text-balance"
                                >
                                    Computer-based tests with a clear path
                                </h2>
                                <p className="text-muted-foreground mt-3">
                                    Every test moves through the same four
                                    stages, so lecturers, exam officers and
                                    students always know where it stands.
                                </p>
                            </div>
                            <ol className="mt-12 grid gap-4 md:grid-cols-4">
                                {cbtSteps.map((step, index) => (
                                    <li
                                        key={step.name}
                                        className="bg-card relative rounded-xl border p-5"
                                    >
                                        <span className="bg-foreground text-background mb-3 flex size-7 items-center justify-center rounded-full text-xs font-semibold">
                                            {index + 1}
                                        </span>
                                        <h3 className="font-semibold">
                                            {step.name}
                                        </h3>
                                        <p className="text-muted-foreground mt-1.5 text-sm leading-relaxed">
                                            {step.text}
                                        </p>
                                    </li>
                                ))}
                            </ol>
                        </div>
                    </section>

                    {/* call to action */}
                    <section aria-labelledby="cta-heading">
                        <div className="mx-auto max-w-6xl px-4 py-16 sm:px-6 sm:py-20">
                            <div className="bg-foreground text-background flex flex-col items-start justify-between gap-6 rounded-2xl p-8 sm:flex-row sm:items-center sm:p-12">
                                <div>
                                    <h2
                                        id="cta-heading"
                                        className="text-2xl font-semibold tracking-tight sm:text-3xl"
                                    >
                                        {signedIn
                                            ? 'Welcome back.'
                                            : 'Ready to sign in?'}
                                    </h2>
                                    <p className="text-background/70 mt-2 max-w-md">
                                        {signedIn
                                            ? 'Pick up where you left off in your workspace.'
                                            : 'Use the email and password your school administrator gave you.'}
                                    </p>
                                </div>
                                <Button asChild size="lg" variant="secondary">
                                    {signedIn ? (
                                        <a href={choose.url()}>Open Lumix</a>
                                    ) : (
                                        <Link href={login()}>Log in</Link>
                                    )}
                                </Button>
                            </div>
                        </div>
                    </section>
                </main>

                <footer className="border-t">
                    <div className="text-muted-foreground mx-auto flex max-w-6xl flex-col items-center justify-between gap-3 px-4 py-8 text-sm sm:flex-row sm:px-6">
                        <div className="flex items-center gap-2">
                            <span className="bg-foreground text-background flex size-6 items-center justify-center rounded-md">
                                <AppLogoIcon className="size-4" />
                            </span>
                            <span>
                                {name} &middot; School management platform
                            </span>
                        </div>
                        <p>
                            &copy; {new Date().getFullYear()} Lumix. All rights
                            reserved.
                        </p>
                    </div>
                </footer>
            </div>
        </>
    );
}

/**
 * A small picture of two things the platform really does: keep schools apart,
 * and move a course list from a student to their head of department.
 */
function HeroPreview() {
    return (
        <div
            aria-hidden="true"
            className="relative mx-auto w-full max-w-md lg:max-w-none"
        >
            <div className="bg-card rounded-2xl border p-5 shadow-sm">
                <div className="text-muted-foreground flex items-center gap-2 text-xs font-medium">
                    <span className="bg-muted-foreground/30 size-2.5 rounded-full" />
                    <span className="bg-muted-foreground/30 size-2.5 rounded-full" />
                    <span className="bg-muted-foreground/30 size-2.5 rounded-full" />
                    <span className="ml-2">Course registration</span>
                </div>

                <div className="mt-5 space-y-3">
                    {[
                        {
                            icon: GraduationCapIcon,
                            label: 'Student builds a course list',
                            state: 'Submitted',
                            tone: 'bg-muted text-muted-foreground',
                        },
                        {
                            icon: ClipboardCheckIcon,
                            label: 'Head of department reviews',
                            state: 'In review',
                            tone: 'bg-amber-500/15 text-amber-700 dark:text-amber-400',
                        },
                        {
                            icon: CheckCircle2Icon,
                            label: 'Approved list is locked',
                            state: 'Approved',
                            tone: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400',
                        },
                    ].map(({ icon: RowIcon, label, state, tone }) => (
                        <div
                            key={label}
                            className="bg-background flex items-center gap-3 rounded-lg border p-3"
                        >
                            <span className="bg-muted flex size-9 shrink-0 items-center justify-center rounded-md">
                                <RowIcon className="size-4" />
                            </span>
                            <span className="flex-1 text-sm font-medium">
                                {label}
                            </span>
                            <span
                                className={`rounded-full px-2.5 py-0.5 text-xs font-medium ${tone}`}
                            >
                                {state}
                            </span>
                        </div>
                    ))}
                </div>
            </div>

            <div className="mt-4 grid grid-cols-3 gap-3">
                {['School A', 'School B', 'School C'].map((school) => (
                    <div
                        key={school}
                        className="bg-card rounded-xl border p-3 text-center"
                    >
                        <Building2Icon className="text-muted-foreground mx-auto size-4" />
                        <p className="mt-1.5 text-xs font-medium">{school}</p>
                        <p className="text-muted-foreground text-[11px]">
                            Its own data
                        </p>
                    </div>
                ))}
            </div>
        </div>
    );
}
