import { Link } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { useState } from 'react';
import { LogoFields } from '@/components/logo-fields';
import { PageSection, TablePanel } from '@/components/page-layout';
import {
    LIST_TITLES,
    PrimaryDeliveryList,
    type ListKind,
} from '@/components/primary-delivery-lists';
import { PrimaryBand } from '@/components/primary-band';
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
} from '@/components/primary-municipality-parts';

/** Seite «Schulgemeinde» der Primar in «Klassisch»: nummerierte Abschnitte untereinander, Personen als Tabelle. */
export function MunicipalityClassic({
    municipality,
    people,
    rounds,
    lists,
    canManage,
    pendingDays,
    history,
    accountError,
    onNew,
    onEdit,
    onReset,
}: MunicipalityView) {
    return (
        <>
            <PrimaryBand
                page="primary_municipality"
                title="Schulgemeinde und Personen"
                back={{ href: '/primar', label: 'Zurück zu den Listen' }}
                municipality={municipality.name}
                plain
                actions={
                    canManage ? (
                        <Button onClick={onNew}>Neue Person</Button>
                    ) : undefined
                }
            />
            <PageSection
                id="angaben"
                number={1}
                title="Angaben der Schulgemeinde"
                description={
                    <p>
                        Diese Angaben ändert die Sekundarschule. Bitte melden
                        Sie Änderungen dort.
                    </p>
                }
                columns={1}
            >
                <dl className="grid grid-cols-1 gap-x-6 gap-y-1 sm:grid-cols-[max-content_1fr]">
                    <dt className="font-medium">Name</dt>
                    <dd>{municipality.name}</dd>
                    <dt className="font-medium">Domain</dt>
                    <dd>{municipality.domain ?? '–'}</dd>
                    <dt className="font-medium">Funktions-E-Mail</dt>
                    <dd>{municipality.contact_email ?? '–'}</dd>
                    <dt className="font-medium">Telefon</dt>
                    <dd>{municipality.contact_phone ?? '–'}</dd>
                </dl>
            </PageSection>

            <PageSection
                id="klassen"
                number={2}
                title="Schulhäuser und Klassen"
                columns={1}
            >
                {rounds.length === 0 ? (
                    <p>
                        Zurzeit gibt es keine offene Einschulung. Schulhäuser
                        und Klassen erfassen Sie je Einschulung.
                    </p>
                ) : (
                    <ul className="flex flex-col gap-1">
                        {rounds.map((r) => (
                            <li key={r.classes_url}>
                                <Link
                                    href={r.classes_url}
                                    className="underline underline-offset-4"
                                >
                                    Schulhäuser und Klassen: {r.name}
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </PageSection>

            <PageSection
                id="personen"
                number={3}
                title="Personen der Schulverwaltung"
                panel={false}
                description={<p>{accountsHint(canManage, pendingDays)}</p>}
            >
                {accountError ? (
                    <Alert variant="destructive">{accountError}</Alert>
                ) : null}
                <TablePanel>
                    <Table scrollLabel="Personen der Schulverwaltung">
                        <TableCaption>
                            Personen der Schulverwaltung {municipality.name}
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Name</TableHead>
                                <TableHead>
                                    Funktion und Ansprechperson für
                                </TableHead>
                                <TableHead>Kontakt</TableHead>
                                <TableHead>Notiz</TableHead>
                                <TableHead>Stand</TableHead>
                                {canManage ? (
                                    <TableHead>Aktionen</TableHead>
                                ) : null}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {people.length === 0 ? (
                                <TableEmpty colSpan={canManage ? 6 : 5}>
                                    Noch keine Person erfasst.
                                </TableEmpty>
                            ) : (
                                people.map((p) => (
                                    <TableRow key={p.id}>
                                        <TableCell>
                                            <span className="flex flex-wrap items-center gap-2">
                                                {p.name}
                                                {p.admin ? (
                                                    <Badge variant="secondary">
                                                        Admin
                                                    </Badge>
                                                ) : null}
                                                {p.ident ? (
                                                    <Badge variant="secondary">
                                                        Funktion in EduKSX-Ident
                                                    </Badge>
                                                ) : null}
                                                {p.self ? (
                                                    <span className="text-sm text-muted-foreground">
                                                        (Sie)
                                                    </span>
                                                ) : null}
                                            </span>
                                        </TableCell>
                                        <TableCell>
                                            <span className="flex flex-col">
                                                <span>
                                                    {p.function_title ?? '–'}
                                                </span>
                                                {p.contact_for !== null ? (
                                                    <span className="text-sm text-muted-foreground">
                                                        Ansprechperson für:{' '}
                                                        {p.contact_for}
                                                    </span>
                                                ) : null}
                                            </span>
                                        </TableCell>
                                        <TableCell>
                                            <span className="flex flex-col">
                                                <span>{p.email}</span>
                                                {p.phone_direct !== null ? (
                                                    <span className="text-sm text-muted-foreground">
                                                        {p.phone_direct}
                                                    </span>
                                                ) : null}
                                            </span>
                                        </TableCell>
                                        <TableCell>{p.note ?? '–'}</TableCell>
                                        <TableCell>
                                            {STATUS[p.status]}
                                        </TableCell>
                                        {canManage ? (
                                            <TableCell>
                                                <div className="flex flex-wrap gap-2">
                                                    <Button
                                                        variant="outline"
                                                        aria-label={`${p.name} bearbeiten`}
                                                        onClick={() =>
                                                            onEdit(p)
                                                        }
                                                    >
                                                        Bearbeiten
                                                    </Button>
                                                    {canReset(p) ? (
                                                        <Button
                                                            variant="outline"
                                                            aria-label={`Passwort von ${p.name} zurücksetzen`}
                                                            onClick={() =>
                                                                onReset(p)
                                                            }
                                                        >
                                                            Passwort
                                                            zurücksetzen …
                                                        </Button>
                                                    ) : null}
                                                </div>
                                            </TableCell>
                                        ) : null}
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </TablePanel>
            </PageSection>
            <PageSection
                id="signatur"
                number={4}
                title="Signatur in Mails"
                columns={1}
                description={
                    <p>
                        Mails der Registry an die Klassenlehrpersonen und Eltern
                        Ihrer Schulgemeinde enden mit dieser Signatur. Ohne
                        eigene Signatur steht die Signatur der Sekundarschule.
                        Nur Funktionsangaben (Stelle, Adresse, Telefon,
                        Funktionsadresse), keine Namen von Personen und keine
                        Angaben zu Lernenden.
                    </p>
                }
            >
                <SignatureForm
                    municipality={municipality}
                    canManage={canManage}
                />
            </PageSection>
            <PageSection id="logos" number={5} title="Logos" columns={1}>
                <LogoFields
                    logos={municipality.logos}
                    base="/primar/gemeinde"
                    owner="municipality"
                    signed={municipality.mail_signature !== null}
                    editable={canManage}
                    sample={SAMPLE_LETTER}
                />
            </PageSection>
            <PageSection
                id="gespraech"
                number={6}
                title="Verzicht auf das Übertrittsgespräch"
                columns={1}
                description={
                    <p>
                        Ausgeschaltet braucht jedes Formular ein Gespräch mit
                        den Eltern. Eingeschaltet kann die Klassenlehrperson
                        «Kein Gespräch gewünscht» wählen. Das Übertrittsformular
                        gilt dann nur mit der digitalen Unterschrift (Deepsign)
                        aller Erziehungsberechtigten. Abgeschlossene Formulare
                        bleiben unverändert.
                    </p>
                }
            >
                <TalkWaiverForm
                    municipality={municipality}
                    canManage={canManage}
                    classic
                />
            </PageSection>
            {lists
                ? (['lernende', 'personal'] as const).map((kind, index) => (
                      <PageSection
                          key={kind}
                          id={kind}
                          number={7 + index}
                          title={LIST_TITLES[kind]}
                          columns={1}
                      >
                          <OnDemandList kind={kind} rounds={lists} />
                      </PageSection>
                  ))
                : null}
            {canManage ? (
                <PageSection
                    id="verlauf"
                    number={lists ? 9 : 7}
                    title="Verlauf der Änderungen"
                    columns={1}
                >
                    <ChangeHistoryPanel history={history} />
                </PageSection>
            ) : null}
            <p className="text-sm text-muted-foreground">
                {canManage ? null : `${ONLY_ADMIN} `}
                {LOGGED}
            </p>
        </>
    );
}

/** Auf der langen Seite nur auf Knopfdruck: Jeder Abruf steht im Protokoll. */
function OnDemandList({
    kind,
    rounds,
}: {
    kind: ListKind;
    rounds: NonNullable<MunicipalityView['lists']>;
}) {
    const [open, setOpen] = useState(false);

    return open ? (
        <PrimaryDeliveryList kind={kind} rounds={rounds} />
    ) : (
        <Button variant="outline" onClick={() => setOpen(true)}>
            {LIST_TITLES[kind]} anzeigen
        </Button>
    );
}
