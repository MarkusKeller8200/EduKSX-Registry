import {
    Button,
    NativeSelect,
    Pagination,
    SearchField,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
    ValueBadge,
    cn,
    normalizeSearch,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import type { ValueColor } from '@eduksx/ui';
import {
    Ban,
    Check,
    CircleSlash,
    Clock,
    KeyRound,
    Lock,
    LockOpen,
    UserRound,
} from '@eduksx/ui/lucide';
import { useState } from 'react';
import type { ComponentType, ReactNode } from 'react';
import { ClassicActions } from '@/components/classic-actions';
import { EmptyResult } from '@/components/empty-result';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { ActionMenu, menuItem } from '@/components/school-card';
import { FOCUS_RING } from '@/lib/focus';
import type { ParentAccessStatus } from '@/types/parent-access';
import { formatDate } from '@/types/shared';

type Status =
    | 'active'
    | 'never'
    | 'locked'
    | 'revoked'
    | 'no_access'
    | 'unusable';

export type ParentAccessRow = Pick<
    ParentAccessStatus,
    | 'state'
    | 'label'
    | 'link_active'
    | 'has_code'
    | 'without_letter'
    | 'locked'
    | 'no_access'
    | 'last_used_on'
> & {
    id: string;
    guardian_id: string;
    class_name: string;
    /** Schulhaus, weil Klassennamen nur dort eindeutig sind */
    school: string | null;
    student: string;
    person: string;
    status: Status;
    /** Anmeldung jetzt möglich, auch nach dem Zustand der Einschulung */
    usable: boolean;
    /** Warum sich etwas nicht neu auslösen lässt; null = möglich (#916) */
    blocked: {
        confirm: string | null;
        link: string | null;
        letter: string | null;
    };
};

const PER_PAGE = 10;

const classLabel = (row: ParentAccessRow) =>
    row.school ? `${row.class_name}, ${row.school}` : row.class_name;

export type ParentAccessAction =
    | 'unlock'
    | 'revoke'
    | 'restore'
    | 'letter'
    | 'allow'
    | 'deny'
    | 'show'
    | 'confirm'
    | 'send'
    | 'print';

const STATUS: Record<
    Status,
    {
        label: string;
        color: ValueColor;
        icon: ComponentType<{ className?: string }>;
    }
> = {
    active: { label: 'Aktiv', color: 'emerald', icon: Check },
    never: { label: 'Noch nie angemeldet', color: 'sky', icon: UserRound },
    locked: { label: 'Gesperrt', color: 'rose', icon: Lock },
    revoked: { label: 'Widerrufen', color: 'slate', icon: Ban },
    no_access: {
        label: 'Kein Elternzugang',
        color: 'slate',
        icon: CircleSlash,
    },
    unusable: { label: 'Nicht nutzbar', color: 'slate', icon: Clock },
};

/** Immer als Filter sichtbar; die übrigen Status erst, wenn sie vorkommen */
const ALWAYS: Status[] = ['active', 'never', 'locked', 'revoked'];

/** Was zur Anmeldung noch fehlt, unter «Noch nie angemeldet» und «Nicht nutzbar» */
function detailOf(row: ParentAccessRow): string | null {
    if (row.status === 'unusable' && row.state === 'code_issued') {
        return 'Kein gültiger Link';
    }

    if (row.state === 'ready' && !row.usable) {
        return 'Einschulung gesperrt oder beendet';
    }
    if (row.state === 'unconfirmed') {
        return 'E-Mail-Adresse nicht bestätigt';
    }

    return row.status === 'never' || row.status === 'unusable'
        ? row.label.charAt(0).toUpperCase() + row.label.slice(1)
        : row.without_letter
          ? 'Anmeldung ohne Brief'
          : null;
}

/** Was gerade nicht geht, mit Grund; null = verfügbar */
const blockedFor = (row: ParentAccessRow, held: boolean, canDeny: boolean) => ({
    allow: held
        ? 'Zuerst den Stand nach dem Zurückspielen der Sicherung bestätigen.'
        : null,
    deny: canDeny ? null : 'Die Einschulung ist nicht offen.',
    restore: canDeny ? null : 'Die Einschulung ist nicht offen.',
    revoke:
        row.link_active || row.has_code || row.without_letter
            ? null
            : 'Es gibt weder Link noch Code.',
    letter: canDeny ? null : 'Die Einschulung ist nicht offen.',
});

/** Liste der Elternzugänge mit Suche und Filtern (#635). Suchtext und Filter bleiben im Browser, nicht in der Adresse. */
export function ParentAccessList({
    title,
    rows,
    held,
    canDeny,
    actions,
    onAction,
}: {
    /** Name der Einschulung, für die Beschriftung der Tabelle */
    title: string;
    rows: ParentAccessRow[];
    /** gesperrt nach dem Zurückspielen einer Sicherung */
    held: boolean;
    /** Vermerk «kein Elternzugang» lässt sich setzen */
    canDeny: boolean;
    /** Knöpfe über der Tabelle, nur im Stil «Klassisch» */
    actions?: ReactNode;
    onAction: (kind: ParentAccessAction, row: ParentAccessRow) => void;
}) {
    const classic = useStil() === 'klassisch';
    const [search, setSearch] = useState('');
    const [className, setClassName] = useState('');
    const [status, setStatus] = useState<Status | ''>('');
    const [page, setPage] = useState(1);

    const reset = () => {
        setSearch('');
        setClassName('');
        setStatus('');
        setPage(1);
    };
    const classes = [...new Set(rows.map(classLabel))];
    const words = normalizeSearch(search).split(' ').filter(Boolean);
    // Anzahl je Status passend zu Suche und Klasse, damit sie zur Liste darunter passt
    const matching = rows.filter((r) => {
        const text = normalizeSearch(`${r.student} ${r.person}`);

        return (
            (className === '' || classLabel(r) === className) &&
            words.every((word) => text.includes(word))
        );
    });
    const shown = matching.filter((r) => status === '' || r.status === status);
    const pageCount = Math.max(1, Math.ceil(shown.length / PER_PAGE));
    const current = Math.min(page, pageCount);
    const visible = shown.slice((current - 1) * PER_PAGE, current * PER_PAGE);
    const range =
        shown.length === 0
            ? '0 Zugänge'
            : `${(current - 1) * PER_PAGE + 1}–${Math.min(current * PER_PAGE, shown.length)} von ${shown.length}`;
    const pages = (
        <Pagination
            page={current}
            pageCount={pageCount}
            onPageChange={setPage}
            label="Seiten der Elternzugänge"
            className="justify-end"
        />
    );
    const count = (key: Status) =>
        matching.filter((r) => r.status === key).length;
    const filtered = words.length > 0 || className !== '' || status !== '';
    const chips = (Object.keys(STATUS) as Status[]).filter(
        (key) =>
            // der gewählte Filter bleibt sichtbar, auch wenn der letzte Zugang wechselt
            key === status ||
            ALWAYS.includes(key) ||
            rows.some((r) => r.status === key),
    );

    if (classic) {
        return (
            <>
                <div className="grid gap-3 sm:grid-cols-3">
                    <SearchField
                        value={search}
                        onValueChange={(text) => {
                            setSearch(text);
                            setPage(1);
                        }}
                        placeholder="Lernende oder Person suchen"
                        aria-label="Lernende oder erziehungsberechtigte Person suchen"
                    />
                    <NativeSelect
                        aria-label="Klasse"
                        value={className}
                        onChange={(e) => {
                            setClassName(e.target.value);
                            setPage(1);
                        }}
                    >
                        <option value="">Alle Klassen</option>
                        {classes.map((name) => (
                            <option key={name} value={name}>
                                {name}
                            </option>
                        ))}
                    </NativeSelect>
                    <NativeSelect
                        aria-label="Status"
                        value={status}
                        onChange={(e) => {
                            setStatus(e.target.value as Status | '');
                            setPage(1);
                        }}
                    >
                        <option value="">
                            Jeder Status ({matching.length})
                        </option>
                        {chips.map((key) => (
                            <option key={key} value={key}>
                                {STATUS[key].label} ({count(key)})
                            </option>
                        ))}
                    </NativeSelect>
                </div>
                <ClassicTable
                    title={`Elternzugänge – ${title}`}
                    note={
                        <span role="status">
                            {filtered
                                ? `${shown.length} von ${rows.length}`
                                : rows.length === 1
                                  ? '1 Zugang'
                                  : `${rows.length} Zugänge`}
                        </span>
                    }
                    actions={actions}
                    empty={
                        rows.length === 0 ? (
                            'Noch keine Elternzugänge. Die Klassenlehrpersonen erstellen sie für die Eltern.'
                        ) : (
                            <EmptyResult
                                text="Kein Zugang passt zu Suche und Filter."
                                onReset={reset}
                            />
                        )
                    }
                    columns={[
                        { label: 'Klasse', width: 'w-32' },
                        { label: 'Lernende' },
                        { label: 'Person' },
                        { label: 'Status', width: 'w-48' },
                        { label: 'Letzte Anmeldung', width: 'w-36' },
                        { label: 'Aktionen', width: ACTIONS_WIDTH[2] },
                    ]}
                >
                    {visible.map((row) => (
                        <ClassicRow
                            key={row.id}
                            row={row}
                            held={held}
                            canDeny={canDeny}
                            onAction={(kind) => onAction(kind, row)}
                        />
                    ))}
                </ClassicTable>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm">{range}</p>
                    {pages}
                </div>
            </>
        );
    }

    return (
        <section
            aria-labelledby="zugaenge-titel"
            className="flex min-w-0 flex-col gap-5 rounded-xl border border-border bg-card p-4 text-card-foreground shadow-card sm:p-6"
        >
            <div className="flex items-center gap-4">
                <span className="inline-flex size-12 shrink-0 items-center justify-center rounded-lg bg-secondary text-primary-mark">
                    <KeyRound className="size-6" aria-hidden />
                </span>
                <h2
                    id="zugaenge-titel"
                    className="font-title text-2xl font-bold"
                >
                    Zugänge
                </h2>
            </div>
            <div className="flex flex-wrap gap-3">
                <div className="w-full sm:w-80">
                    <SearchField
                        value={search}
                        onValueChange={(text) => {
                            setSearch(text);
                            setPage(1);
                        }}
                        placeholder="Lernende oder Person suchen"
                        aria-label="Lernende oder erziehungsberechtigte Person suchen"
                    />
                </div>
                <NativeSelect
                    aria-label="Klasse"
                    className="w-full sm:w-56"
                    value={className}
                    onChange={(e) => {
                        setClassName(e.target.value);
                        setPage(1);
                    }}
                >
                    <option value="">Alle Klassen</option>
                    {classes.map((name) => (
                        <option key={name} value={name}>
                            {name}
                        </option>
                    ))}
                </NativeSelect>
            </div>
            <div
                role="group"
                aria-label="Nach Status filtern"
                className="flex flex-wrap gap-2"
            >
                <StatusChip
                    label="Alle"
                    count={matching.length}
                    pressed={status === ''}
                    onClick={() => {
                        setStatus('');
                        setPage(1);
                    }}
                />
                {chips.map((key) => (
                    <StatusChip
                        key={key}
                        label={STATUS[key].label}
                        count={count(key)}
                        pressed={status === key}
                        onClick={() => {
                            setStatus(key);
                            setPage(1);
                        }}
                    />
                ))}
            </div>
            <p role="status" className="sr-only">
                {filtered
                    ? shown.length === 1
                        ? '1 Zugang gefunden'
                        : `${shown.length} Zugänge gefunden`
                    : ''}
            </p>
            <div className="rounded-lg border border-border">
                <Table scrollLabel="Elternzugänge">
                    <TableCaption className="sr-only">
                        {`Elternzugänge – ${title}`}
                    </TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead scope="col" className="max-sm:hidden">
                                Klasse
                            </TableHead>
                            <TableHead scope="col">Lernende</TableHead>
                            <TableHead scope="col" className="max-sm:hidden">
                                Erziehungsberechtigte Person
                            </TableHead>
                            <TableHead scope="col">Status</TableHead>
                            <TableHead scope="col" className="max-sm:hidden">
                                Letzte Anmeldung
                            </TableHead>
                            <TableHead scope="col" className="text-right">
                                <span className="max-sm:sr-only">Aktionen</span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {shown.length === 0 ? (
                            <TableEmpty colSpan={6}>
                                <span className="flex flex-col items-center gap-3">
                                    Kein Zugang passt zu Suche und Filter.
                                    <Button variant="outline" onClick={reset}>
                                        Alle Zugänge zeigen
                                    </Button>
                                </span>
                            </TableEmpty>
                        ) : (
                            visible.map((row) => (
                                <Row
                                    key={row.id}
                                    row={row}
                                    held={held}
                                    canDeny={canDeny}
                                    onAction={(kind) => onAction(kind, row)}
                                />
                            ))
                        )}
                    </TableBody>
                </Table>
            </div>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-sm">{range}</p>
                {pages}
            </div>
        </section>
    );
}

function StatusChip({
    label,
    count,
    pressed,
    onClick,
}: {
    label: string;
    count: number;
    pressed: boolean;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            aria-pressed={pressed}
            onClick={onClick}
            className={cn(
                FOCUS_RING,
                'inline-flex min-h-10 cursor-pointer items-center gap-2 rounded-full border px-4 text-sm font-medium',
                pressed
                    ? 'border-primary bg-primary text-primary-foreground'
                    : 'border-border bg-card hover:bg-muted',
            )}
        >
            {label}
            <span
                className={cn(
                    'inline-flex min-w-6 items-center justify-center rounded-full px-1.5 py-0.5 text-xs font-semibold tabular-nums',
                    pressed
                        ? 'bg-card text-card-foreground'
                        : 'bg-secondary text-secondary-foreground',
                )}
            >
                {count}
            </span>
        </button>
    );
}

function Row({
    row,
    held,
    canDeny,
    onAction,
}: {
    row: ParentAccessRow;
    held: boolean;
    canDeny: boolean;
    onAction: (kind: ParentAccessAction) => void;
}) {
    const { label, color, icon: Icon } = STATUS[row.status];
    const detail = detailOf(row);
    const blocked = blockedFor(row, held, canDeny);

    return (
        <TableRow>
            <TableCell className="max-sm:hidden">
                <ClassName row={row} />
            </TableCell>
            <TableCell>
                {row.student}
                {/* Handy: Klasse und Person unter dem Kind, damit Status und Aktionen ohne Schieben sichtbar sind */}
                <span className="block text-xs text-muted-foreground sm:hidden">
                    {classLabel(row)}, {row.person}
                </span>
            </TableCell>
            <TableCell className="max-sm:hidden">{row.person}</TableCell>
            <TableCell>
                <ValueBadge color={color} className="gap-1.5 whitespace-nowrap">
                    <Icon className="size-3.5" aria-hidden />
                    {label}
                </ValueBadge>
                {detail ? (
                    <span className="mt-1 block text-xs text-muted-foreground">
                        {detail}
                    </span>
                ) : null}
                {row.last_used_on ? (
                    <span className="mt-1 block text-xs text-muted-foreground sm:hidden">
                        Zuletzt {formatDate(row.last_used_on)}
                    </span>
                ) : null}
                {row.locked ? (
                    <UnlockButton
                        person={row.person}
                        className="mt-2 sm:hidden"
                        onClick={() => onAction('unlock')}
                    />
                ) : null}
            </TableCell>
            <TableCell className="whitespace-nowrap max-sm:hidden">
                {formatDate(row.last_used_on)}
            </TableCell>
            <TableCell>
                <div className="flex items-center justify-end gap-2">
                    {row.locked ? (
                        <UnlockButton
                            person={row.person}
                            className="max-sm:hidden"
                            onClick={() => onAction('unlock')}
                        />
                    ) : null}
                    <ActionMenu
                        label={`Weitere Aktionen für ${row.person}`}
                        items={[
                            menuItem('show', 'Zugang ansehen …', null, () =>
                                onAction('show'),
                            ),
                            // nur was jetzt möglich ist; Gründe nennt «Zugang ansehen»
                            ...RESEND.filter(
                                ({ key }) => row.blocked[key] === null,
                            ).map(({ kind, label }) =>
                                menuItem(kind, label(row), null, () =>
                                    onAction(kind),
                                ),
                            ),
                            row.no_access
                                ? menuItem(
                                      'allow',
                                      'Vermerk «kein Elternzugang» entfernen …',
                                      blocked.allow,
                                      () => onAction('allow'),
                                  )
                                : menuItem(
                                      'deny',
                                      '«Kein Elternzugang» vermerken …',
                                      blocked.deny,
                                      () => onAction('deny'),
                                      true,
                                  ),
                            row.status === 'revoked'
                                ? menuItem(
                                      'restore',
                                      'Widerruf aufheben …',
                                      blocked.restore,
                                      () => onAction('restore'),
                                  )
                                : menuItem(
                                      'revoke',
                                      'Zugang widerrufen …',
                                      blocked.revoke,
                                      () => onAction('revoke'),
                                      true,
                                  ),
                            ...(row.without_letter
                                ? [
                                      menuItem(
                                          'letter',
                                          'Auf Brief umstellen …',
                                          blocked.letter,
                                          () => onAction('letter'),
                                      ),
                                  ]
                                : []),
                        ]}
                    />
                </div>
            </TableCell>
        </TableRow>
    );
}

/** Zeile im Stil «Klassisch»: alle Aktionen als gleich grosse Knöpfe */
function ClassicRow({
    row,
    held,
    canDeny,
    onAction,
}: {
    row: ParentAccessRow;
    held: boolean;
    canDeny: boolean;
    onAction: (kind: ParentAccessAction) => void;
}) {
    const { label, color, icon: Icon } = STATUS[row.status];
    const detail = detailOf(row);
    const blocked = blockedFor(row, held, canDeny);

    return (
        <TableRow>
            <TableCell>
                <ClassName row={row} />
            </TableCell>
            <TableCell className="font-medium">{row.student}</TableCell>
            <TableCell>{row.person}</TableCell>
            <TableCell>
                <span className="flex flex-col items-start gap-1">
                    <ValueBadge
                        color={color}
                        className="gap-1.5 whitespace-nowrap"
                    >
                        <Icon className="size-3.5" aria-hidden />
                        {label}
                    </ValueBadge>
                    {detail ? (
                        <span className="text-sm text-muted-foreground">
                            {detail}
                        </span>
                    ) : null}
                </span>
            </TableCell>
            <TableCell>{formatDate(row.last_used_on)}</TableCell>
            <TableCell>
                <ClassicActions
                    id={row.id}
                    name={row.person}
                    items={[
                        {
                            label: 'Ansehen …',
                            blocked: null,
                            run: () => onAction('show'),
                        },
                        row.no_access
                            ? {
                                  label: 'Wieder erlauben …',
                                  blocked: blocked.allow,
                                  run: () => onAction('allow'),
                              }
                            : {
                                  label: 'Kein Zugang …',
                                  blocked: blocked.deny,
                                  run: () => onAction('deny'),
                              },
                        row.status === 'revoked'
                            ? {
                                  label: 'Aufheben …',
                                  blocked: blocked.restore,
                                  run: () => onAction('restore'),
                              }
                            : {
                                  label: 'Widerrufen …',
                                  blocked: blocked.revoke,
                                  run: () => onAction('revoke'),
                              },
                        ...(row.without_letter
                            ? [
                                  {
                                      label: 'Auf Brief …',
                                      blocked: blocked.letter,
                                      run: () => onAction('letter'),
                                  },
                              ]
                            : []),
                        ...(row.locked
                            ? [
                                  {
                                      label: 'Entsperren …',
                                      blocked: null,
                                      run: () => onAction('unlock'),
                                  },
                              ]
                            : []),
                    ]}
                />
            </TableCell>
        </TableRow>
    );
}

/** Neu auslösen (#916), Reihenfolge wie im Ablauf */
const RESEND = [
    {
        kind: 'confirm',
        key: 'confirm',
        label: () => 'Bestätigung anfordern …',
    },
    {
        kind: 'send',
        key: 'link',
        label: (row: ParentAccessRow) =>
            row.link_active ? 'Neuen Link senden …' : 'Link senden …',
    },
    {
        kind: 'print',
        key: 'letter',
        label: (row: ParentAccessRow) =>
            row.has_code ? 'Brief mit neuem Code …' : 'Brief mit Code …',
    },
] as const;

function ClassName({ row }: { row: ParentAccessRow }) {
    return (
        <>
            <span className="block font-medium">{row.class_name}</span>
            {row.school ? (
                <span className="block text-xs text-muted-foreground">
                    {row.school}
                </span>
            ) : null}
        </>
    );
}

/** Auf dem Handy unter dem Status, sonst in der Spalte «Aktionen» */
function UnlockButton({
    person,
    className,
    onClick,
}: {
    person: string;
    className: string;
    onClick: () => void;
}) {
    return (
        <Button
            variant="outline"
            size="sm"
            className={className}
            aria-label={`Zugang von ${person} entsperren`}
            onClick={onClick}
        >
            <LockOpen aria-hidden />
            Entsperren
        </Button>
    );
}
