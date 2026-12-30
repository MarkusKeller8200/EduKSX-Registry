import { router } from '@inertiajs/react';
import {
    Badge,
    Button,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
    VALUE_COLOR_CLASSES,
} from '@eduksx/ui';
import { TextButton } from '@eduksx/ui/experimental';
import type { BadgeVariant } from '@eduksx/ui';
import {
    ArrowRight,
    CalendarDays,
    CircleCheck,
    CircleDashed,
    Clock,
    Globe,
    GraduationCap,
    Landmark,
    Mail,
    PencilLine,
    Phone,
    Send,
    TriangleAlert,
    Users,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import {
    AccountSummary,
    type Account,
} from '@/components/municipality-accounts';
import {
    deliveryDetail,
    type DeliveryMunicipality,
    type DeliveryState,
} from '@/components/municipality-deliveries';
import { ClassicActions } from '@/components/classic-actions';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { PageSection, TablePanel } from '@/components/page-layout';
import { ActionMenu, menuItem } from '@/components/school-card';
import { TextLink } from '@/components/text-link';
import { formatDate } from '@/types/shared';

export type Municipality = {
    id: string;
    name: string;
    domain: string | null;
    contact_email: string | null;
    contact_phone: string | null;
    archived: boolean;
    invite_domain: string | null;
    accounts: Account[];
    /** kein aktives oder eingeladenes Konto */
    open: boolean;
    will_be_admin: boolean;
    invited_on: string | null;
    delivered_on: string | null;
};

/** Schulgemeinde mit dem Stand ihrer Klassenliste; `list` ist null ohne Recht oder ohne Einschulung. */
export type OverviewEntry = {
    municipality: Municipality;
    list: DeliveryMunicipality | null;
};

export type OverviewActions = {
    invite: (m: Municipality) => void;
    remind: (list: DeliveryMunicipality) => void;
    changeDue: (list: DeliveryMunicipality) => void;
    showAccounts: (m: Municipality) => void;
    createAccount: (m: Municipality) => void;
    /** Gründe, warum etwas nicht geht; null = verfügbar */
    inviteBlocked: (m: Municipality) => string | null;
    createBlocked: (m: Municipality) => string | null;
    remindBlocked: (list: DeliveryMunicipality | null) => string | null;
    dueBlocked: (list: DeliveryMunicipality | null) => string | null;
};

export const DELIVERY_STATES: Record<
    DeliveryState,
    { label: string; variant: BadgeVariant; icon: LucideIcon }
> = {
    not_invited: {
        label: 'Noch nicht eingeladen',
        variant: 'outline',
        icon: CircleDashed,
    },
    invited: { label: 'Einladung versendet', variant: 'info', icon: Send },
    in_progress: {
        label: 'In Bearbeitung',
        variant: 'warning',
        icon: PencilLine,
    },
    submitted: {
        label: 'Liste eingereicht',
        variant: 'success',
        icon: CircleCheck,
    },
    overdue: {
        label: 'Frist überschritten',
        variant: 'destructive',
        icon: Clock,
    },
};

/** Stand der Klassenliste als Text, Symbol und Farbe. */
function StateBadge({ state }: { state: DeliveryState }) {
    const { label, variant, icon: Icon } = DELIVERY_STATES[state];

    return (
        <Badge
            variant={variant}
            colored
            // `secondary` ist je nach Stil getönt; «noch nichts geschehen» soll immer grau sein
            className={
                state === 'not_invited'
                    ? VALUE_COLOR_CLASSES.slate.badge
                    : undefined
            }
        >
            <Icon className="size-3.5" aria-hidden />
            {label}
        </Badge>
    );
}

const hasOpenInvitation = (list: DeliveryMunicipality | null): boolean =>
    list?.delivery != null && !list.delivery.ended;

function inviteLabel({ municipality: m, list }: OverviewEntry): string {
    return hasOpenInvitation(list) || (list === null && m.invited_on !== null)
        ? 'Erneut einladen …'
        : 'Zur Listenabgabe einladen …';
}

function OverviewMenu({
    entry,
    actions,
    compact = false,
}: {
    entry: OverviewEntry;
    actions: OverviewActions;
    compact?: boolean;
}) {
    const { municipality: m, list } = entry;
    const base = `/verwaltung/schulen/${m.id}`;

    return (
        <ActionMenu
            label={`Aktionen für ${m.name}`}
            items={[
                {
                    id: 'bearbeiten',
                    label: 'Kontakt und Anschrift bearbeiten',
                    onSelect: () => router.visit(`${base}?reiter=kontakte`),
                },
                {
                    id: 'importprofil',
                    label: 'Importprofil',
                    onSelect: () => router.visit(`${base}/importprofil`),
                },
                ...(compact
                    ? [
                          {
                              id: 'konten',
                              label: 'Konten verwalten',
                              onSelect: () => actions.showAccounts(m),
                          },
                      ]
                    : []),
                menuItem(
                    'konto',
                    'Konto anlegen …',
                    actions.createBlocked(m),
                    () => actions.createAccount(m),
                ),
                menuItem(
                    'einladen',
                    inviteLabel(entry),
                    actions.inviteBlocked(m),
                    () => actions.invite(m),
                ),
                // ohne laufende Einladung gibt es nichts zu erinnern und keine Frist
                ...(list !== null && hasOpenInvitation(list)
                    ? [
                          menuItem(
                              'erinnern',
                              'Erinnern …',
                              actions.remindBlocked(list),
                              () => actions.remind(list),
                          ),
                          menuItem(
                              'frist',
                              'Frist ändern …',
                              actions.dueBlocked(list),
                              () => actions.changeDue(list),
                          ),
                      ]
                    : []),
            ]}
        />
    );
}

/** So viele Konten zeigt die Karte; alle stehen unter «Konten verwalten». */
const SHOWN_ACCOUNTS = 3;

/** Schulgemeinde als Karte (#632): Kopf, Schulverwaltung und Klassenliste. */
export function MunicipalityCard({
    entry,
    actions,
}: {
    entry: OverviewEntry;
    actions: OverviewActions;
}) {
    const { municipality: m, list } = entry;
    const id = `gemeinde-${m.id}`;
    // wer auf die Sekundarschule wartet, steht zuoberst
    const accounts = [...m.accounts].sort(
        (a, b) =>
            Number(b.status === 'pending') - Number(a.status === 'pending'),
    );
    const more = accounts.length - SHOWN_ACCOUNTS;

    return (
        <article
            id={id}
            aria-labelledby={`${id}-name`}
            className="scroll-mt-24 rounded-xl border border-border bg-card px-4 text-card-foreground shadow-card sm:px-6"
        >
            <div className="flex flex-wrap items-center gap-x-4 gap-y-3 border-b border-border py-4 sm:py-5">
                <span className="inline-flex size-14 shrink-0 items-center justify-center rounded-lg bg-secondary text-primary-mark sm:size-16">
                    <Landmark
                        className="size-8 sm:size-10"
                        strokeWidth={1.25}
                        aria-hidden
                    />
                </span>
                <div className="min-w-0 flex-1 basis-40">
                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <h2
                            id={`${id}-name`}
                            className="font-title text-xl font-bold wrap-anywhere sm:text-2xl"
                        >
                            {m.name}
                        </h2>
                        {m.archived ? (
                            <Badge variant="outline">Archiviert</Badge>
                        ) : null}
                    </div>
                    <DomainText municipality={m} />
                </div>
                <div className="flex items-center gap-3">
                    <DossierLink municipality={m} />
                    <OverviewMenu entry={entry} actions={actions} />
                </div>
            </div>
            <div className="grid lg:grid-cols-2 lg:divide-x lg:divide-border">
                <section
                    aria-labelledby={`${id}-verwaltung`}
                    className="flex flex-col gap-4 py-5 lg:pr-6"
                >
                    <h3
                        id={`${id}-verwaltung`}
                        className="font-title text-lg font-bold"
                    >
                        Schulverwaltung
                    </h3>
                    <ul className="flex flex-col gap-2 text-sm">
                        <IconLine icon={Mail} label="Funktions-E-Mail">
                            {m.contact_email !== null ? (
                                <a
                                    href={`mailto:${m.contact_email}`}
                                    className="wrap-anywhere hover:underline"
                                >
                                    {m.contact_email}
                                </a>
                            ) : (
                                <MissingContact municipality={m} />
                            )}
                        </IconLine>
                        {m.contact_phone !== null ? (
                            <IconLine icon={Phone} label="Telefon">
                                {m.contact_phone}
                            </IconLine>
                        ) : null}
                    </ul>
                    {m.open ? <NoAccount municipality={m} /> : null}
                    {accounts.length > 0 ? (
                        <ul className="flex flex-col gap-3">
                            {accounts.slice(0, SHOWN_ACCOUNTS).map((a) => (
                                <li key={a.id}>
                                    <AccountSummary account={a} />
                                </li>
                            ))}
                        </ul>
                    ) : null}
                    <TextButton
                        className="w-fit"
                        aria-label={`Konten verwalten, ${m.name}`}
                        onClick={() => actions.showAccounts(m)}
                    >
                        Konten verwalten
                        {more > 0 ? ` (${more} weitere)` : ''}
                    </TextButton>
                </section>
                <section
                    aria-labelledby={`${id}-liste`}
                    className="flex flex-col gap-4 border-t border-border py-5 lg:border-t-0 lg:pl-6"
                >
                    <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                        <h3
                            id={`${id}-liste`}
                            className="font-title text-lg font-bold"
                        >
                            Klassenliste
                        </h3>
                        {list !== null ? (
                            <StateBadge state={list.state} />
                        ) : null}
                    </div>
                    <ListStand entry={entry} />
                    {list !== null ? <ListNumbers list={list} /> : null}
                    <ListAction entry={entry} actions={actions} />
                </section>
            </div>
        </article>
    );
}

function DomainText({ municipality: m }: { municipality: Municipality }) {
    return (
        <p className="flex items-center gap-2 text-sm text-muted-foreground">
            <Globe className="size-4 shrink-0" aria-hidden />
            <span className="wrap-anywhere">
                <span className="sr-only">Domain: </span>
                {m.domain ??
                    (m.invite_domain !== null
                        ? `${m.invite_domain} (aus der Funktions-E-Mail)`
                        : 'Domain fehlt')}
            </span>
        </p>
    );
}

function DossierLink({ municipality: m }: { municipality: Municipality }) {
    return (
        <TextLink
            href={`/verwaltung/schulen/${m.id}`}
            aria-label={`Dossier öffnen, ${m.name}`}
            className="gap-1.5"
        >
            Dossier öffnen
            <ArrowRight className="size-4" aria-hidden />
        </TextLink>
    );
}

function MissingContact({ municipality: m }: { municipality: Municipality }) {
    return m.archived ? (
        <span className="text-muted-foreground">Keine Funktions-E-Mail</span>
    ) : (
        <TextLink
            href={`/verwaltung/schulen/${m.id}?reiter=kontakte`}
            aria-label={`Funktions-E-Mail fehlt, ergänzen, ${m.name}`}
            className="min-h-0 text-value-amber-foreground"
        >
            Funktions-E-Mail fehlt, ergänzen
        </TextLink>
    );
}

function NoAccount({ municipality: m }: { municipality: Municipality }) {
    return (
        <p className="flex items-center gap-2 text-sm font-medium text-value-amber-foreground">
            <TriangleAlert className="size-4 shrink-0" aria-hidden />
            {m.accounts.length === 0 ? 'Noch kein Konto' : 'Kein aktives Konto'}
        </p>
    );
}

function IconLine({
    icon: Icon,
    label,
    children,
}: {
    icon: LucideIcon;
    label: string;
    children: ReactNode;
}) {
    return (
        <li className="flex items-center gap-3">
            <Icon
                className="size-4 shrink-0 text-muted-foreground"
                aria-hidden
            />
            <span className="min-w-0">
                <span className="sr-only">{label}: </span>
                {children}
            </span>
        </li>
    );
}

/** Letzter Schritt der Lieferung; ohne «Einschulungen lesen» nur, ob eingeladen oder geliefert ist. */
function ListStand({
    entry: { municipality: m, list },
}: {
    entry: OverviewEntry;
}) {
    const text =
        list !== null
            ? deliveryDetail(list)
            : m.delivered_on !== null
              ? `Geliefert am ${formatDate(m.delivered_on)}`
              : m.invited_on !== null
                ? `Eingeladen am ${formatDate(m.invited_on)}`
                : 'Nicht eingeladen';

    return text === null ? null : (
        <p className="text-sm text-muted-foreground">
            {text}
            {list?.delivery?.ended ? (
                <span className="block">Zugang mit dem Abschluss beendet</span>
            ) : null}
        </p>
    );
}

function ListNumbers({ list }: { list: DeliveryMunicipality }) {
    return (
        <ul className="flex flex-wrap gap-x-6 gap-y-2 border-y border-border py-3 text-sm">
            <li className="flex items-center gap-2">
                <GraduationCap
                    className="size-5 text-muted-foreground"
                    aria-hidden
                />
                {list.classes_count === 1
                    ? '1 Klasse'
                    : `${list.classes_count} Klassen`}
            </li>
            <li className="flex items-center gap-2">
                <Users className="size-5 text-muted-foreground" aria-hidden />
                {list.students_count === 1
                    ? '1 Kind'
                    : `${list.students_count} Kinder`}
                {list.unassigned_count > 0
                    ? `, davon ${list.unassigned_count} ohne Klasse`
                    : ''}
            </li>
            <li className="flex items-center gap-2">
                <CalendarDays
                    className="size-5 text-muted-foreground"
                    aria-hidden
                />
                {list.delivery !== null
                    ? `Frist ${formatDate(list.delivery.due_on)}`
                    : 'Frist offen'}
            </li>
        </ul>
    );
}

/** Der nächste Schritt als Knopf: einladen oder erinnern. Alles Weitere steht im Menü. */
function ListAction({
    entry,
    actions,
}: {
    entry: OverviewEntry;
    actions: OverviewActions;
}) {
    const { municipality: m, list } = entry;
    const reasonId = `einladen-grund-${m.id}`;
    if (list !== null && hasOpenInvitation(list)) {
        // hat die Sek die Liste importiert, steht «Erinnern» nur noch im Menü
        return list.state !== 'submitted' &&
            actions.remindBlocked(list) === null ? (
            <Button
                variant="outline"
                className="w-fit"
                aria-label={`Schulverwaltung von ${m.name} erinnern`}
                onClick={() => actions.remind(list)}
            >
                <Mail aria-hidden />
                Erinnern …
            </Button>
        ) : null;
    }
    if (m.archived || list?.state === 'submitted') {
        return null;
    }
    const blocked = actions.inviteBlocked(m);

    return (
        <div className="flex flex-col gap-2">
            <Button
                className="w-fit"
                disabled={blocked !== null}
                aria-label={`${inviteLabel(entry).replace(' …', '')}, ${m.name}`}
                aria-describedby={blocked !== null ? reasonId : undefined}
                onClick={() => actions.invite(m)}
            >
                <Send aria-hidden />
                {inviteLabel(entry)}
            </Button>
            {blocked !== null ? (
                <p id={reasonId} className="text-sm text-muted-foreground">
                    {blocked}
                </p>
            ) : null}
        </div>
    );
}

/** Kompaktansicht (#632): eine Zeile je Schulgemeinde, zum Vergleichen vieler Schulgemeinden. */
export function MunicipalityTable({
    entries,
    actions,
    caption,
}: {
    entries: OverviewEntry[];
    actions: OverviewActions;
    caption: string;
}) {
    return (
        <TablePanel>
            <Table scrollLabel="Schulgemeinden">
                <TableCaption className="sr-only">{caption}</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Schulgemeinde</TableHead>
                        <TableHead>Schulverwaltung</TableHead>
                        <TableHead>Klassenliste</TableHead>
                        <TableHead>Frist</TableHead>
                        <TableHead numeric>Klassen</TableHead>
                        <TableHead numeric>Kinder</TableHead>
                        <TableHead>
                            <span className="sr-only">Aktionen</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {entries.map((entry) => {
                        const { municipality: m, list } = entry;

                        return (
                            <TableRow key={m.id} id={`gemeinde-${m.id}`}>
                                <TableCell>
                                    <TextLink
                                        href={`/verwaltung/schulen/${m.id}`}
                                    >
                                        {m.name}
                                    </TextLink>
                                    {m.archived ? (
                                        <Badge
                                            variant="outline"
                                            className="ml-2"
                                        >
                                            Archiviert
                                        </Badge>
                                    ) : null}
                                </TableCell>
                                <TableCell>
                                    <AccountCount municipality={m} />
                                </TableCell>
                                <TableCell>
                                    {list !== null ? (
                                        <StateBadge state={list.state} />
                                    ) : (
                                        <ListStand entry={entry} />
                                    )}
                                </TableCell>
                                <TableCell className="whitespace-nowrap">
                                    {list?.delivery != null
                                        ? formatDate(list.delivery.due_on)
                                        : '–'}
                                </TableCell>
                                <TableCell numeric>
                                    {list?.classes_count ?? '–'}
                                </TableCell>
                                <TableCell numeric>
                                    {list?.students_count ?? '–'}
                                    {list !== null &&
                                    list.unassigned_count > 0 ? (
                                        <span className="block text-xs text-muted-foreground">
                                            davon {list.unassigned_count} ohne
                                            Klasse
                                        </span>
                                    ) : null}
                                </TableCell>
                                <TableCell>
                                    <OverviewMenu
                                        entry={entry}
                                        actions={actions}
                                        compact
                                    />
                                </TableCell>
                            </TableRow>
                        );
                    })}
                </TableBody>
            </Table>
        </TablePanel>
    );
}

function AccountCount({ municipality: m }: { municipality: Municipality }) {
    const pending = m.accounts.filter((a) => a.status === 'pending').length;

    return (
        <>
            {m.open ? (
                <NoAccount municipality={m} />
            ) : m.accounts.length === 1 ? (
                '1 Konto'
            ) : (
                `${m.accounts.length} Konten`
            )}
            {pending > 0 ? (
                <span className="block text-sm font-medium text-value-amber-foreground">
                    {pending} zu bestätigen
                </span>
            ) : null}
        </>
    );
}

/**
 * Übersicht im Stil «Klassisch»: wie ursprünglich eine Tabelle mit Kontakt und Konten und eine mit dem Stand der
 * Klassenlisten. Jede Aktion steht als Knopf in der Zeile.
 */
export function MunicipalityClassicTables({
    entries,
    round,
    toolbar,
    actions,
}: {
    entries: OverviewEntry[];
    /** gewählte Einschulung */
    round: string | null;
    /** Suche und Filter, gelten für beide Tabellen */
    toolbar: ReactNode;
    actions: OverviewActions;
}) {
    const lists = entries.filter((e) => e.list !== null);

    return (
        <>
            <PageSection
                number={1}
                id="schulgemeinden"
                title="Schulgemeinden und Konten"
                description="Je Schulgemeinde Domain, Funktionsadresse und Konten der Schulverwaltung. Es braucht mindestens ein Konto: per Einladung oder direkt mit einem Startpasswort."
                panel={false}
            >
                {toolbar}
                <ClassicTable
                    title="Schulgemeinden"
                    note={
                        <span role="status">
                            {entries.length === 1
                                ? '1 Schulgemeinde'
                                : `${entries.length} Schulgemeinden`}
                        </span>
                    }
                    empty="Keine Schulgemeinde gefunden."
                    columns={[
                        { label: 'Schulgemeinde' },
                        { label: 'Funktions-E-Mail und Telefon' },
                        { label: 'Konten der Schulverwaltung' },
                        { label: 'Aktionen', width: ACTIONS_WIDTH[2] },
                    ]}
                >
                    {entries.map((entry) => {
                        const { municipality: m } = entry;

                        return (
                            <TableRow key={m.id} id={`gemeinde-${m.id}`}>
                                <TableCell>
                                    <TextLink
                                        href={`/verwaltung/schulen/${m.id}`}
                                        className="text-base"
                                    >
                                        {m.name}
                                    </TextLink>
                                    <span className="block text-muted-foreground">
                                        {m.domain ??
                                            (m.invite_domain !== null
                                                ? `${m.invite_domain} (aus der Funktions-E-Mail)`
                                                : 'Domain fehlt')}
                                    </span>
                                    {m.archived ? (
                                        <Badge variant="outline">
                                            Archiviert
                                        </Badge>
                                    ) : null}
                                </TableCell>
                                <TableCell>
                                    {m.contact_email ?? (
                                        <MissingContact municipality={m} />
                                    )}
                                    {m.contact_phone !== null ? (
                                        <span className="block text-muted-foreground">
                                            {m.contact_phone}
                                        </span>
                                    ) : null}
                                </TableCell>
                                <TableCell>
                                    {m.open ? (
                                        <NoAccount municipality={m} />
                                    ) : null}
                                    <ul className="flex flex-col gap-2">
                                        {m.accounts.map((a) => (
                                            <li key={a.id}>
                                                <AccountSummary account={a} />
                                            </li>
                                        ))}
                                    </ul>
                                </TableCell>
                                <TableCell>
                                    <ClassicActions
                                        id={m.id}
                                        name={m.name}
                                        items={[
                                            {
                                                label: 'Bearbeiten',
                                                blocked: null,
                                                run: () =>
                                                    router.visit(
                                                        `/verwaltung/schulen/${m.id}`,
                                                    ),
                                            },
                                            {
                                                label: 'Konten …',
                                                blocked: null,
                                                run: () =>
                                                    actions.showAccounts(m),
                                            },
                                            {
                                                label: inviteLabel(
                                                    entry,
                                                ).startsWith('Erneut')
                                                    ? 'Neu einladen …'
                                                    : 'Einladen …',
                                                blocked:
                                                    actions.inviteBlocked(m),
                                                run: () => actions.invite(m),
                                            },
                                            {
                                                label: 'Konto anlegen …',
                                                blocked:
                                                    actions.createBlocked(m),
                                                run: () =>
                                                    actions.createAccount(m),
                                            },
                                        ]}
                                    />
                                </TableCell>
                            </TableRow>
                        );
                    })}
                </ClassicTable>
            </PageSection>
            {lists.length > 0 ? (
                <PageSection
                    number={2}
                    title="Listen der Primarschulgemeinden"
                    description="Stand der Klassenliste je Schulgemeinde, mit Frist und Anzahl."
                    panel={false}
                >
                    <ClassicTable
                        title="Stand je Schulgemeinde"
                        note={round}
                        empty=""
                        columns={[
                            { label: 'Schulgemeinde' },
                            { label: 'Stand', width: 'w-[30%]' },
                            { label: 'Frist', width: 'w-28' },
                            { label: 'Klassen', width: 'w-20', numeric: true },
                            { label: 'Kinder', width: 'w-24', numeric: true },
                            { label: 'Aktionen', width: ACTIONS_WIDTH[2] },
                        ]}
                    >
                        {lists.map((entry) => {
                            const { municipality: m } = entry;
                            const list = entry.list as DeliveryMunicipality;

                            return (
                                <TableRow key={m.id}>
                                    <TableCell className="font-medium">
                                        {m.name}
                                    </TableCell>
                                    <TableCell>
                                        <StateBadge state={list.state} />
                                        <ListStand entry={entry} />
                                    </TableCell>
                                    <TableCell>
                                        {list.delivery !== null
                                            ? formatDate(list.delivery.due_on)
                                            : '–'}
                                    </TableCell>
                                    <TableCell numeric>
                                        {list.classes_count}
                                    </TableCell>
                                    <TableCell numeric>
                                        {list.students_count}
                                        {list.unassigned_count > 0 ? (
                                            <span className="block text-xs text-muted-foreground">
                                                {list.unassigned_count} ohne
                                                Klasse
                                            </span>
                                        ) : null}
                                    </TableCell>
                                    <TableCell>
                                        <ClassicActions
                                            id={`liste-${m.id}`}
                                            name={m.name}
                                            items={[
                                                {
                                                    label: 'Erinnern …',
                                                    blocked: hasOpenInvitation(
                                                        list,
                                                    )
                                                        ? actions.remindBlocked(
                                                              list,
                                                          )
                                                        : 'Noch keine laufende Einladung.',
                                                    run: () =>
                                                        actions.remind(list),
                                                },
                                                {
                                                    label: 'Frist ändern …',
                                                    blocked: hasOpenInvitation(
                                                        list,
                                                    )
                                                        ? actions.dueBlocked(
                                                              list,
                                                          )
                                                        : 'Noch keine laufende Einladung.',
                                                    run: () =>
                                                        actions.changeDue(list),
                                                },
                                            ]}
                                        />
                                    </TableCell>
                                </TableRow>
                            );
                        })}
                    </ClassicTable>
                </PageSection>
            ) : null}
        </>
    );
}
