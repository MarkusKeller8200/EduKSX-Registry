import { Head, Link, router } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    buttonClasses,
    TableCell,
    TableRow,
} from '@eduksx/ui';
import { ButtonRow, useStil } from '@eduksx/ui/experimental';
import { Link2, LogIn, TriangleAlert, UserPlus } from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { CareerFigures } from '@/components/career-parts';
import { ClassicTable } from '@/components/classic-table';
import { PageSection } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';
import { StateBadge, type StateTone } from '@/components/state-badge';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate } from '@/types/shared';

type Action = 'create' | 'link' | 'reenter' | 'conflict';

type Student = {
    id: string;
    name: string;
    born_on: string;
    action: Action;
    /** Treffer nur über Name und Geburtsdatum */
    by_name: boolean;
    reason: 'platform_id' | 'timeline' | null;
    /** steht zweimal in dieser Einschulung */
    twin: boolean;
    /** bestehende Person, soweit das Konto sie sieht */
    match: { id: string; name: string } | null;
};

type Props = {
    round: {
        id: string;
        name: string;
        entry_on: string;
        without_division: number;
    };
    students: Student[];
};

const ACTIONS: Record<
    Action,
    { label: string; tone: StateTone; icon: ReactNode }
> = {
    conflict: {
        label: 'Konflikt',
        tone: 'red',
        icon: <TriangleAlert />,
    },
    create: { label: 'Wird neu erfasst', tone: 'green', icon: <UserPlus /> },
    link: { label: 'Wird verknüpft', tone: 'blue', icon: <Link2 /> },
    reenter: { label: 'Tritt wieder ein', tone: 'violet', icon: <LogIn /> },
};

const lernende = (count: number) =>
    count === 1 ? '1 Kind' : `${count} Lernende`;

/** Was geschieht, in einem Satz */
function explain(student: Student): string {
    if (student.reason === 'timeline') {
        return 'Der Austritt der bestehenden Person liegt nach dem Eintrittsdatum. Bitte in ihrer Schullaufbahn klären.';
    }
    if (student.reason === 'platform_id') {
        return 'Name und Geburtsdatum stimmen überein, in connect ist es aber eine andere Person. Bitte von Hand klären.';
    }
    if (student.twin) {
        return 'Steht zweimal in dieser Einschulung. Bitte prüfen, ob es dieselbe Person ist.';
    }
    if (student.action === 'create') {
        return 'Neue Person mit Eintritt in die Sek 1.';
    }
    const base =
        student.action === 'reenter'
            ? 'Bestehende Person erhält einen neuen Eintritt.'
            : 'Bestehende Person, kein zweiter Eintritt.';

    return student.by_name
        ? `${base} Treffer über Name und Geburtsdatum, bitte prüfen.`
        : base;
}

/**
 * Vorschau der Übernahme (#1005): wer betroffen ist und was geschieht, Konflikte zuerst. Erst der Knopf mit Rückfrage
 * übernimmt; der Server prüft dabei jedes Kind neu.
 */
export default function CareerTakeoverPreview({ round, students }: Props) {
    const classic = useStil() === 'klassisch';
    const [asking, setAsking] = useState(false);
    const [busy, setBusy] = useState(false);
    const count = (action: Action) =>
        students.filter((s) => s.action === action).length;
    const conflicts = count('conflict');
    const ready = students.length - conflicts;
    const check = students.filter(
        (s) => s.action !== 'conflict' && (s.by_name || s.twin),
    );
    const rows = [
        ...students.filter((s) => s.action === 'conflict'),
        ...students.filter((s) => s.action !== 'conflict'),
    ];

    const buttons = (
        <ButtonRow className="max-sm:w-full max-sm:flex-col sm:w-fit">
            <Link
                href="/verwaltung/schullaufbahn/uebernahme"
                className={buttonClasses({ variant: 'outline' })}
            >
                Abbrechen
            </Link>
            <Button
                disabled={ready === 0}
                loading={busy}
                onClick={() => setAsking(true)}
            >
                Jetzt übernehmen …
            </Button>
        </ButtonRow>
    );

    return (
        <AdminLayout>
            <Head title="Vorschau der Übernahme" />
            <PictureHero
                eyebrow={round.name}
                title="Vorschau der Übernahme"
                page="career_takeover"
                back={{
                    href: '/verwaltung/schullaufbahn/uebernahme',
                    label: 'Zurück zur Übernahme',
                }}
            />
            <Alert variant="info">
                Noch ist nichts übernommen. Prüfen Sie die Liste und übernehmen
                Sie danach. Eintritt am {formatDate(round.entry_on)}.
            </Alert>
            {conflicts > 0 ? (
                <Alert
                    variant="warning"
                    title={
                        conflicts === 1
                            ? '1 Konflikt'
                            : `${conflicts} Konflikte`
                    }
                >
                    Lernende mit Konflikt werden nicht übernommen. Sie bleiben
                    offen, bis er geklärt ist.
                </Alert>
            ) : null}
            <PageSection title="Was geschieht" panel={false}>
                <CareerFigures
                    figures={[
                        {
                            label: 'Werden neu erfasst',
                            value: count('create'),
                            tone: classic ? undefined : 'emerald',
                        },
                        {
                            label: 'Werden verknüpft',
                            value: count('link'),
                            tone: classic ? undefined : 'sky',
                        },
                        {
                            label: 'Treten wieder ein',
                            value: count('reenter'),
                            tone: classic ? undefined : 'violet',
                        },
                        {
                            label: 'Konflikte',
                            value: conflicts,
                            tone: conflicts > 0 ? 'rose' : undefined,
                        },
                    ]}
                />
                {round.without_division > 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Nicht in der Liste: {lernende(round.without_division)}{' '}
                        ohne Abteilungszuweisung.
                    </p>
                ) : null}
            </PageSection>
            <PageSection title="Betroffene Lernende" panel={false}>
                <ClassicTable
                    title={round.name}
                    note={conflicts > 0 ? 'Konflikte zuerst' : undefined}
                    actions={buttons}
                    minWidth="min-w-[56rem]"
                    columns={[
                        { label: 'Name', width: 'w-[14rem]' },
                        { label: 'Geburtsdatum', width: 'w-[8rem]' },
                        { label: 'Übernahme', width: 'w-[12rem]' },
                        { label: 'Erklärung' },
                    ]}
                    empty="Niemand ist offen. Es gibt nichts zu übernehmen."
                >
                    {rows.map((student) => {
                        const action = ACTIONS[student.action];

                        return (
                            <TableRow key={student.id}>
                                <TableCell className="font-semibold">
                                    {student.name}
                                </TableCell>
                                <TableCell className="tabular-nums">
                                    {formatDate(student.born_on)}
                                </TableCell>
                                <TableCell>
                                    <StateBadge
                                        tone={action.tone}
                                        icon={action.icon}
                                    >
                                        {action.label}
                                    </StateBadge>
                                </TableCell>
                                <TableCell>
                                    {explain(student)}
                                    {student.match ? (
                                        <>
                                            {' '}
                                            <Link
                                                href={`/verwaltung/schullaufbahn/${student.match.id}`}
                                                className="underline underline-offset-4"
                                            >
                                                Schullaufbahn von{' '}
                                                {student.match.name}
                                            </Link>
                                        </>
                                    ) : null}
                                </TableCell>
                            </TableRow>
                        );
                    })}
                </ClassicTable>
            </PageSection>
            <AlertDialog
                open={asking}
                onOpenChange={setAsking}
                title="In die Schullaufbahn übernehmen?"
                description={`${lernende(ready)} aus «${round.name}» ${ready === 1 ? 'wird' : 'werden'} übernommen, Eintritt am ${formatDate(round.entry_on)}.${check.length > 0 ? ` Bei ${check.length} davon bitte zuerst prüfen, ob es dieselbe Person ist.` : ''}${conflicts > 0 ? ` Mit Konflikt und darum nicht übernommen: ${conflicts}.` : ''}`}
                confirmLabel="Übernehmen"
                onConfirm={() => {
                    setAsking(false);
                    if (!busy) {
                        setBusy(true);
                        router.post(
                            `/verwaltung/schullaufbahn/uebernahme/${round.id}`,
                            {},
                            { onFinish: () => setBusy(false) },
                        );
                    }
                }}
            />
        </AdminLayout>
    );
}
