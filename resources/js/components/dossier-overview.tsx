import { Alert, Badge, Button, ValueBadge } from '@eduksx/ui';
import { TextButton, useStil } from '@eduksx/ui/experimental';
import {
    ArrowRight,
    CalendarDays,
    ChevronRight,
    CircleAlert,
    FileText,
    Images,
    Layers,
    MessageCircle,
    ShieldCheck,
    UserRound,
    UserX,
    Users,
} from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { ConsentBadge, guardianName } from '@/components/dossier-guardians';
import { FormDocuments, decisionDocument } from '@/components/form-documents';
import type { FormDocument } from '@/components/form-documents';
import { HouseLabel } from '@/components/house-label';
import { IconCard } from '@/components/icon-card';
import { WishDetail } from '@/components/placement-wishes';
import { ReviewBadge } from '@/components/review-badge';
import type { DossierTab, DossierTask } from '@/lib/dossier-tasks';
import { initials } from '@/lib/dossier-text';
import { FOCUS_RING } from '@/lib/focus';
import { CONSENT } from '@/types/dossier';
import type { DossierProps } from '@/types/dossier';
import { formatDate } from '@/types/shared';

type Open = (tab: DossierTab, anchor?: string) => void;

/** Offene Aufgaben, farblich hervorgehoben; jede führt zu ihrer Stelle. Ohne Aufgaben erscheint nichts. */
export function DossierTasks({
    tasks,
    onOpen,
}: {
    tasks: DossierTask[];
    onOpen: Open;
}) {
    const classic = useStil() === 'klassisch';
    if (tasks.length === 0) {
        return null;
    }

    return (
        <section
            aria-labelledby="tasks-heading"
            className={
                classic
                    ? 'flex flex-col gap-2 rounded-lg border border-value-amber bg-value-amber-soft p-4 text-value-amber-foreground'
                    : 'flex flex-col gap-2 rounded-xl border border-value-amber bg-value-amber-soft p-4 text-value-amber-foreground sm:px-5'
            }
        >
            <h2
                id="tasks-heading"
                className="flex items-center gap-2 font-semibold"
            >
                <CircleAlert aria-hidden className="size-5 shrink-0" />
                {tasks.length === 1
                    ? '1 offene Aufgabe'
                    : `${tasks.length} offene Aufgaben`}
            </h2>
            <ul className="flex flex-col sm:flex-row sm:flex-wrap sm:gap-x-8">
                {tasks.map((task) => (
                    <li key={task.id}>
                        <button
                            type="button"
                            onClick={() => onOpen(task.tab, task.anchor)}
                            className={`inline-flex min-h-11 items-center gap-1.5 rounded-sm text-left text-sm font-medium underline underline-offset-4 ${FOCUS_RING}`}
                        >
                            {task.text}
                            <ArrowRight
                                aria-hidden
                                className="size-4 shrink-0"
                            />
                        </button>
                    </li>
                ))}
            </ul>
        </section>
    );
}

function More({
    onClick,
    children,
}: {
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <TextButton className="w-fit" onClick={onClick}>
            {children}
        </TextButton>
    );
}

/** Register «Übersicht» (#999): Zusammenfassung mit den Wegen in die übrigen Register, ohne eigene Eingaben. */
export function DossierOverview({
    dossier,
    contactProtection,
    error,
    hasPlacement,
    decideWishes,
    onOpen,
    onQuery,
    onSend,
}: {
    dossier: DossierProps;
    /** Knopf «Kontaktangaben schützen», nur mit Recht */
    contactProtection: ReactNode;
    /** Fehler einer Aktion, die von hier ausging */
    error?: string;
    hasPlacement: boolean;
    /** Darf ein Ergebnis zu Wünschen setzen */
    decideWishes: boolean;
    onOpen: Open;
    onQuery?: () => void;
    onSend?: () => void;
}) {
    const { student } = dossier;

    return (
        <>
            {error ? (
                <Alert variant="destructive" announce>
                    {error}
                </Alert>
            ) : null}
            <div className="grid gap-5 lg:grid-cols-2">
                {hasPlacement ? (
                    <PlacementCard dossier={dossier} onOpen={onOpen} />
                ) : null}
                <ClassCard
                    dossier={dossier}
                    decideWishes={decideWishes}
                    onOpen={onOpen}
                />
                <IconCard
                    icon={UserRound}
                    tone="sky"
                    title="Personalien"
                    action={
                        <More onClick={() => onOpen('personalien')}>
                            Alle Personalien anzeigen
                        </More>
                    }
                >
                    <dl className="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-2 text-sm">
                        <dt className="font-medium">Geburtsdatum</dt>
                        <dd>{formatDate(student.born_on)}</dd>
                        {student.nationality_code !== undefined ? (
                            <>
                                <dt className="font-medium">Nationalität</dt>
                                <dd>{student.nationality_code ?? '–'}</dd>
                            </>
                        ) : null}
                        {student.first_language_code !== undefined ? (
                            <>
                                <dt className="font-medium">Erstsprache</dt>
                                <dd>{student.first_language_code ?? '–'}</dd>
                            </>
                        ) : null}
                    </dl>
                    {student.personal ? (
                        <div className="mt-auto flex flex-wrap items-center gap-x-3 gap-y-1 border-t border-border pt-3">
                            <ShieldCheck
                                aria-hidden
                                className="size-5 text-primary"
                            />
                            {dossier.contact_protected ? (
                                <Badge variant="outline">
                                    Kontaktangaben geschützt
                                </Badge>
                            ) : contactProtection === null ? (
                                <span className="text-sm">
                                    Kontaktangaben nicht geschützt
                                </span>
                            ) : null}
                            {contactProtection}
                        </div>
                    ) : null}
                </IconCard>
                {student.personal ? (
                    <GuardiansCard
                        personal={student.personal}
                        onOpen={onOpen}
                    />
                ) : null}
                <DocumentsCard
                    dossier={dossier}
                    onOpen={onOpen}
                    onSend={onSend}
                />
                <ReviewCard
                    dossier={dossier}
                    onOpen={onOpen}
                    onQuery={onQuery}
                />
            </div>
            {dossier.not_entering.can_mark ? (
                <button
                    type="button"
                    onClick={() => onOpen('verwaltung', 'not-entering-heading')}
                    className={`flex min-h-14 w-full items-center gap-3 rounded-xl border border-border bg-card px-4 py-3 text-left text-card-foreground shadow-card hover:bg-muted sm:px-5 ${FOCUS_RING}`}
                >
                    <UserX aria-hidden className="size-5 text-primary" />
                    <span className="mr-auto font-title text-lg font-bold">
                        Nichteintritt in die Sekundarschule
                    </span>
                    <ChevronRight aria-hidden className="size-5" />
                </button>
            ) : null}
        </>
    );
}

function PlacementCard({
    dossier,
    onOpen,
}: {
    dossier: DossierProps;
    onOpen: Open;
}) {
    const decision = dossier.decisions?.[dossier.decisions.length - 1];

    return (
        <IconCard
            icon={Layers}
            tone="violet"
            title={
                decision
                    ? `Zuteilungsentscheid ${decision.stage}`
                    : 'Zuteilungsentscheid'
            }
            action={
                <ValueBadge color={dossier.submitted ? 'emerald' : 'slate'}>
                    {dossier.submitted ? 'Abgeschlossen' : 'In Bearbeitung'}
                </ValueBadge>
            }
        >
            {decision ? (
                <div>
                    <p className="font-title text-2xl font-bold">
                        {decision.division
                            ? `Abteilung ${decision.division}`
                            : 'Abteilung offen'}
                    </p>
                    {decision.levels ? (
                        <p className="text-sm">{decision.levels}</p>
                    ) : null}
                    <p className="mt-1">
                        {decision.parent_consent
                            ? `Eltern ${CONSENT[decision.parent_consent]}`
                            : 'Antwort der Eltern offen'}
                    </p>
                    {dossier.placement ? (
                        <p className="mt-1 text-sm">
                            Massgebend: {dossier.placement}
                        </p>
                    ) : null}
                </div>
            ) : (
                <p className="text-sm">
                    {!dossier.submitted
                        ? 'Die Klassenlehrperson hat das Formular noch nicht abgeschlossen.'
                        : dossier.review.decisions_visible
                          ? 'Keine Angaben vorhanden.'
                          : 'Abteilung und Antwort der Eltern sehen Sie mit Ihren Rechten nicht.'}
                </p>
            )}
            <ul className="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
                {decision ? (
                    <li className="flex items-center gap-2">
                        <MessageCircle
                            aria-hidden
                            className="size-5 text-primary"
                        />
                        {decision.talk_waived
                            ? 'Kein Gespräch gewünscht'
                            : decision.by_correspondence
                              ? 'Einigung auf dem Korrespondenzweg'
                              : decision.conversation_held_on
                                ? `Gespräch am ${formatDate(decision.conversation_held_on)}`
                                : 'Gespräch ohne Datum'}
                    </li>
                ) : null}
                <li className="flex items-center gap-2">
                    <CalendarDays aria-hidden className="size-5 text-primary" />
                    Frist {formatDate(dossier.due_on)}
                    {dossier.deadline_passed ? ' (abgelaufen)' : ''}
                </li>
            </ul>
            <div className="mt-auto">
                <More onClick={() => onOpen('zuteilung')}>
                    Zuteilung anzeigen
                </More>
            </div>
        </IconCard>
    );
}

function ClassCard({
    dossier,
    decideWishes,
    onOpen,
}: {
    dossier: DossierProps;
    decideWishes: boolean;
    onOpen: Open;
}) {
    const { class_assignment: assignment, wishes } = dossier;
    if (assignment === null && wishes === null) {
        return null;
    }
    const open = wishes?.filter((w) => w.outcome === 'open') ?? [];
    const shown = open.length > 0 ? open : (wishes ?? []);

    return (
        <IconCard
            icon={Users}
            tone="teal"
            title={
                assignment === null
                    ? 'Zuteilungswünsche'
                    : 'Klasseneinteilung Sek'
            }
        >
            {assignment !== null ? (
                <p className="font-title text-2xl font-bold">
                    {assignment.house ? (
                        <>
                            <HouseLabel name={assignment.house} />
                            {assignment.class
                                ? ` · Klasse ${assignment.class}`
                                : ' · Klasse offen'}
                        </>
                    ) : (
                        'Noch nicht eingeteilt'
                    )}
                </p>
            ) : null}
            {assignment?.division_changed ? (
                <p>
                    <ValueBadge color="amber">
                        Abteilung geändert seit Einteilung
                    </ValueBadge>
                </p>
            ) : null}
            {wishes !== null ? (
                <div className="mt-auto flex flex-col gap-2 border-t border-border pt-3 text-sm">
                    {shown.length === 0 ? <p>Keine Wünsche erfasst.</p> : null}
                    <ul className="flex flex-col gap-2">
                        {shown.slice(0, 3).map((w) => (
                            <li
                                key={w.id}
                                className="flex flex-wrap items-center gap-x-3 gap-y-1"
                            >
                                <ValueBadge
                                    color={
                                        w.outcome === 'open' ? 'amber' : 'slate'
                                    }
                                >
                                    {w.outcome === 'open'
                                        ? 'Wunsch offen'
                                        : w.outcome_label}
                                </ValueBadge>
                                <span className="min-w-0 wrap-anywhere">
                                    {w.kind_label}: <WishDetail wish={w} />
                                </span>
                            </li>
                        ))}
                    </ul>
                    {shown.length > 3 ? (
                        <p>und {shown.length - 3} weitere</p>
                    ) : null}
                    <More onClick={() => onOpen('zuteilung', 'wishes-heading')}>
                        {open.length > 0 && decideWishes
                            ? 'Wunsch prüfen'
                            : 'Wünsche anzeigen'}
                    </More>
                </div>
            ) : null}
        </IconCard>
    );
}

function GuardiansCard({
    personal,
    onOpen,
}: {
    personal: NonNullable<DossierProps['student']['personal']>;
    onOpen: Open;
}) {
    const consent = personal.image_consent;

    return (
        <IconCard icon={Users} tone="sky" title="Erziehungsberechtigte">
            {personal.guardians.length === 0 ? (
                <p className="text-sm">Keine erfasst.</p>
            ) : (
                <ul className="divide-y divide-border">
                    {personal.guardians.map((g) => (
                        <li key={g.position}>
                            <button
                                type="button"
                                onClick={() => onOpen('eltern')}
                                className={`flex min-h-12 w-full items-center gap-3 rounded-sm py-1.5 text-left text-sm hover:underline ${FOCUS_RING}`}
                            >
                                <span
                                    aria-hidden
                                    className="flex size-9 shrink-0 items-center justify-center rounded-full bg-value-sky-soft font-semibold text-value-sky-foreground"
                                >
                                    {initials(g.first_name, g.last_name)}
                                </span>
                                <span className="mr-auto min-w-0 wrap-anywhere">
                                    <span className="font-medium">
                                        {guardianName(g)}
                                    </span>{' '}
                                    · {g.relationship}
                                    {g.no_delivery ? ' · keine Zustellung' : ''}
                                </span>
                                <ChevronRight
                                    aria-hidden
                                    className="size-4 shrink-0"
                                />
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <div className="mt-auto flex flex-col gap-2 border-t border-border pt-3 text-sm">
                <p className="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <Images aria-hidden className="size-5 text-primary" />
                    <span className="mr-auto font-semibold">
                        Bildverwendung
                    </span>
                    {consent.answered} von {consent.persons} Antworten
                </p>
                <dl className="grid gap-2">
                    {(
                        [
                            ['Aufnahmen', consent.recording],
                            ['Weitergabe in der Klasse', consent.sharing],
                        ] as const
                    ).map(([label, value]) => (
                        <div
                            key={label}
                            className="flex flex-wrap items-center justify-between gap-2"
                        >
                            <dt>{label}</dt>
                            <dd>
                                <ConsentBadge value={value} />
                            </dd>
                        </div>
                    ))}
                </dl>
            </div>
        </IconCard>
    );
}

function DocumentsCard({
    dossier,
    onOpen,
    onSend,
}: {
    dossier: DossierProps;
    onOpen: Open;
    onSend?: () => void;
}) {
    const base = `/verwaltung/kinder/${dossier.student.id}`;
    const active = dossier.not_entering.at === null;
    const documents: FormDocument[] = active
        ? [
              ...(dossier.decisions && dossier.school_form
                  ? [
                        {
                            label: 'Formular der Sekundarschule',
                            href: `${base}/formular.pdf`,
                        },
                    ]
                  : []),
              ...(dossier.decision_pdfs ? (dossier.decisions ?? []) : []).map(
                  (d) =>
                      decisionDocument(
                          base,
                          d.stage === 2 ? 2 : 1,
                          dossier.forms_v8,
                      ),
              ),
          ]
        : [];
    const signatures = (['form', 'ze2', 'special_needs'] as const)
        .map((kind) => dossier.signatures[kind])
        .filter((s) => s !== undefined);

    return (
        <IconCard
            icon={FileText}
            tone="violet"
            title="Dokumente & Unterschriften"
        >
            <FormDocuments documents={documents} />
            {documents.length === 0 ? (
                <p className="text-sm">
                    {active
                        ? 'Noch keine Dokumente zum Ansehen.'
                        : 'Die Dokumente sind gelöscht.'}
                </p>
            ) : null}
            {dossier.submitted && active ? (
                <ul className="flex flex-col gap-1 text-sm">
                    {signatures.map((s) => (
                        <li key={s.kind}>
                            <span className="font-medium">{s.label}:</span>{' '}
                            {s.onsite_signed_on
                                ? `vor Ort unterschrieben am ${formatDate(s.onsite_signed_on)}`
                                : s.status_label}
                        </li>
                    ))}
                </ul>
            ) : null}
            <div className="mt-auto flex flex-wrap items-center justify-between gap-3">
                <More onClick={() => onOpen('dokumente')}>
                    Alle Dokumente anzeigen
                </More>
                {onSend ? (
                    <Button onClick={onSend}>
                        {dossier.signatures.form.sent_at === null
                            ? 'Formular senden'
                            : 'Formular erneut senden'}
                    </Button>
                ) : null}
            </div>
        </IconCard>
    );
}

function ReviewCard({
    dossier,
    onOpen,
    onQuery,
}: {
    dossier: DossierProps;
    onOpen: Open;
    onQuery?: () => void;
}) {
    const { review, exit_outcome: outcome } = dossier;

    return (
        <IconCard icon={ShieldCheck} tone="emerald" title="Prüfstand">
            <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
                {review.state === 'none' ? (
                    <p>Zu prüfen, sobald das Formular abgeschlossen ist.</p>
                ) : (
                    <p className="flex flex-wrap items-center gap-2">
                        <ReviewBadge state={review.state} />
                        {review.reviewed_at
                            ? `am ${formatDate(review.reviewed_at)}`
                            : null}
                    </p>
                )}
                {onQuery ? (
                    <Button variant="outline" onClick={onQuery}>
                        Rückfrage …
                    </Button>
                ) : null}
            </div>
            {outcome ? (
                <div className="border-t border-border pt-3 text-sm">
                    <p className="font-semibold">Resultat nach dem Abschluss</p>
                    <p>
                        {outcome.label ??
                            (outcome.not_placed
                                ? 'Nicht einzuteilen'
                                : 'Kein Resultat')}
                    </p>
                </div>
            ) : null}
            <div className="mt-auto">
                <More onClick={() => onOpen('verwaltung')}>
                    {outcome?.editable
                        ? 'Prüfen und Resultat erfassen'
                        : 'Verwaltung anzeigen'}
                </More>
            </div>
        </IconCard>
    );
}
