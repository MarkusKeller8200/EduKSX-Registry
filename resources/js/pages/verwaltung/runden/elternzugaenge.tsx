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
import { useStil } from '@eduksx/ui/experimental';
import { ArrowRight } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { ButtonRow } from '@/components/button-row';
import { ClassicActions } from '@/components/classic-actions';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { PageSection, TablePanel } from '@/components/page-layout';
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
import { PictureHero } from '@/components/picture-hero';
import AdminLayout from '@/layouts/admin-layout';

type Person = {
    guardian_id: string;
    class_name: string;
    student: string;
    person: string;
};

/** Rückfrage je Aktion; den Vermerk «kein Elternzugang» entfernt nur die Verwaltung (Auflage 755). */
const DIALOG: Record<
    ParentAccessAction,
    {
        title: string;
        confirm: string;
        action: string;
        text: (person: string) => string;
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
            `${person} kann danach wieder einen Elternzugang erhalten. Zugang gibt es erst, wenn die Klassenlehrperson Link und Brief neu auslöst. Ist die E-Mail-Adresse noch bestätigt, gehen ab sofort wieder E-Mails an diese Person, zum Beispiel Einladung und Terminbestätigung. Soll sie dauerhaft keinen Zugang haben, vermerken Sie stattdessen «Kein Elternzugang».`,
    },
    letter: {
        title: 'Auf Brief umstellen?',
        confirm: 'Auf Brief umstellen',
        action: 'auf-brief',
        text: (person) =>
            `${person} kann sich danach nicht mehr ohne Brief anmelden. Der Link gilt nicht mehr, eine laufende Anmeldung endet sofort. Die Klassenlehrperson druckt den Codebrief und sendet den Link neu.`,
    },
    deny: {
        title: '«Kein Elternzugang» vermerken?',
        confirm: 'Vermerken',
        action: 'vermerk-setzen',
        text: (person) =>
            `Link und Code von ${person} gelten danach nicht mehr, und es gibt keinen neuen Zugang, bis die Verwaltung den Vermerk entfernt.`,
    },
    allow: {
        title: 'Vermerk entfernen?',
        confirm: 'Vermerk entfernen',
        action: 'vermerk-entfernen',
        text: (person) =>
            `${person} kann danach wieder einen Elternzugang erhalten. Bitte vorher klären, ob der Grund für den Vermerk weggefallen ist.`,
    },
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
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [pending, setPending] = useState<{
        kind: ParentAccessAction;
        id: string;
        person: string;
    } | null>(null);
    const canDeny = round.status === 'open' && !round.reopened;

    const classic = useStil() === 'klassisch';
    const list = (
        <ParentAccessList
            title={round.name}
            rows={accesses}
            held={round.held}
            canDeny={canDeny}
            actions={
                accesses.length === 0 ? (
                    <ButtonRow>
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
            onAction={(kind, row) =>
                setPending({
                    kind,
                    id: kind === 'deny' ? row.guardian_id : row.id,
                    person: row.person,
                })
            }
        />
    );

    return (
        <AdminLayout>
            <Head title={`Elternzugänge – ${round.name}`} />
            <PictureHero
                eyebrow={round.name}
                title="Elternzugänge"
                picture="parents"
                back={{
                    href: `/verwaltung/einschulungen/${round.id}`,
                    label: 'Vorbereitung und Planung',
                }}
            />
            {errors.parent_access ? (
                <Alert variant="destructive" announce>
                    {errors.parent_access}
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
                                    { label: 'Kind' },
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
                                                Kind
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
            <AlertDialog
                open={pending !== null}
                onOpenChange={(open) => (open ? null : setPending(null))}
                title={pending ? DIALOG[pending.kind].title : ''}
                description={
                    pending ? DIALOG[pending.kind].text(pending.person) : ''
                }
                confirmLabel={pending ? DIALOG[pending.kind].confirm : ''}
                tone={
                    pending?.kind === 'revoke' || pending?.kind === 'deny'
                        ? 'destructive'
                        : 'default'
                }
                onConfirm={() => {
                    if (pending) {
                        router.post(
                            `/verwaltung/elternzugaenge/${pending.kind === 'deny' ? 'personen/' : ''}${pending.id}/${DIALOG[pending.kind].action}`,
                            {},
                            { preserveScroll: true },
                        );
                    }
                    setPending(null);
                }}
            />
        </AdminLayout>
    );
}
