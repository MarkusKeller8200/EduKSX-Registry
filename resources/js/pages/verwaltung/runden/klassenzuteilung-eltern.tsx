import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Field,
    Input,
    TableCell,
    TableRow,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { Send } from '@eduksx/ui/lucide';
import { useEffect, useRef, useState } from 'react';
import { assignmentPath } from '@/components/assignment-parts';
import { ButtonRow } from '@/components/button-row';
import { ClassChoice } from '@/components/class-choice';
import { ClassicTable } from '@/components/classic-table';
import { PageSection } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';
import { SaveButton } from '@/components/save-button';
import { TextLink } from '@/components/text-link';
import { useStoredValues } from '@/hooks/use-stored-values';
import AdminLayout from '@/layouts/admin-layout';
import { keepTyping } from '@/lib/after-save';
import { kinder, kindern } from '@/lib/kinder';
import { ensureStepUp } from '@/lib/step-up';
import { formatDate } from '@/types/shared';

type AnnouncementClass = {
    id: string;
    name: string;
    place: string;
    children: number;
    /** Personen, die eine Mail erhalten */
    mails: number;
    /** Kinder, deren Klasse noch nicht mitgeteilt wird */
    withheld: number;
    /** Kinder, bei denen jemand keinen Zugang hat */
    letters: number;
};

type Person = {
    id: string;
    name: string;
    state: 'none' | 'open' | 'again' | 'informed';
    label: string;
};

type Child = {
    id: string;
    name: string;
    class: string;
    place: string;
    /** warum die Eltern nur «Die Schule informiert Sie direkt» sehen */
    excluded: string | null;
    /** mindestens eine Person ohne Zugang */
    letter: boolean;
    persons: Person[];
};

type Selected = {
    id: string;
    /** Prüfwert der Anzeige: Der Versand verlangt denselben Stand */
    version: string;
    mails: number;
    children: Child[];
};

type Window = {
    from: string;
    until: string;
    /** Termin, der den Beginn hinausschiebt */
    delayed_by: string | null;
    state: 'planned' | 'open' | 'over';
};

type Props = {
    round: { id: string; name: string; completed: boolean };
    refusal: string | null;
    /** nicht für eine Schulleitung mit mehreren Schulhäusern (#439) */
    can_schedule: boolean;
    date: string | null;
    last_day: string;
    window: Window | null;
    /** Termin, wegen dem kein Fenster möglich ist */
    blocked_by: string | null;
    /** Termine der Eltern, die im Terminplan fehlen */
    missing_dates: string[];
    classes: AnnouncementClass[];
    selected: Selected | null;
    mail: { subject: string; body: string };
};

const TITLE = 'Klassenzuteilung im Elternzugang';
const ALL = 'alle';

const mails = (count: number) =>
    count === 1 ? '1 E-Mail offen' : `${count} E-Mails offen`;

const stateText = ({
    mails: open,
    letters,
    withheld,
}: Pick<AnnouncementClass, 'mails' | 'letters' | 'withheld'>) =>
    [
        mails(open),
        letters > 0 ? `${kinder(letters)} mit Brief` : null,
        withheld > 0 ? `${withheld} zurückgehalten` : null,
    ]
        .filter(Boolean)
        .join(', ');

const VARIANTS = {
    none: 'outline',
    open: 'warning',
    again: 'warning',
    informed: 'success',
} as const;

/**
 * Lernende einteilen › Klassenzuteilung im Elternzugang (#739): Termin festlegen, Eltern je Klasse per Mail benachrichtigen und sehen, wer
 * einen Brief braucht.
 */
export default function ClassAnnouncement({
    round,
    refusal,
    can_schedule: canSchedule,
    date,
    last_day: lastDay,
    window,
    blocked_by: blockedBy,
    missing_dates: missingDates,
    classes,
    selected,
    mail,
}: Props) {
    const classic = useStil() === 'klassisch';
    const base = `${assignmentPath(round.id)}/elternzugang`;
    const sum = (key: 'children' | 'mails' | 'letters' | 'withheld') =>
        classes.reduce((total, row) => total + row[key], 0);
    const rows = [
        ...(classes.length > 1
            ? [
                  {
                      id: ALL,
                      name: 'Alle Klassen',
                      place: '',
                      children: sum('children'),
                      state: stateText({
                          mails: sum('mails'),
                          letters: sum('letters'),
                          withheld: sum('withheld'),
                      }),
                  },
              ]
            : []),
        ...classes.map((row) => ({ ...row, state: stateText(row) })),
    ];

    return (
        <AdminLayout>
            <Head title={`${TITLE} – ${round.name}`} />
            <PictureHero
                eyebrow={round.name}
                title={TITLE}
                page="class_announcement"
                back={{
                    href: assignmentPath(round.id),
                    label: 'Lernende einteilen',
                }}
            />
            {refusal !== null ? (
                <Alert variant="info">{refusal}</Alert>
            ) : (
                <>
                    <PageSection
                        number={classic ? 1 : undefined}
                        title="Termin"
                        columns={1}
                        description={
                            <p>
                                Ab diesem Tag sehen die Eltern 14 Tage lang
                                Klasse, Schulhaus und Klassenlehrperson ihres
                                Kindes. Alles andere im Elternzugang ist dann
                                gesperrt.
                            </p>
                        }
                    >
                        {canSchedule ? (
                            <DateForm
                                action={base}
                                date={date}
                                lastDay={lastDay}
                                shown={window?.state === 'open'}
                            />
                        ) : (
                            <p>
                                Der Termin gilt für alle Schulhäuser. Ihn legt
                                nur die Administration fest.
                            </p>
                        )}
                        <WindowNote
                            date={date}
                            window={window}
                            completed={round.completed}
                            blockedBy={blockedBy}
                        />
                        {date !== null &&
                        window?.state !== 'over' &&
                        missingDates.length > 0 ? (
                            <Alert variant="warning">
                                {`Im Terminplan fehlt: ${missingDates.map((label) => `«${label}»`).join(', ')}. Bitte prüfen Sie, ob die Eltern den übrigen Elternzugang in dieser Zeit noch brauchen.`}
                            </Alert>
                        ) : null}
                    </PageSection>
                    {round.completed ? (
                        <PageSection
                            number={classic ? 2 : undefined}
                            title="Klasse wählen"
                            panel={false}
                            description={
                                <p>
                                    Die Registry sendet erst, wenn Sie es
                                    auslösen. Wer keinen Zugang hat, braucht
                                    einen Brief. Bitte prüfen Sie vorher, dass
                                    der Name der Klasse nicht ungewollt die
                                    Abteilung verrät.
                                </p>
                            }
                        >
                            <ClassChoice
                                classic={classic}
                                title="Sek-Klassen"
                                placeLabel="Schulhaus"
                                empty="Noch keine eingeteilten Kinder."
                                rows={rows}
                                selected={selected?.id ?? null}
                                href={(id) => `${base}?klasse=${id}`}
                            />
                        </PageSection>
                    ) : null}
                    {selected !== null ? (
                        <Persons
                            key={selected.id}
                            selected={selected}
                            title={
                                rows.find((row) => row.id === selected.id)
                                    ?.name ?? ''
                            }
                            action={base}
                            open={window?.state === 'open'}
                            mail={mail}
                            letters={`${assignmentPath(round.id)}/briefe`}
                            number={classic ? 3 : undefined}
                        />
                    ) : null}
                </>
            )}
        </AdminLayout>
    );
}

function DateForm({
    action,
    date,
    lastDay,
    shown,
}: {
    action: string;
    date: string | null;
    lastDay: string;
    /** Eltern sehen die Klasse gerade: vor dem Ändern nachfragen */
    shown: boolean;
}) {
    const stored = { date: date ?? '' };
    const form = useForm(stored);
    useStoredValues(form, stored);
    const [asking, setAsking] = useState(false);
    const save = () =>
        form.put(action, {
            preserveScroll: true,
            onSuccess: keepTyping(form, (props) => ({
                date: (props.date as string | null) ?? '',
            })),
        });

    return (
        <form
            noValidate
            className="flex flex-wrap items-end gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                if (shown) {
                    setAsking(true);
                } else {
                    save();
                }
            }}
        >
            <Field
                label="Im Elternzugang sichtbar ab"
                hint={`Spätestens ${formatDate(lastDay)}. Leer: Die Eltern sehen keine Klassen.`}
                error={form.errors.date}
            >
                <Input
                    type="date"
                    max={lastDay}
                    value={form.data.date}
                    onChange={(event) =>
                        form.setData('date', event.target.value)
                    }
                />
            </Field>
            <SaveButton changed={form.isDirty} loading={form.processing} />
            <AlertDialog
                open={asking}
                onOpenChange={setAsking}
                title="Termin während der Anzeige ändern?"
                description="Die Eltern sehen die Klasse jetzt. Mit dem neuen Termin beginnen die 14 Tage neu zu zählen: Die Klasse kann sofort verschwinden oder früher enden, als in den gesendeten E-Mails steht."
                confirmLabel="Ändern"
                onConfirm={() => {
                    setAsking(false);
                    save();
                }}
            />
        </form>
    );
}

function WindowNote({
    date,
    window,
    completed,
    blockedBy,
}: {
    date: string | null;
    window: Window | null;
    completed: boolean;
    blockedBy: string | null;
}) {
    if (date === null) {
        return null;
    }
    if (!completed) {
        return (
            <Alert variant="info">
                Die Einteilung ist noch nicht abgeschlossen. Vorher sehen die
                Eltern nichts, auch wenn der Termin vorbei ist.
            </Alert>
        );
    }
    if (window === null) {
        return (
            <Alert variant="warning">
                {blockedBy !== null
                    ? `Im Terminplan läuft «${blockedBy}» so lange, dass danach keine Zeit bleibt: Die Zugänge der Eltern enden vorher. Bitte Briefe drucken.`
                    : 'Mit diesem Termin bleibt keine Zeit: Die Zugänge der Eltern enden vorher. Bitte einen früheren Termin wählen oder Briefe drucken.'}
            </Alert>
        );
    }
    const span = `${formatDate(window.from)} bis ${formatDate(window.until)}`;
    const delay =
        window.delayed_by !== null
            ? ` Es beginnt später als eingetragen, weil im Terminplan «${window.delayed_by}» bis dahin läuft.`
            : '';

    return (
        <Alert variant={window.state === 'open' ? 'success' : 'info'}>
            {window.state === 'over'
                ? `Das Fenster ist vorbei (${span}). Die Eltern sehen die Klasse nicht mehr.`
                : `${window.state === 'open' ? 'Jetzt sichtbar' : 'Sichtbar'}: ${span}.${delay} Spätere Umteilungen sehen die Eltern in dieser Zeit sofort.`}
        </Alert>
    );
}

/** Kinder der gewählten Klasse mit ihren Erziehungsberechtigten, zuerst jene ohne Zugang, und der Versand. */
function Persons({
    selected,
    title,
    action,
    open,
    mail,
    letters,
    number,
}: {
    selected: Selected;
    title: string;
    action: string;
    /** im Fenster: nur dann lässt sich senden */
    open: boolean;
    mail: { subject: string; body: string };
    letters: string;
    number?: number;
}) {
    const [asking, setAsking] = useState(false);
    const [busy, setBusy] = useState(false);
    const error = usePage<{ errors: Record<string, string | undefined> }>()
        .props.errors.klasse;
    const heading = useRef<HTMLSpanElement>(null);
    // Nach der Wahl steht dieser Abschnitt unter der Liste: dorthin springen, auch für Bildschirmleser
    useEffect(() => {
        heading.current?.focus();
    }, []);
    const withheld = selected.children.filter((c) => c.excluded !== null);
    const letter = selected.children.filter((c) => c.letter);
    const ready = selected.children.filter(
        (c) => c.excluded === null && !c.letter,
    );
    const all = selected.id === ALL;
    const count =
        selected.mails === 1 ? '1 E-Mail' : `${selected.mails} E-Mails`;

    const send = () => {
        setAsking(false);
        setBusy(true);
        router.post(
            action,
            { klasse: selected.id, stand: selected.version },
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    };

    return (
        <PageSection
            number={number}
            title={
                <span
                    ref={heading}
                    tabIndex={-1}
                    className="scroll-mt-20 outline-none"
                >
                    {title}: prüfen und benachrichtigen
                </span>
            }
            panel={false}
        >
            {error ? (
                <Alert variant="destructive" announce>
                    {error}
                </Alert>
            ) : null}
            {withheld.length > 0 ? (
                <Alert
                    variant="warning"
                    title={`Bei ${kindern(withheld.length)} ist die Klasse zurückgehalten`}
                >
                    Zuerst das Verfahren oder die Einteilung klären. Bis dahin
                    sehen die Eltern nur «Die Schule informiert Sie direkt».
                </Alert>
            ) : null}
            {letter.length > 0 ? (
                <Alert
                    variant="warning"
                    title={`Bei ${kindern(letter.length)} braucht es einen Brief`}
                >
                    Mindestens eine Person hat keinen Zugang.{' '}
                    <TextLink href={letters}>
                        Briefe an die Eltern drucken
                    </TextLink>
                </Alert>
            ) : null}
            <div className="flex flex-col gap-2 rounded-lg border border-border bg-card p-4">
                <p className="font-semibold">{`E-Mail: ${mail.subject}`}</p>
                <p className="text-sm wrap-anywhere whitespace-pre-line">
                    {mail.body}
                </p>
            </div>
            <ButtonRow>
                <Button
                    disabled={!open || selected.mails === 0}
                    loading={busy}
                    aria-describedby="versand-stand"
                    onClick={() =>
                        void ensureStepUp().then((answer) => {
                            if (answer !== 'cancelled') {
                                setAsking(true);
                            }
                        })
                    }
                >
                    <Send className="size-4" aria-hidden />
                    {`Eltern benachrichtigen (${selected.mails})`}
                </Button>
            </ButtonRow>
            <p id="versand-stand" className="text-sm text-muted-foreground">
                {!open
                    ? 'Senden lässt sich nur, solange die Eltern die Klasse sehen.'
                    : selected.mails === 0
                      ? 'Alle Personen mit Zugang sind benachrichtigt.'
                      : 'Jede Person erhält einen neuen Link. Der bisherige gilt dann nicht mehr.'}
            </p>
            <AlertDialog
                open={asking}
                onOpenChange={setAsking}
                title={`${count} senden?`}
                description="Die E-Mails gehen sofort an die bestätigten Adressen und lassen sich nicht zurückholen."
                confirmLabel="Senden"
                onConfirm={send}
            />
            <ClassicTable
                title="Kinder und Eltern"
                note={`${ready.length} von ${selected.children.length} ganz erreichbar`}
                empty="In dieser Klasse ist kein Kind."
                minWidth="min-w-[48rem]"
                columns={[
                    { label: 'Kind', width: 'w-64' },
                    ...(all ? [{ label: 'Klasse', width: 'w-52' }] : []),
                    { label: 'Eltern' },
                ]}
            >
                {[...withheld, ...letter, ...ready].map((child) => (
                    <TableRow key={child.id}>
                        <TableCell className="font-medium">
                            <TextLink href={`/verwaltung/kinder/${child.id}`}>
                                {child.name}
                            </TextLink>
                        </TableCell>
                        {all ? (
                            <TableCell>
                                {[child.class, child.place]
                                    .filter(Boolean)
                                    .join(', ')}
                            </TableCell>
                        ) : null}
                        <TableCell>
                            {child.excluded !== null ? (
                                <span className="flex flex-col items-start gap-1">
                                    <Badge variant="warning">
                                        {child.excluded}
                                    </Badge>
                                    <span className="text-sm text-muted-foreground">
                                        Eltern sehen nur: «Die Schule informiert
                                        Sie direkt.»
                                    </span>
                                </span>
                            ) : child.persons.length === 0 ? (
                                <Badge variant="warning">
                                    keine Eltern erfasst
                                </Badge>
                            ) : (
                                <ul className="flex flex-col gap-1">
                                    {child.persons.map((person) => (
                                        <li
                                            key={person.id}
                                            className="flex flex-wrap items-center gap-2"
                                        >
                                            <span>{person.name}</span>
                                            <Badge
                                                variant={VARIANTS[person.state]}
                                            >
                                                {person.label}
                                            </Badge>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </TableCell>
                    </TableRow>
                ))}
            </ClassicTable>
        </PageSection>
    );
}
