import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    Button,
    Field,
    NativeSelect,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { useState } from 'react';
import { ChoiceGroup } from '@/components/choice-group';
import {
    type Option,
    type Wish,
    WishDeleteDialog,
    WishDialog,
    WishOutcomeDialog,
    wishDetail,
} from '@/components/placement-wishes';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate, type SharedProps } from '@/types/shared';

type BoardCase = {
    id: string;
    name: string;
    class: string;
    status: string;
    status_label: string;
    referred_on: string | null;
    decided_on: string | null;
    notified_on: string | null;
    appeal_filed_on: string | null;
    appeal_decided_on: string | null;
    placement: string | null;
};

type WishRow = Wish & { student_id: string; student: string; class: string };

type Student = { id: string; name: string; class: string };

const FILTERS = [
    { value: 'open', label: 'Nur offene' },
    { value: 'all', label: 'Alle' },
];

/**
 * Rekurse und Zuteilungswünsche (#115, Schritt 10; Auswahl #204: Schulhaus, mit / nicht mit Kind, bei Lehrperson;
 * «nicht mit Kind» liefert der Server nur mit «Zuteilung lesen»): Abschnitt Schulpflege/Rekurs nur mit «Zuteilung lesen»
 * (board_cases vom Server, sonst null); Wünsche erfassen, ändern, löschen; Ergebnis und Grund nur mit «Zuteilung
 * lesen» (Auflage 266). Wie im Backend auch nach Abschluss der Einschulung bearbeitbar (Wünsche und Rekurse kommen bis
 * zur Klasseneinteilung); Kinder «nicht eintretend» erscheinen nicht (gleich wie die Kinderseite).
 */
export default function AppealsWishes({
    round,
    board_cases,
    wishes,
    open_count,
    students,
    kinds,
    houses,
    outcomes,
    content_hint,
}: {
    round: { id: string; name: string; status: string };
    board_cases: BoardCase[] | null;
    wishes: WishRow[];
    open_count: number;
    students: Student[];
    kinds: Option[];
    houses: Option[];
    outcomes: Option[];
    content_hint: string;
}) {
    const { auth, errors } = usePage<
        SharedProps & { errors: Record<string, string> }
    >().props;
    const sensitive = auth?.can['placement_decisions.read_sensitive'] === true;
    const [filter, setFilter] = useState('open');
    const [editing, setEditing] = useState<WishRow | null>(null);
    const [creating, setCreating] = useState(false);
    const [deciding, setDeciding] = useState<WishRow | null>(null);
    const [deleting, setDeleting] = useState<WishRow | null>(null);
    const pick = useForm({ student_id: '' });
    const [pickError, setPickError] = useState<string | null>(null);
    const shown =
        filter === 'open' ? wishes.filter((w) => w.outcome === 'open') : wishes;
    const columns = sensitive ? 7 : 6;
    /** Kinder zur Auswahl «mit / nicht mit», ohne das Kind selbst */
    const targetsFor = (studentId: string): Option[] =>
        students
            .filter((s) => s.id !== studentId)
            .map((s) => ({ value: s.id, label: `${s.name} (${s.class})` }));

    return (
        <AdminLayout>
            <Head title={`Rekurse und Wünsche – ${round.name}`} />
            <p className="text-sm">
                <Link
                    href={`/verwaltung/einschulungen/${round.id}`}
                    className="underline underline-offset-4"
                >
                    {round.name}
                </Link>
            </p>
            <h1 className="text-2xl font-semibold tracking-tight">
                Rekurse und Wünsche
            </h1>
            <p className="text-sm">
                Grundlage für die Klasseneinteilung: Fälle der Schulpflege und
                Rekurse sowie die Ein- und Umteilungswünsche der Eltern.
            </p>
            {errors.wish || errors.lock_version ? (
                <Alert variant="destructive" announce>
                    {errors.wish ?? errors.lock_version}
                </Alert>
            ) : null}

            {board_cases !== null ? (
                <section
                    className="flex flex-col gap-3"
                    aria-labelledby="board-heading"
                >
                    <h2 id="board-heading" className="text-lg font-semibold">
                        Schulpflege und Rekurs
                    </h2>
                    <Table scrollLabel="Schulpflege und Rekurs">
                        <TableCaption>
                            Kinder mit Entscheid der Schulpflege oder Rekurs
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Kind</TableHead>
                                <TableHead>Stand</TableHead>
                                <TableHead>Überwiesen</TableHead>
                                <TableHead>Entschieden</TableHead>
                                <TableHead>Eröffnet</TableHead>
                                <TableHead>Rekurs eingereicht</TableHead>
                                <TableHead>Rekurs entschieden</TableHead>
                                <TableHead>Massgebende Abteilung</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {board_cases.length === 0 ? (
                                <TableEmpty colSpan={8}>
                                    Kein Fall der Schulpflege.
                                </TableEmpty>
                            ) : (
                                board_cases.map((c) => (
                                    <TableRow key={c.id}>
                                        <TableCell>
                                            <Link
                                                href={`/verwaltung/kinder/${c.id}`}
                                                className="underline underline-offset-4"
                                            >
                                                {c.name}
                                            </Link>
                                            <span className="block text-xs text-muted-foreground">
                                                {c.class}
                                            </span>
                                        </TableCell>
                                        <TableCell>{c.status_label}</TableCell>
                                        <TableCell>
                                            {formatDate(c.referred_on)}
                                        </TableCell>
                                        <TableCell>
                                            {formatDate(c.decided_on)}
                                        </TableCell>
                                        <TableCell>
                                            {formatDate(c.notified_on)}
                                        </TableCell>
                                        <TableCell>
                                            {formatDate(c.appeal_filed_on)}
                                        </TableCell>
                                        <TableCell>
                                            {formatDate(c.appeal_decided_on)}
                                        </TableCell>
                                        <TableCell>
                                            {c.placement ?? '–'}
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </section>
            ) : null}

            <section
                className="flex flex-col gap-3"
                aria-labelledby="wishes-heading"
            >
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="wishes-heading" className="text-lg font-semibold">
                        {`Zuteilungswünsche (${open_count} offen)`}
                    </h2>
                    <Button
                        variant="outline"
                        onClick={() => {
                            pick.setData('student_id', '');
                            setPickError(null);
                            setCreating(true);
                        }}
                    >
                        Wunsch erfassen
                    </Button>
                </div>
                <ChoiceGroup
                    legend="Anzeigen"
                    name="wish-filter"
                    value={filter}
                    options={FILTERS}
                    onChange={setFilter}
                />
                <Table scrollLabel="Zuteilungswünsche">
                    <TableCaption>Zuteilungswünsche der Eltern</TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Kind</TableHead>
                            <TableHead>Art</TableHead>
                            <TableHead>Wunsch</TableHead>
                            <TableHead>Eingegangen</TableHead>
                            <TableHead>Ergebnis</TableHead>
                            {sensitive ? <TableHead>Grund</TableHead> : null}
                            <TableHead>Aktion</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {shown.length === 0 ? (
                            <TableEmpty colSpan={columns}>
                                {filter === 'open'
                                    ? 'Keine offenen Wünsche.'
                                    : 'Noch keine Wünsche erfasst.'}
                            </TableEmpty>
                        ) : (
                            shown.map((w) => (
                                <TableRow key={w.id}>
                                    <TableCell>
                                        <Link
                                            href={`/verwaltung/kinder/${w.student_id}`}
                                            className="underline underline-offset-4"
                                        >
                                            {w.student}
                                        </Link>
                                        <span className="block text-xs text-muted-foreground">
                                            {w.class}
                                        </span>
                                    </TableCell>
                                    <TableCell>{w.kind_label}</TableCell>
                                    <TableCell className="whitespace-pre-wrap">
                                        {wishDetail(w)}
                                        <span className="block text-xs text-muted-foreground">
                                            {`Erfasst von: ${w.source_label}`}
                                        </span>
                                    </TableCell>
                                    <TableCell>
                                        {formatDate(w.received_on)}
                                    </TableCell>
                                    <TableCell>{w.outcome_label}</TableCell>
                                    {sensitive ? (
                                        <TableCell className="whitespace-pre-wrap">
                                            {w.outcome_reason ?? '–'}
                                        </TableCell>
                                    ) : null}
                                    <TableCell>
                                        <div className="flex flex-wrap gap-2">
                                            {w.editable ? (
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    aria-label={`Wunsch «${w.kind_label}» für ${w.student} ändern`}
                                                    onClick={() =>
                                                        setEditing(w)
                                                    }
                                                >
                                                    Ändern
                                                </Button>
                                            ) : null}
                                            {sensitive ? (
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    aria-label={`Ergebnis für Wunsch «${w.kind_label}» von ${w.student} setzen`}
                                                    onClick={() =>
                                                        setDeciding(w)
                                                    }
                                                >
                                                    Ergebnis setzen
                                                </Button>
                                            ) : null}
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                aria-label={`Wunsch «${w.kind_label}» für ${w.student} löschen`}
                                                onClick={() => setDeleting(w)}
                                            >
                                                Löschen
                                            </Button>
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            </section>

            {creating ? (
                <WishDialog
                    title="Wunsch erfassen"
                    url={
                        pick.data.student_id
                            ? `/verwaltung/kinder/${pick.data.student_id}/wuensche`
                            : null
                    }
                    method="post"
                    wish={null}
                    kinds={kinds}
                    houses={houses}
                    students={targetsFor(pick.data.student_id)}
                    hint={content_hint}
                    onClose={() => setCreating(false)}
                    onMissingTarget={() =>
                        setPickError('Zuerst das Kind wählen.')
                    }
                >
                    <Field label="Kind" required error={pickError ?? undefined}>
                        <NativeSelect
                            placeholder="Bitte wählen"
                            value={pick.data.student_id}
                            onChange={(e) => {
                                pick.setData('student_id', e.target.value);
                                setPickError(null);
                            }}
                        >
                            {students.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {`${s.name} (${s.class})`}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                </WishDialog>
            ) : null}
            {editing ? (
                <WishDialog
                    title={`Wunsch ändern: ${editing.student}`}
                    url={`/verwaltung/wuensche/${editing.id}`}
                    method="put"
                    wish={editing}
                    kinds={kinds}
                    houses={houses}
                    students={targetsFor(editing.student_id)}
                    hint={content_hint}
                    onClose={() => setEditing(null)}
                />
            ) : null}
            {deciding ? (
                <WishOutcomeDialog
                    wish={deciding}
                    outcomes={outcomes}
                    onClose={() => setDeciding(null)}
                />
            ) : null}
            <WishDeleteDialog
                wish={deleting}
                childName={deleting?.student ?? ''}
                onClose={() => setDeleting(null)}
            />
        </AdminLayout>
    );
}
