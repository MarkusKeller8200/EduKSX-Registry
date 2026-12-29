import { Head, Link, router, usePage } from '@inertiajs/react';
import { Alert, AlertDialog, Badge } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import {
    CalendarCheck,
    CalendarClock,
    Folder,
    UserPlus,
} from '@eduksx/ui/lucide';
import { useState, type ReactNode } from 'react';
import { noticeMails } from '@/lib/second-talk';
import { MailPreview } from '@/components/mail-preview';
import { PageSection } from '@/components/page-layout';
import { PageTabs, usePageTab, type PageTab } from '@/components/page-tabs';
import { PictureHero } from '@/components/picture-hero';
import { isPending } from '@/components/review-badge';
import {
    Figure,
    ReviewFigures,
    ReviewPanel,
    ReviewTable,
} from '@/components/review-list';
import { RoundPicker } from '@/components/round-picker';
import { RuleDetails } from '@/components/rule-notes';
import { Notices } from '@/components/second-talk-notices';
import { InviteDialog } from '@/components/second-talk-parts';
import {
    focusPlan,
    PlanningPanel,
    PlanningTable,
} from '@/components/second-talk-planning';
import {
    RequestsPanel,
    RequestsTable,
} from '@/components/second-talk-requests';
import { TALK_STATE, TALK_STATES } from '@/components/second-talk-state';
import { TalkTeachers } from '@/components/second-talk-teachers';
import { useReviewList } from '@/hooks/use-review-list';
import { useTalkList, type TalkList } from '@/hooks/use-talk-list';
import AdminLayout from '@/layouts/admin-layout';
import type { ReviewRow, ReviewSelection } from '@/types/form-review';
import type {
    ListedTeacher,
    TalkActions,
    TalkCase,
    TalkRequest,
    TalkTeacher,
} from '@/types/second-talk';
import { formatDate, type SharedProps } from '@/types/shared';

const TITLE = 'Zweitgespräche & ZE2';

const RULES = [
    ...TALK_STATES.map(
        (state) => `${TALK_STATE[state].label}: ${TALK_STATE[state].meaning}`,
    ),
    'Die Klassenlehrperson legt den Termin nach dem Vorgespräch fest und lädt die Eltern ein. Sie können ihn auch selbst eintragen.',
];

type Round = {
    id: string;
    name: string;
    status: string;
    second_talk_report_due_on: string | null;
    second_talks_from_on: string | null;
    second_submission_due_on: string | null;
};

type Props = {
    round: Round;
    rounds: { id: string; school_year: string }[];
    /** null: ohne Recht auf die Fälle */
    students: TalkCase[] | null;
    requests: TalkRequest[] | null;
    pending: number;
    teachers: TalkTeacher[];
    parent_mail: boolean;
    /** null: ohne Recht auf die Prüfliste */
    reviews: ReviewRow[] | null;
    selection: ReviewSelection | null;
    /** null: ohne Recht auf die Liste der Lehrpersonen */
    listed_teachers: ListedTeacher[] | null;
    houses: { id: string; name: string }[];
    divisions: string[];
    allowed_domains: string[];
    /** darf die Schulhäuser der Sek bzw. die Schulen der Gemeinden bearbeiten */
    can_houses: boolean;
    can_schools: boolean;
};

/** Fehlende Stammdaten: was fehlt, wozu es nötig ist und wo es erfasst wird */
function MissingMasterData({
    href,
    link,
    children,
}: {
    href: string | null;
    link: string;
    children: ReactNode;
}) {
    return (
        <Alert variant="warning">
            {children}{' '}
            {href ? (
                <Link href={href} className="underline underline-offset-4">
                    {link}
                </Link>
            ) : null}
        </Alert>
    );
}

/**
 * Zweitgespräche & ZE2 (#702): Anfragen, Gesprächsplanung, Mitteilungen, Formularprüfung und Lehrpersonen auf einer Seite.
 * Jedes Register erscheint nur mit seinem Recht; die Daten dazu liefert der Server sonst gar nicht.
 */
export default function SecondTalks(props: Props) {
    const { round, students, listed_teachers: listed } = props;
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const classic = useStil() === 'klassisch';
    const list = useTalkList(students ?? []);
    const editable = round.status !== 'closed';
    const [tab, setTab] = usePageTab([
        // zuerst offen: die Gesprächsplanung
        ...(students ? ['planung', 'anfragen', 'mitteilungen'] : []),
        ...(props.reviews ? ['pruefung'] : []),
        ...(listed ? ['lehrpersonen'] : []),
    ]);
    const [notifying, setNotifying] = useState<TalkCase | null>(null);
    const [inviting, setInviting] = useState<TalkCase | null>(null);
    const [notifyingAll, setNotifyingAll] = useState(false);
    const actions: TalkActions = {
        editable,
        parentMail: props.parent_mail,
        edited: list.edited,
        onNotify: setNotifying,
        onInvite: setInviting,
    };
    const plan = (id: string) =>
        list.open(id, () => {
            list.reset();
            setTab('planung');
            if (classic) {
                list.setEditing(id);
            } else {
                // nach dem Aufbau des Registers
                window.setTimeout(focusPlan);
            }
        });
    const error =
        errors.invitation ??
        errors.teacher ??
        errors.second_talk_request ??
        errors.plan ??
        errors.lock_version;
    const withoutHead = (students ?? []).filter(
        (row) => !row.cancelled && row.primary_heads.length === 0,
    ).length;
    const tabs: PageTab[] = [];
    if (students) {
        const requests = props.requests ?? [];
        const Requests = classic ? RequestsTable : RequestsPanel;
        const Planning = classic ? PlanningTable : PlanningPanel;
        tabs.push(
            {
                id: 'anfragen',
                title: 'Anfragen',
                count: requests.filter((r) => r.status === 'open').length,
                content: (
                    <Requests
                        requests={requests}
                        editable={editable}
                        plannable={(id) =>
                            students.some((s) => s.id === id && !s.cancelled)
                        }
                        onPlan={plan}
                    />
                ),
            },
            {
                id: 'planung',
                title: 'Gesprächsplanung',
                count: list.unassigned,
                content: (
                    <Planning
                        list={list}
                        teachers={props.teachers}
                        note={schedule(round)}
                        {...actions}
                    />
                ),
            },
            {
                id: 'mitteilungen',
                title: 'Mitteilungen',
                count: props.pending,
                content: (
                    <Notices
                        students={students}
                        pending={props.pending}
                        onNotifyAll={() => setNotifyingAll(true)}
                        {...actions}
                    />
                ),
            },
        );
    }
    if (props.reviews && props.selection) {
        tabs.push({
            id: 'pruefung',
            title: 'Formularprüfung',
            count: props.reviews.filter((r) => isPending(r.state)).length,
            content: (
                <Reviews
                    round={round}
                    rows={props.reviews}
                    selection={props.selection}
                />
            ),
        });
    }
    if (listed) {
        tabs.push({
            id: 'lehrpersonen',
            title: 'Lehrpersonen',
            count: listed.length,
            content: (
                <TalkTeachers
                    roundId={round.id}
                    teachers={listed}
                    houses={props.houses}
                    divisions={props.divisions}
                    allowedDomains={props.allowed_domains}
                    editable={editable}
                />
            ),
        });
    }

    return (
        <AdminLayout>
            <Head title={`${TITLE} – ${round.name}`} />
            <PictureHero
                eyebrow={round.name}
                title={TITLE}
                page="decision_2"
                back={{ href: '/verwaltung/zuteilung', label: 'Zuteilung' }}
                badges={
                    classic ? (
                        <ClassicBadges
                            round={round}
                            list={students ? list : null}
                        />
                    ) : (
                        <p>
                            Zuteilungsentscheid 2: vom Gespräch bis zur Prüfung
                        </p>
                    )
                }
                tools={
                    <RoundPicker
                        rounds={props.rounds}
                        current={round.id}
                        href={(id) => `/verwaltung/einschulungen/${id}/ze2`}
                    />
                }
            />
            {!editable ? (
                <Alert variant="info">
                    Die Einschulung ist abgeschlossen. Alle Angaben sind nur
                    noch lesbar.
                </Alert>
            ) : null}
            {error ? (
                <Alert variant="destructive" announce>
                    {error}
                </Alert>
            ) : null}
            {editable && listed && props.houses.length === 0 ? (
                <MissingMasterData
                    href={
                        props.can_houses
                            ? `/verwaltung/einschulungen/${round.id}/sek-klassen`
                            : null
                    }
                    link="Schulhäuser und Sek-Klassen öffnen"
                >
                    Es sind noch keine Schulhäuser der Sekundarschule erfasst.
                    Erst damit lassen sich die Lehrpersonen einem Schulhaus und
                    die Anfragen einer Schulleitung zuordnen.
                </MissingMasterData>
            ) : null}
            {editable && withoutHead > 0 ? (
                <MissingMasterData
                    href={props.can_schools ? '/verwaltung/schulen' : null}
                    link="Schulen öffnen"
                >
                    {withoutHead === 1
                        ? 'Bei einem Kind fehlt die Schulleitung der Primarschule.'
                        : `Bei ${withoutHead} Kindern fehlt die Schulleitung der Primarschule.`}{' '}
                    Sie erhält darum keine Mitteilung zum Zweitgespräch. Die
                    Schulleitung wird beim Schulhaus der Schulgemeinde erfasst,
                    durch Sie oder durch die Schulverwaltung der Primarschule.
                </MissingMasterData>
            ) : null}
            {students && !classic ? (
                <TalkFigures
                    round={round}
                    list={list}
                    active={tab === 'planung'}
                    onFilter={(filter) => {
                        list.setFilter(filter);
                        setTab('planung');
                    }}
                />
            ) : null}
            <Frame classic={classic}>
                <PageTabs
                    label={TITLE}
                    value={tab}
                    onChange={setTab}
                    tabs={tabs}
                />
            </Frame>
            {students && !classic ? (
                <RuleDetails title="Was die Stände bedeuten" rules={RULES} />
            ) : null}
            <AlertDialog
                open={list.discard !== null}
                onOpenChange={(open) => (open ? null : list.keep())}
                title="Eingaben verwerfen?"
                description={`Die Planung für ${list.current?.name ?? ''} ist noch nicht gespeichert.`}
                confirmLabel="Verwerfen"
                onConfirm={() => {
                    list.discard?.();
                    list.keep();
                }}
            />
            <AlertDialog
                open={notifying !== null}
                onOpenChange={(open) => (open ? null : setNotifying(null))}
                title="Mitteilung senden?"
                description={`Eine E-Mail ohne Link geht an ${notifying?.plan?.secondary_teacher_name ?? ''} und die Klassenlehrpersonen der Klasse ${notifying?.class ?? ''}, mit der Adresse der jeweils anderen für das Vorgespräch.${notifying?.primary_heads.some((h) => h.reachable) ? ' Die Schulleitung Primar erhält die Angaben zum Gespräch.' : ' An die Schulleitung Primar geht nichts.'}`}
                confirmLabel="Senden"
                onConfirm={() => {
                    if (notifying) {
                        router.post(
                            `/verwaltung/kinder/${notifying.id}/gespraech/planung/mitteilung`,
                            {},
                            { preserveScroll: true },
                        );
                    }
                    setNotifying(null);
                }}
            >
                {notifying ? (
                    <MailPreview mails={noticeMails(notifying)} />
                ) : null}
            </AlertDialog>
            <InviteDialog
                key={`invite-${inviting?.id ?? 'none'}`}
                row={inviting}
                onClose={() => setInviting(null)}
            />
            <AlertDialog
                open={notifyingAll}
                onOpenChange={setNotifyingAll}
                title="Mitteilungen senden?"
                description={`Für ${props.pending} Planungen ohne bisherige Mitteilung geht je eine E-Mail ohne Link an die Lehrperson der Sekundarschule, die Klassenlehrpersonen und, soweit erfasst, die Schulleitung Primar.`}
                confirmLabel="Senden"
                onConfirm={() => {
                    router.post(
                        `/verwaltung/einschulungen/${round.id}/ze2/mitteilungen`,
                        {},
                        { preserveScroll: true },
                    );
                    setNotifyingAll(false);
                }}
            >
                <MailPreview mails={noticeMails(null)} />
            </AlertDialog>
        </AdminLayout>
    );
}

/** «Klassisch» behält den Abschnitt mit Erklärung am Rand. */
function Frame({
    classic,
    children,
}: {
    classic: boolean;
    children: ReactNode;
}) {
    return classic ? (
        <PageSection
            number={1}
            title="Zweitgespräche und Prüfstand"
            panel={false}
            description={RULES.map((rule) => (
                <p key={rule}>{rule}</p>
            ))}
        >
            {children}
        </PageSection>
    ) : (
        children
    );
}

function ClassicBadges({
    round,
    list,
}: {
    round: Round;
    list: TalkList | null;
}) {
    const dates = [
        ['Meldung ohne Einigung bis', round.second_talk_report_due_on],
        ['Zweitgespräche ab', round.second_talks_from_on],
        ['Frist ZE2', round.second_submission_due_on],
    ].filter(([, date]) => date !== null);

    return (
        <>
            {list ? (
                <>
                    <Badge variant="outline">
                        {list.cases === 1 ? '1 Fall' : `${list.cases} Fälle`}
                    </Badge>
                    <Badge variant="outline">
                        {list.unassigned} Zuweisung offen
                    </Badge>
                    <Badge variant="outline">
                        {list.dated === 1
                            ? '1 Termin geplant'
                            : `${list.dated} Termine geplant`}
                    </Badge>
                </>
            ) : null}
            {dates.map(([label, date]) => (
                <Badge key={label} variant="outline">
                    {label} {formatDate(date)}
                </Badge>
            ))}
        </>
    );
}

const schedule = (round: Round) =>
    [
        round.second_talk_report_due_on
            ? `Meldung ohne Einigung bis ${formatDate(round.second_talk_report_due_on)}`
            : null,
        round.second_talks_from_on
            ? `Zweitgespräche ab ${formatDate(round.second_talks_from_on)}`
            : null,
    ]
        .filter(Boolean)
        .join(' · ');

/** Kennzahlen; ein Klick filtert die Gesprächsplanung. */
function TalkFigures({
    round,
    list,
    active,
    onFilter,
}: {
    round: Round;
    list: TalkList;
    /** Gesprächsplanung offen */
    active: boolean;
    onFilter: (filter: string) => void;
}) {
    const pressed = (filter: string) => active && list.filter === filter;
    const toggle = (filter: string) =>
        onFilter(pressed(filter) ? 'all' : filter);

    return (
        <div
            role="group"
            aria-label="Gesprächsplanung filtern"
            className="grid grid-cols-2 gap-2 rounded-xl border border-border bg-card p-2 text-card-foreground shadow-card xl:grid-cols-4"
        >
            <Figure
                icon={Folder}
                iconClass="bg-value-emerald-soft text-value-emerald-foreground"
                label={list.cases === 1 ? 'Fall' : 'Fälle'}
                count={list.cases}
                pressed={pressed('all')}
                onClick={() => onFilter('all')}
            />
            <Figure
                icon={UserPlus}
                iconClass="bg-value-sky-soft text-value-sky-foreground"
                label="Zuweisung offen"
                count={list.unassigned}
                pressed={pressed('unassigned')}
                onClick={() => toggle('unassigned')}
            />
            <Figure
                icon={CalendarCheck}
                iconClass="bg-value-teal-soft text-value-teal-foreground"
                label={list.dated === 1 ? 'Termin geplant' : 'Termine geplant'}
                count={list.dated}
                pressed={pressed('dated')}
                onClick={() => toggle('dated')}
            />
            <Figure
                icon={CalendarClock}
                iconClass="bg-value-orange-soft text-value-orange-foreground"
                label="Frist ZE2"
                count={formatDate(round.second_submission_due_on)}
            />
        </div>
    );
}

/** Register «Formularprüfung»: dieselbe Prüfliste wie beim Zuteilungsentscheid 1, nur mit den ZE2-Formularen */
function Reviews({
    round,
    rows,
    selection,
}: {
    round: Round;
    rows: ReviewRow[];
    selection: ReviewSelection;
}) {
    const { auth } = usePage<SharedProps>().props;
    const list = useReviewList(round.id, rows, selection, true);
    const editable =
        auth?.can['transition_rounds.write'] === true &&
        round.status !== 'closed';

    return useStil() === 'klassisch' ? (
        <ReviewTable list={list} editable={editable} />
    ) : (
        <div className="flex flex-col gap-4">
            <ReviewFigures list={list} />
            <ReviewPanel list={list} editable={editable} />
        </div>
    );
}
