import { Alert, Button, Skeleton } from '@eduksx/ui';
import { History, KeyRound, Mail, Printer } from '@eduksx/ui/lucide';
import { useEffect, useId, useState } from 'react';
import type { ReactNode } from 'react';
import { InputWindow } from '@/components/input-window';
import type {
    ParentAccessAction,
    ParentAccessRow,
} from '@/components/parent-access-list';
import { getJson } from '@/lib/post-json';
import { formatDate } from '@/types/shared';

type Details = {
    confirmed_on: string | null;
    confirmation_requested_on: string | null;
    link_sent_on: string | null;
    link_valid_until: string | null;
    code_issued_on: string | null;
    code_valid_until: string | null;
    code_issued_by_office: boolean;
    without_letter: boolean;
    last_used_on: string | null;
    failed_attempts: number;
    lock_after: number;
    locked_on: string | null;
    revoked_on: string | null;
    /** Warum sich etwas nicht auslösen lässt; null = möglich */
    blocked: Record<keyof ParentAccessRow['can'], string | null>;
};

type Trail = {
    entries: { on: string; event: string; by: string }[];
    more: boolean;
};

const UNREACHABLE =
    'Die Angaben lassen sich gerade nicht laden. Bitte schliessen Sie das Fenster und versuchen Sie es nochmals.';

/**
 * Angaben zu einem Zugang; lädt nach jeder Aktion neu. Die Zeile der Liste genügt dafür nicht: Ein neuer Link oder Brief ändert sie
 * nicht, und Inertia behält gleich gebliebene Props.
 */
function useDetails<T>(
    url: string | null,
    version: number,
): T | null | undefined {
    const [data, setData] = useState<T | null>();
    useEffect(() => {
        if (url === null) {
            return;
        }
        let current = true;
        void getJson<T>(url).then((loaded) => {
            if (current) {
                setData(loaded);
            }
        });

        return () => {
            current = false;
        };
    }, [url, version]);

    return data;
}

/**
 * «Zugang ansehen» (#916): was erledigt ist, was fehlt und was sich neu auslösen lässt. Keine E-Mail-Adresse (Auflage 2310). Der
 * Verlauf lädt erst auf Klick (Auflage 2311).
 */
export function ParentAccessDetails({
    row,
    version,
    problem,
    done,
    onAction,
    onClose,
}: {
    row: ParentAccessRow;
    /** Zahl der abgeschlossenen Aktionen auf der Seite */
    version: number;
    /** Meldung zur letzten Aktion, weil die Seite dahinter verdeckt ist */
    problem: string | null;
    /** Erfolg der letzten Aktion, ebenso */
    done: string | null;
    /** `row` mit dem Stand der geladenen Angaben, für Rückfrage und Druck */
    onAction: (kind: ParentAccessAction, row: ParentAccessRow) => void;
    onClose: () => void;
}) {
    const url = `/verwaltung/elternzugaenge/${row.id}`;
    const details = useDetails<Details>(url, version);
    const reasonId = useId();
    const linkActive = details
        ? details.link_sent_on !== null
        : row.link_active;
    const hasCode = details ? details.code_issued_on !== null : row.has_code;
    const actions = [
        {
            kind: 'confirm' as const,
            label: 'Bestätigung anfordern …',
            icon: Mail,
            key: 'confirm' as const,
        },
        {
            kind: 'send' as const,
            label: linkActive ? 'Neuen Link senden …' : 'Link senden …',
            icon: KeyRound,
            key: 'link' as const,
        },
        {
            kind: 'print' as const,
            label: hasCode ? 'Brief mit neuem Code …' : 'Brief mit Code …',
            icon: Printer,
            key: 'letter' as const,
        },
    ].map((action) => ({
        ...action,
        // die Liste kann älter sein als die eben geladenen Angaben (#952)
        possible: details
            ? details.blocked[action.key] === null
            : details === undefined
              ? false
              : row.can[action.key],
        reason: details?.blocked[action.key] ?? null,
    }));
    const reasons = [
        ...new Set(
            actions
                .map(({ reason }) => reason)
                .filter((reason): reason is string => reason !== null),
        ),
    ];

    return (
        <InputWindow
            open
            onOpenChange={(open) => (open ? undefined : onClose())}
            title={`Zugang von ${row.person}`}
            description={`${row.student}, Klasse ${row.class_name}${row.school ? `, ${row.school}` : ''}`}
            size="lg"
            footer={
                <Button variant="outline" onClick={onClose}>
                    Schliessen
                </Button>
            }
        >
            <div className="flex flex-col gap-6">
                {problem ? (
                    <Alert variant="destructive" announce>
                        {problem}
                    </Alert>
                ) : null}
                {done && !problem ? (
                    <Alert variant="success" announce>
                        {done}
                    </Alert>
                ) : null}
                {details === undefined ? (
                    <div role="status" aria-label="Angaben laden">
                        <Skeleton className="h-48 w-full" />
                    </div>
                ) : details === null ? (
                    <Alert variant="destructive" announce>
                        {UNREACHABLE}
                    </Alert>
                ) : (
                    <Facts details={details} />
                )}
                <section
                    aria-labelledby={`${reasonId}-titel`}
                    className="flex flex-col gap-3"
                >
                    <h3
                        id={`${reasonId}-titel`}
                        className="text-lg font-semibold"
                    >
                        Neu auslösen
                    </h3>
                    <div className="grid gap-2">
                        {actions.map(
                            ({ kind, label, icon: Icon, reason, possible }) => (
                                <Button
                                    key={kind}
                                    variant="outline"
                                    className="w-full justify-start"
                                    disabled={!possible}
                                    aria-describedby={
                                        reason === null ? undefined : reasonId
                                    }
                                    onClick={() =>
                                        onAction(kind, {
                                            ...row,
                                            link_active: linkActive,
                                            has_code: hasCode,
                                            without_letter:
                                                details?.without_letter ??
                                                row.without_letter,
                                        })
                                    }
                                >
                                    <Icon aria-hidden />
                                    {label}
                                </Button>
                            ),
                        )}
                    </div>
                    {reasons.length > 0 ? (
                        <ul
                            id={reasonId}
                            className="flex flex-col gap-1 text-sm text-muted-foreground"
                        >
                            {reasons.map((reason) => (
                                <li key={reason}>
                                    {reasons.length === 1 &&
                                    actions.every((a) => a.reason === reason)
                                        ? reason
                                        : `${actions
                                              .filter(
                                                  (a) => a.reason === reason,
                                              )
                                              .map((a) =>
                                                  a.label.replace(' …', ''),
                                              )
                                              .join(', ')}: ${reason}`}
                                </li>
                            ))}
                        </ul>
                    ) : null}
                </section>
                <Trail url={`${url}/verlauf`} version={version} />
            </div>
        </InputWindow>
    );
}

function Facts({ details: d }: { details: Details }) {
    const facts: [string, ReactNode][] = [
        [
            'E-Mail-Adresse',
            d.confirmed_on
                ? `bestätigt am ${formatDate(d.confirmed_on)}`
                : d.confirmation_requested_on
                  ? `Bestätigung angefordert am ${formatDate(d.confirmation_requested_on)}, noch offen`
                  : 'nicht bestätigt',
        ],
        [
            'Link',
            d.link_valid_until
                ? `${d.link_sent_on ? `gesendet am ${formatDate(d.link_sent_on)}, ` : ''}gültig bis ${formatDate(d.link_valid_until)}`
                : 'kein gültiger Link',
        ],
        [
            'Brief mit Code',
            d.without_letter
                ? 'nicht nötig, Anmeldung ohne Brief'
                : d.code_issued_on
                  ? `gedruckt am ${formatDate(d.code_issued_on)}${d.code_issued_by_office ? ', durch die Verwaltung' : ''}${d.code_valid_until ? `, gültig bis ${formatDate(d.code_valid_until)}` : ''}`
                  : 'nicht gedruckt',
        ],
        [
            'Letzte Anmeldung',
            d.last_used_on ? formatDate(d.last_used_on) : 'noch nie',
        ],
        [
            'Fehlversuche',
            `${d.failed_attempts} von ${d.lock_after}${d.locked_on ? `, gesperrt am ${formatDate(d.locked_on)}` : ''}`,
        ],
        ...(d.revoked_on
            ? ([['Widerrufen', `am ${formatDate(d.revoked_on)}`]] as [
                  string,
                  ReactNode,
              ][])
            : []),
    ];

    return (
        <dl className="divide-y divide-border rounded-lg border border-border">
            {facts.map(([term, value]) => (
                <div
                    key={term}
                    className="grid gap-x-4 px-4 py-2.5 sm:grid-cols-[11rem_1fr]"
                >
                    <dt className="text-muted-foreground">{term}</dt>
                    <dd className="font-medium">{value}</dd>
                </div>
            ))}
        </dl>
    );
}

function Trail({ url, version }: { url: string; version: number }) {
    const [open, setOpen] = useState(false);
    const trail = useDetails<Trail>(open ? url : null, version);
    const id = useId();

    return (
        <section className="flex flex-col items-start gap-3">
            <Button
                variant="outline"
                aria-expanded={open}
                aria-controls={open ? id : undefined}
                onClick={() => setOpen(!open)}
            >
                <History aria-hidden />
                {open ? 'Verlauf schliessen' : 'Verlauf anzeigen'}
            </Button>
            {open ? (
                <div id={id} className="flex w-full flex-col gap-3">
                    {trail === undefined ? (
                        <div role="status" aria-label="Verlauf laden">
                            <Skeleton className="h-24 w-full" />
                        </div>
                    ) : trail === null ? (
                        <Alert variant="destructive" announce>
                            {UNREACHABLE}
                        </Alert>
                    ) : trail.entries.length === 0 ? (
                        <p>Noch keine Einträge.</p>
                    ) : (
                        <ol
                            aria-label="Verlauf, neueste zuerst"
                            className="ml-1.5 flex flex-col gap-4 border-l-2 border-border pl-5"
                        >
                            {trail.entries.map((entry, index) => (
                                <li key={index} className="relative">
                                    <span
                                        aria-hidden
                                        className="absolute top-1.5 -left-[1.65rem] size-2.5 rounded-full bg-primary"
                                    />
                                    <span className="block font-medium">
                                        {entry.event}
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {formatDate(entry.on)}, {entry.by}
                                    </span>
                                </li>
                            ))}
                        </ol>
                    )}
                    <p className="text-sm text-muted-foreground">
                        {trail?.more ? 'Nur die neuesten 50 Einträge. ' : ''}
                        Einträge bleiben ein Jahr. Einzelne Anmeldungen der
                        Eltern zeigt der Verlauf nicht.
                    </p>
                </div>
            ) : null}
        </section>
    );
}
