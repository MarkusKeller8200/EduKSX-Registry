import { router } from '@inertiajs/react';
import {
    Button,
    NativeSelect,
    SearchField,
    TableCell,
    TableRow,
} from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import {
    ArrowRight,
    CalendarDays,
    GraduationCap,
    School,
    UserRound,
    Users,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { useState, type ReactNode } from 'react';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { EmptyResult } from '@/components/empty-result';
import { ICON_TONES, type IconTone } from '@/components/icon-card';
import { TalkCard, TalkEntry } from '@/components/second-talk-parts';
import { REQUEST_STATUS, RequestBadge } from '@/components/second-talk-state';
import { HouseLabel } from '@/components/house-label';
import { StateBadge } from '@/components/state-badge';
import { BUTTON_COLUMNS } from '@/lib/button-columns';
import { matchesName } from '@/lib/second-talk';
import type { RequestStatus, TalkRequest } from '@/types/second-talk';
import { formatDate } from '@/types/shared';

type Props = {
    requests: TalkRequest[];
    editable: boolean;
    /** ohne offene Fälle (z. B. inzwischen einverstanden) gibt es nichts zu planen */
    plannable: (studentId: string) => boolean;
    /** zum Fall in der Gesprächsplanung */
    onPlan: (studentId: string) => void;
};

type Filter = RequestStatus | 'all';

const NO_REQUESTS =
    'Keine Anfragen. Sie sehen hier die Anfragen Ihres Schulhauses und jene ohne zuständige Schulleitung.';

const NO_MESSAGE = 'Automatisch angefragt, ohne Nachricht';

function Coordination({ request }: { request: TalkRequest }) {
    return (
        <>
            {request.responsible.length > 0
                ? `Schulleitung Sek ${request.responsible.join(', ')}`
                : 'Verwaltung Sek'}
            {request.house ? (
                <span className="block">
                    <HouseLabel name={request.house} />
                </span>
            ) : null}
        </>
    );
}

const primaryHead = (r: TalkRequest) =>
    r.primary_heads.join(', ') || 'Beim Schulhaus nicht erfasst';

const appointment = ({ plan }: TalkRequest) =>
    [
        plan?.date
            ? `${formatDate(plan.date)}, ${plan.time} Uhr`
            : 'Noch offen',
        plan?.place,
    ]
        .filter(Boolean)
        .join(', ');

const toggle = (request: TalkRequest) =>
    router.put(
        `/verwaltung/ze2-anfragen/${request.id}/erledigt`,
        {
            lock_version: request.lock_version,
            done: request.status !== 'done',
        },
        { preserveScroll: true },
    );

function useRequests(requests: TalkRequest[]) {
    const [search, setSearch] = useState('');
    const open = requests.some((r) => r.status === 'open');
    const [filter, setFilter] = useState<Filter>(open ? 'open' : 'all');

    return {
        search,
        setSearch,
        filter,
        setFilter,
        shown: requests.filter(
            (r) =>
                (filter === 'all' || r.status === filter) &&
                matchesName(r.name, search),
        ),
        count: (status: Filter) =>
            requests.filter((r) => status === 'all' || r.status === status)
                .length,
        reset: () => {
            setSearch('');
            setFilter('all');
        },
    };
}

type RequestList = ReturnType<typeof useRequests>;

function Filters({ list }: { list: RequestList }) {
    return (
        <div className="grid gap-3 sm:grid-cols-2">
            <SearchField
                value={list.search}
                onValueChange={list.setSearch}
                placeholder="Kind suchen"
                aria-label="Kind nach Vor- oder Nachname suchen"
            />
            <NativeSelect
                aria-label="Stand der Anfrage"
                value={list.filter}
                onChange={(e) => list.setFilter(e.target.value as Filter)}
            >
                <option value="all">Alle ({list.count('all')})</option>
                {(Object.keys(REQUEST_STATUS) as RequestStatus[]).map(
                    (status) => (
                        <option key={status} value={status}>
                            {REQUEST_STATUS[status].label} ({list.count(status)}
                            )
                        </option>
                    ),
                )}
            </NativeSelect>
        </div>
    );
}

const empty = (requests: TalkRequest[], list: RequestList) =>
    requests.length === 0 ? (
        NO_REQUESTS
    ) : (
        <EmptyResult
            text="Keine Anfrage passt zu Suche und Filter."
            onReset={list.reset}
        />
    );

function DoneButton({ request }: { request: TalkRequest }) {
    const done = request.status === 'done';

    return (
        <Button
            variant="outline"
            aria-label={`Anfrage für ${request.name} ${done ? 'wieder öffnen' : 'als erledigt markieren'}`}
            onClick={() => toggle(request)}
        >
            {done ? 'Wieder öffnen' : 'Erledigt'}
        </Button>
    );
}

/** Register «Anfragen»: links die Anfragen, rechts die Teilnehmenden des gewählten Zweitgesprächs */
export function RequestsPanel({
    requests,
    editable,
    plannable,
    onPlan,
}: Props) {
    const list = useRequests(requests);
    const [selected, select] = useState<string | null>(null);
    const current =
        list.shown.find((r) => r.id === selected) ?? list.shown[0] ?? null;

    return (
        <div className="grid items-start gap-4 lg:grid-cols-2">
            <TalkCard title="Eingegangene Anfragen" id="anfragen-titel">
                <Filters list={list} />
                {current === null ? (
                    <div className="text-center">{empty(requests, list)}</div>
                ) : (
                    <ul className="divide-y divide-border">
                        {list.shown.map((request) => (
                            <TalkEntry
                                key={request.id}
                                name={request.name}
                                detail={`Klasse ${request.class} · ${request.school}`}
                                badge={<RequestBadge status={request.status} />}
                                selected={request.id === current.id}
                                onSelect={() => select(request.id)}
                            >
                                <div>
                                    <h3 className="font-semibold">
                                        Nachricht der Klassenlehrperson
                                    </h3>
                                    <p className="mt-2 rounded-lg bg-muted px-4 py-3 wrap-anywhere whitespace-pre-line">
                                        {request.message ?? NO_MESSAGE}
                                    </p>
                                    <p className="mt-2 text-sm text-muted-foreground">
                                        {[
                                            ...request.class_teachers,
                                            formatDate(request.requested_at),
                                        ].join(' · ')}
                                    </p>
                                </div>
                                <div>
                                    <h3 className="font-semibold">
                                        Koordination
                                    </h3>
                                    <p className="wrap-anywhere">
                                        <Coordination request={request} />
                                    </p>
                                </div>
                            </TalkEntry>
                        ))}
                    </ul>
                )}
            </TalkCard>
            {current ? (
                <TalkCard
                    title="Teilnehmende am Zweitgespräch"
                    id="teilnehmende-titel"
                    note={`${current.name} · Klasse ${current.class}`}
                >
                    <Participants request={current} />
                    {editable ? (
                        <ButtonRow className="ml-auto sm:w-fit">
                            <DoneButton request={current} />
                            {plannable(current.student_id) ? (
                                <Button
                                    onClick={() => onPlan(current.student_id)}
                                >
                                    Zweitgespräch planen
                                    <ArrowRight
                                        className="size-4"
                                        aria-hidden
                                    />
                                </Button>
                            ) : null}
                        </ButtonRow>
                    ) : null}
                </TalkCard>
            ) : null}
        </div>
    );
}

function Participants({ request }: { request: TalkRequest }) {
    const rows: {
        icon: LucideIcon;
        tone: IconTone;
        label: string;
        value: ReactNode;
    }[] = [
        { icon: UserRound, tone: 'sky', label: 'Kind', value: request.name },
        {
            icon: Users,
            tone: 'emerald',
            label: 'Eltern',
            value: 'Erziehungsberechtigte',
        },
        {
            icon: GraduationCap,
            tone: 'sky',
            label: 'Klassenlehrperson Primar',
            value: request.class_teachers.join(', ') || '–',
        },
        {
            icon: School,
            tone: 'violet',
            label: 'Schulleitung Primar',
            value: primaryHead(request),
        },
        {
            icon: GraduationCap,
            tone: 'amber',
            label: 'Lehrperson Sek',
            value: request.plan?.secondary_teacher_name ?? (
                <StateBadge tone="orange" icon={<UserRound />}>
                    Noch zuweisen
                </StateBadge>
            ),
        },
        {
            icon: CalendarDays,
            tone: 'emerald',
            label: 'Termin und Ort',
            value: appointment(request),
        },
    ];

    return (
        <dl className="divide-y divide-border">
            {rows.map(({ icon: Icon, tone, label, value }) => (
                <div
                    key={label}
                    className="grid grid-cols-[2.5rem_minmax(0,1fr)] items-center gap-x-4 py-3 sm:grid-cols-[2.5rem_13rem_minmax(0,1fr)]"
                >
                    <dt className="col-span-2 grid grid-cols-subgrid items-center font-semibold">
                        <span
                            aria-hidden
                            className={`flex size-10 items-center justify-center rounded-lg ${ICON_TONES[tone]}`}
                        >
                            <Icon className="size-5" />
                        </span>
                        {label}
                    </dt>
                    <dd className="wrap-anywhere max-sm:col-start-2">
                        {value}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

/** Dieselben Anfragen im Stil «Klassisch» */
export function RequestsTable({
    requests,
    editable,
    plannable,
    onPlan,
}: Props) {
    const list = useRequests(requests);

    return (
        <div className="flex flex-col gap-4">
            <Filters list={list} />
            <ClassicTable
                title="Anfragen der Klassenlehrpersonen"
                note={`${list.shown.length} von ${requests.length}`}
                empty={empty(requests, list)}
                columns={[
                    { label: 'Kind' },
                    { label: 'Nachricht', width: 'w-56' },
                    { label: 'Koordination' },
                    { label: 'Teilnehmende', width: 'w-52' },
                    { label: 'Termin und Ort' },
                    { label: 'Stand', width: 'w-32' },
                    { label: 'Aktionen', width: ACTIONS_WIDTH[1] },
                ]}
            >
                {list.shown.map((request) => (
                    <TableRow key={request.id}>
                        <TableCell>
                            {request.name}
                            <span className="block text-sm text-muted-foreground">
                                {request.class}, {request.school}
                            </span>
                            <span className="block text-sm text-muted-foreground">
                                Angefragt am {formatDate(request.requested_at)}
                            </span>
                        </TableCell>
                        <TableCell className="whitespace-pre-line">
                            {request.message ?? NO_MESSAGE}
                        </TableCell>
                        <TableCell>
                            <Coordination request={request} />
                        </TableCell>
                        <TableCell>
                            <dl className="flex flex-col gap-1">
                                {[
                                    [
                                        'Klassenlehrperson',
                                        request.class_teachers.join(', ') ||
                                            '–',
                                    ],
                                    [
                                        'Schulleitung Primar',
                                        primaryHead(request),
                                    ],
                                    [
                                        'Lehrperson Sek',
                                        request.plan?.secondary_teacher_name ??
                                            'Noch zuweisen',
                                    ],
                                ].map(([label, value]) => (
                                    <div key={label}>
                                        <dt className="text-sm text-muted-foreground">
                                            {label}
                                        </dt>
                                        <dd>{value}</dd>
                                    </div>
                                ))}
                            </dl>
                        </TableCell>
                        <TableCell>{appointment(request)}</TableCell>
                        <TableCell>
                            <RequestBadge status={request.status} />
                        </TableCell>
                        <TableCell>
                            {editable ? (
                                <ButtonRow
                                    stack={false}
                                    className={BUTTON_COLUMNS[1]}
                                >
                                    <DoneButton request={request} />
                                    {plannable(request.student_id) ? (
                                        <Button
                                            variant="outline"
                                            aria-label={`Zweitgespräch für ${request.name} planen`}
                                            onClick={() =>
                                                onPlan(request.student_id)
                                            }
                                        >
                                            Planen
                                        </Button>
                                    ) : null}
                                </ButtonRow>
                            ) : null}
                        </TableCell>
                    </TableRow>
                ))}
            </ClassicTable>
        </div>
    );
}
