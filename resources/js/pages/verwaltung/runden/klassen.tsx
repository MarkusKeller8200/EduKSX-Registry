import { Head, Link, usePage } from '@inertiajs/react';
import {
    Alert,
    Avatar,
    Badge,
    Button,
    EmptyState,
    NativeSelect,
    SearchField,
    cn,
    todayIso,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import {
    CalendarDays,
    Clock,
    Pencil,
    School as SchoolIcon,
    Send,
    UserRound,
} from '@eduksx/ui/lucide';
import { useId, useState } from 'react';
import { AssignTeacherSheet } from '@/components/assign-teacher-sheet';
import {
    type AccessTab,
    ClassAccessSheet,
    LinkStatus,
    sendBlocked,
} from '@/components/class-access-sheet';
import { ClassDeadlineSheet } from '@/components/class-deadline-sheet';
import {
    ClassProgress,
    WORK_STATES,
    WorkStateBadge,
} from '@/components/class-state';
import {
    type ClassRowActions,
    ClassesTable,
    canRemind,
    remind,
} from '@/components/classes-classic';
import { PictureHero } from '@/components/picture-hero';
import { RoundPicker } from '@/components/round-picker';
import { TextButton } from '@/components/text-button';
import { useOpened } from '@/hooks/use-opened';
import AdminLayout from '@/layouts/admin-layout';
import { FOCUS_RING } from '@/lib/focus';
import { seasonImage } from '@/lib/season-image';
import type {
    AccessRound,
    AccessTeacher,
    ListedClass,
} from '@/types/class-access';
import { formatDate, type SharedProps } from '@/types/shared';

const STATE_FILTERS: {
    id: string;
    label: string;
    matches: (klass: ListedClass) => boolean;
}[] = [
    ...(['done', 'in_progress', 'open', 'overdue'] as const).map((state) => ({
        id: state,
        label: WORK_STATES[state].label,
        matches: (klass: ListedClass) => klass.state === state,
    })),
    {
        id: 'no_teacher',
        label: 'Lehrperson fehlt',
        matches: (klass) => klass.teachers.length === 0,
    },
    {
        id: 'no_link',
        label: 'Ohne gültigen Link',
        matches: (klass) =>
            klass.teachers.some(
                (t) => !['sent', 'queued'].includes(t.link?.state ?? 'none'),
            ),
    },
];

/** Klassen je Schulhaus, nach Schulgemeinde und Schulhaus sortiert. */
function bySchool(classes: ListedClass[]): ListedClass[][] {
    const groups = new Map<string, ListedClass[]>();
    for (const klass of classes) {
        groups.set(klass.school_id, [
            ...(groups.get(klass.school_id) ?? []),
            klass,
        ]);
    }
    const compare = new Intl.Collator('de', { numeric: true }).compare;

    return [...groups.values()]
        .map((group) => group.sort((a, b) => compare(a.name, b.name)))
        .sort(
            ([a], [b]) =>
                compare(a.municipality, b.municipality) ||
                compare(a.school, b.school),
        );
}

function ClassRow({
    klass,
    actions,
}: {
    klass: ListedClass;
    actions: ClassRowActions;
}) {
    return (
        <li className="grid gap-x-8 gap-y-5 py-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
            <div className="flex min-w-0 items-start gap-4">
                <Link
                    href={`/verwaltung/klassen/${klass.id}`}
                    className={cn(
                        'inline-flex min-h-14 min-w-14 shrink-0 items-center justify-center rounded-lg bg-secondary px-3 text-xl font-semibold wrap-anywhere text-secondary-foreground hover:underline max-sm:max-w-24',
                        FOCUS_RING,
                    )}
                >
                    <span className="sr-only">Klasse </span>
                    {klass.name}
                    <span className="sr-only"> öffnen</span>
                </Link>
                <div className="flex min-w-0 flex-1 flex-col gap-3">
                    <ClassProgress
                        done={klass.submitted}
                        total={klass.students}
                        state={klass.state}
                    />
                    <div className="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                        <WorkStateBadge state={klass.state} />
                        {klass.not_entering > 0 ? (
                            <span className="text-muted-foreground">
                                {klass.not_entering} nicht eintretend
                            </span>
                        ) : null}
                        <span className="inline-flex items-center gap-2">
                            <CalendarDays className="size-4" aria-hidden />
                            <span className="sr-only">Frist </span>
                            {formatDate(klass.due_on)}
                            {klass.deadline_extended_until
                                ? ' (verlängert)'
                                : ''}
                        </span>
                        {actions.canWrite ? (
                            <TextButton
                                icon={<Pencil aria-hidden />}
                                aria-label={`Frist ändern, Klasse ${klass.name}`}
                                onClick={() => actions.onDeadline(klass)}
                            >
                                Frist ändern
                            </TextButton>
                        ) : null}
                        {canRemind(klass, actions) ? (
                            <TextButton
                                aria-label={`Lehrpersonen der Klasse ${klass.name} erinnern`}
                                onClick={() => remind(klass)}
                            >
                                Erinnern
                            </TextButton>
                        ) : null}
                    </div>
                </div>
            </div>
            <div className="flex min-w-0 flex-col gap-4 lg:border-l lg:border-border lg:pl-8">
                {klass.teachers.length === 0 ? (
                    <div className="flex min-h-14 flex-wrap items-center gap-3">
                        <UserRound
                            className="size-7 text-value-orange-foreground"
                            aria-hidden
                        />
                        <span className="flex-1 font-semibold">
                            Lehrperson fehlt
                        </span>
                        {actions.canAssign ? (
                            <Button
                                variant="outline"
                                aria-label={`Lehrperson zuweisen, Klasse ${klass.name}`}
                                onClick={() => actions.onAssign(klass)}
                            >
                                Lehrperson zuweisen
                            </Button>
                        ) : null}
                    </div>
                ) : (
                    klass.teachers.map((teacher) => (
                        <div
                            key={teacher.id}
                            className="flex flex-wrap items-start gap-x-4 gap-y-3"
                        >
                            <span aria-hidden className="max-sm:hidden">
                                <Avatar name={teacher.name} />
                            </span>
                            <div className="flex min-w-48 flex-1 flex-col gap-1">
                                <p className="font-semibold wrap-anywhere">
                                    {teacher.name}
                                </p>
                                {teacher.email ? (
                                    <p className="text-sm wrap-anywhere text-muted-foreground">
                                        {teacher.email}
                                    </p>
                                ) : null}
                                <LinkStatus teacher={teacher} />
                            </div>
                            {actions.canInvite ? (
                                <div className="flex flex-col items-start gap-1 sm:items-center">
                                    {teacher.link === null ? (
                                        <Button
                                            aria-label={`Link senden an ${teacher.name}, Klasse ${klass.name}`}
                                            onClick={() =>
                                                actions.onAccess(
                                                    klass,
                                                    teacher,
                                                    'link',
                                                )
                                            }
                                        >
                                            <Send aria-hidden />
                                            Link senden
                                        </Button>
                                    ) : (
                                        <Button
                                            variant="outline"
                                            aria-label={`Zugang verwalten, ${teacher.name}, Klasse ${klass.name}`}
                                            onClick={() =>
                                                actions.onAccess(
                                                    klass,
                                                    teacher,
                                                    'link',
                                                )
                                            }
                                        >
                                            Zugang verwalten
                                        </Button>
                                    )}
                                    <TextButton
                                        aria-label={`Adresse ändern, ${teacher.name}`}
                                        onClick={() =>
                                            actions.onAccess(
                                                klass,
                                                teacher,
                                                'adresse',
                                            )
                                        }
                                    >
                                        Adresse ändern
                                    </TextButton>
                                </div>
                            ) : null}
                        </div>
                    ))
                )}
            </div>
        </li>
    );
}

function SchoolGroup({
    classes,
    actions,
}: {
    classes: ListedClass[];
    actions: ClassRowActions;
}) {
    const id = useId();
    const { school, municipality } = classes[0];

    return (
        <section
            aria-labelledby={id}
            className="rounded-xl border border-border bg-card px-4 text-card-foreground shadow-card sm:px-6"
        >
            <div className="flex items-center gap-4 border-b border-border py-4">
                <SchoolIcon
                    className="size-10 shrink-0 text-primary-mark"
                    strokeWidth={1.25}
                    aria-hidden
                />
                <div className="min-w-0">
                    <h2 id={id} className="text-xl font-semibold wrap-anywhere">
                        {school}
                    </h2>
                    <p className="text-sm wrap-anywhere text-muted-foreground">
                        {municipality}
                    </p>
                </div>
            </div>
            <ul className="divide-y divide-border">
                {classes.map((klass) => (
                    <ClassRow key={klass.id} klass={klass} actions={actions} />
                ))}
            </ul>
        </section>
    );
}

/**
 * V6 Klassen und Zugänge der Einschulung (Stories C1, C3, G1) als Übersicht je Schulhaus (#633): Fortschritt, Frist (H1),
 * Klassenlehrperson und Stand ihres Links. Bearbeitet wird am rechten Rand. Abgeschlossen: nur lesen (H2).
 */
export default function RoundClasses({
    round,
    rounds,
    classes,
}: {
    round: AccessRound;
    rounds: { id: string; school_year: string }[];
    classes: ListedClass[];
}) {
    const { auth, errors } = usePage<
        SharedProps & { errors: Record<string, string> }
    >().props;
    const classic = useStil() === 'klassisch';
    const closed = round.status === 'closed';
    const canInvite = auth?.can['invitations.write'] === true && !closed;
    const canWrite = auth?.can['transition_rounds.write'] === true && !closed;
    const [search, setSearch] = useState('');
    const [school, setSchool] = useState('');
    const [state, setState] = useState('');
    const access = useOpened<{
        klass: ListedClass;
        teacher: AccessTeacher;
        tab: AccessTab;
    }>();
    const deadline = useOpened<ListedClass>();
    const assign = useOpened<ListedClass>();

    const query = search.trim().toLocaleLowerCase('de');
    const filter = STATE_FILTERS.find((f) => f.id === state);
    const shown = classes.filter(
        (klass) =>
            (school === '' || klass.school_id === school) &&
            (filter === undefined || filter.matches(klass)) &&
            [
                klass.name,
                klass.school,
                klass.municipality,
                ...klass.teachers.map((t) => t.name),
            ].some((text) => text.toLocaleLowerCase('de').includes(query)),
    );
    const filtered = query !== '' || school !== '' || state !== '';
    const blocked = sendBlocked(round);
    const count = (n: number) => (n === 1 ? '1 Klasse' : `${n} Klassen`);

    const actions: ClassRowActions = {
        canInvite,
        canWrite,
        canAssign: canInvite && auth?.can['organizations.write'] === true,
        remindable: canInvite && round.accessible,
        onAccess: (klass, teacher, tab) => access.show({ klass, teacher, tab }),
        onDeadline: deadline.show,
        onAssign: assign.show,
    };

    return (
        <AdminLayout>
            <Head title="Klassen und Zugänge" />
            <PictureHero
                size="low"
                eyebrow={round.name}
                title="Klassen und LP-Zugänge"
                image={seasonImage(todayIso())}
                badges={
                    <>
                        <Badge variant="outline">{count(classes.length)}</Badge>
                        <Badge variant="outline">
                            <CalendarDays className="size-3.5" aria-hidden />
                            Frist ZE1 {formatDate(round.submission_due_on)}
                        </Badge>
                    </>
                }
                tools={
                    <RoundPicker
                        rounds={rounds}
                        current={round.id}
                        href={(id) => `/verwaltung/einschulungen/${id}/klassen`}
                    />
                }
            />
            {blocked ? (
                <Alert variant={round.held ? 'warning' : 'info'}>
                    {blocked}
                </Alert>
            ) : null}
            {errors.reminder ? (
                <Alert variant="destructive">{errors.reminder}</Alert>
            ) : null}
            {classes.length === 0 ? (
                <EmptyState
                    title="Noch keine Klassen"
                    description="Klassen entstehen mit einer Klassenliste oder von Hand auf der Seite der Schulgemeinde."
                />
            ) : (
                <>
                    <div
                        className={cn(
                            classic
                                ? 'grid gap-3 sm:grid-cols-3'
                                : 'flex flex-wrap items-center gap-3',
                        )}
                    >
                        <div
                            className={cn(
                                !classic && 'min-w-56 flex-1 sm:max-w-sm',
                            )}
                        >
                            <SearchField
                                aria-label="Klasse oder Lehrperson suchen"
                                placeholder="Klasse oder Lehrperson suchen"
                                value={search}
                                onValueChange={setSearch}
                            />
                        </div>
                        <NativeSelect
                            aria-label="Schulhaus"
                            className={
                                classic ? undefined : 'w-auto max-w-full'
                            }
                            value={school}
                            onChange={(e) => setSchool(e.target.value)}
                        >
                            <option value="">Alle Schulhäuser</option>
                            {bySchool(classes).map(([first]) => (
                                <option
                                    key={first.school_id}
                                    value={first.school_id}
                                >
                                    {first.school} ({first.municipality})
                                </option>
                            ))}
                        </NativeSelect>
                        <NativeSelect
                            aria-label="Stand"
                            className={
                                classic ? undefined : 'w-auto max-w-full'
                            }
                            value={state}
                            onChange={(e) => setState(e.target.value)}
                        >
                            <option value="">Jeder Stand</option>
                            {STATE_FILTERS.map((f) => (
                                <option key={f.id} value={f.id}>
                                    {f.label} (
                                    {classes.filter(f.matches).length})
                                </option>
                            ))}
                        </NativeSelect>
                        <p
                            role="status"
                            className="text-sm text-muted-foreground empty:hidden"
                        >
                            {filtered
                                ? `${shown.length} von ${count(classes.length)}`
                                : ''}
                        </p>
                    </div>
                    {classic ? (
                        <ClassesTable
                            classes={bySchool(shown).flat()}
                            note={
                                canWrite
                                    ? `Frist je Klasse verlängerbar bis ${formatDate(round.links_valid_until_on)}`
                                    : undefined
                            }
                            actions={actions}
                        />
                    ) : shown.length === 0 ? (
                        <EmptyState
                            title="Keine Klasse gefunden"
                            description="Zu dieser Suche und diesen Filtern gibt es keine Klasse."
                            action={
                                <Button
                                    variant="outline"
                                    onClick={() => {
                                        setSearch('');
                                        setSchool('');
                                        setState('');
                                    }}
                                >
                                    Suche und Filter zurücksetzen
                                </Button>
                            }
                        />
                    ) : (
                        bySchool(shown).map((group) => (
                            <SchoolGroup
                                key={group[0].school_id}
                                classes={group}
                                actions={actions}
                            />
                        ))
                    )}
                    {canWrite && !classic ? (
                        <p className="flex items-start gap-3 rounded-xl border border-border bg-muted px-4 py-3 text-sm">
                            <Clock
                                className="mt-0.5 size-4 shrink-0"
                                aria-hidden
                            />
                            Die Frist kann je Klasse bis{' '}
                            {formatDate(round.links_valid_until_on)} verlängert
                            werden.
                        </p>
                    ) : null}
                </>
            )}
            {access.value ? (
                <ClassAccessSheet
                    key={`zugang-${access.key}`}
                    round={round}
                    klass={access.value.klass}
                    teacher={access.value.teacher}
                    initialTab={access.value.tab}
                    // Adresse ändern nur mit transition_rounds.admin (#85, Auflage 137)
                    canChangeEmail={
                        auth?.can['transition_rounds.admin'] === true
                    }
                    open={access.open}
                    onClose={access.close}
                />
            ) : null}
            {deadline.value ? (
                <ClassDeadlineSheet
                    key={`frist-${deadline.key}`}
                    round={round}
                    klass={deadline.value}
                    open={deadline.open}
                    onClose={deadline.close}
                />
            ) : null}
            {assign.value ? (
                <AssignTeacherSheet
                    key={`lehrperson-${assign.key}`}
                    round={round}
                    klass={assign.value}
                    open={assign.open}
                    onClose={assign.close}
                />
            ) : null}
        </AdminLayout>
    );
}
