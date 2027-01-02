import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Avatar,
    Badge,
    Button,
    DropdownMenu,
    NativeSelect,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
    ToggleGroup,
    buttonClasses,
} from '@eduksx/ui';
import { ButtonRow, TextButton, useStil } from '@eduksx/ui/experimental';
import {
    CalendarDays,
    Check,
    ChevronLeft,
    ChevronRight,
    Clock,
    Pencil,
    ShieldCheck,
    Upload,
    UserPlus,
    UserRound,
} from '@eduksx/ui/lucide';
import { useState } from 'react';
import { AssignStudentsSheet } from '@/components/assign-students-sheet';
import { AssignTeacherSheet } from '@/components/assign-teacher-sheet';
import { ClassAccessSheet, LinkStatus } from '@/components/class-access-sheet';
import { ClassDeadlineSheet } from '@/components/class-deadline-sheet';
import {
    ClassProgress,
    WORK_STATES,
    type WorkState,
    WorkStateBadge,
} from '@/components/class-state';
import { ClassicActions } from '@/components/classic-actions';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { TeacherCell } from '@/components/classes-classic';
import { PageSection } from '@/components/page-layout';
import { EmptyClassPicture } from '@/components/empty-class';
import { PictureHero } from '@/components/picture-hero';
import { RoundPicker } from '@/components/round-picker';
import { useOpened } from '@/hooks/use-opened';
import AdminLayout from '@/layouts/admin-layout';
import type {
    AccessClass,
    AccessRound,
    AccessTeacher,
} from '@/types/class-access';
import { formatDate, type SharedProps } from '@/types/shared';
import { BUTTON_COLUMNS } from '@/lib/button-columns';

type Student = {
    id: string;
    name: string;
    status: string;
    status_label: string;
    state: WorkState;
    paper_confirmed: boolean;
    /** massgebende Zuteilung mit Quelle, nur mit read_sensitive (#66) */
    placement: string | null;
    placement_recorded: boolean;
    /** je Dokument: Formular bzw. Zuteilungsentscheid 1, ggf. Zuteilungsentscheid 2 (#124), ggf. Rückseite */
    signatures: {
        label: string;
        status: string | null;
        status_label: string;
    }[];
};

type Sibling = {
    id: string;
    name: string;
    school: string;
    municipality: string;
};

const SIGNED = ['completed', 'stored'];
const ENDED = ['declined', 'expired', 'failed', 'withdrawn', 'superseded'];
const FILTERS = ['done', 'in_progress', 'open', 'overdue'] as const;

/** Haken für unterschrieben, Uhr für laufend; der Text daneben sagt dasselbe. */
function SignatureIcon({ status }: { status: string | null }) {
    return SIGNED.includes(status ?? '') ? (
        <Check
            className="mt-0.5 size-4 shrink-0 text-value-emerald-foreground"
            aria-hidden
        />
    ) : status !== null && !ENDED.includes(status) ? (
        <Clock
            className="mt-0.5 size-4 shrink-0 text-value-orange-foreground"
            aria-hidden
        />
    ) : null;
}

/** «Klasse wechseln» mit vorheriger und nächster Klasse, ohne Umweg über die Übersicht. */
function ClassSwitch({
    classes,
    current,
}: {
    classes: Sibling[];
    current: string;
}) {
    const index = classes.findIndex((c) => c.id === current);
    const classic = useStil() === 'klassisch';
    const visit = (id: string) => router.visit(`/verwaltung/klassen/${id}`);
    const step = (target: Sibling | undefined, label: string) => (
        <Button
            variant="outline"
            size={classic ? 'default' : 'icon'}
            disabled={target === undefined}
            aria-label={
                target
                    ? `${label} Klasse: ${target.name}, ${target.school}`
                    : `Keine ${label.toLowerCase()} Klasse`
            }
            onClick={() => (target ? visit(target.id) : undefined)}
        >
            {classic ? (
                `${label} Klasse`
            ) : label === 'Vorherige' ? (
                <ChevronLeft aria-hidden />
            ) : (
                <ChevronRight aria-hidden />
            )}
        </Button>
    );

    const menu = (
        <DropdownMenu
            label="Klasse wechseln"
            align="end"
            triggerClassName={buttonClasses({
                variant: 'outline',
                className: classic ? 'size-full' : undefined,
            })}
            trigger={<>Klasse wechseln</>}
            items={classes.map((c, i) => ({
                id: c.id,
                label: `${c.name}, ${c.school}${c.id === current ? ' (gewählt)' : ''}`,
                separatorBefore: i > 0 && classes[i - 1].school !== c.school,
                onSelect: () => visit(c.id),
            }))}
        />
    );

    return classic ? (
        <ButtonRow className="ml-auto max-sm:w-auto max-sm:flex-col sm:w-fit">
            {step(classes[index - 1], 'Vorherige')}
            {menu}
            {step(classes[index + 1], 'Nächste')}
        </ButtonRow>
    ) : (
        <div className="flex items-center gap-2">
            {step(classes[index - 1], 'Vorherige')}
            {menu}
            {step(classes[index + 1], 'Nächste')}
        </div>
    );
}

/**
 * V7 Stand einer Klasse (Story G1, #634): Fortschritt und Stand je Kind, ohne Inhalte. Spalte «Zuteilung» mit der
 * massgebenden Abteilung (#66) nur mit Recht «Zuteilung lesen», sonst nur ob sie erfasst ist. Eine leere Klasse führt zum
 * Import oder zu bereits erfassten Kindern.
 */
export default function ClassShow({
    class: klass,
    classes,
    round,
    rounds,
    teachers,
    teacher_names: teacherNames,
    students,
    with_placement: withPlacement,
    special_needs_page: specialNeedsPage,
    supplement_page: supplementPage,
}: {
    class: AccessClass & {
        municipality: string;
        due_on: string;
        assign_blocked: string | null;
    };
    classes: Sibling[];
    round: AccessRound;
    rounds: { id: string; school_year: string }[];
    /** Zugänge nur mit invitations.write, sonst null */
    teachers: AccessTeacher[] | null;
    teacher_names: string[];
    students: Student[];
    with_placement: boolean;
    /** Rückseite «Sonderpädagogische Massnahmen» (#124, M6, Entscheid B); ohne: keine Spalte «Rückseite auf Papier» */
    special_needs_page: boolean;
    /** Seite «Beilage ohne Konto» (#1044) */
    supplement_page: boolean;
}) {
    const { auth } = usePage<SharedProps>().props;
    const classic = useStil() === 'klassisch';
    const closed = round.status === 'closed';
    const canInvite = auth?.can['invitations.write'] === true && !closed;
    const canWrite = auth?.can['transition_rounds.write'] === true && !closed;
    const canImport = auth?.can['imports.write'] === true;
    const canAssignTeacher =
        canInvite && auth?.can['organizations.write'] === true;
    const [filter, setFilter] = useState('all');
    const access = useOpened<AccessTeacher>();
    const deadline = useOpened<true>();
    const assignTeacher = useOpened<true>();
    const assignStudents = useOpened<true>();

    const entering = students.filter((s) => s.state !== 'not_entering');
    const done = entering.filter((s) => s.state === 'done').length;
    const count = (state: WorkState) =>
        students.filter((s) => s.state === state).length;
    // nach dem Neuladen kann der gewählte Stand leer sein
    const selected = students.some((s) => s.state === filter) ? filter : 'all';
    const shown =
        selected === 'all'
            ? students
            : students.filter((s) => s.state === selected);
    const overall: WorkState =
        entering.length > 0 && done === entering.length
            ? 'done'
            : count('overdue') > 0
              ? 'overdue'
              : 'in_progress';
    const filterOptions = [
        {
            value: 'all',
            label: `Alle ${students.length}`,
        },
        ...FILTERS.filter((s) => count(s) > 0).map((s) => ({
            value: s,
            label: `${WORK_STATES[s].label} ${count(s)}`,
        })),
    ];
    const rows = shown.map((s) => (
        <TableRow key={s.id}>
            <TableCell>
                <span className="flex items-center gap-3">
                    {classic ? null : (
                        <span aria-hidden className="max-sm:hidden">
                            <Avatar
                                name={s.name.split(', ').reverse().join(' ')}
                            />
                        </span>
                    )}
                    <Link
                        href={`/verwaltung/kinder/${s.id}`}
                        className="underline underline-offset-4"
                    >
                        {s.name}
                    </Link>
                </span>
            </TableCell>
            <TableCell>
                <WorkStateBadge state={s.state} />
                {/* Ergebnis und Schulpflege liefert der Server nur mit dem Recht dafür */}
                {s.state === 'done' && s.status !== 'submitted' ? (
                    <span className="mt-1 block text-sm text-muted-foreground">
                        {s.status_label.replace('Abgeschlossen – ', '')}
                    </span>
                ) : null}
            </TableCell>
            <TableCell>
                {s.state === 'not_entering'
                    ? '–'
                    : withPlacement
                      ? (s.placement ?? '–')
                      : s.placement_recorded
                        ? 'Erfasst'
                        : 'Ausstehend'}
            </TableCell>
            <TableCell>
                {s.signatures.length === 0 ? (
                    '–'
                ) : (
                    <ul className="flex flex-col gap-1">
                        {s.signatures.map((sig) => (
                            <li
                                key={sig.label}
                                className="flex items-start gap-2"
                            >
                                <SignatureIcon status={sig.status} />
                                <span>
                                    {sig.label}: {sig.status_label}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </TableCell>
            {specialNeedsPage ? (
                <TableCell>{s.paper_confirmed ? 'bestätigt' : '–'}</TableCell>
            ) : null}
        </TableRow>
    ));
    const assignBlocked = klass.assign_blocked;
    const assignButton = (variant: 'outline' | 'ghost') => (
        <Button
            variant={variant}
            disabled={assignBlocked !== null}
            onClick={() => assignStudents.show(true)}
        >
            <UserPlus aria-hidden />
            {students.length === 0
                ? 'Bereits erfasste Kinder zuweisen'
                : 'Kinder zuweisen'}
        </Button>
    );

    const classicBody = (
        <>
            <ClassSwitch classes={classes} current={klass.id} />
            <PageSection
                number={1}
                title="Klassenlehrperson und Frist"
                panel={false}
            >
                <ClassicTable
                    title="Klassenlehrperson"
                    note={`${klass.deadline_extended_until ? 'Frist verlängert bis' : 'Frist ZE1'} ${formatDate(klass.due_on)}`}
                    actions={
                        canWrite ? (
                            <ButtonRow
                                stack={false}
                                className={BUTTON_COLUMNS[1]}
                            >
                                <Button
                                    variant="outline"
                                    onClick={() => deadline.show(true)}
                                >
                                    Frist ändern …
                                </Button>
                            </ButtonRow>
                        ) : null
                    }
                    empty=""
                    minWidth="min-w-[36rem]"
                    columns={[
                        { label: 'Klassenlehrperson und Zugang' },
                        { label: 'Aktion', width: ACTIONS_WIDTH[1] },
                    ]}
                >
                    {teacherNames.length === 0
                        ? [
                              <TableRow key="fehlt">
                                  <TableCell>Lehrperson fehlt</TableCell>
                                  <TableCell>
                                      <ClassicActions
                                          id="lehrperson"
                                          name={`Klasse ${klass.name}`}
                                          columns={1}
                                          items={
                                              canAssignTeacher
                                                  ? [
                                                        {
                                                            label: 'Lehrperson …',
                                                            blocked: null,
                                                            run: () =>
                                                                assignTeacher.show(
                                                                    true,
                                                                ),
                                                        },
                                                    ]
                                                  : []
                                          }
                                      />
                                  </TableCell>
                              </TableRow>,
                          ]
                        : teachers === null
                          ? teacherNames.map((name) => (
                                <TableRow key={name}>
                                    <TableCell className="font-medium">
                                        {name}
                                    </TableCell>
                                    <TableCell>–</TableCell>
                                </TableRow>
                            ))
                          : teachers.map((teacher) => (
                                <TableRow key={teacher.id}>
                                    <TableCell>
                                        <TeacherCell teacher={teacher} />
                                    </TableCell>
                                    <TableCell>
                                        <ClassicActions
                                            id={teacher.id}
                                            name={teacher.name}
                                            columns={1}
                                            items={
                                                canInvite
                                                    ? [
                                                          {
                                                              label: 'Zugang …',
                                                              blocked: null,
                                                              run: () =>
                                                                  access.show(
                                                                      teacher,
                                                                  ),
                                                          },
                                                      ]
                                                    : []
                                            }
                                        />
                                    </TableCell>
                                </TableRow>
                            ))}
                </ClassicTable>
            </PageSection>
            <PageSection
                number={2}
                title="Stand je Kind"
                panel={false}
                description={
                    <p>
                        {withPlacement
                            ? 'Bearbeitungsstand, Unterschriften und Zuteilung. Die Anzeige wird protokolliert.'
                            : 'Bearbeitungsstand, Unterschriften und ob die Zuteilung erfasst ist.'}
                    </p>
                }
            >
                {students.length > 0 ? (
                    <div className="sm:w-72">
                        <NativeSelect
                            aria-label="Nach Stand filtern"
                            value={selected}
                            onChange={(e) => setFilter(e.target.value)}
                        >
                            {filterOptions.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                ) : null}
                {canImport && assignBlocked && !closed ? (
                    <p className="text-sm text-muted-foreground">
                        {assignBlocked}
                    </p>
                ) : null}
                <ClassicTable
                    title={`Kinder der Klasse ${klass.name}`}
                    note={`${done} von ${entering.length} abgeschlossen`}
                    actions={
                        // abgeschlossen und leer: nichts zuzuweisen, wie in «Campus»
                        canImport && (students.length > 0 || !closed) ? (
                            <ButtonRow
                                stack={students.length === 0}
                                className={
                                    students.length > 0
                                        ? BUTTON_COLUMNS[1]
                                        : 'sm:w-fit'
                                }
                            >
                                {students.length === 0 && !closed ? (
                                    <Link
                                        href={`/verwaltung/einschulungen/${round.id}/import`}
                                        className={buttonClasses()}
                                    >
                                        Klassenliste importieren
                                    </Link>
                                ) : null}
                                {assignButton('outline')}
                            </ButtonRow>
                        ) : null
                    }
                    empty={
                        closed
                            ? 'Keine Kinder. Die Einschulung ist abgeschlossen.'
                            : 'Noch keine Kinder. Sie kommen mit der Klassenliste dazu.'
                    }
                    columns={[
                        { label: 'Kind' },
                        { label: 'Stand', width: 'w-44' },
                        { label: 'Zuteilung', width: 'w-40' },
                        { label: 'Unterschrift', width: 'w-[32%]' },
                        ...(specialNeedsPage
                            ? [
                                  {
                                      label: 'Beilage «Fördermassnahmen» auf Papier',
                                      width: 'w-44',
                                  },
                              ]
                            : []),
                    ]}
                >
                    {rows}
                </ClassicTable>
            </PageSection>
        </>
    );

    return (
        <AdminLayout>
            <Head title={`Klasse ${klass.name}`} />
            <PictureHero
                eyebrow={klass.school}
                badges={<Badge variant="outline">{klass.municipality}</Badge>}
                title={`Klasse ${klass.name}`}
                page="class"
                back={{
                    href: `/verwaltung/einschulungen/${round.id}/klassen`,
                    label: 'Klassen und Zugänge',
                }}
                tools={
                    <RoundPicker
                        rounds={rounds}
                        current={round.id}
                        href={(id) => `/verwaltung/einschulungen/${id}/klassen`}
                    />
                }
            />
            {supplementPage ? (
                <p>
                    <Link
                        href={`/verwaltung/klassen/${klass.id}/beilage`}
                        className="underline underline-offset-4"
                    >
                        Beilage «Fördermassnahmen» ohne Konto
                    </Link>
                </p>
            ) : null}
            {classic ? (
                classicBody
            ) : (
                <>
                    <section
                        aria-label="Klassenlehrperson und Frist"
                        className="flex flex-wrap items-center justify-between gap-x-8 gap-y-4 rounded-xl border border-border bg-card px-4 py-4 text-card-foreground shadow-card sm:px-6"
                    >
                        <div className="flex min-w-64 flex-1 flex-col gap-3">
                            {teacherNames.length === 0 ? (
                                <div className="flex flex-wrap items-center gap-3">
                                    <UserRound
                                        className="size-7 text-value-orange-foreground"
                                        aria-hidden
                                    />
                                    <span className="font-semibold">
                                        Lehrperson fehlt
                                    </span>
                                    {canAssignTeacher ? (
                                        <TextButton
                                            onClick={() =>
                                                assignTeacher.show(true)
                                            }
                                        >
                                            Lehrperson zuweisen
                                        </TextButton>
                                    ) : null}
                                </div>
                            ) : teachers === null ? (
                                teacherNames.map((name) => (
                                    <div
                                        key={name}
                                        className="flex items-center gap-3"
                                    >
                                        <span aria-hidden>
                                            <Avatar name={name} />
                                        </span>
                                        <span className="font-semibold wrap-anywhere">
                                            {name}
                                        </span>
                                    </div>
                                ))
                            ) : (
                                teachers.map((teacher) => (
                                    <div
                                        key={teacher.id}
                                        className="flex items-start gap-3"
                                    >
                                        <span aria-hidden>
                                            <Avatar name={teacher.name} />
                                        </span>
                                        <div className="flex min-w-0 flex-col gap-1">
                                            <p className="font-semibold wrap-anywhere">
                                                {teacher.name}
                                            </p>
                                            <p className="text-sm wrap-anywhere text-muted-foreground">
                                                {teacher.email}
                                            </p>
                                            <LinkStatus teacher={teacher} />
                                            {canInvite ? (
                                                <TextButton
                                                    className="w-fit"
                                                    aria-label={`Zugang verwalten, ${teacher.name}`}
                                                    onClick={() =>
                                                        access.show(teacher)
                                                    }
                                                >
                                                    Zugang verwalten
                                                </TextButton>
                                            ) : null}
                                        </div>
                                    </div>
                                ))
                            )}
                        </div>
                        <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
                            <span className="inline-flex items-center gap-2 font-medium">
                                <CalendarDays className="size-5" aria-hidden />
                                {klass.deadline_extended_until
                                    ? 'Frist verlängert bis'
                                    : 'Frist ZE1'}{' '}
                                {formatDate(klass.due_on)}
                            </span>
                            {canWrite ? (
                                <TextButton
                                    icon={<Pencil aria-hidden />}
                                    onClick={() => deadline.show(true)}
                                >
                                    Frist ändern
                                </TextButton>
                            ) : null}
                        </div>
                        <ClassSwitch classes={classes} current={klass.id} />
                    </section>
                    <section
                        aria-labelledby="stand-je-kind"
                        className="flex flex-col gap-5 rounded-xl border border-border bg-card px-4 py-5 text-card-foreground shadow-card sm:px-6"
                    >
                        <div className="flex flex-wrap items-start justify-between gap-4">
                            <div className="flex flex-col gap-1">
                                <h2
                                    id="stand-je-kind"
                                    className="font-title text-2xl font-bold"
                                >
                                    Stand je Kind
                                </h2>
                                <p className="flex items-start gap-2 text-sm text-muted-foreground">
                                    <ShieldCheck
                                        className="mt-0.5 size-4 shrink-0"
                                        aria-hidden
                                    />
                                    {withPlacement
                                        ? 'Bearbeitungsstand, Unterschriften und Zuteilung. Die Anzeige wird protokolliert.'
                                        : 'Bearbeitungsstand, Unterschriften und ob die Zuteilung erfasst ist.'}
                                </p>
                            </div>
                            {students.length > 0 && canImport
                                ? assignButton('outline')
                                : null}
                        </div>
                        {canImport && assignBlocked && !closed ? (
                            <p className="text-sm text-muted-foreground">
                                {assignBlocked}
                            </p>
                        ) : null}
                        {students.length === 0 ? (
                            <div className="flex flex-col items-center gap-4 border-t border-border py-8 text-center">
                                <EmptyClassPicture />
                                <h3 className="font-title text-2xl font-bold">
                                    Noch keine Kinder in der Klasse {klass.name}
                                </h3>
                                {canImport && !closed ? (
                                    <>
                                        <p className="text-muted-foreground">
                                            Importieren Sie eine Klassenliste
                                            oder weisen Sie bereits erfasste
                                            Kinder zu.
                                        </p>
                                        <Link
                                            href={`/verwaltung/einschulungen/${round.id}/import`}
                                            className={buttonClasses({
                                                size: 'lg',
                                            })}
                                        >
                                            <Upload aria-hidden />
                                            Klassenliste importieren
                                        </Link>
                                        {assignButton('ghost')}
                                    </>
                                ) : (
                                    <p className="text-muted-foreground">
                                        {closed
                                            ? 'Die Einschulung ist abgeschlossen.'
                                            : 'Kinder kommen mit der Klassenliste dazu.'}
                                    </p>
                                )}
                            </div>
                        ) : (
                            <>
                                <div className="max-w-xl">
                                    <ClassProgress
                                        done={done}
                                        total={entering.length}
                                        state={overall}
                                    />
                                </div>
                                <ToggleGroup
                                    label="Nach Stand filtern"
                                    value={selected}
                                    onChange={setFilter}
                                    options={filterOptions}
                                />
                                <Table scrollLabel="Kinder">
                                    <TableCaption className="sr-only">
                                        Stand je Kind
                                    </TableCaption>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Kind</TableHead>
                                            <TableHead>Stand</TableHead>
                                            <TableHead>Zuteilung</TableHead>
                                            <TableHead>Unterschrift</TableHead>
                                            {specialNeedsPage ? (
                                                <TableHead>
                                                    Beilage «Fördermassnahmen»
                                                    auf Papier
                                                </TableHead>
                                            ) : null}
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>{rows}</TableBody>
                                </Table>
                            </>
                        )}
                    </section>
                </>
            )}
            {access.value ? (
                <ClassAccessSheet
                    key={`zugang-${access.key}`}
                    round={round}
                    klass={klass}
                    teacher={access.value}
                    initialTab="link"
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
                    klass={klass}
                    open={deadline.open}
                    onClose={deadline.close}
                />
            ) : null}
            {assignTeacher.value ? (
                <AssignTeacherSheet
                    key={`lehrperson-${assignTeacher.key}`}
                    round={round}
                    klass={klass}
                    open={assignTeacher.open}
                    onClose={assignTeacher.close}
                />
            ) : null}
            {assignStudents.value ? (
                <AssignStudentsSheet
                    key={`kinder-${assignStudents.key}`}
                    klass={klass}
                    municipality={klass.municipality}
                    activeLink={
                        teachers === null
                            ? null
                            : teachers.some((t) =>
                                  ['sent', 'queued', 'failed'].includes(
                                      t.link?.state ?? 'none',
                                  ),
                              )
                    }
                    open={assignStudents.open}
                    onClose={assignStudents.close}
                />
            ) : null}
        </AdminLayout>
    );
}
