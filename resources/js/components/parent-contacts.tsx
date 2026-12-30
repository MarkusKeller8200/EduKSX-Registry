import {
    Badge,
    Button,
    Card,
    NativeSelect,
    Pagination,
    Progress,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import {
    Ban,
    Check,
    CircleSlash,
    Clock,
    FileText,
    Link as LinkIcon,
    Lock,
    Mail,
    MailQuestion,
    Printer,
    TriangleAlert,
    Users,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { Fragment, useId, useState } from 'react';
import type { ReactNode } from 'react';
import { ClassicActions } from '@/components/classic-actions';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { EmptyResult } from '@/components/empty-result';
import { PageSection, SectionNote } from '@/components/page-layout';
import { ActionMenu, menuItem } from '@/components/school-card';
import { StateBadge } from '@/components/state-badge';
import type { StateTone } from '@/components/state-badge';
import {
    REACH,
    accessSteps,
    contactActions,
    contactNote,
    reachCounts,
    reachOf,
} from '@/lib/parent-contacts';
import type { ContactAction, Reach } from '@/lib/parent-contacts';
import type { Guardian, ParentStudent } from '@/types/parent-info';
import { formatDate } from '@/types/shared';

/** Familien je Seite: eine übliche Klasse hat höchstens drei Seiten */
const PAGE_SIZE = 10;

const ICONS: Record<Reach, LucideIcon> = {
    open: MailQuestion,
    requested: Clock,
    confirmed: Check,
    no_email: FileText,
    no_delivery: Ban,
    excluded: CircleSlash,
};

const NO_CODE_NOTE =
    'Ohne bestätigte E-Mail-Adresse gibt es keinen Online-Zugang; der Brief enthält dann keinen Code.';

const INVITE_ALL_NOTE =
    '«Alle einladen …» unter «Einladungen» sendet den Link der ganzen Klasse auf einmal.';

export const personen = (count: number): string =>
    count === 1 ? '1 Person' : `${count} Personen`;

export const childName = (student: ParentStudent): string =>
    `${student.given_name} ${student.family_name}`;

type ContactsProps = {
    className: string;
    students: ParentStudent[];
    /** Personen, bei denen die Anfrage zur Bestätigung noch fehlt */
    confirmable: number;
    /** Briefe im Sammeldruck */
    letters: number;
    /** läuft gerade: ID der Person oder «class» */
    busy: string | null;
    onAction: (kind: ContactAction, guardian: Guardian) => void;
    onConfirmAll: () => void;
    onPrintAll: () => void;
};

/**
 * Register «Elternzugänge» (#682): wer ist erreichbar, wer fehlt noch. Die Personen stehen je Kind beisammen; je Person
 * steht nur der nächste Schritt als Knopf, alles Weitere im Menü.
 */
export function ParentContacts({
    classic,
    ...props
}: ContactsProps & { classic: boolean }) {
    const selectId = useId();
    const [filter, setFilter] = useState<Reach | ''>('');
    const [page, setPage] = useState(1);
    const guardians = props.students.flatMap((s) => s.guardians);
    const counts = reachCounts(guardians);
    const families = props.students
        .map((student) => ({
            student,
            guardians: student.guardians.filter(
                (g) => filter === '' || reachOf(g) === filter,
            ),
        }))
        .filter((family) => family.guardians.length > 0);
    const shown = families.reduce((sum, f) => sum + f.guardians.length, 0);
    const pageCount = Math.max(1, Math.ceil(families.length / PAGE_SIZE));
    // Nach einer Aktion kann die letzte Seite wegfallen
    const current = Math.min(page, pageCount);
    const view: View = {
        guardians,
        counts,
        families: families.slice(
            (current - 1) * PAGE_SIZE,
            current * PAGE_SIZE,
        ),
        note:
            filter === ''
                ? personen(guardians.length)
                : `${shown} von ${personen(guardians.length)}`,
        select: (
            <div className="flex items-center gap-2">
                <label htmlFor={selectId} className="text-sm font-semibold">
                    Zeigen
                </label>
                <NativeSelect
                    id={selectId}
                    value={filter}
                    onChange={(e) => {
                        setFilter(e.target.value as Reach | '');
                        setPage(1);
                    }}
                >
                    <option value="">Alle Personen</option>
                    {counts.map(({ reach, count }) => (
                        <option key={reach} value={reach}>
                            {capital(REACH[reach].label)} ({count})
                        </option>
                    ))}
                </NativeSelect>
            </div>
        ),
        pages: (
            <Pagination
                page={current}
                pageCount={pageCount}
                onPageChange={setPage}
                label="Seiten der Elternzugänge"
                className="justify-end"
            />
        ),
        empty:
            guardians.length === 0 ? (
                'Keine erziehungsberechtigten Personen erfasst.'
            ) : (
                <EmptyResult
                    text="Keine Person mit diesem Stand."
                    onReset={() => setFilter('')}
                />
            ),
    };

    return classic ? (
        <Classic {...props} view={view} />
    ) : (
        <Campus {...props} view={view} />
    );
}

type View = {
    guardians: Guardian[];
    counts: { reach: Reach; count: number }[];
    /** Kinder der aktuellen Seite mit den passenden Personen */
    families: { student: ParentStudent; guardians: Guardian[] }[];
    note: string;
    select: ReactNode;
    pages: ReactNode;
    empty: ReactNode;
};

type ViewProps = ContactsProps & { view: View };

function Campus({ view, ...props }: ViewProps) {
    const titleId = useId();

    return (
        <div className="flex flex-col gap-4">
            <Card className="flex flex-col gap-4 p-4 sm:p-5">
                <div className="flex flex-wrap items-center gap-x-4 gap-y-3">
                    <span className="inline-flex items-center gap-3 font-title text-xl font-bold">
                        <Users className="size-6" aria-hidden />
                        {personen(view.guardians.length)}
                    </span>
                    <ReachBadges counts={view.counts} />
                </div>
                <ReachProgress guardians={view.guardians} />
            </Card>
            <Steps guardians={view.guardians} />
            <Card
                role="region"
                aria-labelledby={titleId}
                className="flex min-w-0 flex-col gap-4 p-4 sm:p-6"
            >
                <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
                    <h2 id={titleId} className="font-title text-2xl font-bold">
                        Elternzugänge
                    </h2>
                    <ClassButtons {...props} />
                </div>
                <div className="flex flex-wrap items-center justify-between gap-2">
                    {view.select}
                    <span
                        role="status"
                        className="text-sm text-muted-foreground"
                    >
                        {view.note}
                    </span>
                </div>
                <div className="hidden rounded-lg border border-border lg:block">
                    <Table scrollLabel="Elternzugänge">
                        <TableCaption className="sr-only">
                            {`Elternzugänge der Klasse ${props.className}`}
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead scope="col">Kind</TableHead>
                                <TableHead scope="col">
                                    Erziehungsberechtigte Person
                                </TableHead>
                                <TableHead scope="col">Stand</TableHead>
                                <TableHead scope="col">Aktion</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {view.families.length === 0 ? (
                                <TableEmpty colSpan={4}>
                                    {view.empty}
                                </TableEmpty>
                            ) : (
                                view.families.map(({ student, guardians }) => (
                                    <Fragment key={student.id}>
                                        {guardians.map((g, index) => (
                                            <TableRow key={g.id}>
                                                {index === 0 ? (
                                                    <TableCell
                                                        rowSpan={
                                                            guardians.length
                                                        }
                                                        className="w-1/4 border-r border-border bg-muted/50 align-top"
                                                    >
                                                        <Child
                                                            student={student}
                                                        />
                                                    </TableCell>
                                                ) : null}
                                                <TableCell>
                                                    <Person guardian={g} />
                                                </TableCell>
                                                <TableCell>
                                                    <Stand guardian={g} />
                                                </TableCell>
                                                <TableCell>
                                                    <Actions
                                                        guardian={g}
                                                        {...props}
                                                    />
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </Fragment>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </div>
                {/* Handy und Tablet: je Kind ein Block, damit Stand und Aktion ohne Schieben sichtbar sind */}
                <div className="flex flex-col gap-4 lg:hidden">
                    {view.families.length === 0 ? view.empty : null}
                    {view.families.map(({ student, guardians }) => (
                        <section
                            key={student.id}
                            aria-label={`Eltern von ${childName(student)}`}
                            className="rounded-lg border border-border"
                        >
                            <div className="rounded-t-lg bg-muted/50 px-4 py-3">
                                <Child student={student} />
                            </div>
                            <ul className="divide-y divide-border">
                                {guardians.map((g) => (
                                    <li
                                        key={g.id}
                                        className="flex flex-col gap-3 border-t border-border px-4 py-3"
                                    >
                                        <Person guardian={g} />
                                        <Stand guardian={g} />
                                        <Actions guardian={g} {...props} />
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ))}
                </div>
                {view.pages}
                <SectionNote>{NO_CODE_NOTE}</SectionNote>
            </Card>
        </div>
    );
}

/** Stil «Klassisch»: nummerierter Abschnitt mit Tabelle, alle Aktionen als Knöpfe. */
function Classic({ view, ...props }: ViewProps) {
    const steps = accessSteps(view.guardians);

    return (
        <PageSection
            number={1}
            title="Zugänge der Eltern"
            panel={false}
            description={
                <>
                    <p>
                        Eltern erhalten einen Zugang ohne Konto: mit dem Link
                        aus der E-Mail und dem Code auf dem Brief, danach bei
                        jeder Anmeldung mit einem kurzen Code per E-Mail. Je
                        erziehungsberechtigte Person gibt es einen eigenen
                        Zugang.
                    </p>
                    <ol className="list-decimal pl-5">
                        <li>
                            Bestätigung der E-Mail-Adresse anfordern (
                            {steps.confirm} von {steps.total} erledigt).
                        </li>
                        <li>
                            Brief mit Code drucken und übergeben ({steps.letter}{' '}
                            von {steps.total} erledigt).
                        </li>
                        <li>
                            Zugang (Link) per E-Mail senden ({steps.link} von{' '}
                            {steps.total} erledigt). {INVITE_ALL_NOTE}
                        </li>
                    </ol>
                    <SectionNote>
                        {NO_CODE_NOTE} Mit «Kein Zugang …» schliessen Sie eine
                        Person aus, ohne einen Grund zu erfassen.
                    </SectionNote>
                </>
            }
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <ReachBadges counts={view.counts} />
                {view.select}
            </div>
            <ReachProgress guardians={view.guardians} />
            <ClassicTable
                title="Elternzugänge"
                note={<span role="status">{view.note}</span>}
                actions={<ClassButtons {...props} />}
                columns={[
                    { label: 'Kind', width: 'w-48' },
                    { label: 'Person' },
                    { label: 'Stand', width: 'w-60' },
                    { label: 'Aktionen', width: ACTIONS_WIDTH[2] },
                ]}
                empty={view.empty}
            >
                {view.families.flatMap(({ student, guardians }) =>
                    guardians.map((g, index) => (
                        <TableRow key={g.id} className="*:align-top">
                            {index === 0 ? (
                                <TableCell rowSpan={guardians.length}>
                                    <Child student={student} />
                                </TableCell>
                            ) : null}
                            {/* erste Zelle der Folgezeilen: Einzug nur für die Spalte «Kind» */}
                            <TableCell className={index > 0 ? 'pl-2!' : ''}>
                                <Person guardian={g} />
                            </TableCell>
                            <TableCell>
                                <Stand guardian={g} />
                            </TableCell>
                            <TableCell>
                                {g.no_access ? null : (
                                    <ClassicActions
                                        id={g.id}
                                        name={g.name}
                                        items={contactActions(g).map(
                                            (item) => ({
                                                label: item.short,
                                                blocked:
                                                    props.busy === g.id
                                                        ? ''
                                                        : null,
                                                run: () =>
                                                    props.onAction(
                                                        item.kind,
                                                        g,
                                                    ),
                                            }),
                                        )}
                                    />
                                )}
                                <ActionNote guardian={g} />
                            </TableCell>
                        </TableRow>
                    )),
                )}
            </ClassicTable>
            {view.pages}
        </PageSection>
    );
}

function ReachBadges({ counts }: Pick<View, 'counts'>) {
    return (
        <ul
            aria-label="Stand der E-Mail-Adressen"
            className="flex flex-wrap gap-2"
        >
            {counts.map(({ reach, count }) => {
                const Icon = ICONS[reach];

                return (
                    <li key={reach}>
                        <StateBadge tone={REACH[reach].tone} icon={<Icon />}>
                            <strong className="tabular-nums">{count}</strong>{' '}
                            {REACH[reach].label}
                        </StateBadge>
                    </li>
                );
            })}
        </ul>
    );
}

function ReachProgress({ guardians }: Pick<View, 'guardians'>) {
    const { confirm, total } = accessSteps(guardians);

    return total === 0 ? null : (
        <Progress
            label={`${confirm} von ${total} E-Mail-Adressen bestätigt`}
            value={confirm}
            max={total}
            showValue={false}
            tone={confirm === total ? 'success' : 'default'}
        />
    );
}

/** Der Weg zum Zugang in drei Schritten, mit dem Stand der Klasse */
function Steps({ guardians }: Pick<View, 'guardians'>) {
    const steps = accessSteps(guardians);
    const items = [
        { label: 'E-Mail bestätigen lassen', icon: Mail, done: steps.confirm },
        { label: 'Codebrief übergeben', icon: FileText, done: steps.letter },
        {
            label: 'Link senden',
            icon: LinkIcon,
            done: steps.link,
            note: INVITE_ALL_NOTE,
        },
    ];

    return (
        <Card className="p-4 sm:p-5">
            <ol className="grid gap-4 md:grid-cols-3">
                {items.map(({ label, icon: Icon, done, note }, index) => {
                    const complete = steps.total > 0 && done === steps.total;

                    return (
                        <li key={label} className="flex items-center gap-3">
                            <span
                                aria-hidden
                                className={
                                    complete
                                        ? 'flex size-9 shrink-0 items-center justify-center rounded-full bg-value-emerald-soft font-bold text-value-emerald-foreground'
                                        : 'flex size-9 shrink-0 items-center justify-center rounded-full bg-secondary font-bold text-secondary-foreground'
                                }
                            >
                                {complete ? (
                                    <Check className="size-5" />
                                ) : (
                                    index + 1
                                )}
                            </span>
                            <Icon className="size-5 shrink-0" aria-hidden />
                            <span className="flex min-w-0 flex-col">
                                <span className="font-semibold">{label}</span>
                                <span className="text-sm text-muted-foreground">
                                    {done} von {steps.total} erledigt
                                </span>
                                {note ? (
                                    <span className="text-sm">{note}</span>
                                ) : null}
                            </span>
                        </li>
                    );
                })}
            </ol>
        </Card>
    );
}

/** Sammelaktionen der Klasse; gesperrt mit Grund, wenn es nichts zu tun gibt */
function ClassButtons({
    confirmable,
    letters,
    busy,
    onConfirmAll,
    onPrintAll,
}: Omit<ViewProps, 'view'>) {
    return (
        <ButtonRow className="sm:w-fit">
            <Button
                variant={confirmable > 0 ? 'default' : 'outline'}
                disabled={confirmable === 0}
                title={
                    confirmable === 0
                        ? 'Alle vorhandenen E-Mail-Adressen sind angefragt oder bestätigt.'
                        : undefined
                }
                onClick={onConfirmAll}
            >
                <Mail aria-hidden />
                {confirmable === 0
                    ? 'Alle angefragt'
                    : `Alle anfragen (${confirmable}) …`}
            </Button>
            <ClassLettersButton
                letters={letters}
                loading={busy === 'class'}
                onClick={onPrintAll}
            />
        </ButtonRow>
    );
}

export function ClassLettersButton({
    letters,
    loading,
    primary = false,
    onClick,
}: {
    letters: number;
    loading: boolean;
    primary?: boolean;
    onClick: () => void;
}) {
    return (
        <Button
            variant={primary && letters > 0 ? 'default' : 'outline'}
            loading={loading}
            disabled={letters === 0}
            title={letters === 0 ? 'Es ist kein Brief zu drucken.' : undefined}
            onClick={onClick}
        >
            <Printer aria-hidden />
            Briefe der Klasse (PDF)
        </Button>
    );
}

function Child({ student }: { student: ParentStudent }) {
    const { reports, preinfo } = student;

    return (
        <span className="flex flex-col items-start gap-1">
            <span className="font-semibold">{childName(student)}</span>
            {/* Angaben (#225 E2): ohne Inhalt der Meldungen, die das Sekretariat prüft */}
            {reports.confirmed_on ? (
                <span className="text-xs">
                    {reports.partial
                        ? 'Angaben teilweise bestätigt am '
                        : 'Angaben bestätigt am '}
                    {formatDate(reports.confirmed_on)}
                </span>
            ) : null}
            {reports.open ? (
                <Badge variant="warning">
                    Korrektur offen beim Sekretariat
                </Badge>
            ) : null}
            {/* Vorinformation (#228 E5, Auflage 743): ohne Rechtswirkung, bei Widerspruch ohne zu sagen, wer was antwortete */}
            {preinfo === 'agreed' ? (
                <Badge variant="success">Vorinformation: einverstanden</Badge>
            ) : preinfo === 'discuss' ? (
                <Badge variant="warning">
                    Vorinformation: Gespräch verlangt
                </Badge>
            ) : null}
        </span>
    );
}

function Person({ guardian: g }: { guardian: Guardian }) {
    return (
        <span className="flex flex-col">
            <span className="font-semibold">{g.name}</span>
            {/* «keine Zustellung» steht schon beim Stand */}
            {g.no_delivery ? null : (
                <span className="text-sm wrap-anywhere text-muted-foreground">
                    {g.masked_email ?? 'keine E-Mail-Adresse'}
                </span>
            )}
        </span>
    );
}

const capital = (text: string): string =>
    text.charAt(0).toUpperCase() + text.slice(1);

/** Stand der Person: gesperrt und widerrufen gehen vor, sonst wie weit der Zugang ist */
function standOf(g: Guardian): {
    label: string;
    tone: StateTone;
    icon: LucideIcon;
} {
    if (g.no_access) {
        return { label: 'Kein Elternzugang', tone: 'gray', icon: CircleSlash };
    }
    if (g.locked) {
        return { label: 'Gesperrt', tone: 'red', icon: Lock };
    }
    if (g.state === 'revoked') {
        return { label: 'Widerrufen', tone: 'gray', icon: Ban };
    }
    if (g.state === 'blocked') {
        return {
            label: 'Ohne Brief nicht möglich',
            tone: 'yellow',
            icon: TriangleAlert,
        };
    }
    const reach = reachOf(g);

    return {
        label: capital(reach === 'confirmed' ? g.label : REACH[reach].label),
        tone: REACH[reach].tone,
        icon: ICONS[reach],
    };
}

function Stand({ guardian: g }: { guardian: Guardian }) {
    const { label, tone, icon: Icon } = standOf(g);
    const details = [
        g.link_valid_until
            ? `Link gültig bis ${formatDate(g.link_valid_until)}`
            : null,
        g.code_issued_on
            ? `Brief vom ${formatDate(g.code_issued_on)}${g.code_by_office ? ', von der Schulverwaltung gedruckt, frühere Briefe gelten nicht mehr' : ''}`
            : null,
        g.last_used_on
            ? `zuletzt angemeldet ${formatDate(g.last_used_on)}`
            : null,
    ].filter((detail) => detail !== null);

    return (
        <span className="flex flex-col items-start gap-1">
            <StateBadge tone={tone} icon={<Icon />}>
                {label}
            </StateBadge>
            {details.length > 0 ? (
                <span className="text-xs text-muted-foreground">
                    {details.join(', ')}
                </span>
            ) : null}
        </span>
    );
}

function ActionNote({ guardian }: { guardian: Guardian }) {
    const note = contactNote(guardian);

    return note === null ? null : (
        <p className="text-sm text-muted-foreground">{note}</p>
    );
}

/** Nächster Schritt als Knopf, alles Weitere im Menü */
function Actions({
    guardian: g,
    busy,
    onAction,
}: Pick<ContactsProps, 'busy' | 'onAction'> & { guardian: Guardian }) {
    const items = contactActions(g);
    const next = items.find((item) => item.primary);
    const more = items.filter((item) => !item.primary);

    return (
        <div className="flex items-center justify-between gap-3">
            {next ? (
                <div className="flex flex-col gap-1">
                    <Button
                        variant="outline"
                        className="w-56 max-w-full"
                        loading={busy === g.id}
                        aria-label={`${next.label}, ${g.name}`}
                        onClick={() => onAction(next.kind, g)}
                    >
                        {next.label}
                    </Button>
                    <ActionNote guardian={g} />
                </div>
            ) : (
                <span className="text-sm text-muted-foreground">
                    {contactNote(g) ??
                        (g.state === 'ready' ? 'Nichts zu tun' : '')}
                </span>
            )}
            {more.length > 0 ? (
                <ActionMenu
                    label={`Weitere Aktionen für ${g.name}`}
                    items={more.map((item) =>
                        menuItem(
                            item.kind,
                            item.label,
                            null,
                            () => onAction(item.kind, g),
                            item.destructive,
                        ),
                    )}
                />
            ) : null}
        </div>
    );
}
