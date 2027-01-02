import { Link } from '@inertiajs/react';
import { Alert, Avatar, Badge, Button, Card, cn } from '@eduksx/ui';
import { ButtonRow, StatusBadge } from '@eduksx/ui/experimental';
import type { WorkStatus } from '@eduksx/ui/experimental';
import {
    Building2,
    ChevronRight,
    Globe,
    GraduationCap,
    History,
    IdCard,
    Image as ImageIcon,
    Lock,
    Mail,
    MessagesSquare,
    Pencil,
    Phone,
    Plus,
    School,
    Settings,
    Users,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import PhoneLink from '@/components/phone-link';
import { ICON_TONES, IconCard, type IconTone } from '@/components/icon-card';
import { LogoFields } from '@/components/logo-fields';
import { PageTabs, usePageTab } from '@/components/page-tabs';
import { PictureHero } from '@/components/picture-hero';
import {
    LIST_TITLES,
    PrimaryDeliveryList,
    type ListKind,
} from '@/components/primary-delivery-lists';
import {
    ChangeHistoryPanel,
    LOGGED,
    ONLY_ADMIN,
    SAMPLE_LETTER,
    STATUS,
    SignatureForm,
    TalkWaiverForm,
    accountsHint,
    canReset,
    type MunicipalityView,
    type Person,
} from '@/components/primary-municipality-parts';
import { FOCUS_RING } from '@/lib/focus';

const TABS = ['personen', 'einstellungen'];
const LISTS: ListKind[] = ['lernende', 'personal'];

/** Farbe und Symbol zum Stand; der Text steht immer dabei */
const STATUS_LOOK: Record<Person['status'], WorkStatus> = {
    active: 'done',
    invited: 'due',
    unconfirmed: 'due',
    pending: 'due',
    disabled: 'overdue',
    paused: 'open',
};

/** Seite «Schulgemeinde» der Primar in «Campus» (#907): Personen und Einstellungen je in einem Register. */
export function MunicipalityCampus(view: MunicipalityView) {
    const { lists } = view;
    const [tab, selectTab] = usePageTab([
        ...TABS,
        ...(lists ? LISTS : []),
        ...(view.canManage ? ['verlauf'] : []),
    ]);

    return (
        <>
            <PictureHero
                title="Schulgemeinde und Personen"
                page="primary_municipality"
                badges={
                    <Badge variant="outline">{view.municipality.name}</Badge>
                }
            />
            <PageTabs
                label="Schulgemeinde"
                value={tab}
                onChange={selectTab}
                tabs={[
                    {
                        id: 'personen',
                        title: 'Gemeinde und Personen',
                        icon: <Users className="size-5" />,
                        content: <PeopleTab {...view} />,
                    },
                    ...(lists
                        ? LISTS.map((kind) => ({
                              id: kind,
                              title: LIST_TITLES[kind],
                              icon:
                                  kind === 'lernende' ? (
                                      <GraduationCap className="size-5" />
                                  ) : (
                                      <IdCard className="size-5" />
                                  ),
                              // alle Register sind eingehängt: erst beim Öffnen laden
                              content: (
                                  <div className="pt-2">
                                      {tab === kind ? (
                                          <PrimaryDeliveryList
                                              kind={kind}
                                              rounds={lists}
                                          />
                                      ) : null}
                                  </div>
                              ),
                          }))
                        : []),
                    {
                        id: 'einstellungen',
                        title: 'Einstellungen',
                        icon: <Settings className="size-5" />,
                        content: <SettingsTab {...view} />,
                    },
                    ...(!view.canManage
                        ? []
                        : [
                              {
                                  id: 'verlauf',
                                  title: 'Verlauf',
                                  icon: <History className="size-5" />,
                                  content: (
                                      <div className="flex flex-col gap-5 pt-2">
                                          <IconCard
                                              icon={History}
                                              tone="violet"
                                              title="Verlauf der Änderungen"
                                          >
                                              {/* alle Register sind eingehängt: erst beim Öffnen laden */}
                                              {tab === 'verlauf' ? (
                                                  <ChangeHistoryPanel
                                                      history={view.history}
                                                      initiallyOpen
                                                  />
                                              ) : null}
                                          </IconCard>
                                      </div>
                                  ),
                              },
                          ]),
                ]}
            />
        </>
    );
}

function Logged() {
    return <p className="text-sm text-muted-foreground">{LOGGED}</p>;
}

function PeopleTab({
    municipality,
    people,
    rounds,
    canManage,
    pendingDays,
    accountError,
    onNew,
    onEdit,
    onReset,
}: MunicipalityView) {
    const { contact_email: email, contact_phone: phone } = municipality;

    return (
        <div className="flex flex-col gap-5 pt-2">
            <IconCard
                icon={Building2}
                tone="violet"
                title="Angaben der Schulgemeinde"
                action={
                    <Badge variant="success" colored>
                        <Lock className="size-3.5" aria-hidden />
                        Nur Leserechte
                    </Badge>
                }
            >
                <dl className="grid gap-x-8 border-t border-border sm:grid-cols-2">
                    <Detail icon={IdCard} tone="sky" label="Name">
                        {municipality.name}
                    </Detail>
                    <Detail icon={Globe} tone="violet" label="Domain">
                        {municipality.domain ?? '–'}
                    </Detail>
                    <Detail icon={Mail} tone="teal" label="Funktions-E-Mail">
                        {email === null ? (
                            '–'
                        ) : (
                            <ContactLink href={`mailto:${email}`}>
                                {email}
                            </ContactLink>
                        )}
                    </Detail>
                    <Detail icon={Phone} tone="sky" label="Telefon">
                        {phone === null ? (
                            '–'
                        ) : (
                            <PhoneLink phone={phone} className={contactLink} />
                        )}
                    </Detail>
                </dl>
                <Alert variant="info">
                    Diese Angaben ändert die Sekundarschule. Bitte melden Sie
                    Änderungen dort.
                </Alert>
            </IconCard>

            <Card className="flex min-w-0 flex-row flex-wrap items-center gap-x-6 gap-y-3 p-4 sm:p-5">
                <div className="mr-auto flex items-center gap-3">
                    <Tile icon={School} tone="teal" />
                    <h2
                        id="schulhaeuser"
                        className="font-title text-xl font-bold"
                    >
                        Schulhäuser und Klassen
                    </h2>
                </div>
                {rounds.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Zurzeit gibt es keine offene Einschulung. Schulhäuser
                        und Klassen erfassen Sie je Einschulung.
                    </p>
                ) : (
                    <ul
                        aria-labelledby="schulhaeuser"
                        className="flex flex-wrap gap-2"
                    >
                        {rounds.map((r) => (
                            <li key={r.classes_url}>
                                <Link
                                    href={r.classes_url}
                                    className={cn(
                                        'inline-flex min-h-11 items-center gap-2 px-3 font-medium hover:bg-muted',
                                        FOCUS_RING,
                                    )}
                                >
                                    <span className="sr-only">
                                        Schulhäuser und Klassen:{' '}
                                    </span>
                                    {r.name}
                                    <ChevronRight
                                        className="size-5"
                                        aria-hidden
                                    />
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>

            <IconCard
                icon={Users}
                tone="violet"
                title="Personen der Schulverwaltung"
                action={
                    canManage ? (
                        <Button onClick={onNew}>
                            <Plus aria-hidden />
                            Neue Person
                        </Button>
                    ) : undefined
                }
            >
                <Alert variant="info">
                    {accountsHint(canManage, pendingDays)}
                </Alert>
                {accountError ? (
                    <Alert variant="destructive">{accountError}</Alert>
                ) : null}
                {people.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Noch keine Person erfasst.
                    </p>
                ) : (
                    <ul className="flex flex-col gap-3">
                        {people.map((p) => (
                            <PersonRow
                                key={p.id}
                                person={p}
                                canManage={canManage}
                                onEdit={() => onEdit(p)}
                                onReset={() => onReset(p)}
                            />
                        ))}
                    </ul>
                )}
            </IconCard>
            <Logged />
        </div>
    );
}

function Tile({ icon: Icon, tone }: { icon: LucideIcon; tone: IconTone }) {
    return (
        <span
            aria-hidden
            className={cn(
                'flex size-10 shrink-0 items-center justify-center rounded-lg',
                ICON_TONES[tone],
            )}
        >
            <Icon className="size-5" />
        </span>
    );
}

function Detail({
    icon,
    tone,
    label,
    children,
}: {
    icon: LucideIcon;
    tone: IconTone;
    label: string;
    children: ReactNode;
}) {
    return (
        // nur dt und dd direkt in der Gruppe; das Symbol steht darum im dt
        <div className="relative min-w-0 border-b border-border py-3 pl-13">
            <dt className="font-semibold">
                <span
                    aria-hidden
                    className="absolute top-1/2 left-0 -translate-y-1/2"
                >
                    <Tile icon={icon} tone={tone} />
                </span>
                {label}
            </dt>
            <dd className="wrap-anywhere">{children}</dd>
        </div>
    );
}

const contactLink = cn('underline underline-offset-4', FOCUS_RING);

function ContactLink({
    href,
    children,
}: {
    href: string;
    children: ReactNode;
}) {
    return (
        <a href={href} className={contactLink}>
            {children}
        </a>
    );
}

function PersonRow({
    person: p,
    canManage,
    onEdit,
    onReset,
}: {
    person: Person;
    canManage: boolean;
    onEdit: () => void;
    onReset: () => void;
}) {
    return (
        <li className="flex min-w-0 flex-col gap-3 rounded-lg border border-border p-4">
            <div className="flex flex-wrap items-center gap-x-6 gap-y-3 xl:grid xl:grid-cols-[minmax(0,1fr)_minmax(0,17rem)_auto]">
                <div className="flex min-w-0 grow items-center gap-3">
                    <Avatar name={p.name} size="lg" />
                    <div className="flex min-w-0 flex-col gap-1">
                        <p className="flex flex-wrap items-center gap-2 font-semibold wrap-anywhere">
                            {p.name}
                            {p.admin ? (
                                <Badge variant="info">Admin</Badge>
                            ) : null}
                            {p.ident ? (
                                <Badge variant="secondary">
                                    Funktion in EduKSX-Ident
                                </Badge>
                            ) : null}
                            {p.self ? (
                                <Badge variant="secondary">Sie</Badge>
                            ) : null}
                        </p>
                        <p className="flex flex-wrap gap-x-4 gap-y-1 text-sm wrap-anywhere">
                            <ContactLink href={`mailto:${p.email}`}>
                                {p.email}
                            </ContactLink>
                            {p.phone_direct === null ? null : (
                                <PhoneLink
                                    phone={p.phone_direct}
                                    className={contactLink}
                                />
                            )}
                        </p>
                    </div>
                </div>
                <StatusBadge
                    status={STATUS_LOOK[p.status]}
                    className="h-auto w-fit max-w-full whitespace-normal! [&_*]:whitespace-normal"
                >
                    {STATUS[p.status]}
                </StatusBadge>
                {canManage ? (
                    <ButtonRow
                        stack={false}
                        className="w-full grid-flow-row grid-cols-2 sm:w-78"
                    >
                        <Button
                            variant="outline"
                            aria-label={`${p.name} bearbeiten`}
                            onClick={onEdit}
                        >
                            <Pencil aria-hidden />
                            Bearbeiten
                        </Button>
                        {canReset(p) ? (
                            <Button
                                variant="outline"
                                aria-label={`Passwort von ${p.name} zurücksetzen`}
                                onClick={onReset}
                            >
                                Passwort …
                            </Button>
                        ) : null}
                    </ButtonRow>
                ) : null}
            </div>
            <dl className="grid gap-x-8 gap-y-2 border-t border-border pt-3 text-sm sm:grid-cols-2">
                <div className="min-w-0">
                    <dt className="font-semibold">
                        Funktion und Zuständigkeit
                    </dt>
                    <dd className="wrap-anywhere">
                        {p.function_title ??
                            (p.contact_for === null ? '–' : null)}
                        {p.contact_for === null ? null : (
                            <span className="block text-muted-foreground">
                                Ansprechperson für: {p.contact_for}
                            </span>
                        )}
                    </dd>
                </div>
                <div className="min-w-0">
                    <dt className="font-semibold">Notiz</dt>
                    <dd className="wrap-anywhere">{p.note ?? '–'}</dd>
                </div>
            </dl>
        </li>
    );
}

function SettingsTab({ municipality, canManage }: MunicipalityView) {
    return (
        <div className="flex flex-col gap-5 pt-2">
            {canManage ? null : (
                <Alert variant="info" title="Nur Leserechte">
                    {ONLY_ADMIN}
                </Alert>
            )}
            <IconCard icon={Mail} tone="violet" title="E-Mail-Signatur">
                <p className="text-sm text-muted-foreground">
                    Steht am Ende der E-Mails an die Klassenlehrpersonen und
                    Eltern Ihrer Schulgemeinde. Nur Funktionsangaben, keine
                    Namen von Personen und keine Angaben zu Lernenden.
                </p>
                <SignatureForm
                    municipality={municipality}
                    canManage={canManage}
                />
            </IconCard>
            <IconCard icon={ImageIcon} tone="teal" title="Logos">
                <LogoFields
                    logos={municipality.logos}
                    base="/primar/gemeinde"
                    owner="municipality"
                    signed={municipality.mail_signature !== null}
                    editable={canManage}
                    sample={SAMPLE_LETTER}
                    framed={false}
                />
            </IconCard>
            <IconCard
                icon={MessagesSquare}
                tone="teal"
                title="Verzicht auf das Übertrittsgespräch"
                action={
                    municipality.talk_waiver_ready ? undefined : (
                        <Badge variant="warning" colored>
                            Derzeit ohne Wirkung
                        </Badge>
                    )
                }
            >
                <p className="text-sm text-muted-foreground">
                    Ausgeschaltet braucht jedes Formular ein Gespräch mit den
                    Eltern. Eingeschaltet kann die Klassenlehrperson «Kein
                    Gespräch gewünscht» wählen. Das Übertrittsformular gilt dann
                    nur mit der digitalen Unterschrift (Deepsign) aller
                    Erziehungsberechtigten. Abgeschlossene Formulare bleiben
                    unverändert.
                </p>
                <TalkWaiverForm
                    municipality={municipality}
                    canManage={canManage}
                />
            </IconCard>
            <Logged />
        </div>
    );
}
