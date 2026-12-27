import { Head, Link, router } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    Field,
    NativeSelect,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
    buttonClasses,
} from '@eduksx/ui';
import { useState } from 'react';
import { PageBand, PageSection } from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate } from '@/types/shared';

type Step = {
    number: number;
    total: number;
    key: string;
    label: string;
    office: string;
    state: 'open' | 'running' | 'done' | 'planned';
    state_label: string;
    overdue: boolean;
    progress: string | null;
    deadline: string | null;
    link: { href: string; label: string } | null;
    note: string | null;
    current: boolean;
};

/**
 * Zuteilung › Übersicht (#192, Z1 aus #189): Stand der Zuteilungsschritte der laufenden Einschulung aus dem
 * Assistenten (#110). Nur Zahlen, keine Kindernamen; Zahlen zu ZE2 und Schulpflege nur mit
 * `placement_decisions.read_sensitive` (Auflagen 242, 600). Mehrere laufende Einschulungen: Auswahl, gilt für die
 * Sitzung und alle Einträge unter «Zuteilung».
 */
export default function AllocationOverview({
    round,
    rounds,
    steps,
    planned_talks: plannedTalks,
    signatures = null,
    can_remind: canRemind = false,
}: {
    round: {
        id: string;
        name: string;
        status: string;
        status_label: string;
    } | null;
    rounds: { id: string; name: string }[];
    steps: Step[];
    /** Gespräche planen (#198): nur die Anzahl geplanter Zuteilungsgespräche, ohne Namen und Termine */
    planned_talks: number | null;
    /** fehlende Unterschriften der Eltern je Klasse (#326): nur Zahlen */
    signatures?: {
        due_on: string | null;
        missing: number;
        classes: {
            id: string;
            name: string;
            school: string;
            /** alle Kinder der Klasse, auch ohne nötige Unterschrift */
            students: number;
            missing: number;
            total: number;
        }[];
    } | null;
    can_remind?: boolean;
}) {
    const [chosen, setChosen] = useState(round?.id ?? '');

    if (round === null) {
        return (
            <AdminLayout>
                <Head title="Zuteilung – Übersicht" />
                <PageBand title="Zuteilung" />
                <Alert variant="info">
                    Zurzeit läuft keine Einschulung.{' '}
                    <Link
                        href="/verwaltung/einschulungen"
                        className="underline underline-offset-4"
                    >
                        Zu Vorbereitung und Planung
                    </Link>
                </Alert>
            </AdminLayout>
        );
    }

    return (
        <AdminLayout>
            <Head title="Zuteilung – Übersicht" />
            <PageBand
                title={`Zuteilung ${round.name}`}
                badges={
                    <>
                        <Badge variant="outline">{round.status_label}</Badge>
                        {plannedTalks !== null ? (
                            <Badge variant="outline">
                                {plannedTalks === 1
                                    ? '1 Gespräch geplant'
                                    : `${plannedTalks} Gespräche geplant`}
                            </Badge>
                        ) : null}
                    </>
                }
                actions={
                    <Link
                        href={`/verwaltung/einschulungen/${round.id}/ablauf`}
                        className={buttonClasses({ variant: 'outline' })}
                    >
                        Ganzer Ablauf der Einschulung
                    </Link>
                }
            >
                Die Klassenlehrpersonen führen die Gespräche und füllen die
                Zuteilungsentscheide aus. Hier sehen Sie den Stand der
                Einschulung, nur als Zahlen.
            </PageBand>
            {rounds.length > 1 ? (
                <PageSection
                    title="Einschulung"
                    description="Gilt für alle Einträge unter «Zuteilung»."
                    columns={1}
                >
                    <form
                        className="flex max-w-md items-end gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.get('/verwaltung/zuteilung', {
                                einschulung: chosen,
                            });
                        }}
                    >
                        <Field label="Einschulung">
                            <NativeSelect
                                value={chosen}
                                onChange={(e) => setChosen(e.target.value)}
                            >
                                {rounds.map((r) => (
                                    <option key={r.id} value={r.id}>
                                        {r.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Button type="submit" variant="outline">
                            Wechseln
                        </Button>
                    </form>
                </PageSection>
            ) : null}
            <PageSection
                title="Schritte der Zuteilung"
                description={
                    <>
                        <p>
                            Stand, Zuständigkeit und Frist je Schritt. Der
                            aktuelle Schritt ist hervorgehoben.
                        </p>
                        {plannedTalks !== null ? (
                            <p>
                                {plannedTalks === 1
                                    ? '1 Gespräch geplant'
                                    : `${plannedTalks} Gespräche geplant`}{' '}
                                (Zuteilungsgespräche, geplant durch die
                                Klassenlehrpersonen).
                            </p>
                        ) : null}
                    </>
                }
                panel={false}
            >
                <ol
                    className="flex flex-col gap-4"
                    aria-label="Schritte der Zuteilung"
                >
                    {steps.map((step) => (
                        <li
                            key={step.key}
                            aria-current={step.current ? 'step' : undefined}
                            className={
                                step.current
                                    ? 'rounded-lg border-2 border-primary-mark bg-card p-4'
                                    : 'rounded-lg border border-border bg-card p-4'
                            }
                        >
                            <h2 className="text-lg font-semibold">
                                {step.label}
                                {step.current ? ' (aktuell)' : ''}
                            </h2>
                            <dl className="mt-2 grid grid-cols-1 gap-x-6 gap-y-1 text-sm sm:grid-cols-[max-content_1fr]">
                                <dt className="font-medium">Stand</dt>
                                <dd>
                                    {step.state_label}
                                    {step.overdue ? ', überfällig' : ''}
                                    {step.progress ? ` – ${step.progress}` : ''}
                                </dd>
                                <dt className="font-medium">Zuständig</dt>
                                <dd>{step.office}</dd>
                                <dt className="font-medium">Frist</dt>
                                <dd>
                                    {step.deadline
                                        ? formatDate(step.deadline)
                                        : 'keine'}
                                </dd>
                                {step.link ? (
                                    <>
                                        <dt className="font-medium">
                                            Funktion
                                        </dt>
                                        <dd>
                                            <Link
                                                href={step.link.href}
                                                className="inline-flex min-h-11 items-center underline underline-offset-4"
                                            >
                                                {step.link.label}
                                            </Link>
                                        </dd>
                                    </>
                                ) : null}
                            </dl>
                            {step.note ? (
                                <p className="mt-2 text-sm">{step.note}</p>
                            ) : null}
                        </li>
                    ))}
                </ol>
            </PageSection>
            {signatures !== null ? (
                <PageSection
                    id="signatures-heading"
                    title="Unterschriften der Eltern"
                    description={
                        signatures.due_on
                            ? `Frist: ${formatDate(signatures.due_on)}. Gezählt werden bestätigte Papierblätter (ohne Rückseite) und, wo eingeschaltet, Unterschriften vor Ort und digitale Unterschriften. Vor der Frist erhalten die Klassenlehrpersonen eine Erinnerung mit der Zahl der fehlenden Unterschriften.`
                            : 'Noch keine Frist «Unterschriften der Eltern bis» im Terminplan der Einschulung. Ohne Frist geht keine Erinnerung.'
                    }
                    columns={1}
                >
                    {signatures.classes.length === 0 ? (
                        <p className="text-sm">Noch keine Klassen.</p>
                    ) : (
                        <Table scrollLabel="Fehlende Unterschriften je Klasse">
                            <TableCaption className="sr-only">
                                Fehlende Unterschriften je Klasse
                            </TableCaption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Schulhaus</TableHead>
                                    <TableHead>Klasse</TableHead>
                                    <TableHead>Ohne Unterschrift</TableHead>
                                    <TableHead>Kinder</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {signatures.classes.map((c) => (
                                    <TableRow key={c.id}>
                                        <TableCell>{c.school}</TableCell>
                                        <TableCell>
                                            <Link
                                                href={`/verwaltung/klassen/${c.id}`}
                                                className="underline underline-offset-4"
                                            >
                                                {c.name}
                                            </Link>
                                        </TableCell>
                                        <TableCell>
                                            {c.total === 0 ? (
                                                c.students === 0 ? (
                                                    'Noch keine Kinder erfasst'
                                                ) : (
                                                    'keine nötig'
                                                )
                                            ) : c.missing > 0 ? (
                                                <strong>{c.missing}</strong>
                                            ) : (
                                                'alle unterschrieben'
                                            )}
                                        </TableCell>
                                        <TableCell>{c.total}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                    <Alert variant="info" title="Eltern unterschreiben nicht">
                        Sind die Eltern mit dem Zuteilungsentscheid 1 nicht mehr
                        einverstanden oder unterschreiben sie nicht, gilt das
                        Verfahren bei Uneinigkeit: Die Klassenlehrperson meldet
                        das Kind für ein Zweitgespräch, danach folgt der
                        Zuteilungsentscheid 2; ohne Einigung entscheidet die
                        Schulpflege. Bis zur Klärung der Rechtslage lässt die
                        Klassenlehrperson immer zusätzlich den Papierausdruck
                        unterschreiben.
                    </Alert>
                    {canRemind &&
                    signatures.due_on &&
                    signatures.missing > 0 ? (
                        <div>
                            <Button
                                variant="outline"
                                onClick={() =>
                                    router.post(
                                        `/verwaltung/einschulungen/${round.id}/erinnerungen-unterschriften`,
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Jetzt an fehlende Unterschriften erinnern
                            </Button>
                        </div>
                    ) : null}
                </PageSection>
            ) : null}
        </AdminLayout>
    );
}
