import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
    buttonClasses,
} from '@eduksx/ui';
import { ButtonRow, useStil } from '@eduksx/ui/experimental';
import { ArrowRight } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { ClassicActions } from '@/components/classic-actions';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { MailPreview, letterVariants } from '@/components/mail-preview';
import { PageSection, TablePanel } from '@/components/page-layout';
import { ParentAccessDetails } from '@/components/parent-access-details';
import {
    type ParentAccessAction,
    ParentAccessList,
    type ParentAccessRow,
} from '@/components/parent-access-list';
import {
    ParentAccessRules,
    ParentAccessSecurity,
    ParentAccessSecurityNote,
} from '@/components/parent-access-security';
import { ParentsKeyPicture } from '@/components/parents-key-picture';
import { PdfPreviewLink } from '@/components/pdf-preview-link';
import { PictureHero } from '@/components/picture-hero';
import AdminLayout from '@/layouts/admin-layout';
import { postPdf } from '@/lib/post-pdf';
import { ensureStepUp } from '@/lib/step-up';

type Person = {
    guardian_id: string;
    class_name: string;
    student: string;
    person: string;
};

/** Rückfrage je Aktion; den Vermerk «kein Elternzugang» entfernt nur die Verwaltung (Auflage 755). */
const DIALOG: Record<
    Exclude<ParentAccessAction, 'show'>,
    {
        title: string;
        confirm: string;
        action: string;
        text: (person: string, row: ParentAccessRow | null) => string;
    }
> = {
    unlock: {
        title: 'Zugang entsperren?',
        confirm: 'Entsperren',
        action: 'entsperren',
        text: (person) =>
            `${person} kann sich danach wieder mit Link und Code anmelden. Die Fehlversuche beginnen bei 0.`,
    },
    revoke: {
        title: 'Zugang widerrufen?',
        confirm: 'Widerrufen',
        action: 'widerrufen',
        text: (person) =>
            `Link und Code von ${person} gelten danach nicht mehr. Eine laufende Anmeldung endet sofort.`,
    },
    restore: {
        title: 'Widerruf aufheben?',
        confirm: 'Widerruf aufheben',
        action: 'widerruf-aufheben',
        text: (person) =>
            `${person} kann danach wieder einen Elternzugang erhalten. Zugang gibt es erst, wenn Link und Brief neu ausgelöst sind, durch die Klassenlehrperson oder hier. Ist die E-Mail-Adresse noch bestätigt, gehen ab sofort wieder E-Mails an diese Person, zum Beispiel Einladung und Terminbestätigung. Soll sie dauerhaft keinen Zugang haben, vermerken Sie stattdessen «Kein Elternzugang».`,
    },
    letter: {
        title: 'Auf Brief umstellen?',
        confirm: 'Auf Brief umstellen',
        action: 'auf-brief',
        text: (person) =>
            `${person} kann sich danach nicht mehr ohne Brief anmelden. Der Link gilt nicht mehr, eine laufende Anmeldung endet sofort. Danach braucht es einen neuen Brief und einen neuen Link, durch die Klassenlehrperson oder hier.`,
    },
    deny: {
        title: '«Kein Elternzugang» vermerken?',
        confirm: 'Vermerken',
        action: 'vermerk-setzen',
        text: (person) =>
            `Link und Code von ${person} gelten danach nicht mehr, und es gibt keinen neuen Zugang, bis die Verwaltung den Vermerk entfernt.`,
    },
    confirm: {
        title: 'Bestätigung anfordern?',
        confirm: 'Anfrage senden',
        action: 'bestaetigung',
        text: (person) =>
            `${person} erhält eine E-Mail und bestätigt damit nur die E-Mail-Adresse. Eine frühere Anfrage gilt danach nicht mehr. Wurde die Adresse eben erst geändert, fragen Sie zuerst bei der Person nach.`,
    },
    send: {
        title: 'Link senden?',
        confirm: 'Link senden',
        action: 'link',
        text: (person, row) =>
            `${person} erhält eine E-Mail mit einem persönlichen Link.${row?.link_active ? ' Der bisherige Link gilt danach nicht mehr.' : ''}`,
    },
    print: {
        title: 'Brief mit Code drucken?',
        confirm: 'PDF erstellen',
        action: 'brief',
        text: (person, row) =>
            `${row?.has_code ? `Für ${person} entsteht ein neuer Code. Der bisherige Brief gilt danach nicht mehr, eine laufende Anmeldung endet sofort.` : `Für ${person} entsteht ein Code.`} Er erscheint nur dieses eine Mal. Geben Sie den Brief nur dieser Person selbst, nie über das Kind oder die andere Person, und löschen Sie die Datei nach dem Druck.`,
    },
    allow: {
        title: 'Vermerk entfernen?',
        confirm: 'Vermerk entfernen',
        action: 'vermerk-entfernen',
        text: (person) =>
            `${person} kann danach wieder einen Elternzugang erhalten. Bitte vorher klären, ob der Grund für den Vermerk weggefallen ist.`,
    },
};

const DONE: Record<Exclude<ParentAccessAction, 'show'>, string> = {
    unlock: 'Zugang entsperrt.',
    revoke: 'Zugang widerrufen.',
    restore: 'Widerruf aufgehoben.',
    letter: 'Auf Brief umgestellt.',
    deny: '«Kein Elternzugang» vermerkt.',
    allow: 'Vermerk entfernt.',
    confirm: 'Die Bestätigung ist an die E-Mail-Adresse unterwegs.',
    send: 'Der Link ist unterwegs. Ein früherer Link gilt nicht mehr.',
    print: 'Der Brief ist erstellt.',
};

/**
 * Elternzugänge einer Einschulung (#224 E1c, O7, neu gestaltet #635): Stand je Zugang; Entsperren und Entfernen des Vermerks
 * «kein Elternzugang» nur hier, Setzen und Widerrufen auch hier. Recht
 * parent_access.write (Sekretariat, Administration), Aktionen verlangen einen frischen zweiten Faktor (Server). Keine
 * Adressen.
 */
export default function ParentAccesses({
    round,
    accesses,
    without_access: withoutAccess,
}: {
    round: {
        id: string;
        name: string;
        status: string;
        held: boolean;
        reopened: boolean;
    };
    accesses: ParentAccessRow[];
    /** nur während der Sperre nach dem Zurückspielen einer Sicherung */
    without_access: Person[];
}) {
    const [pending, setPending] = useState<{
        kind: Exclude<ParentAccessAction, 'show'>;
        id: string;
        person: string;
        row: ParentAccessRow | null;
    } | null>(null);
    // «Zugang öffnen» aus der Benutzerverwaltung (#1051): Kennung nur im Fragment
    const target = usePage().url.split('#zugang-')[1];
    const [shownId, setShownId] = useState<string | null>(target ?? null);
    const shown = accesses.find(({ id }) => id === shownId) ?? null;
    /** Ergebnis der letzten Aktion, nur bei der Person, zu der es gehört */
    const [result, setResult] = useState<{
        /** Zugang, zu dem die Meldung gehört; das Fenster kann inzwischen eine andere Person zeigen (#953) */
        id: string;
        person: string;
        problem: string | null;
        done: string | null;
    } | null>(null);
    const [version, setVersion] = useState(0);
    const own = result !== null && result.id === shownId ? result : null;
    const canDeny = round.status === 'open' && !round.reopened;

    const onAction = (kind: ParentAccessAction, row: ParentAccessRow) => {
        setResult(null);
        if (kind === 'show') {
            setShownId(row.id);
        } else {
            setPending({
                kind,
                id: kind === 'deny' ? row.guardian_id : row.id,
                person: row.person,
                row,
            });
        }
    };

    /** Der Code entsteht beim Druck: PDF als Antwort, danach die Liste neu laden */
    const print = async (row: ParentAccessRow) => {
        const step = await ensureStepUp();
        if (step === 'cancelled') {
            return;
        }
        const answer = await postPdf(
            `/verwaltung/elternzugaenge/${row.id}/brief`,
            { new_code: row.has_code },
            'uebertritt-elternbrief.pdf',
        );
        setResult({
            id: row.id,
            person: row.person,
            problem: answer.ok
                ? null
                : (answer.message ??
                  'Der Druck ist fehlgeschlagen. Bitte laden Sie die Seite neu.'),
            done: answer.ok
                ? 'Der Brief ist erstellt. Bitte löschen Sie die Datei nach dem Druck.'
                : null,
        });
        setVersion((v) => v + 1);
        router.reload({ only: ['accesses'] });
    };

    const classic = useStil() === 'klassisch';
    const list = (
        <ParentAccessList
            title={round.name}
            rows={accesses}
            held={round.held}
            canDeny={canDeny}
            actions={
                accesses.length === 0 ? (
                    <ButtonRow className="sm:w-fit">
                        <Link
                            href={`/verwaltung/einschulungen/${round.id}/klassen`}
                            className={buttonClasses({
                                variant: 'outline',
                            })}
                        >
                            Zu den Klassen
                        </Link>
                    </ButtonRow>
                ) : null
            }
            onAction={onAction}
        />
    );

    return (
        <AdminLayout>
            <Head title={`Elternzugänge – ${round.name}`} />
            <PictureHero
                eyebrow={round.name}
                title="Elternzugänge"
                page="parent_accesses"
                back={{
                    href: `/verwaltung/einschulungen/${round.id}`,
                    label: 'Vorbereitung und Planung',
                }}
            />
            {own === null && (result?.problem || result?.done) ? (
                <Alert
                    variant={result.problem ? 'destructive' : 'success'}
                    announce
                >
                    {`${result.person}: ${result.problem ?? result.done}`}
                </Alert>
            ) : null}
            {round.held ? (
                <Alert variant="warning">
                    Nach dem Zurückspielen einer Sicherung ist die Einschulung
                    gesperrt. Bitte seither widerrufene Zugänge erneut
                    widerrufen und fehlende Vermerke «kein Elternzugang»
                    nachtragen, bevor der Stand bestätigt wird.
                </Alert>
            ) : null}
            {classic ? (
                <>
                    <PageSection
                        number={1}
                        title="Zugänge"
                        panel={false}
                        description={
                            <p>
                                Zugänge der Eltern, die eine Klassenlehrperson
                                angelegt hat.
                            </p>
                        }
                    >
                        {list}
                    </PageSection>
                    {withoutAccess.length > 0 ? (
                        <PageSection
                            number={2}
                            title="Personen ohne Zugang"
                            panel={false}
                            description={
                                <p>
                                    Nur während der Sperre: Fehlt hier jemandem
                                    ein seit der Sicherung gesetzter Vermerk
                                    «kein Elternzugang», bitte nachtragen.
                                </p>
                            }
                        >
                            <ClassicTable
                                title={`Personen ohne Zugang – ${round.name}`}
                                empty=""
                                columns={[
                                    { label: 'Klasse', width: 'w-20' },
                                    { label: 'Lernende' },
                                    { label: 'Person' },
                                    {
                                        label: 'Aktion',
                                        width: ACTIONS_WIDTH[1],
                                    },
                                ]}
                            >
                                {withoutAccess.map((p) => (
                                    <TableRow key={p.guardian_id}>
                                        <TableCell>{p.class_name}</TableCell>
                                        <TableCell className="font-medium">
                                            {p.student}
                                        </TableCell>
                                        <TableCell>{p.person}</TableCell>
                                        <TableCell>
                                            <ClassicActions
                                                id={p.guardian_id}
                                                name={p.person}
                                                columns={1}
                                                items={[
                                                    {
                                                        label: 'Kein Zugang …',
                                                        blocked: null,
                                                        run: () =>
                                                            setPending({
                                                                kind: 'deny',
                                                                id: p.guardian_id,
                                                                person: p.person,
                                                                row: null,
                                                            }),
                                                    },
                                                ]}
                                            />
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </ClassicTable>
                        </PageSection>
                    ) : null}
                    <PageSection
                        number={withoutAccess.length > 0 ? 3 : 2}
                        title="Sicherheit und Löschung"
                        columns={1}
                    >
                        <ParentAccessRules />
                    </PageSection>
                </>
            ) : (
                <>
                    {accesses.length === 0 ? (
                        <section
                            aria-labelledby="leer-titel"
                            className="flex flex-col items-center gap-4 rounded-xl border border-border bg-card px-5 py-8 text-center text-card-foreground shadow-card"
                        >
                            <ParentsKeyPicture className="w-72 max-w-full text-primary-mark" />
                            <h2
                                id="leer-titel"
                                className="font-title text-3xl font-bold"
                            >
                                Noch keine Elternzugänge
                            </h2>
                            <p className="max-w-xl text-balance">
                                Die Klassenlehrpersonen erstellen die Zugänge
                                für die Eltern. Sobald ein Zugang besteht,
                                erscheint er hier.
                            </p>
                            <Link
                                href={`/verwaltung/einschulungen/${round.id}/klassen`}
                                className={buttonClasses({
                                    variant: 'outline',
                                })}
                            >
                                Zu den Klassen
                                <ArrowRight className="size-4" aria-hidden />
                            </Link>
                        </section>
                    ) : (
                        list
                    )}
                    {withoutAccess.length > 0 ? (
                        <PageSection
                            title="Personen ohne Zugang"
                            panel={false}
                            description={
                                <p>
                                    Nur während der Sperre: Fehlt hier jemandem
                                    ein seit der Sicherung gesetzter Vermerk
                                    «kein Elternzugang», bitte nachtragen.
                                </p>
                            }
                        >
                            <TablePanel>
                                <Table scrollLabel="Personen ohne Zugang">
                                    <TableCaption>{`Personen ohne Zugang – ${round.name}`}</TableCaption>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead scope="col">
                                                Klasse
                                            </TableHead>
                                            <TableHead scope="col">
                                                Lernende
                                            </TableHead>
                                            <TableHead scope="col">
                                                Person
                                            </TableHead>
                                            <TableHead scope="col">
                                                Aktionen
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {withoutAccess.map((p) => (
                                            <TableRow key={p.guardian_id}>
                                                <TableCell>
                                                    {p.class_name}
                                                </TableCell>
                                                <TableCell>
                                                    {p.student}
                                                </TableCell>
                                                <TableCell>
                                                    {p.person}
                                                </TableCell>
                                                <TableCell>
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        aria-label={`«Kein Elternzugang» für ${p.person} vermerken`}
                                                        onClick={() =>
                                                            setPending({
                                                                kind: 'deny',
                                                                id: p.guardian_id,
                                                                person: p.person,
                                                                row: null,
                                                            })
                                                        }
                                                    >
                                                        Kein Elternzugang
                                                    </Button>
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </TablePanel>
                        </PageSection>
                    ) : null}
                    {accesses.length === 0 ? (
                        <ParentAccessSecurityNote />
                    ) : (
                        <ParentAccessSecurity />
                    )}
                </>
            )}
            {shown ? (
                <ParentAccessDetails
                    key={shown.id}
                    row={shown}
                    version={version}
                    problem={own?.problem ?? null}
                    done={own?.done ?? null}
                    onAction={onAction}
                    onClose={() => {
                        setShownId(null);
                        // eine Meldung zu einer anderen Person bleibt auf der Seite stehen
                        setResult((now) => (now?.id === shown.id ? null : now));
                    }}
                />
            ) : null}
            <AlertDialog
                open={pending !== null}
                onOpenChange={(open) => (open ? null : setPending(null))}
                title={pending ? DIALOG[pending.kind].title : ''}
                description={
                    pending
                        ? DIALOG[pending.kind].text(pending.person, pending.row)
                        : ''
                }
                confirmLabel={pending ? DIALOG[pending.kind].confirm : ''}
                tone={
                    pending?.kind === 'revoke' || pending?.kind === 'deny'
                        ? 'destructive'
                        : 'default'
                }
                onConfirm={() => {
                    if (pending?.kind === 'print' && pending.row) {
                        void print(pending.row);
                    } else if (pending) {
                        router.post(
                            `/verwaltung/elternzugaenge/${pending.kind === 'deny' ? 'personen/' : ''}${pending.id}/${DIALOG[pending.kind].action}`,
                            {},
                            {
                                preserveScroll: true,
                                onFinish: () => setVersion((v) => v + 1),
                                onError: (errors) =>
                                    setResult({
                                        id: pending.id,
                                        person: pending.person,
                                        problem:
                                            errors.parent_access ??
                                            'Das hat nicht geklappt. Bitte laden Sie die Seite neu.',
                                        done: null,
                                    }),
                                // auf der Seite meldet es die Kopfzeile, im Fenster wäre sie verdeckt
                                onSuccess: () =>
                                    shown === null
                                        ? undefined
                                        : setResult({
                                              id: pending.id,
                                              person: pending.person,
                                              problem: null,
                                              done: DONE[pending.kind],
                                          }),
                            },
                        );
                    }
                    setPending(null);
                }}
            >
                {pending?.kind === 'confirm' ? (
                    <MailPreview mails={[{ template: 'eltern-bestaetigen' }]} />
                ) : pending?.kind === 'send' ? (
                    <MailPreview
                        mails={letterVariants(
                            'eltern-zugang',
                            !pending.row?.without_letter,
                            pending.row?.without_letter ?? false,
                        )}
                    />
                ) : pending?.kind === 'print' ? (
                    <PdfPreviewLink
                        href={`/verwaltung/elternzugaenge/${pending.id}/brief/vorschau.pdf`}
                        subject={`Brief an ${pending.person}`}
                    />
                ) : null}
            </AlertDialog>
        </AdminLayout>
    );
}
