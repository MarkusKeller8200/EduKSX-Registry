import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    EmptyState,
    Metric,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
    cn,
} from '@eduksx/ui';
import { MetricGroup, useStil } from '@eduksx/ui/experimental';
import {
    Check,
    CircleCheck,
    Clock,
    FileText,
    Layers,
    TriangleAlert,
} from '@eduksx/ui/lucide';
import { useState, type ReactNode } from 'react';
import EscolaLogin, {
    type EscolaSetup,
    type EscolaState,
} from '@/components/escola-login';
import {
    EscolaHero,
    EscolaNotices,
    EscolaProgress,
    EscolaSection,
    SpecialNeedsNotice,
    TransferBadge,
    type RoundProgress,
    type TransferState,
} from '@/components/escola-parts';
import { PageSection, TablePanel } from '@/components/page-layout';
import { TextLink } from '@/components/text-link';
import AdminLayout from '@/layouts/admin-layout';
import { learners } from '@/lib/learners';
import { formatDate, type SharedProps } from '@/types/shared';

type Student = {
    id: string;
    name: string;
    class_name: string;
    escola_student_id: number | null;
    documents: number;
    transferred: number;
    state: TransferState;
};

/** Einschulung mit Stand der Übertragung (Sammellauf, #116) */
type Round = {
    id: string;
    name: string;
    current: boolean;
    progress: RoundProgress;
    /** Lernende mit bestätigter Zuordnung */
    linked: number;
};

/** Datei eines Kindes «nicht eintretend», die noch in Escola liegt (#67, Auflage 193) */
type Removal = {
    id: string;
    student: string;
    class_name: string;
    label: string;
    escola_student_id: number;
    status_label: string;
    performed_at: string;
};

type Group = 'done' | 'open' | 'failed';

const groupOf = (state: TransferState): Group =>
    state === 'transferred' ? 'done' : state === 'failed' ? 'failed' : 'open';

const GROUPS: { id: Group; label: string; icon: ReactNode }[] = [
    {
        id: 'done',
        label: 'Übertragen',
        icon: <CircleCheck className="text-value-emerald-foreground" />,
    },
    {
        id: 'open',
        label: 'Ausstehend',
        icon: <Clock className="text-value-sky-foreground" />,
    },
    {
        id: 'failed',
        label: 'Fehlgeschlagen',
        icon: <TriangleAlert className="text-value-rose-foreground" />,
    },
];

/**
 * Escola › Übersicht (#17, #1001): Anmeldung, Stand je Einschulung und Lernende mit signierten Dokumenten. Übertragen nur
 * mit Recht `escola_transfers.write` und frischem zweitem Faktor.
 */
export default function EscolaIndex({
    escola,
    setup,
    students,
    removals,
    rounds,
}: {
    escola: EscolaState;
    setup: EscolaSetup;
    students: Student[];
    removals: Removal[];
    rounds: Round[];
}) {
    const { errors } = usePage<
        SharedProps & { errors: Record<string, string | undefined> }
    >().props;
    const classic = useStil() === 'klassisch';
    const [removing, setRemoving] = useState<Removal | null>(null);
    const [group, setGroup] = useState<Group | null>(null);
    const shown = students.filter(
        (s) => group === null || groupOf(s.state) === group,
    );

    return (
        <AdminLayout>
            <Head title="Escola-Dossier" />
            <EscolaHero
                eyebrow="Signierte Dokumente übertragen"
                title="Escola-Dossier"
            />
            <EscolaNotices setup={setup} />
            <div
                className={cn(
                    'grid gap-6',
                    !classic && 'items-start lg:grid-cols-2',
                )}
            >
                <EscolaLogin escola={escola} setup={setup} />
                <EscolaSection
                    icon={Layers}
                    tone="violet"
                    title="Sammellauf je Einschulung"
                >
                    {rounds.length === 0 ? (
                        <p>Noch keine Einschulung eröffnet.</p>
                    ) : (
                        <RoundCard round={rounds[0]} />
                    )}
                    {rounds.length > 1 ? (
                        <ul
                            aria-label="Weitere Einschulungen"
                            className="flex flex-col gap-1 border-t border-border pt-3"
                        >
                            {rounds.slice(1).map((round) => (
                                <li key={round.id}>
                                    <Link
                                        href={`/verwaltung/escola/einschulungen/${round.id}/sammellauf`}
                                        className="underline underline-offset-4"
                                    >
                                        {round.name}
                                    </Link>
                                    : {round.progress.label}
                                </li>
                            ))}
                        </ul>
                    ) : null}
                </EscolaSection>
            </div>
            {removals.length > 0 ? (
                <PageSection
                    id="removals-heading"
                    title="Escola-Entfernung offen"
                    description={
                        <p>
                            Diese Kinder treten nicht in die Sekundarschule ein,
                            oder die Eltern haben den weiteren Angaben nicht
                            zugestimmt. Diese Dokumente liegen noch im
                            Escola-Dossier und müssen dort entfernt werden. Nach
                            dem Entfernen wird die Escola-Anmeldung beendet; für
                            die nächste Datei bitte erneut anmelden.
                        </p>
                    }
                    panel={false}
                >
                    {errors.transfer ? (
                        <Alert variant="destructive" announce>
                            {errors.transfer}
                        </Alert>
                    ) : null}
                    <TablePanel>
                        <Table scrollLabel="Escola-Entfernung offen">
                            <TableCaption>Escola-Entfernung offen</TableCaption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Kind</TableHead>
                                    <TableHead>Klasse (Primar)</TableHead>
                                    <TableHead>Dokument</TableHead>
                                    <TableHead>Escola-ID</TableHead>
                                    <TableHead>Stand</TableHead>
                                    <TableHead>
                                        <span className="sr-only">Aktion</span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {removals.map((removal) => (
                                    <TableRow key={removal.id}>
                                        <TableCell>{removal.student}</TableCell>
                                        <TableCell>
                                            {removal.class_name}
                                        </TableCell>
                                        <TableCell>{removal.label}</TableCell>
                                        <TableCell>
                                            {removal.escola_student_id}
                                        </TableCell>
                                        <TableCell>
                                            {removal.status_label} am{' '}
                                            {formatDate(removal.performed_at)}
                                        </TableCell>
                                        <TableCell>
                                            <Button
                                                variant="outline"
                                                aria-label={`${removal.label} von ${removal.student} in Escola entfernen`}
                                                onClick={() =>
                                                    setRemoving(removal)
                                                }
                                            >
                                                In Escola entfernen …
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </TablePanel>
                </PageSection>
            ) : null}
            <EscolaSection
                icon={FileText}
                tone="teal"
                title="Lernende mit signierten Dokumenten"
                action={<Badge variant="secondary">{students.length}</Badge>}
                panel={false}
            >
                {students.length === 0 ? (
                    <EmptyState
                        icon={<FileText />}
                        title="Noch keine signierten Dokumente abgelegt."
                        description="Sobald ein Dokument fertig unterschrieben ist, steht die Person hier."
                    />
                ) : (
                    <>
                        <MetricGroup label="Nach Stand filtern">
                            {GROUPS.map(({ id, label, icon }) => (
                                <Metric
                                    key={id}
                                    label={label}
                                    icon={icon}
                                    value={
                                        students.filter(
                                            (s) => groupOf(s.state) === id,
                                        ).length
                                    }
                                    pressed={group === id}
                                    onPressedChange={(on) =>
                                        setGroup(on ? id : null)
                                    }
                                />
                            ))}
                        </MetricGroup>
                        <p role="status" className="text-sm">
                            {shown.length === students.length
                                ? learners(students.length)
                                : `${shown.length} von ${students.length} Lernenden`}
                        </p>
                        <TablePanel>
                            <Table scrollLabel="Lernende mit signierten Dokumenten">
                                <TableCaption className="sr-only">
                                    Lernende mit signierten Dokumenten
                                </TableCaption>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Name</TableHead>
                                        <TableHead>Klasse (Primar)</TableHead>
                                        <TableHead>Escola-ID</TableHead>
                                        <TableHead numeric>Dokumente</TableHead>
                                        <TableHead numeric>
                                            Übertragen
                                        </TableHead>
                                        <TableHead>Stand</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {shown.length === 0 ? (
                                        <TableEmpty colSpan={6}>
                                            Niemand mit diesem Stand.
                                        </TableEmpty>
                                    ) : (
                                        shown.map((student) => (
                                            <TableRow key={student.id}>
                                                <TableCell className="font-medium">
                                                    <TextLink
                                                        href={`/verwaltung/escola/kinder/${student.id}`}
                                                    >
                                                        {student.name}
                                                    </TextLink>
                                                </TableCell>
                                                <TableCell>
                                                    {student.class_name}
                                                </TableCell>
                                                <TableCell>
                                                    {student.escola_student_id ??
                                                        'nicht zugeordnet'}
                                                </TableCell>
                                                <TableCell numeric>
                                                    {student.documents}
                                                </TableCell>
                                                <TableCell numeric>
                                                    {student.transferred}
                                                </TableCell>
                                                <TableCell>
                                                    <TransferBadge
                                                        state={student.state}
                                                    />
                                                </TableCell>
                                            </TableRow>
                                        ))
                                    )}
                                </TableBody>
                            </Table>
                        </TablePanel>
                    </>
                )}
            </EscolaSection>
            <SpecialNeedsNotice listed />
            <AlertDialog
                open={removing !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setRemoving(null);
                    }
                }}
                title="Datei in Escola entfernen?"
                description={
                    removing === null
                        ? 'Die Datei wird im Escola-Dossier gelöscht. Danach wird die Escola-Anmeldung beendet.'
                        : `${removing.label} von ${removing.student} wird im Escola-Dossier gelöscht. Danach wird die Escola-Anmeldung beendet.`
                }
                tone="destructive"
                confirmLabel="In Escola löschen"
                onConfirm={() =>
                    removing === null
                        ? undefined
                        : router.post(
                              `/verwaltung/escola/transfers/${removing.id}/rueckgaengig`,
                              { confirm: true },
                              { preserveScroll: true },
                          )
                }
            />
        </AdminLayout>
    );
}

/** Stand der laufenden Einschulung mit den drei Schritten der Übertragung */
function RoundCard({ round }: { round: Round }) {
    const { progress, linked } = round;
    const batch = `/verwaltung/escola/einschulungen/${round.id}/sammellauf`;
    const steps = [
        {
            href: `/verwaltung/escola/zuordnung?einschulung=${round.id}`,
            label: 'Zuordnung bestätigen',
            note: `${linked} von ${progress.total} bestätigt`,
            done: progress.total > 0 && linked >= progress.total,
        },
        {
            href: batch,
            label: 'Probelauf ausführen',
            note: `${progress.ready} bereit`,
            done: progress.complete,
        },
        {
            href: batch,
            label: 'Dokumente übertragen',
            note: `${progress.transferred} übertragen`,
            done: progress.complete,
        },
    ];

    return (
        <div className="flex flex-col gap-4">
            <TextLink href={batch}>{round.name}</TextLink>
            <EscolaProgress
                label="Übertragen"
                done={progress.transferred}
                total={progress.total}
            />
            <ol className="flex flex-col divide-y divide-border border-y border-border">
                {steps.map((step, index) => (
                    <li
                        key={step.label}
                        className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2"
                    >
                        <span
                            aria-hidden
                            className={cn(
                                'flex size-8 shrink-0 items-center justify-center rounded-full font-semibold',
                                step.done
                                    ? 'bg-value-emerald-soft text-value-emerald-foreground'
                                    : 'bg-value-sky-soft text-value-sky-foreground',
                            )}
                        >
                            {step.done ? (
                                <Check className="size-4" />
                            ) : (
                                index + 1
                            )}
                        </span>
                        <TextLink href={step.href}>{step.label}</TextLink>
                        <span className="ml-auto text-sm text-muted-foreground">
                            {step.done ? 'Erledigt, ' : ''}
                            {step.note}
                        </span>
                    </li>
                ))}
            </ol>
        </div>
    );
}
