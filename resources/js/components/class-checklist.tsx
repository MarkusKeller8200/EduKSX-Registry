import { DOCUMENT_PATH } from '@/lib/document-path';
import { Link } from '@inertiajs/react';
import { NativeSelect, TableCell, TableRow, cn } from '@eduksx/ui';
import { MessageCircle } from '@eduksx/ui/lucide';
import { useEffect, useId, useState } from 'react';
import { ClassicTable } from '@/components/classic-table';
import { EmptyResult } from '@/components/empty-result';
import { StateBadge } from '@/components/state-badge';
import { DoneMark } from '@/components/step-status';
import { TextLink } from '@/components/text-link';
import { FOCUS_RING } from '@/lib/focus';
import { kinder } from '@/lib/kinder';
import type {
    ChecklistKey,
    CockpitPage,
    CockpitStudent,
} from '@/types/cockpit';
import { formatDate } from '@/types/shared';

const FILTER_PREFIX = '#filter=';
const LIST_ID = 'kinder-der-klasse';

/** «Mit den Eltern geprüft» ist freiwillig: Ist das Formular erledigt, fehlt nichts mehr (#723). */
const dataOpen = (s: CockpitStudent): boolean =>
    s.data_checked === false && s.checklist?.form !== true;

const FILTERS = {
    alle: { label: 'Alle Kinder', test: () => true },
    daten: {
        label: 'Daten noch nicht geprüft',
        test: dataOpen,
    },
    gespraech: {
        label: 'Gespräch offen',
        test: (s) => s.checklist?.conversation === false,
    },
    formular: {
        label: 'Formular offen',
        test: (s) => s.checklist?.form === false,
    },
    unterschrift: {
        label: 'Unterschrift offen',
        test: (s) => s.signature_needed && s.checklist?.signature === false,
    },
    abschluss: {
        label: 'Abschluss offen',
        test: (s) => s.checklist?.submitted === false,
    },
    rueckfrage: {
        label: 'Rückfrage der Verwaltung',
        test: (s) => s.checklist?.query === true,
    },
    eintretend: {
        label: 'Mit Eintritt in die Sekundarschule',
        test: (s) => s.checklist !== null,
    },
    ohne_eintritt: {
        label: 'Ohne Eintritt in die Sekundarschule',
        test: (s) => s.checklist === null,
    },
    rueckmeldung: {
        label: 'Neue Elternrückmeldung',
        test: (s) => s.preinfo_given === true,
    },
} satisfies Record<
    string,
    { label: string; test: (student: CockpitStudent) => boolean }
>;

type Filter = keyof typeof FILTERS;

function filterFromHash(): Filter {
    const hash = typeof window === 'undefined' ? '' : window.location.hash;
    const id = hash.startsWith(FILTER_PREFIX)
        ? hash.slice(FILTER_PREFIX.length)
        : '';

    return Object.hasOwn(FILTERS, id) ? (id as Filter) : 'alle';
}

/** Filter aus der Adresse: Kennzahlen und Aufgaben führen mit `#filter=…` zu den offenen Kindern. */
function useHashFilter(): [Filter, (filter: Filter) => void] {
    const [filter, setFilter] = useState(filterFromHash);

    useEffect(() => {
        const update = (): void => {
            if (window.location.hash.startsWith(FILTER_PREFIX)) {
                setFilter(filterFromHash());
                const list = document.getElementById(LIST_ID);
                list?.scrollIntoView({ block: 'start' });
                list?.focus({ preventScroll: true });
            }
        };
        // derselbe Link nochmals: die Adresse ändert sich nicht, trotzdem filtern und zur Liste springen
        const onClick = (event: MouseEvent): void => {
            const link = (event.target as Element | null)?.closest('a');
            if (
                link?.getAttribute('href') === window.location.hash &&
                link.hash.startsWith(FILTER_PREFIX)
            ) {
                update();
            }
        };
        update();
        window.addEventListener('hashchange', update);
        document.addEventListener('click', onClick);

        return () => {
            window.removeEventListener('hashchange', update);
            document.removeEventListener('click', onClick);
        };
    }, []);

    return [
        filter,
        (next) => {
            setFilter(next);
            window.history.replaceState(
                window.history.state,
                '',
                next === 'alle'
                    ? window.location.pathname
                    : FILTER_PREFIX + next,
            );
        },
    ];
}

const childUrl = (student: CockpitStudent, step: string): string =>
    `/uebertritt/kinder/${student.id}#schritt=${step}`;

/** Schritt im Formular, in dem der Punkt erledigt wird. Der Abschluss zeigt auch, was im Formular noch fehlt. */
const stepOf = (key: ChecklistKey, student: CockpitStudent): string => {
    if (key === 'conversation') {
        return DOCUMENT_PATH.ze1;
    }

    return key === 'form' && dataOpen(student) ? 'daten' : 'abschluss';
};

/** Checkliste der Klasse: je Kind vier Punkte, jeder führt zum passenden Schritt. */
export function ClassChecklist({
    students,
    items,
    parentPreinfo,
    classic,
}: {
    students: CockpitStudent[];
    items: CockpitPage['checklist_items'];
    parentPreinfo: boolean;
    classic: boolean;
}) {
    const selectId = useId();
    const [filter, setFilter] = useHashFilter();
    const keys = Object.keys(items) as ChecklistKey[];
    const shown = students.filter(FILTERS[filter].test);
    const title = 'Kinder der Klasse';
    const note =
        filter === 'alle'
            ? kinder(students.length)
            : `${shown.length} von ${kinder(students.length)}`;
    const select = (id: string) => (
        <div className="flex items-center gap-2">
            <label htmlFor={id} className="text-sm font-semibold">
                Zeigen
            </label>
            <NativeSelect
                id={id}
                value={filter}
                onChange={(e) => setFilter(e.target.value as Filter)}
            >
                {(Object.keys(FILTERS) as Filter[])
                    .filter((id) => id !== 'rueckmeldung' || parentPreinfo)
                    .map((key) => (
                        <option key={key} value={key}>
                            {FILTERS[key].label}
                        </option>
                    ))}
            </NativeSelect>
        </div>
    );
    const empty = (
        <EmptyResult
            text="Kein Kind mit diesem Stand."
            onReset={() => setFilter('alle')}
        />
    );

    return (
        <section
            id={LIST_ID}
            tabIndex={-1}
            aria-label={title}
            className="flex scroll-mt-20 flex-col gap-3 outline-none"
        >
            <div className="hidden md:block">
                <ClassicTable
                    title={title}
                    note={note}
                    minWidth="min-w-[44rem]"
                    actions={select(`${selectId}-tabelle`)}
                    columns={[
                        { label: 'Kind' },
                        ...keys.map((key) => ({
                            label: items[key],
                            width: 'w-[7.5rem]',
                        })),
                        ...(parentPreinfo
                            ? [{ label: 'Elternrückmeldung', width: 'w-44' }]
                            : []),
                    ]}
                    empty={empty}
                >
                    {shown.map((student) => (
                        <TableRow key={student.id}>
                            <TableCell>
                                <Name student={student} />
                            </TableCell>
                            {keys.map((key) => (
                                <TableCell key={key}>
                                    <Point
                                        student={student}
                                        point={key}
                                        label={items[key]}
                                        text={classic}
                                    />
                                </TableCell>
                            ))}
                            {parentPreinfo ? (
                                <TableCell>
                                    <Preinfo student={student} />
                                </TableCell>
                            ) : null}
                        </TableRow>
                    ))}
                </ClassicTable>
            </div>
            <div className="flex flex-col gap-3 rounded-xl border border-border bg-card p-4 text-card-foreground md:hidden">
                <div className="flex flex-wrap items-baseline justify-between gap-2">
                    <h3 className="font-semibold">{title}</h3>
                    <span className="text-sm text-muted-foreground">
                        {note}
                    </span>
                </div>
                {select(`${selectId}-liste`)}
                {shown.length === 0 ? empty : null}
                <ul className="flex flex-col divide-y divide-border">
                    {shown.map((student) => (
                        <li
                            key={student.id}
                            className="flex flex-col gap-2 py-3"
                        >
                            <div className="flex flex-wrap items-start justify-between gap-2">
                                <Name student={student} />
                                {student.preinfo_given ? (
                                    <Preinfo student={student} />
                                ) : null}
                            </div>
                            {student.checklist ? (
                                <div className="grid grid-cols-4 gap-1">
                                    {keys.map((key) => (
                                        <div
                                            key={key}
                                            className="flex min-w-0 flex-col items-center text-xs"
                                        >
                                            <Point
                                                student={student}
                                                point={key}
                                                label={items[key]}
                                            />
                                            <span aria-hidden>
                                                {items[key]}
                                            </span>
                                        </div>
                                    ))}
                                </div>
                            ) : null}
                        </li>
                    ))}
                </ul>
            </div>
            {classic ? null : (
                <p
                    aria-hidden
                    className="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm"
                >
                    <span className="inline-flex items-center gap-2">
                        <DoneMark done /> Erledigt
                    </span>
                    <span className="inline-flex items-center gap-2">
                        <DoneMark done={false} /> Offen
                    </span>
                    <span>Ein Klick auf das Symbol öffnet den Schritt.</span>
                </p>
            )}
        </section>
    );
}

function Name({ student }: { student: CockpitStudent }) {
    const { checklist } = student;
    const name = student.born_on
        ? `${student.name}, ${formatDate(student.born_on)}`
        : student.name;

    if (checklist === null) {
        return (
            <span className="flex flex-col">
                <span className="font-semibold">{name}</span>
                <span className="text-sm text-muted-foreground">
                    {student.note}
                </span>
            </span>
        );
    }

    return (
        <span className="flex flex-col">
            <TextLink href={childUrl(student, 'daten')}>{name}</TextLink>
            {checklist.query ? (
                <span className="text-sm font-semibold">
                    Rückfrage der Verwaltung
                </span>
            ) : student.locked ? (
                <span className="text-sm font-semibold">Frist abgelaufen</span>
            ) : dataOpen(student) ? (
                <span className="text-sm text-muted-foreground">
                    Daten noch nicht geprüft
                </span>
            ) : null}
        </span>
    );
}

function Point({
    student,
    point,
    label,
    text = false,
}: {
    student: CockpitStudent;
    point: ChecklistKey;
    label: string;
    /** Stand als Text statt als Symbol («Klassisch») */
    text?: boolean;
}) {
    if (
        student.checklist === null ||
        (point === 'signature' && !student.signature_needed)
    ) {
        return (
            <span className="flex min-h-11 items-center text-sm text-muted-foreground">
                entfällt
            </span>
        );
    }
    const done = student.checklist[point];
    const state = done ? 'erledigt' : 'offen';
    const href = childUrl(student, stepOf(point, student));

    if (text) {
        return (
            <TextLink href={href}>
                {state}
                <span className="sr-only">
                    , {label} {student.name}
                </span>
            </TextLink>
        );
    }

    return (
        <Link
            href={href}
            title={`${label} ${state}`}
            className={cn(
                'inline-flex size-11 items-center justify-center rounded-full hover:bg-muted md:-ml-2',
                FOCUS_RING,
            )}
        >
            <DoneMark done={done} />
            <span className="sr-only">
                {label} {state}, {student.name}
            </span>
        </Link>
    );
}

/** Die Rückmeldung bleibt «neu», bis die Erklärung der Eltern erfasst ist; dann wird sie gelöscht (Auflage 743). */
function Preinfo({ student }: { student: CockpitStudent }) {
    if (!student.preinfo_given) {
        return (
            <span>
                <span aria-hidden>–</span>
                <span className="sr-only">keine</span>
            </span>
        );
    }

    return (
        <Link
            href={childUrl(student, 'ze1')}
            className={cn('inline-flex rounded-full', FOCUS_RING)}
        >
            <StateBadge tone="orange" icon={<MessageCircle />}>
                Neu
                <span className="sr-only">
                    , Rückmeldung der Eltern von {student.name}
                </span>
            </StateBadge>
        </Link>
    );
}
