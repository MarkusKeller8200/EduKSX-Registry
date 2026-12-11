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
import TransitionLayout from '@/layouts/transition-layout';
import { postPdf } from '@/lib/post-pdf';
import type { ParentAccessStatus } from '@/types/parent-access';
import { formatDate } from '@/types/shared';

type Guardian = ParentAccessStatus & {
    id: string;
    position: number;
    name: string;
};

type Student = {
    id: string;
    family_name: string;
    given_name: string;
    has_appointment: boolean;
    /** Angaben (#225 E2, O8): nur «bestätigt am» und «Korrektur offen» */
    reports: { open: boolean; confirmed_on: string | null };
    guardians: Guardian[];
};

type Pending = {
    kind: 'new_code' | 'revoke' | 'no_access';
    guardian: Guardian;
} | null;

/**
 * Elternzugang der eigenen Klasse (#224 E1, Menüpunkt «Eltern»): je Kind und erziehungsberechtigte Person der Stand
 * und die Aktionen. Ablauf: Adresse bestätigen lassen, Brief mit Code drucken, Zugang (Link) senden. Ohne bestätigte
 * Adresse gibt es nur einen Brief ohne Code (kein Online-Zugang). E3 ergänzt die Seite um Einladungen.
 */
export default function TransitionParents({
    class: klass,
    students,
}: {
    class: { name: string; school: string };
    students: Student[];
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [pending, setPending] = useState<Pending>(null);
    const [letterError, setLetterError] = useState<string | null>(null);
    const [busy, setBusy] = useState<string | null>(null);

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
            <Head title="Eltern – Übertritt" />
            <PageBand
                title="Eltern"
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
                    aria-label={`Zugang an ${g.name} senden`}
                    onClick={onSend}
                >
                    Zugang senden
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
