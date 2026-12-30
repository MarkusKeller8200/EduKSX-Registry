import { Link } from '@inertiajs/react';
import { Button, cn } from '@eduksx/ui';
import { TextButton } from '@eduksx/ui/experimental';
import {
    Check,
    ChevronDown,
    Pencil,
    RefreshCw,
    TriangleAlert,
    UserRound,
} from '@eduksx/ui/lucide';
import { useId } from 'react';
import type { ReactNode } from 'react';
import { AssignStudentsButton } from '@/components/assign-students-button';
import { ReviewStatusBadge } from '@/components/review-status';
import { StateBadge } from '@/components/state-badge';
import {
    LEGACY_CHANGES,
    checks,
    confirmBlocked,
    findings,
    foreignDomains,
    issuesOfClass,
    plural,
    reviewedText,
} from '@/lib/class-review';
import { FOCUS_RING } from '@/lib/focus';
import type {
    ReviewActions,
    ReviewClass,
    ReviewMunicipality,
} from '@/types/class-review';

/** Spalten der Übersicht, für Kopfzeile und Zeilen gleich */
export const REVIEW_COLUMNS =
    'lg:grid-cols-[minmax(0,2fr)_6rem_8rem_10rem_minmax(0,1.2fr)] lg:items-center lg:gap-x-4';

const NOTICE_TONES = {
    error: 'bg-value-rose-soft text-value-rose-foreground',
    hint: 'bg-value-orange-soft text-value-orange-foreground',
};

/** Eine Ursache, einmal genannt, mit der Korrektur daneben */
function Notice({
    tone,
    title,
    icon,
    action,
    children,
}: {
    tone: keyof typeof NOTICE_TONES;
    title: string;
    icon?: ReactNode;
    action?: ReactNode;
    children?: ReactNode;
}) {
    return (
        <li
            className={cn(
                'flex flex-wrap items-center gap-x-4 gap-y-3 rounded-lg px-4 py-3',
                NOTICE_TONES[tone],
            )}
        >
            <span aria-hidden className="self-start [&_svg]:size-6">
                {icon ?? <TriangleAlert />}
            </span>
            <div className="min-w-48 flex-1">
                <p className="font-semibold wrap-anywhere">
                    <span className="sr-only">
                        {tone === 'error' ? 'Fehler: ' : 'Hinweis: '}
                    </span>
                    {title}
                </p>
                {children}
            </div>
            {action}
        </li>
    );
}

function Notices({
    m,
    actions,
}: {
    m: ReviewMunicipality;
    actions: ReviewActions;
}) {
    const items: ReactNode[] = [];
    if (m.review.stale) {
        items.push(
            <Notice
                key="changes"
                tone="hint"
                icon={<RefreshCw />}
                title={`Geändert seit der Bestätigung ${reviewedText(m)}`}
            >
                {m.changes.length > 0 ? (
                    <ul className="mt-1 list-disc pl-5 text-sm">
                        {m.changes.map((change, index) => (
                            <li
                                key={`${index}-${change}`}
                                className="wrap-anywhere"
                            >
                                {change}
                            </li>
                        ))}
                    </ul>
                ) : null}
                {m.changes_complete ? null : (
                    <p className="text-sm">{LEGACY_CHANGES}</p>
                )}
            </Notice>,
        );
    }
    if (m.unassigned_count > 0) {
        items.push(
            <Notice
                key="students"
                tone="error"
                title={plural(
                    m.unassigned_count,
                    'Kind ist noch ohne Klasse',
                    'Kinder sind noch ohne Klasse',
                )}
                action={
                    actions.onStudents ? (
                        <AssignStudentsButton
                            municipality={m}
                            onStudents={actions.onStudents}
                        />
                    ) : null
                }
            />,
        );
    }
    for (const { domain, teachers, blocked } of m.domains) {
        const { onDomain } = actions;
        items.push(
            <Notice
                key={`domain-${domain}`}
                tone="hint"
                title={`Domain ${domain} nicht freigegeben`}
                action={
                    blocked === null && onDomain ? (
                        <Button
                            variant="outline"
                            aria-label={`Domain prüfen: ${domain}, ${m.name}`}
                            onClick={() => onDomain(domain, m)}
                        >
                            Domain prüfen
                        </Button>
                    ) : null
                }
            >
                <p className="text-sm">
                    Betrifft {plural(teachers, 'Lehrperson', 'Lehrpersonen')}.
                    {blocked ? ` ${blocked}` : ''}
                </p>
            </Notice>,
        );
    }
    if (m.domains.length === 0 && foreignDomains(m).length > 0) {
        items.push(
            <Notice
                key="domains"
                tone="hint"
                title="Adressen mit nicht freigegebener Domain"
            >
                <p className="text-sm">
                    Betrifft{' '}
                    {foreignDomains(m)
                        .map((i) => i.classes)
                        .join(', ')}
                    .
                </p>
            </Notice>,
        );
    }
    for (const { key, subject, hint } of m.duplicates) {
        items.push(
            <Notice
                key={key}
                tone="hint"
                title={`Mögliche Dublette: ${subject}`}
            >
                <p className="text-sm">{hint}</p>
            </Notice>,
        );
    }
    if (m.parent_address_count > 0) {
        items.push(
            <Notice
                key="parents"
                tone="hint"
                title={`E-Mail-Adressen der Eltern bei ${plural(m.parent_address_count, 'Kind', 'Kindern')} prüfen`}
            >
                {m.parent_address_issues.length > 0 ? (
                    <details className="text-sm">
                        <summary
                            className={cn(
                                'w-fit cursor-pointer rounded-sm underline underline-offset-4',
                                FOCUS_RING,
                            )}
                        >
                            Kinder anzeigen
                        </summary>
                        <ul className="mt-1 list-disc pl-5">
                            {m.parent_address_issues.map((p) => (
                                <li key={p.id}>
                                    <Link
                                        href={`/verwaltung/kinder/${p.id}`}
                                        className={cn(
                                            'rounded-sm font-medium underline underline-offset-4',
                                            FOCUS_RING,
                                        )}
                                    >
                                        {p.name}
                                    </Link>
                                    , {p.class}: {p.issues.join('; ')}
                                </li>
                            ))}
                        </ul>
                    </details>
                ) : (
                    <p className="text-sm">
                        Fehlend, ungültig oder bei beiden Personen gleich. Namen
                        sieht nur, wer Personalien lesen darf.
                    </p>
                )}
            </Notice>,
        );
    }

    return items.length > 0 ? (
        <ul className="flex flex-col gap-2">{items}</ul>
    ) : null;
}

function ClassRow({
    klass,
    m,
    withNames,
    actions,
}: {
    klass: ReviewClass;
    m: ReviewMunicipality;
    withNames: boolean;
    actions: ReviewActions;
}) {
    const { onAddress, onAssign } = actions;
    const issueOf = (id: string) =>
        m.address_issues.find((i) => i.id === id)?.issue;
    const hidden = withNames ? [] : issuesOfClass(m, klass);

    return (
        <li className="grid gap-x-4 gap-y-2 py-3 md:grid-cols-[minmax(0,1fr)_minmax(0,3fr)]">
            <div className="min-w-0">
                <span className="flex flex-wrap items-center gap-2">
                    <Link
                        href={`/verwaltung/klassen/${klass.id}`}
                        className={cn(
                            'rounded-sm font-semibold wrap-anywhere hover:underline',
                            FOCUS_RING,
                        )}
                    >
                        <span className="sr-only">Klasse </span>
                        {klass.name}
                    </Link>
                    {klass.changed ? (
                        <StateBadge tone="orange" icon={<RefreshCw />}>
                            Geändert
                        </StateBadge>
                    ) : null}
                </span>
                <span className="block text-sm wrap-anywhere text-muted-foreground">
                    {klass.school}
                </span>
            </div>
            <div className="flex min-w-0 flex-col gap-3">
                {klass.teachers_count === 0 ? (
                    <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                        <span className="flex flex-1 items-center gap-2 font-semibold text-destructive-foreground">
                            <UserRound className="size-5" aria-hidden />
                            Lehrperson fehlt
                        </span>
                        {onAssign ? (
                            <TextButton
                                icon={<Pencil aria-hidden />}
                                aria-label={`Lehrperson zuweisen, Klasse ${klass.name}`}
                                onClick={() => onAssign(klass)}
                            >
                                Lehrperson zuweisen
                            </TextButton>
                        ) : (
                            <span className="text-sm text-muted-foreground">
                                Zuweisen kann, wer Schulgemeinden bearbeitet.
                            </span>
                        )}
                    </div>
                ) : !withNames ? (
                    <span>
                        {plural(
                            klass.teachers_count,
                            'Lehrperson',
                            'Lehrpersonen',
                        )}
                        {hidden.length > 0 ? `: ${hidden.join(', ')}` : ''}
                    </span>
                ) : (
                    klass.teachers.map((teacher) => {
                        const issue = issueOf(teacher.id);

                        return (
                            <div
                                key={teacher.id}
                                className="grid gap-x-4 gap-y-1 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)_9.5rem] sm:items-center"
                            >
                                <span className="wrap-anywhere">
                                    {teacher.name}
                                </span>
                                <span className="min-w-0 wrap-anywhere">
                                    {teacher.email}
                                    {issue ? (
                                        <span
                                            className={cn(
                                                'flex items-center gap-1.5 text-sm',
                                                issue.startsWith('Adresse')
                                                    ? 'font-semibold text-destructive-foreground'
                                                    : 'text-muted-foreground',
                                            )}
                                        >
                                            <TriangleAlert
                                                className="size-4 shrink-0"
                                                aria-hidden
                                            />
                                            {issue}
                                        </span>
                                    ) : null}
                                </span>
                                {onAddress ? (
                                    <TextButton
                                        className="w-fit"
                                        icon={<Pencil aria-hidden />}
                                        aria-label={`Adresse ändern, ${teacher.name}, Klasse ${klass.name}`}
                                        onClick={() =>
                                            onAddress(klass, teacher)
                                        }
                                    >
                                        Adresse ändern
                                    </TextButton>
                                ) : issue ? (
                                    <span className="text-sm text-muted-foreground">
                                        Ändert die Administration
                                    </span>
                                ) : null}
                            </div>
                        );
                    })
                )}
            </div>
        </li>
    );
}

/** «2 Hinweise», «1 Fehler» oder «Keine», je mit Symbol */
function FindingsSummary({ m }: { m: ReviewMunicipality }) {
    const { errors, hints } = findings(m);

    return errors + hints === 0 ? (
        <span className="inline-flex items-center gap-2">
            <Check
                className="size-5 text-value-emerald-foreground"
                aria-hidden
            />
            Keine
        </span>
    ) : (
        <span className="flex flex-wrap gap-x-4 gap-y-1">
            {errors > 0 ? (
                <span className="inline-flex items-center gap-2 whitespace-nowrap">
                    <TriangleAlert
                        className="size-5 text-value-rose-foreground"
                        aria-hidden
                    />
                    {errors} Fehler
                </span>
            ) : null}
            {hints > 0 ? (
                <span className="inline-flex items-center gap-2 whitespace-nowrap">
                    <TriangleAlert
                        className="size-5 text-value-orange-foreground"
                        aria-hidden
                    />
                    {plural(hints, 'Hinweis', 'Hinweise')}
                </span>
            ) : null}
        </span>
    );
}

/** Schulgemeinde als aufklappbare Zeile: zu nur Zahlen und Prüfstatus, offen mit Klassen, Hinweisen und Bestätigung. */
export function ReviewMunicipalityRow({
    m,
    open,
    onToggle,
    withNames,
    actions,
}: {
    m: ReviewMunicipality;
    open: boolean;
    onToggle: () => void;
    withNames: boolean;
    actions: ReviewActions;
}) {
    const id = useId();
    const blocked = confirmBlocked(m);
    const reviewed = reviewedText(m);
    const cell = (label: string, value: ReactNode, wide = false) => (
        <div
            className={cn(
                'flex items-center gap-2',
                wide && 'max-sm:col-span-2',
            )}
        >
            <span className="text-sm text-muted-foreground lg:sr-only">
                {label}
            </span>
            {value}
        </div>
    );

    return (
        <li className="overflow-hidden rounded-lg border border-border">
            <div
                className={cn(
                    'relative grid gap-x-6 gap-y-2 px-4 py-3 hover:bg-muted/60 max-lg:grid-cols-2',
                    REVIEW_COLUMNS,
                    open && 'bg-muted/60',
                )}
            >
                <h3 className="min-w-0 text-lg font-semibold max-lg:col-span-2">
                    <button
                        type="button"
                        aria-expanded={open}
                        aria-controls={id}
                        onClick={onToggle}
                        // die ganze Zeile ist die Klickfläche
                        className={cn(
                            'flex min-h-9 cursor-pointer items-center gap-3 rounded-sm text-left wrap-anywhere after:absolute after:inset-0',
                            FOCUS_RING,
                        )}
                    >
                        <ChevronDown
                            className={cn(
                                'size-5 shrink-0 text-primary-mark transition-transform motion-reduce:transition-none',
                                !open && '-rotate-90',
                            )}
                            aria-hidden
                        />
                        {m.name}
                    </button>
                </h3>
                {cell('Klassen', m.classes_count)}
                {cell('Lehrpersonen', m.teachers_count)}
                {cell(
                    'Prüfstatus',
                    <ReviewStatusBadge status={m.status} />,
                    true,
                )}
                {cell('Hinweise', <FindingsSummary m={m} />, true)}
            </div>
            <div
                id={id}
                hidden={!open}
                className="border-t border-border p-4 not-[[hidden]]:flex not-[[hidden]]:flex-col not-[[hidden]]:gap-4"
            >
                <Notices m={m} actions={actions} />
                <ul
                    aria-label={`Klassen, ${m.name}`}
                    className="divide-y divide-border border-y border-border"
                >
                    {m.classes.map((klass) => (
                        <ClassRow
                            key={klass.id}
                            klass={klass}
                            m={m}
                            withNames={withNames}
                            actions={actions}
                        />
                    ))}
                </ul>
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <ul
                        aria-label={`Prüfungen, ${m.name}`}
                        className="grid flex-1 gap-x-6 gap-y-3 sm:grid-cols-2 xl:grid-cols-3"
                    >
                        {checks(m).map(({ key, ok, error, text }) => (
                            <li key={key} className="flex items-center gap-3">
                                <span
                                    aria-hidden
                                    className={cn(
                                        'flex size-8 shrink-0 items-center justify-center rounded-full [&_svg]:size-5',
                                        ok
                                            ? 'bg-value-emerald-soft text-value-emerald-foreground'
                                            : error
                                              ? 'bg-value-rose-soft text-value-rose-foreground'
                                              : 'bg-value-orange-soft text-value-orange-foreground',
                                    )}
                                >
                                    {ok ? <Check /> : <TriangleAlert />}
                                </span>
                                {text}
                            </li>
                        ))}
                    </ul>
                    <div className="flex flex-col items-start gap-2 sm:items-end">
                        {m.status === 'checked' ? (
                            <p className="text-sm">Geprüft {reviewed}</p>
                        ) : actions.canReview ? (
                            <Button
                                disabled={blocked !== null}
                                aria-describedby={
                                    blocked ? `${id}-grund` : undefined
                                }
                                onClick={() => actions.onConfirm(m)}
                            >
                                {reviewed === null
                                    ? 'Als geprüft bestätigen'
                                    : 'Erneut als geprüft bestätigen'}
                                <span className="sr-only">, {m.name}</span>
                            </Button>
                        ) : null}
                        {actions.canReview && blocked ? (
                            <p
                                id={`${id}-grund`}
                                className="max-w-64 text-sm text-muted-foreground sm:text-right"
                            >
                                {blocked}
                            </p>
                        ) : null}
                        {actions.canReview && reviewed !== null ? (
                            <TextButton
                                aria-label={`Bestätigung zurücknehmen, ${m.name}`}
                                onClick={() => actions.onWithdraw(m)}
                            >
                                Bestätigung zurücknehmen
                            </TextButton>
                        ) : null}
                    </div>
                </div>
            </div>
        </li>
    );
}
