import { Head, Link } from '@inertiajs/react';
import { Badge, ToggleGroup, buttonClasses } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import {
    ArrowRight,
    CalendarDays,
    List,
    Lock,
    SquareCheck,
} from '@eduksx/ui/lucide';
import { useState } from 'react';
import { PictureHero } from '@/components/picture-hero';
import { TeacherSteps } from '@/components/teacher-steps';
import { TeacherTasks } from '@/components/teacher-tasks';
import { TeacherWorkflowClassic } from '@/components/teacher-workflow-classic';
import { TextLink } from '@/components/text-link';
import TransitionLayout from '@/layouts/transition-layout';
import { CHECKLIST } from '@/lib/teacher-workflow';
import type { TeacherWorkflowPage } from '@/lib/teacher-workflow';

type View = 'schritte' | 'aufgaben';

/** Ansicht aus der Adresse (`?ansicht=schritte` oder ein gewählter Schritt), sonst «Meine Aufgaben». */
function initialView(): View {
    const query = new URLSearchParams(window.location.search);

    return query.get('ansicht') === 'schritte' || query.has('schritt')
        ? 'schritte'
        : 'aufgaben';
}

/**
 * Ablauf der Klassenlehrperson (#674): «Meine Aufgaben» nach Datum mit Fortschritt der eigenen Klasse, «Alle Schritte» mit
 * Zuständigkeit. Im Stil «Klassisch» stehen beide untereinander.
 */
export default function TeacherWorkflow(props: TeacherWorkflowPage) {
    const classic = useStil() === 'klassisch';

    return (
        <TransitionLayout signedIn>
            <Head title="Ablauf" />
            {classic ? (
                <TeacherWorkflowClassic {...props} />
            ) : (
                <Views {...props} />
            )}
        </TransitionLayout>
    );
}

function Views({ round, class: klass, tasks, steps }: TeacherWorkflowPage) {
    const [view, setView] = useState(initialView);
    const show = (next: View) => {
        setView(next);
        const url = new URL(window.location.href);
        url.searchParams.delete('schritt');
        url.searchParams.set('ansicht', next);
        // der Zustand von Inertia bleibt am Eintrag des Verlaufs
        window.history.replaceState(window.history.state, '', url);
    };

    return (
        <>
            <PictureHero
                eyebrow={round}
                title={`Ablauf · Klasse ${klass.name}`}
                page="teacher_workflow"
                badges={
                    <Badge variant="outline" className="gap-1.5">
                        <Lock aria-hidden className="size-3.5" />
                        Nur Klasse {klass.name}
                    </Badge>
                }
            />
            <div className="flex flex-wrap items-center justify-between gap-3">
                <ToggleGroup<View>
                    label="Ansicht des Ablaufs"
                    value={view}
                    onChange={show}
                    className="w-fit"
                    options={[
                        {
                            value: 'aufgaben',
                            label: 'Meine Aufgaben',
                            icon: <SquareCheck />,
                        },
                        {
                            value: 'schritte',
                            label: 'Alle Schritte',
                            icon: <List />,
                        },
                    ]}
                />
                <div className="flex flex-wrap items-center gap-x-5 gap-y-2">
                    {view === 'schritte' ? (
                        <TextLink href={CHECKLIST.href}>
                            {CHECKLIST.label}
                        </TextLink>
                    ) : null}
                    <Link
                        href="/uebertritt/terminplan"
                        className={buttonClasses({ variant: 'outline' })}
                    >
                        <CalendarDays aria-hidden className="size-4" />
                        Zum Terminplan
                        <ArrowRight aria-hidden className="size-4" />
                    </Link>
                </div>
            </div>
            {view === 'aufgaben' ? (
                <TeacherTasks
                    tasks={tasks}
                    students={klass.students}
                    notEntering={klass.not_entering}
                />
            ) : (
                <TeacherSteps
                    steps={steps}
                    tasks={tasks}
                    students={klass.students}
                    notEntering={klass.not_entering}
                />
            )}
        </>
    );
}
