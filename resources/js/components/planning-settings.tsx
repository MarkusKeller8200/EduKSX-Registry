import { usePage } from '@inertiajs/react';
import { Badge, Button, Card } from '@eduksx/ui';
import { TextButton } from '@eduksx/ui/experimental';
import {
    CalendarDays,
    Clock,
    KeyRound,
    LockKeyhole,
    Trash2,
    Users,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { Fragment, useId } from 'react';
import type { ReactNode } from 'react';
import {
    type ContactKey,
    contactSummary,
    modelSummary,
    type Planning,
    type PlanningEdit,
} from '@/components/planning-checklist';
import { TextLink } from '@/components/text-link';
import type { PlanningRound } from '@/types/planning-round';
import { formatDate, type SharedProps } from '@/types/shared';

export type DataDeletion = {
    proposed_on: string;
    due: boolean;
    count: number;
};

const CONTACTS: { key: ContactKey; label: string }[] = [
    { key: 'administration_contact', label: 'Administration' },
    { key: 'technology_contact', label: 'Technik' },
];

/** Läuft die Einschulung, und haben andere Zugang? */
export const isAccessible = (round: PlanningRound): boolean =>
    round.status === 'open' && !round.access_ended && round.held_since === null;

/** Wer von aussen Zugang hat und bis wann */
export function accessText(round: PlanningRound): string {
    if (!isAccessible(round)) {
        return 'keiner';
    }

    return round.reopened
        ? `nur neu eingeladene Personen, spätestens bis ${formatDate(round.last_access_on)}`
        : `Schulgemeinden, Klassenlehrpersonen und Eltern: endet mit dem Abschluss, spätestens am ${formatDate(round.access_ends_on)}`;
}

/** Reiter «Einstellungen» der Planung (#619). Ohne Recht fehlen die Aktionen, die Angaben bleiben lesbar. */
export function PlanningSettings({
    round,
    planning,
    dataDeletion,
    complete,
    onEditRound,
    onEditPlanning,
    onRemind,
    onOpen,
    onClose,
    onReopen,
    onDelete,
}: {
    round: PlanningRound;
    planning: Planning;
    dataDeletion: DataDeletion | null;
    complete: boolean;
    onEditRound?: (part: 'year' | 'deadlines') => void;
    onEditPlanning?: (edit: PlanningEdit) => void;
    onRemind?: () => void;
    onOpen?: () => void;
    onClose?: () => void;
    onReopen?: () => void;
    onDelete: () => void;
}) {
    const { auth } = usePage<SharedProps>().props;
    const can = (right: string) => auth?.can[right] === true;
    const page = `/verwaltung/einschulungen/${round.id}`;
    const draft = round.status === 'draft';
    const accessible = isAccessible(round);

    return (
        <div className="grid items-start gap-5 lg:grid-cols-2">
            <SettingsCard
                icon={CalendarDays}
                title="Schuljahr und Status"
                action={
                    onEditRound ? (
                        <TextButton
                            aria-label="Schuljahr und Bezeichnung bearbeiten"
                            onClick={() => onEditRound('year')}
                        >
                            Bearbeiten
                        </TextButton>
                    ) : null
                }
            >
                <Facts
                    rows={[
                        ['Bezeichnung', round.name],
                        ['Schuljahr', round.school_year],
                        [
                            'Status',
                            <Badge key="status" variant="outline">
                                {round.status_label}
                            </Badge>,
                        ],
                        [
                            'Sekundarstufenmodell',
                            <span
                                key="modell"
                                className="flex flex-wrap items-center gap-x-3"
                            >
                                {modelSummary(planning.model)}
                                {onEditPlanning && draft ? (
                                    <TextButton
                                        className="w-fit"
                                        aria-label="Sekundarstufenmodell bearbeiten"
                                        onClick={() =>
                                            onEditPlanning('school_model')
                                        }
                                    >
                                        Ändern
                                    </TextButton>
                                ) : null}
                            </span>,
                        ],
                    ]}
                />
            </SettingsCard>

            <SettingsCard
                icon={Clock}
                title="Fristen und Erinnerungen"
                action={
                    onEditRound ? (
                        <TextButton
                            aria-label="Fristen und Erinnerung bearbeiten"
                            onClick={() => onEditRound('deadlines')}
                        >
                            Bearbeiten
                        </TextButton>
                    ) : null
                }
            >
                <Facts
                    rows={[
                        [
                            'Frist Zuteilungsentscheid 1',
                            formatDate(round.submission_due_on),
                        ],
                        [
                            'Frist Zuteilungsentscheid 2',
                            formatDate(round.second_submission_due_on),
                        ],
                        [
                            'Frist Einteilungsgesuche',
                            formatDate(round.placement_requests_due_on),
                        ],
                        [
                            'Erinnerung',
                            round.reminder_days_before === null
                                ? 'keine automatische'
                                : `${round.reminder_days_before} Tage vor der Frist`,
                        ],
                        [
                            'Formulare offen',
                            String(round.open_students_count ?? '–'),
                        ],
                    ]}
                />
                {onRemind && accessible ? (
                    <div>
                        <Button variant="outline" onClick={onRemind}>
                            Offene Klassen erinnern
                        </Button>
                    </div>
                ) : null}
            </SettingsCard>

            <SettingsCard icon={Users} title="Verantwortlichkeiten">
                <Facts
                    rows={CONTACTS.map(({ key, label }) => {
                        const summary = contactSummary(
                            planning.contacts?.[key],
                        );
                        const missing =
                            (planning.points.find((p) => p.key === key)?.missing
                                .length ?? 0) > 0;

                        return [
                            label,
                            <span
                                key={key}
                                className="flex flex-wrap items-center gap-x-3 gap-y-1 wrap-anywhere"
                            >
                                {/* Namen liefert der Server nur mit Schreibrecht */}
                                {summary !== null ? (
                                    breakableMail(summary)
                                ) : missing ? (
                                    <Badge variant="warning">
                                        Person fehlt
                                    </Badge>
                                ) : planning.contacts ? (
                                    'keine Person'
                                ) : (
                                    'nur mit Schreibrecht sichtbar'
                                )}
                                {onEditPlanning ? (
                                    <TextButton
                                        className="w-fit"
                                        aria-label={`${label}: ${missing ? 'Person wählen' : 'Person ändern'}`}
                                        onClick={() => onEditPlanning(key)}
                                    >
                                        {missing ? 'Person wählen' : 'Ändern'}
                                    </TextButton>
                                ) : null}
                            </span>,
                        ];
                    })}
                />
            </SettingsCard>

            <SettingsCard icon={KeyRound} title="Zugangsberechtigungen">
                <Facts
                    rows={[
                        ['Zugang für andere', accessText(round)],
                        [
                            'Zugänge gültig bis',
                            formatDate(round.links_valid_until_on),
                        ],
                    ]}
                />
                <div className="flex flex-wrap gap-x-5 gap-y-1">
                    {can('organizations.write') ? (
                        <TextLink href="/verwaltung/schulen">
                            Schulgemeinden
                        </TextLink>
                    ) : null}
                    {can('placement_decisions.read') ? (
                        <TextLink href={`${page}/klassen`}>
                            Klassen und Zugänge
                        </TextLink>
                    ) : null}
                    {can('parent_access.write') ? (
                        <TextLink href={`${page}/elternzugaenge`}>
                            Elternzugänge
                        </TextLink>
                    ) : null}
                </div>
            </SettingsCard>

            <SettingsCard
                icon={LockKeyhole}
                title={
                    draft
                        ? 'Einschulung eröffnen'
                        : round.status === 'closed'
                          ? 'Einschulung wieder öffnen'
                          : 'Einschulung abschliessen'
                }
            >
                <p className="text-sm">
                    {draft
                        ? 'Erst nach dem Eröffnen lassen sich Schulgemeinden und Klassenlehrpersonen einladen. Dazu müssen alle Punkte der Planung bestätigt sein.'
                        : round.status === 'closed'
                          ? 'Für Korrekturen lässt sich die Einschulung 30 Tage lang wieder öffnen. Frühere Zugänge bleiben beendet.'
                          : 'Mit dem Abschluss enden alle Zugänge, und die Angaben sind nur noch lesbar.'}
                </p>
                {onOpen ? (
                    <div>
                        <Button disabled={!complete} onClick={onOpen}>
                            Einschulung eröffnen
                        </Button>
                    </div>
                ) : null}
                {onClose ? (
                    <div>
                        <Button variant="destructive" onClick={onClose}>
                            Einschulung abschliessen
                        </Button>
                    </div>
                ) : null}
                {onReopen ? (
                    <div>
                        <Button variant="outline" onClick={onReopen}>
                            Wieder öffnen …
                        </Button>
                    </div>
                ) : null}
                {!can('transition_rounds.open_close') ? (
                    <p className="text-sm text-muted-foreground">
                        Das kann eine Person mit dem Recht «Übertritt eröffnen,
                        abschliessen und wieder öffnen».
                    </p>
                ) : null}
            </SettingsCard>

            {dataDeletion !== null ? (
                <SettingsCard icon={Trash2} title="Übertrittsdaten löschen">
                    <DataDeletionText
                        dataDeletion={dataDeletion}
                        onDelete={onDelete}
                    />
                </SettingsCard>
            ) : null}
        </div>
    );
}

/** Erklärung und Knopf «Übertrittsdaten löschen» */
export function DataDeletionText({
    dataDeletion,
    onDelete,
}: {
    dataDeletion: DataDeletion;
    onDelete: () => void;
}) {
    return (
        <>
            <p className="text-sm">
                Die Schullaufbahn wird nicht über die Registry geführt. Die
                Übertrittsdaten dieser Einschulung löscht die Registry 3 Monate
                nach Beginn des Sek-Schuljahrs selbst, auch wenn sie noch nicht
                exportiert sind. Bitte vorher exportieren und die
                Zuteilungsentscheide im Schülerdossier ablegen. Von Hand löschen
                lassen sie sich hier nach dem Abschluss der Einschulung,
                frühestens 30 Tage nach Beginn des Sek-Schuljahrs.
            </p>
            {dataDeletion.count === 0 ? (
                <p className="text-sm">
                    Zu dieser Einschulung sind keine Kinder erfasst.
                </p>
            ) : dataDeletion.due ? (
                <>
                    <p className="text-sm">
                        {dataDeletion.count === 1
                            ? '1 Kind ist'
                            : `${dataDeletion.count} Kinder sind`}{' '}
                        zum Löschen vorgeschlagen. Kinder mit laufendem Rekurs
                        bleiben.
                    </p>
                    <div>
                        <Button variant="outline" onClick={onDelete}>
                            Übertrittsdaten löschen
                        </Button>
                    </div>
                </>
            ) : (
                <p className="text-sm">
                    Zum Löschen vorgeschlagen ab{' '}
                    {formatDate(dataDeletion.proposed_on)}.
                </p>
            )}
        </>
    );
}

/** Lange E-Mail-Adressen zuerst vor dem @ umbrechen, nicht mitten im Wort. */
function breakableMail(text: string): ReactNode {
    const [before, ...after] = text.split('@');

    return (
        <span>
            {before}
            {after.map((part, index) => (
                <Fragment key={index}>
                    <wbr />@{part}
                </Fragment>
            ))}
        </span>
    );
}

function SettingsCard({
    icon: Icon,
    title,
    action,
    children,
}: {
    icon: LucideIcon;
    title: string;
    action?: ReactNode;
    children: ReactNode;
}) {
    const headingId = useId();

    return (
        <Card
            aria-labelledby={headingId}
            className="flex h-full flex-col gap-4 p-4 sm:p-5 last:odd:lg:col-span-2"
        >
            <div className="flex items-center justify-between gap-3">
                <h2
                    id={headingId}
                    className="flex items-center gap-3 font-title text-xl font-bold"
                >
                    <Icon className="size-5 shrink-0" aria-hidden />
                    {title}
                </h2>
                {action}
            </div>
            {children}
        </Card>
    );
}

export function Facts({ rows }: { rows: [string, ReactNode][] }) {
    return (
        <dl className="grid grid-cols-1 gap-x-6 gap-y-1 text-sm sm:grid-cols-[12rem_1fr] sm:gap-y-3">
            {rows.map(([label, value]) => (
                <div key={label} className="contents">
                    <dt className="text-muted-foreground">{label}</dt>
                    <dd className="mb-2 font-medium sm:mb-0">{value}</dd>
                </div>
            ))}
        </dl>
    );
}
