import { Head, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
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
import { Fragment, useState } from 'react';
import {
    PageBand,
    PageSection,
    SectionNote,
    TablePanel,
} from '@/components/page-layout';
import ParentInfoSection, {
    type ParentInfo,
} from '@/components/parent-info-section';
import TransitionLayout from '@/layouts/transition-layout';
import { postPdf } from '@/lib/post-pdf';
import type { ParentAccessStatus } from '@/types/parent-access';
import { formatDate } from '@/types/shared';

type Guardian = ParentAccessStatus & {
    id: string;
    position: number;
    name: string;
};

type Preinfo = 'none' | 'agreed' | 'discuss';

type Student = {
    id: string;
    family_name: string;
    given_name: string;
    has_appointment: boolean;
    /** Angaben (#225 E2, O8): nur «bestätigt am» und «Korrektur offen» */
    reports: { open: boolean; confirmed_on: string | null };
    /** Vorinformation (#228 E5): Stand je Kind, ohne wer; bei Widerspruch «discuss» */
    preinfo: Preinfo;
    /** Einladung (#226 E3) */
    invitation: {
        state: 'not_invited' | 'invited' | 'changed';
        invited_on: string | null;
        mails: number;
        letters: number;
    };
    guardians: Guardian[];
};

type Preview = {
    children: number;
    mails: number;
    letters: number;
    codes_printed: number;
};

type Pending = {
    kind: 'new_code' | 'revoke' | 'no_access';
    guardian: Guardian;
} | null;

const INVITATION_LABEL: Record<Student['invitation']['state'], string> = {
    not_invited: 'nicht eingeladen',
    invited: 'eingeladen',
    changed: 'Termin seither geändert',
};

/**
 * Elternzugang der eigenen Klasse (#224 E1, Menüpunkt «Elterninfo»): je Kind und erziehungsberechtigte Person der Stand
 * und die Aktionen. Ablauf: Adresse bestätigen lassen, Brief mit Code drucken, Zugang (Link) senden. Ohne bestätigte
 * Adresse gibt es nur einen Brief ohne Code (kein Online-Zugang). Abschnitt 2: Einladungen zum Gespräch (#226 E3)
 * je Kind oder für die Klasse (Vorschau mit Anzahl E-Mails und Briefe) und Sammelbrief der Klasse.
 */
export default function TransitionParents({
    class: klass,
    free_slots: freeSlots,
    info,
    preview,
    students,
}: {
    class: { name: string; school: string };
    /** freie, freigegebene Zeitfenster (#227); ohne sie keine Wahl online */
    free_slots: number;
    /** Text der Einladung und Freigabe der provisorischen Zuteilung (#291, #294) */
    info: ParentInfo;
    preview: Preview;
    students: Student[];
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [pending, setPending] = useState<Pending>(null);
    const [letterError, setLetterError] = useState<string | null>(null);
    const [busy, setBusy] = useState<string | null>(null);
    const [classAction, setClassAction] = useState<
        'invite' | 'new_codes' | null
    >(null);

    const classLetters = async (newCode: boolean) => {
        setLetterError(null);
        setBusy('class');
        const result = await postPdf(
            '/uebertritt/eltern/briefe',
            { new_code: newCode },
            'uebertritt-elternbriefe-klasse.pdf',
        );
        setBusy(null);
        if (!result.ok) {
            setLetterError(
                result.message ??
                    'Die Briefe konnten nicht erstellt werden. Bitte laden Sie die Seite neu.',
            );
        }
        router.reload({ only: ['students', 'preview'] });
    };

    const post = (guardian: Guardian, path: string) =>
        router.post(
            `/uebertritt/eltern/${guardian.id}/${path}`,
            {},
            { preserveScroll: true },
        );

    const letter = async (guardian: Guardian, newCode: boolean) => {
        setLetterError(null);
        setBusy(guardian.id);
        const result = await postPdf(
            `/uebertritt/eltern/${guardian.id}/brief`,
            { new_code: newCode },
            'uebertritt-elternbrief.pdf',
        );
        setBusy(null);
        if (!result.ok) {
            setLetterError(
                result.message ??
                    'Der Brief konnte nicht erstellt werden. Bitte laden Sie die Seite neu.',
            );
        }
        // Stand (Code gedruckt) neu laden
        router.reload({ only: ['students'] });
    };

    const count = students.reduce((sum, s) => sum + s.guardians.length, 0);

    return (
        <TransitionLayout signedIn>
            <Head title="Elterninfo – Übertritt" />
            <PageBand
                title="Elterninfo"
                badges={
                    <>
                        <Badge variant="outline">
                            Klasse {klass.name}, {klass.school}
                        </Badge>
                        <Badge variant="outline">
                            {count === 1 ? '1 Person' : `${count} Personen`}
                        </Badge>
                    </>
                }
            />
            {errors.parent_access || letterError ? (
                <Alert variant="destructive" announce>
                    {errors.parent_access ?? letterError}
                </Alert>
            ) : null}
            <PageSection
                number={1}
                title="Zugänge der Eltern"
                panel={false}
                description={
                    <>
                        <p>
                            Eltern erhalten einen Zugang ohne Konto: mit dem
                            Link aus der E-Mail und dem Code auf dem Brief. Je
                            erziehungsberechtigte Person gibt es einen eigenen
                            Zugang.
                        </p>
                        <ol className="list-decimal pl-5">
                            <li>Bestätigung der E-Mail-Adresse anfordern.</li>
                            <li>Brief mit Code drucken und übergeben.</li>
                            <li>Zugang (Link) per E-Mail senden.</li>
                        </ol>
                        <SectionNote>
                            Ohne bestätigte E-Mail-Adresse gibt es keinen
                            Online-Zugang; der Brief enthält dann keinen Code.
                            Mit «kein Elternzugang» schliessen Sie eine Person
                            aus, ohne einen Grund zu erfassen.
                        </SectionNote>
                    </>
                }
            >
                <TablePanel>
                    <Table scrollLabel="Elternzugänge">
                        <TableCaption>{`Elternzugänge der Klasse ${klass.name}`}</TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead scope="col">Kind</TableHead>
                                <TableHead scope="col">Person</TableHead>
                                <TableHead scope="col">E-Mail</TableHead>
                                <TableHead scope="col">Stand</TableHead>
                                <TableHead scope="col">Aktionen</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {count === 0 ? (
                                <TableEmpty colSpan={5}>
                                    Keine erziehungsberechtigten Personen
                                    erfasst.
                                </TableEmpty>
                            ) : (
                                students.map((student) => (
                                    <Fragment key={student.id}>
                                        {student.guardians.map((g, index) => (
                                            <TableRow key={g.id}>
                                                {index === 0 ? (
                                                    <TableCell
                                                        rowSpan={
                                                            student.guardians
                                                                .length
                                                        }
                                                        className="align-top font-medium"
                                                    >
                                                        {student.family_name}{' '}
                                                        {student.given_name}
                                                        <ReportState
                                                            reports={
                                                                student.reports
                                                            }
                                                        />
                                                        <PreinfoState
                                                            preinfo={
                                                                student.preinfo
                                                            }
                                                        />
                                                    </TableCell>
                                                ) : null}
                                                <TableCell>{g.name}</TableCell>
                                                <TableCell>
                                                    {g.masked_email ?? '–'}
                                                </TableCell>
                                                <TableCell>
                                                    <StatusCell guardian={g} />
                                                </TableCell>
                                                <TableCell>
                                                    <Actions
                                                        guardian={g}
                                                        busy={busy === g.id}
                                                        onConfirm={() =>
                                                            post(
                                                                g,
                                                                'bestaetigung',
                                                            )
                                                        }
                                                        onSend={() =>
                                                            post(g, 'zugang')
                                                        }
                                                        onLetter={() =>
                                                            void letter(
                                                                g,
                                                                false,
                                                            )
                                                        }
                                                        onAsk={(kind) =>
                                                            setPending({
                                                                kind,
                                                                guardian: g,
                                                            })
                                                        }
                                                        onAllow={() =>
                                                            router.delete(
                                                                `/uebertritt/eltern/${g.id}/kein-zugang`,
                                                                {
                                                                    preserveScroll: true,
                                                                },
                                                            )
                                                        }
                                                    />
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </Fragment>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </TablePanel>
            </PageSection>
            <ParentInfoSection info={info} number={2} />
            <PageSection
                number={3}
                title="Einladungen zum Gespräch"
                panel={false}
                description={
                    <>
                        <p>
                            Die Einladung geht an jede Person mit bestätigter
                            E-Mail-Adresse: mit dem Termin aus «Gespräche
                            planen» oder der Bitte, online einen Termin zu
                            wählen, und einem neuen Link zum Elternzugang.
                        </p>
                        <SectionNote>
                            Die E-Mail nennt weder das Kind noch die Klasse noch
                            den Code. Personen ohne bestätigte Adresse erhalten
                            einen Brief ohne Code.
                        </SectionNote>
                    </>
                }
            >
                <div className="flex flex-wrap gap-2">
                    <Button
                        onClick={() => setClassAction('invite')}
                        disabled={preview.mails === 0}
                    >
                        Alle einladen
                    </Button>
                    <Button
                        variant="outline"
                        loading={busy === 'class'}
                        onClick={() => void classLetters(false)}
                    >
                        Briefe der Klasse (PDF)
                    </Button>
                    {preview.codes_printed > 0 ? (
                        <Button
                            variant="ghost"
                            onClick={() => setClassAction('new_codes')}
                        >
                            Alle Briefe neu mit neuem Code
                        </Button>
                    ) : null}
                </div>
                <TablePanel>
                    <Table scrollLabel="Einladungen">
                        <TableCaption>{`Einladungen der Klasse ${klass.name}`}</TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead scope="col">Kind</TableHead>
                                <TableHead scope="col">Termin</TableHead>
                                <TableHead scope="col">Stand</TableHead>
                                <TableHead scope="col">E-Mails</TableHead>
                                <TableHead scope="col">Briefe nötig</TableHead>
                                <TableHead scope="col">Aktion</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {students.length === 0 ? (
                                <TableEmpty colSpan={6}>
                                    Keine Kinder.
                                </TableEmpty>
                            ) : (
                                students.map((student) => (
                                    <TableRow key={student.id}>
                                        <TableCell className="font-medium">
                                            {student.family_name}{' '}
                                            {student.given_name}
                                        </TableCell>
                                        <TableCell>
                                            {student.has_appointment
                                                ? 'geplant'
                                                : freeSlots > 0
                                                  ? 'Wahl online'
                                                  : 'offen'}
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant={
                                                    student.invitation.state ===
                                                    'changed'
                                                        ? 'warning'
                                                        : student.invitation
                                                                .state ===
                                                            'invited'
                                                          ? 'success'
                                                          : 'secondary'
                                                }
                                            >
                                                {
                                                    INVITATION_LABEL[
                                                        student.invitation.state
                                                    ]
                                                }
                                            </Badge>
                                            {student.invitation.invited_on ? (
                                                <span className="block text-xs text-muted-foreground">
                                                    eingeladen am{' '}
                                                    {formatDate(
                                                        student.invitation
                                                            .invited_on,
                                                    )}
                                                </span>
                                            ) : null}
                                        </TableCell>
                                        <TableCell>
                                            {student.invitation.mails}
                                        </TableCell>
                                        <TableCell>
                                            {student.invitation.letters}
                                        </TableCell>
                                        <TableCell>
                                            {student.invitation.mails > 0 ? (
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    aria-label={`Eltern von ${student.given_name} ${student.family_name} einladen`}
                                                    onClick={() =>
                                                        router.post(
                                                            `/uebertritt/eltern/kinder/${student.id}/einladen`,
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    {student.invitation
                                                        .state === 'not_invited'
                                                        ? 'Einladen'
                                                        : 'Erneut senden'}
                                                </Button>
                                            ) : (
                                                <span className="text-sm text-muted-foreground">
                                                    nur Brief
                                                </span>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </TablePanel>
            </PageSection>
            <AlertDialog
                open={classAction !== null}
                onOpenChange={(open) => (open ? null : setClassAction(null))}
                title={
                    classAction === 'invite'
                        ? 'Ganze Klasse einladen?'
                        : 'Alle Briefe mit neuem Code drucken?'
                }
                description={
                    classAction === 'invite'
                        ? `${preview.mails === 1 ? '1 E-Mail geht' : `${preview.mails} E-Mails gehen`} an die Eltern von ${preview.children === 1 ? '1 Kind' : `${preview.children} Kindern`}. ${preview.letters === 1 ? '1 Person braucht' : `${preview.letters} Personen brauchen`} einen Brief, weil keine E-Mail-Adresse bestätigt ist. Jede E-Mail enthält einen neuen Link; ein früherer Link gilt nicht mehr.${freeSlots === 0 && students.some((s) => !s.has_appointment) ? ' Es sind keine freien Zeitfenster freigegeben. Eltern ohne Termin erfahren, dass die Klassenlehrperson ihnen den Termin mitteilt.' : ''}`
                        : `Für alle Personen mit bestätigter Adresse entsteht ein neuer Code. ${preview.codes_printed === 1 ? 'Der bisherige Brief gilt' : `Die ${preview.codes_printed} bisherigen Briefe gelten`} danach nicht mehr.`
                }
                confirmLabel={
                    classAction === 'invite'
                        ? 'Einladungen senden'
                        : 'Neue Codes drucken'
                }
                onConfirm={() => {
                    if (classAction === 'invite') {
                        router.post(
                            '/uebertritt/eltern/einladen',
                            {},
                            { preserveScroll: true },
                        );
                    } else {
                        void classLetters(true);
                    }
                    setClassAction(null);
                }}
            />
            <AlertDialog
                open={pending !== null}
                onOpenChange={(open) => (open ? null : setPending(null))}
                title={
                    pending?.kind === 'new_code'
                        ? 'Neuen Code erstellen?'
                        : pending?.kind === 'revoke'
                          ? 'Zugang widerrufen?'
                          : 'Kein Elternzugang vermerken?'
                }
                description={
                    pending?.kind === 'new_code'
                        ? `Für ${pending.guardian.name} entsteht ein neuer Brief mit neuem Code. Der bisherige Brief gilt danach nicht mehr.`
                        : pending?.kind === 'revoke'
                          ? `Link und Code von ${pending.guardian.name} gelten danach nicht mehr. Eine laufende Anmeldung endet sofort.`
                          : `${pending?.guardian.name ?? ''} erhält keinen Online-Zugang. Bestätigung, Link und Code gelten nicht mehr. Ein Grund wird nicht erfasst.`
                }
                confirmLabel={
                    pending?.kind === 'new_code'
                        ? 'Neuen Code erstellen'
                        : pending?.kind === 'revoke'
                          ? 'Widerrufen'
                          : 'Vermerken'
                }
                tone={pending?.kind === 'new_code' ? 'default' : 'destructive'}
                onConfirm={() => {
                    if (pending?.kind === 'new_code') {
                        void letter(pending.guardian, true);
                    } else if (pending?.kind === 'revoke') {
                        post(pending.guardian, 'widerruf');
                    } else if (pending) {
                        post(pending.guardian, 'kein-zugang');
                    }
                    setPending(null);
                }}
            />
        </TransitionLayout>
    );
}

/** Stand der Angaben (#225 E2): ohne Inhalt der Meldungen, die das Sekretariat prüft. */
function ReportState({ reports }: { reports: Student['reports'] }) {
    if (!reports.open && !reports.confirmed_on) {
        return null;
    }

    return (
        <span className="mt-1 flex flex-col gap-1 text-xs font-normal">
            {reports.confirmed_on ? (
                <span>
                    Angaben bestätigt am {formatDate(reports.confirmed_on)}
                </span>
            ) : null}
            {reports.open ? (
                <Badge variant="warning">
                    Korrektur offen beim Sekretariat
                </Badge>
            ) : null}
        </span>
    );
}

/**
 * Vorinformation der Eltern (#228 E5, Auflage 743): ohne Rechtswirkung, massgebend ist die Unterschrift. Bei
 * Widerspruch zweier Personen «Gespräch verlangt», ohne zu sagen, wer was geantwortet hat.
 */
function PreinfoState({ preinfo }: { preinfo: Preinfo }) {
    if (preinfo === 'none') {
        return null;
    }

    return (
        <span className="mt-1 flex flex-col gap-1 text-xs font-normal">
            {preinfo === 'agreed' ? (
                <Badge variant="success">Vorinformation: einverstanden</Badge>
            ) : (
                <Badge variant="warning">
                    Vorinformation: Gespräch verlangt
                </Badge>
            )}
        </span>
    );
}

function StatusCell({ guardian: g }: { guardian: Guardian }) {
    const details: string[] = [];
    if (g.link_valid_until) {
        details.push(`Link gültig bis ${formatDate(g.link_valid_until)}`);
    }
    if (g.code_issued_on) {
        details.push(`Brief vom ${formatDate(g.code_issued_on)}`);
    }
    if (g.last_used_on) {
        details.push(`zuletzt angemeldet ${formatDate(g.last_used_on)}`);
    }

    return (
        <div className="flex flex-col gap-1">
            <Badge
                variant={
                    g.locked || g.no_access
                        ? 'warning'
                        : g.state === 'ready'
                          ? 'success'
                          : 'secondary'
                }
            >
                {g.label}
            </Badge>
            {details.length > 0 ? (
                <span className="text-xs text-muted-foreground">
                    {details.join(', ')}
                </span>
            ) : null}
        </div>
    );
}

function Actions({
    guardian: g,
    busy,
    onConfirm,
    onSend,
    onLetter,
    onAsk,
    onAllow,
}: {
    guardian: Guardian;
    busy: boolean;
    onConfirm: () => void;
    onSend: () => void;
    onLetter: () => void;
    onAsk: (kind: 'new_code' | 'revoke' | 'no_access') => void;
    onAllow: () => void;
}) {
    if (g.no_access) {
        return (
            <Button
                variant="outline"
                size="sm"
                aria-label={`Vermerk «kein Elternzugang» für ${g.name} entfernen`}
                onClick={onAllow}
            >
                Vermerk entfernen
            </Button>
        );
    }
    const canRevoke = g.link_active || g.has_code;

    return (
        <div className="flex flex-wrap gap-2">
            {g.has_email && !g.confirmed ? (
                <Button
                    variant="outline"
                    size="sm"
                    aria-label={`Bestätigung der E-Mail-Adresse für ${g.name} anfordern`}
                    onClick={onConfirm}
                >
                    Bestätigung anfordern
                </Button>
            ) : null}
            {g.confirmed && !g.locked ? (
                <Button
                    variant="outline"
                    size="sm"
                    aria-label={
                        g.link_active
                            ? `Neuen Link an ${g.name} senden; der bisherige Link gilt dann nicht mehr`
                            : `Zugang an ${g.name} senden`
                    }
                    title={
                        g.link_active
                            ? 'Der bisherige Link gilt dann nicht mehr.'
                            : undefined
                    }
                    onClick={onSend}
                >
                    {g.link_active ? 'Neuen Link senden' : 'Zugang senden'}
                </Button>
            ) : null}
            {!g.has_code ? (
                <Button
                    variant="outline"
                    size="sm"
                    loading={busy}
                    aria-label={`Brief für ${g.name} als PDF`}
                    onClick={onLetter}
                >
                    Brief (PDF)
                </Button>
            ) : (
                <Button
                    variant="outline"
                    size="sm"
                    loading={busy}
                    aria-label={`Neuer Code für ${g.name}`}
                    onClick={() => onAsk('new_code')}
                >
                    Neuer Code
                </Button>
            )}
            {canRevoke ? (
                <Button
                    variant="outline"
                    size="sm"
                    aria-label={`Zugang von ${g.name} widerrufen`}
                    onClick={() => onAsk('revoke')}
                >
                    Widerrufen
                </Button>
            ) : null}
            <Button
                variant="ghost"
                size="sm"
                aria-label={`Kein Elternzugang für ${g.name} vermerken`}
                onClick={() => onAsk('no_access')}
            >
                Kein Zugang
            </Button>
        </div>
    );
}
