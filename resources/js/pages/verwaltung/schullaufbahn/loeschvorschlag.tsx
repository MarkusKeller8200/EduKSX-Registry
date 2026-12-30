import { Head, Link, usePage } from '@inertiajs/react';
import {
    Alert,
    Button,
    Checkbox,
    cn,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { SelectionBar, useStil } from '@eduksx/ui/experimental';
import {
    ArrowLeftRight,
    CalendarDays,
    CircleCheck,
    Trash2,
    TriangleAlert,
} from '@eduksx/ui/lucide';
import { useState } from 'react';
import {
    CareerEmpty,
    CareerPanel,
    CareerRules,
} from '@/components/career-parts';
import { DeleteLearnerButton } from '@/components/delete-learner-button';
import { DeleteLearnersDialog } from '@/components/delete-learners-dialog';
import { PageSection, TablePanel } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate, type SharedProps } from '@/types/shared';

type LearnerRow = {
    id: string;
    name: string;
    exit_on: string;
    due_on: string;
};

type Props = {
    learners: LearnerRow[];
    /** zurückgestellt wegen Rekurs (nur Zahl, nur mit Einblick in die Zuteilung) */
    held: number | null;
    days: number;
    /** so viele Personen löscht eine Anfrage höchstens */
    max_selection: number;
};

/**
 * Löschvorschlag der Schullaufbahn (#256, #1006, Story 22-8, R9): ausgetretene Personen, deren Frist abgelaufen ist. Nur
 * Name, Austritt und «fällig seit». Löschen einzeln oder als Auswahl, mit zwei Bestätigungen und frischem zweitem Faktor.
 * Die Seite selbst und das Löschen verlangen das Recht `learners.delete`.
 */
export default function CareerDeletionProposal({
    learners,
    held,
    days,
    max_selection,
}: Props) {
    const errors = usePage<SharedProps & { errors: Record<string, string> }>()
        .props.errors;
    const classic = useStil() === 'klassisch';
    const [chosen, setChosen] = useState<string[]>([]);
    const [asking, setAsking] = useState(false);
    // nur, wer noch in der Liste steht
    const selection = learners.filter((l) => chosen.includes(l.id));
    const all = selection.length === learners.length;
    const tooMany = selection.length > max_selection;

    const heldText =
        held !== null && held > 0
            ? `Zurückgestellt wegen eines Rekurses zum Übertritt: ${held} ${held === 1 ? 'Person' : 'Personen'}.`
            : null;

    const list = (
        <>
            {selection.length > 0 ? (
                <div className="border-b border-border p-3">
                    <SelectionBar
                        count={selection.length}
                        onClear={() => setChosen([])}
                        sticky={false}
                    >
                        {tooMany ? (
                            <span className="text-sm">
                                Höchstens {max_selection} auf einmal
                            </span>
                        ) : null}
                        <Button
                            variant="destructive"
                            disabled={tooMany}
                            onClick={() => setAsking(true)}
                        >
                            Auswahl löschen …
                        </Button>
                    </SelectionBar>
                </div>
            ) : null}
            <Table
                scrollLabel="Zum Löschen vorgeschlagene Personen"
                className="[&_td:first-child]:pl-4 sm:[&_td:first-child]:pl-5 [&_td:last-child]:pr-4 [&_th:first-child]:pl-4 sm:[&_th:first-child]:pl-5 [&_th:last-child]:pr-4"
            >
                <TableCaption className={classic ? 'px-4 pt-3' : 'sr-only'}>
                    Zum Löschen vorgeschlagene Personen
                </TableCaption>
                <TableHeader
                    className={classic ? undefined : 'bg-value-sky-soft'}
                >
                    <TableRow>
                        {learners.length > 0 ? (
                            <TableHead className="w-12">
                                <Checkbox
                                    label={
                                        <span className="sr-only">
                                            Alle Personen auswählen
                                        </span>
                                    }
                                    checked={all}
                                    indeterminate={selection.length > 0 && !all}
                                    onChange={() =>
                                        setChosen(
                                            all
                                                ? []
                                                : learners.map((l) => l.id),
                                        )
                                    }
                                />
                            </TableHead>
                        ) : null}
                        <TableHead>Name</TableHead>
                        <TableHead>Austritt</TableHead>
                        <TableHead>Fällig seit</TableHead>
                        <TableHead className="w-44">
                            <span className="sr-only">Aktionen</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {learners.length === 0 ? (
                        <TableEmpty colSpan={4}>
                            <span className="inline-flex items-center gap-2">
                                <CircleCheck
                                    className="size-5 text-value-emerald-foreground"
                                    aria-hidden
                                />
                                Keine Person zum Löschen vorgeschlagen.
                            </span>
                        </TableEmpty>
                    ) : (
                        learners.map((learner) => (
                            <TableRow
                                key={learner.id}
                                selected={chosen.includes(learner.id)}
                            >
                                <TableCell>
                                    <Checkbox
                                        label={
                                            <span className="sr-only">
                                                {learner.name} auswählen
                                            </span>
                                        }
                                        checked={chosen.includes(learner.id)}
                                        onChange={(e) =>
                                            setChosen(
                                                e.target.checked
                                                    ? [...chosen, learner.id]
                                                    : chosen.filter(
                                                          (c) =>
                                                              c !== learner.id,
                                                      ),
                                            )
                                        }
                                    />
                                </TableCell>
                                <TableCell>
                                    <Link
                                        href={`/verwaltung/schullaufbahn/${learner.id}`}
                                        className={cn(
                                            'underline underline-offset-4',
                                            classic ? null : 'font-semibold',
                                        )}
                                    >
                                        {learner.name}
                                    </Link>
                                </TableCell>
                                <TableCell className="tabular-nums">
                                    {formatDate(learner.exit_on)}
                                </TableCell>
                                <TableCell className="tabular-nums">
                                    {formatDate(learner.due_on)}
                                </TableCell>
                                <TableCell>
                                    <DeleteLearnerButton
                                        learnerId={learner.id}
                                        name={learner.name}
                                    />
                                </TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>
        </>
    );

    return (
        <AdminLayout>
            <Head title="Löschvorschlag der Schullaufbahn" />
            <PictureHero
                title="Löschvorschlag der Schullaufbahn"
                page="career_deletion"
                back={{
                    href: '/verwaltung/schullaufbahn',
                    label: 'Zurück zur Schullaufbahn',
                }}
            />
            {(errors?.learner ?? errors?.learners) && !asking ? (
                <Alert variant="destructive" announce>
                    {errors.learner ?? errors.learners}
                </Alert>
            ) : null}
            {classic ? (
                <PageSection
                    title="Zum Löschen vorgeschlagen"
                    description={
                        <>
                            <p>
                                Ausgetretene Personen, bei denen das Schuljahr
                                nach dem Austritt seit {days} Tagen läuft.
                                Gelöscht werden die Person mit allen
                                Ereignissen, Klassenzuteilungen,
                                sonderpädagogischen Massnahmen und ihrer
                                Historie. Übertrittsdaten bleiben bis zu ihrer
                                eigenen Frist.
                            </p>
                            <p>
                                Vor dem Löschen prüfen, ob die Daten in die
                                Schulverwaltungsanwendung übernommen sind; dort
                                werden sie archiviert. Das Löschen lässt sich
                                nicht rückgängig machen.
                            </p>
                            {heldText ? <p>{heldText}</p> : null}
                        </>
                    }
                    panel={false}
                >
                    <TablePanel>{list}</TablePanel>
                </PageSection>
            ) : (
                <>
                    <CareerPanel
                        title="Zum Löschen vorgeschlagene Personen"
                        count={learners.length}
                        countLabel="Personen"
                    >
                        {learners.length === 0 ? (
                            <CareerEmpty
                                icon={CircleCheck}
                                tone="emerald"
                                title="Keine Person zum Löschen vorgeschlagen"
                                text="Aktuell ist keine Aktion erforderlich."
                            />
                        ) : (
                            list
                        )}
                        {heldText ? (
                            <p className="border-t border-border px-4 py-3 text-sm text-muted-foreground sm:px-5">
                                {heldText}
                            </p>
                        ) : null}
                    </CareerPanel>
                    <CareerPanel title="Wann und was wird gelöscht?">
                        <CareerRules
                            rules={[
                                {
                                    icon: CalendarDays,
                                    tone: 'sky',
                                    title: 'Frist',
                                    text: `${days} Tage nach Beginn des Schuljahrs, das auf den Austritt folgt.`,
                                },
                                {
                                    icon: Trash2,
                                    tone: 'rose',
                                    title: 'Löschumfang',
                                    text: 'Person, Ereignisse, Klassenzuteilungen, sonderpädagogische Massnahmen und Historie.',
                                },
                                {
                                    icon: ArrowLeftRight,
                                    tone: 'violet',
                                    title: 'Übertrittsdaten',
                                    text: 'Für diese Daten gilt eine eigene Löschfrist.',
                                },
                            ]}
                        />
                    </CareerPanel>
                    <section
                        aria-labelledby="archiv-hinweis"
                        className="flex gap-4 rounded-xl border border-value-orange-foreground/40 bg-value-orange-soft p-4 text-value-orange-foreground sm:p-5"
                    >
                        <TriangleAlert
                            className="size-7 shrink-0"
                            aria-hidden
                        />
                        <div>
                            <h2
                                id="archiv-hinweis"
                                className="text-lg font-semibold"
                            >
                                Vor dem Löschen prüfen
                            </h2>
                            <p>
                                Prüfen Sie, ob die Daten in der
                                Schulverwaltungsanwendung übernommen und
                                archiviert wurden. Die Löschung ist endgültig.
                            </p>
                        </div>
                    </section>
                </>
            )}
            {asking ? (
                <DeleteLearnersDialog
                    learners={selection}
                    onClose={() => setAsking(false)}
                    onDeleted={() => setChosen([])}
                />
            ) : null}
        </AdminLayout>
    );
}
