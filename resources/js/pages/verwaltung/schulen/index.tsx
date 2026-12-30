import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    Button,
    Dialog,
    DropdownMenu,
    EmptyState,
    Field,
    Input,
    NativeSelect,
    SearchField,
    Textarea,
    ToggleGroup,
    buttonClasses,
    cn,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import {
    BookOpen,
    CalendarDays,
    Landmark,
    LayoutGrid,
    List,
    Plus,
} from '@eduksx/ui/lucide';
import { useState } from 'react';
import { MailPreview } from '@/components/mail-preview';
import { DirectPrimaryAccount } from '@/components/direct-primary-account';
import {
    MunicipalityDirectoryWindow,
    type Directory,
} from '@/components/municipality-directory';
import { MunicipalityAccountsSheet } from '@/components/municipality-accounts';
import {
    useDeliveryDialogs,
    type DeliveryMunicipality,
    type DeliveryState,
} from '@/components/municipality-deliveries';
import {
    DELIVERY_STATES,
    MunicipalityCard,
    MunicipalityClassicTables,
    MunicipalityTable,
    type Municipality,
    type OverviewActions,
} from '@/components/municipality-overview';
import { PictureHero } from '@/components/picture-hero';
import { SaveButton } from '@/components/save-button';
import { useOverviewView, type OverviewView } from '@/hooks/use-overview-view';
import { formatDate } from '@/types/shared';
import AdminLayout from '@/layouts/admin-layout';
import { hasChanges } from '@/lib/form-changes';
import type { SharedProps } from '@/types/shared';

const NO_RIGHT = 'Ihnen fehlt das Recht dazu.';

/**
 * Übertritt › Schulgemeinde (#157, #158, #632): alle Primarschulgemeinden in einer Übersicht, als Karten oder kompakt.
 * Je Schulgemeinde Domain, Kontakt, Konten der Schulverwaltung (Rolle «Schulverwaltung Primarschule») und Stand der
 * Klassenliste im gewählten Schuljahr. Schulhäuser, Klassen, Kontakte und Vereinbarung stehen im Dossier.
 * Einladen über die Einladung aus P2 (#111) für die eröffnete Einschulung; Betreff und Text kommen aus der Vorlage in
 * Administration › Einstellungen und lassen sich vor dem Versand ändern. Den Link setzt Registry selbst ein ({zugang}).
 * Personen der Primar-Verwaltung (#159): wartende bestätigen oder ablehnen, «Admin» setzen und entziehen unter «Konten
 * verwalten»; der Einladungsdialog zeigt «wird Admin», solange die Gemeinde keinen aktiven Admin hat.
 */
export default function PrimaryOffices({
    assignmentsOnly,
    accountsFromIdent,
    round,
    municipalities,
    template,
    values,
    limits,
    lists,
    directory,
}: {
    /** Rechte geben nur noch die Zuweisungen (#322) */
    assignmentsOnly: boolean;
    /** EduKSX-Ident führt die Schule: hier keine neuen Konten (#432) */
    accountsFromIdent: boolean;
    round: { id: string; name: string; default_due: string } | null;
    municipalities: Municipality[];
    template: { subject: string; text: string };
    /** {schule} und die Platzhalter aus «Kontakt und Anschrift Sekundarschule» (#314): kontakt, kontaktstelle, adresse … */
    values: Record<string, string>;
    limits: { subject: number; text: number };
    /** Stand der Listen je Gemeinde (#572); null ohne «Einschulungen lesen» */
    lists: {
        rounds: { id: string; name: string }[];
        round: { id: string; name: string } | null;
        accessible: boolean;
        municipalities: DeliveryMunicipality[];
    } | null;
    /** Gemeindeverzeichnis (#967), erst beim Öffnen geladen */
    directory?: Directory;
}) {
    const { auth, errors } = usePage<
        SharedProps & { errors: Record<string, string | undefined> }
    >().props;
    const canInvite = auth?.can['primary_offices.invite'] === true;
    const classic = useStil() === 'klassisch';
    const [inviting, setInviting] = useState<Municipality | null>(null);
    const [creating, setCreating] = useState(false);
    const [choosing, setChoosing] = useState(false);
    // geschlossen bleibt die letzte Schulgemeinde stehen: Der Fokus geht an den Knopf zurück, nichts fährt leer aus
    const [direct, setDirect] = useState<{
        municipality: Municipality | null;
        open: boolean;
    }>({ municipality: null, open: false });
    const [accounts, setAccounts] = useState({ id: '', open: false });
    const [view, setView] = useOverviewView();
    const [search, setSearch] = useState('');
    const [state, setState] = useState<DeliveryState | ''>('');
    const deliveries = useDeliveryDialogs();
    const create = useForm({ name: '' });
    const form = useForm({
        name: '',
        email: '',
        due_on: round?.default_due ?? '',
        subject: '',
        message: '',
    });
    const open = municipalities.filter((m) => m.open).length;
    // Fehler ohne eigenes Feld (z. B. gleichzeitige Einladung, abgeschlossene Einschulung)
    const deliveryError = (form.errors as Record<string, string | undefined>)
        .delivery;

    // feste Angaben gleich einsetzen; {name}, {frist} und {zugang} ersetzt Registry beim Versand
    const prefill = (text: string, m: Municipality): string =>
        Object.entries(values).reduce(
            (out, [key, value]) => out.replaceAll(`{${key}}`, value),
            text
                .replaceAll(
                    // kein «Primarschulgemeinde Primarschulgemeinde …»
                    /^(Primarschul|Schul)/u.test(m.name)
                        ? 'Primarschulgemeinde {gemeinde}'
                        : '{gemeinde}',
                    /^(Primarschul|Schul)/u.test(m.name)
                        ? '{gemeinde}'
                        : m.name,
                )
                .replaceAll('{gemeinde}', m.name)
                .replaceAll('{einschulung}', round?.name ?? ''),
        );

    // gewähltes Schuljahr; eingeladen wird immer für die eröffnete Einschulung (`round`)
    const shownRound = lists?.round ?? round;
    const listOf = new Map(lists?.municipalities.map((l) => [l.id, l]));
    const entries = municipalities.map((m) => {
        const list = listOf.get(m.id) ?? null;
        // archiviert und ohne Angaben: kein Stand, wie in den Zahlen des Assistenten
        const unused =
            m.archived &&
            list?.state === 'not_invited' &&
            list.students_count === 0;

        return { municipality: m, list: unused ? null : list };
    });
    const needle = search.trim().toLowerCase();
    const found = entries.filter(
        ({ municipality: m, list }) =>
            `${m.name} ${m.domain ?? ''}`.toLowerCase().includes(needle) &&
            (state === '' || list?.state === state),
    );
    const filtered = needle !== '' || state !== '';

    /** Grund, warum «Einladen …» inaktiv ist; null = verfügbar */
    const inviteBlocked = (m: Municipality): string | null => {
        if (!canInvite) {
            return NO_RIGHT;
        }
        if (m.archived) {
            return 'Die Schulgemeinde ist archiviert.';
        }
        if (round === null) {
            return 'Einladen geht, sobald eine Einschulung offen ist.';
        }
        if (shownRound !== null && shownRound.id !== round.id) {
            return `Einladen geht nur für ${round.name}.`;
        }
        if (m.invite_domain === null) {
            return 'Zuerst im Dossier die Domain erfassen.';
        }
        return null;
    };

    /** Frist ändern: solange die Einschulung offen ist, auch nach der Lieferung */
    const dueBlocked = (): string | null =>
        !canInvite
            ? NO_RIGHT
            : lists?.accessible
              ? null
              : 'Die Einschulung ist nicht eröffnet.';

    /** Grund, warum «Konto anlegen …» (#593) inaktiv ist; geht auch ohne eröffnete Einschulung */
    const directBlocked = (m: Municipality): string | null => {
        if (!canInvite) {
            return NO_RIGHT;
        }
        if (m.archived) {
            return 'Die Schulgemeinde ist archiviert.';
        }
        if (accountsFromIdent) {
            return 'Neue Konten entstehen in EduKSX-Ident.';
        }
        if (m.invite_domain === null) {
            return 'Zuerst im Dossier die Domain erfassen.';
        }
        return null;
    };

    const startInvite = (m: Municipality) => {
        form.clearErrors();
        form.setData({
            name: '',
            email: '',
            due_on: round?.default_due ?? '',
            subject: prefill(template.subject, m),
            message: prefill(template.text, m),
        });
        setInviting(m);
    };

    const actions: OverviewActions = {
        invite: startInvite,
        remind: deliveries.remind,
        changeDue: deliveries.changeDue,
        showAccounts: (m) => setAccounts({ id: m.id, open: true }),
        createAccount: (m) => setDirect({ municipality: m, open: true }),
        inviteBlocked,
        createBlocked: directBlocked,
        remindBlocked: (list) =>
            dueBlocked() ??
            (list?.delivery?.delivered_on != null
                ? 'Die Liste ist schon geliefert.'
                : null),
        dueBlocked,
    };
    const shownAccounts =
        municipalities.find((m) => m.id === accounts.id) ?? null;
    // Meldungen ohne eigenes Feld, z. B. «Heute wurde schon erinnert.»
    const pageError =
        inviting === null && !direct.open && !accounts.open
            ? (errors.account ?? errors.delivery)
            : undefined;

    const createButton = (
        <span
            className={cn(
                'grid w-full gap-2 sm:w-auto sm:auto-cols-fr sm:grid-flow-col',
                classic ? undefined : 'sm:ml-auto',
            )}
        >
            <Button variant="outline" onClick={() => setChoosing(true)}>
                <BookOpen aria-hidden />
                Aus Verzeichnis
            </Button>
            <Button
                onClick={() => {
                    // nicht reset(): Nach dem Anlegen ist der letzte Name die Vorgabe
                    create.setData({ name: '' });
                    create.clearErrors();
                    setCreating(true);
                }}
            >
                <Plus aria-hidden />
                Neue Schulgemeinde
            </Button>
        </span>
    );
    const toolbar = (
        <div
            className={cn(
                'flex flex-wrap items-center gap-3 border border-border bg-card p-4 text-card-foreground',
                classic ? 'rounded-lg' : 'rounded-xl shadow-card',
            )}
        >
            <div className="w-full sm:w-64">
                <SearchField
                    value={search}
                    onValueChange={setSearch}
                    placeholder="Schulgemeinde suchen"
                    aria-label="Schulgemeinde suchen"
                />
            </div>
            {lists !== null && lists.round !== null ? (
                <NativeSelect
                    aria-label="Nach Stand der Klassenliste filtern"
                    className="w-full sm:w-auto"
                    value={state}
                    onChange={(e) =>
                        setState(e.target.value as DeliveryState | '')
                    }
                >
                    <option value="">Alle Listenstände</option>
                    {(Object.keys(DELIVERY_STATES) as DeliveryState[]).map(
                        (s) => (
                            <option key={s} value={s}>
                                {`${DELIVERY_STATES[s].label} (${entries.filter((e) => e.list?.state === s).length})`}
                            </option>
                        ),
                    )}
                </NativeSelect>
            ) : null}
            {!classic && municipalities.length > 1 ? (
                <ToggleGroup<OverviewView>
                    label="Ansicht der Schulgemeinden"
                    value={view}
                    onChange={setView}
                    className="w-fit"
                    options={[
                        {
                            value: 'cards',
                            label: 'Karten',
                            icon: <LayoutGrid />,
                        },
                        {
                            value: 'compact',
                            label: 'Kompakt',
                            icon: <List />,
                        },
                    ]}
                />
            ) : null}
            {classic ? null : createButton}
        </div>
    );

    return (
        <AdminLayout>
            <Head title="Schulgemeinden" />
            <PictureHero
                eyebrow={shownRound?.name ?? 'Übertritt'}
                title="Schulgemeinden"
                page="municipalities"
                action={classic ? createButton : undefined}
                tools={
                    lists !== null && lists.rounds.length > 1 ? (
                        <DropdownMenu
                            label="Schuljahr wählen"
                            align="end"
                            triggerClassName={buttonClasses(
                                classic
                                    ? {
                                          variant: 'outline',
                                          className: 'size-full',
                                      }
                                    : { variant: 'ghost' },
                            )}
                            trigger={
                                <>
                                    <CalendarDays
                                        className="size-4"
                                        aria-hidden
                                    />
                                    {shownRound?.name}
                                </>
                            }
                            items={lists.rounds.map((r) => ({
                                id: r.id,
                                label:
                                    r.id === shownRound?.id
                                        ? `${r.name} (gewählt)`
                                        : r.name,
                                onSelect: () =>
                                    router.get(
                                        '/verwaltung/schulen',
                                        { einschulung: r.id },
                                        {
                                            preserveScroll: true,
                                            preserveState: true,
                                        },
                                    ),
                            }))}
                        />
                    ) : undefined
                }
            />
            {round === null && canInvite ? (
                <Alert variant="info">
                    Zurzeit ist keine Einschulung offen. Einladen geht, sobald
                    das nächste Schuljahr eröffnet ist; vorher haben die
                    Schulgemeinden keinen Zugang.
                </Alert>
            ) : open > 0 ? (
                <Alert variant="warning">
                    {open === 1
                        ? '1 Schulgemeinde hat noch kein Konto der Schulverwaltung.'
                        : `${open} Schulgemeinden haben noch kein Konto der Schulverwaltung.`}
                </Alert>
            ) : null}
            {pageError !== undefined ? (
                <Alert variant="destructive">{pageError}</Alert>
            ) : null}
            {classic && municipalities.length > 0 ? (
                <MunicipalityClassicTables
                    entries={found}
                    round={shownRound?.name ?? null}
                    toolbar={toolbar}
                    actions={actions}
                />
            ) : (
                <>
                    {classic ? null : toolbar}
                    <section
                        id="schulgemeinden"
                        aria-label="Schulgemeinden"
                        className="flex scroll-mt-24 flex-col gap-5"
                    >
                        <p
                            role="status"
                            className={filtered ? 'text-sm' : 'sr-only'}
                        >
                            {!filtered
                                ? ''
                                : found.length === 1
                                  ? '1 Schulgemeinde gefunden'
                                  : `${found.length} Schulgemeinden gefunden`}
                        </p>
                        {municipalities.length === 0 ? (
                            <EmptyState
                                icon={<Landmark />}
                                title="Noch keine Schulgemeinde"
                                description="Wählen Sie die Primarschulgemeinden aus dem Verzeichnis oder legen Sie sie mit «Neue Schulgemeinde» an."
                            />
                        ) : found.length === 0 ? null : view === 'compact' &&
                          municipalities.length > 1 ? (
                            <MunicipalityTable
                                entries={found}
                                actions={actions}
                                caption={
                                    shownRound !== null
                                        ? `Schulgemeinden und Klassenlisten, ${shownRound.name}`
                                        : 'Schulgemeinden'
                                }
                            />
                        ) : (
                            found.map((entry) => (
                                <MunicipalityCard
                                    key={entry.municipality.id}
                                    entry={entry}
                                    actions={actions}
                                />
                            ))
                        )}
                    </section>
                </>
            )}

            {choosing ? (
                <MunicipalityDirectoryWindow
                    directory={directory}
                    onClose={() => setChoosing(false)}
                />
            ) : null}
            <Dialog
                open={creating}
                onOpenChange={setCreating}
                title="Neue Schulgemeinde"
                description="Danach Domain, Funktions-E-Mail und Telefon auf der Seite der Schulgemeinde ergänzen."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setCreating(false)}
                        >
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={hasChanges(create.data, {})}
                            loading={create.processing}
                            onClick={() => create.post('/verwaltung/schulen')}
                        >
                            Anlegen
                        </SaveButton>
                    </>
                }
            >
                <Field label="Name" error={create.errors.name} required>
                    <Input
                        maxLength={120}
                        value={create.data.name}
                        onChange={(e) => create.setData('name', e.target.value)}
                    />
                </Field>
            </Dialog>

            <Dialog
                open={inviting !== null}
                onOpenChange={(o) => (o ? null : setInviting(null))}
                title={`Schulverwaltung von ${inviting?.name ?? ''} einladen`}
                description="Hat die Person noch kein Konto, wird ein persönliches Konto mit der Rolle «Schulverwaltung Primarschule» angelegt. Den Link setzt Registry an der Stelle {zugang} ein."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setInviting(null)}
                        >
                            Abbrechen
                        </Button>
                        <Button
                            loading={form.processing}
                            onClick={() =>
                                inviting !== null &&
                                round !== null &&
                                form.post(
                                    `/verwaltung/einschulungen/${round.id}/gemeinden/${inviting.id}/einladung`,
                                    {
                                        preserveScroll: true,
                                        onSuccess: () => setInviting(null),
                                    },
                                )
                            }
                        >
                            Einladung senden
                        </Button>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    {assignmentsOnly ? (
                        <Alert variant="info">
                            Eine neue Person kann erst liefern, wenn der
                            Organisations-Admin ihr unter «Sicherheitsprotokoll»
                            › «Zuweisungen» eine Funktion gibt. Bitte vor der
                            Einladung absprechen.
                        </Alert>
                    ) : null}
                    {inviting?.will_be_admin ? (
                        <Alert variant="info">
                            Die Schulgemeinde hat noch keine Person mit Admin.
                            Wird ein neues Konto angelegt, wird diese Person
                            Admin: Sie kann in ihrer Schulgemeinde weitere
                            Personen erfassen; diese bestätigen Sie unter
                            «Konten verwalten».
                        </Alert>
                    ) : null}
                    <Field label="Name" error={form.errors.name} required>
                        <Input
                            autoComplete="name"
                            maxLength={120}
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="E-Mail"
                        error={form.errors.email}
                        hint={`Persönliche Adresse der Schulverwaltung in der Domain ${inviting?.invite_domain ?? ''}, keine private Adresse.`}
                        required
                    >
                        <Input
                            type="email"
                            autoComplete="email"
                            maxLength={254}
                            value={form.data.email}
                            onChange={(e) =>
                                form.setData('email', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Frist für die Liste"
                        error={form.errors.due_on}
                        required
                    >
                        <Input
                            type="date"
                            min={new Date().toLocaleDateString('sv-SE')}
                            value={form.data.due_on}
                            onChange={(e) =>
                                form.setData('due_on', e.target.value)
                            }
                        />
                    </Field>
                    <Field label="Betreff" error={form.errors.subject} required>
                        <Input
                            maxLength={limits.subject}
                            value={form.data.subject}
                            onChange={(e) =>
                                form.setData('subject', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Text"
                        hint="Keine Angaben zu Kindern oder weiteren Personen. Platzhalter {name}, {frist} und {zugang} ersetzt Registry beim Versand. Fehlt {zugang}, folgt der Link am Schluss."
                        error={form.errors.message}
                        required
                    >
                        <Textarea
                            rows={14}
                            maxLength={limits.text}
                            value={form.data.message}
                            onChange={(e) =>
                                form.setData('message', e.target.value)
                            }
                        />
                    </Field>
                    {deliveryError !== undefined ? (
                        <Alert variant="destructive">{deliveryError}</Alert>
                    ) : null}
                    <MailPreview
                        mails={[
                            {
                                template: 'einladung-primar',
                                subject: form.data.subject,
                                body: form.data.message,
                                values: {
                                    name: form.data.name || undefined,
                                    gemeinde: inviting?.name,
                                    einschulung: round?.name,
                                    frist: form.data.due_on
                                        ? formatDate(form.data.due_on)
                                        : undefined,
                                },
                            },
                        ]}
                    />
                </div>
            </Dialog>

            <MunicipalityAccountsSheet
                municipality={shownAccounts}
                open={accounts.open && shownAccounts !== null}
                onClose={() => setAccounts((a) => ({ ...a, open: false }))}
                canInvite={canInvite}
                assignmentsOnly={assignmentsOnly}
                createBlocked={
                    shownAccounts === null ? null : directBlocked(shownAccounts)
                }
                onCreate={() =>
                    shownAccounts !== null &&
                    actions.createAccount(shownAccounts)
                }
                error={
                    direct.open ? undefined : (errors.account ?? errors.email)
                }
            />
            {direct.municipality !== null ? (
                <DirectPrimaryAccount
                    municipality={direct.municipality}
                    open={direct.open}
                    onClose={() => setDirect((d) => ({ ...d, open: false }))}
                    assignmentsOnly={assignmentsOnly}
                />
            ) : null}
            {deliveries.dialogs}
        </AdminLayout>
    );
}
