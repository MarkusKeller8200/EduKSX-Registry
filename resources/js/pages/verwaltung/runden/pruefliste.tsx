import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    Badge,
    AlertDialog,
    Button,
    Dialog,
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
import { PageBand, PageSection } from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate } from '@/types/shared';

type Municipality = {
    id: string;
    name: string;
    classes_count: number;
    teachers_count: number;
    /** eintretende Kinder ohne Klasse; «geprüft» erst bei 0 */
    unassigned_count: number;
    review: {
        reviewed_at: string | null;
        reviewer: string | null;
        stale: boolean;
        valid: boolean;
    };
    classes_without_teacher: { id: string; name: string; school: string }[];
    /** Name und Adresse nur mit invitations.write, sonst null (nur Klassen) */
    address_issues: {
        id: string;
        name: string | null;
        email: string | null;
        classes: string;
        issue: string;
    }[];
    duplicates: { key: string; subject: string; hint: string }[];
    /** Elternadressen (#327): Zahl der Kinder; Namen nur mit read_personal, nie Adressen */
    parent_address_count?: number;
    parent_address_issues?: {
        id: string;
        name: string;
        class: string;
        issues: string[];
    }[];
};

type Bulk = {
    count: number;
    skipped: {
        active_link: number;
        invalid_email: number;
        not_reviewed: number;
        no_teacher: number;
    };
    recipients: {
        key: string;
        name: string;
        email: string;
        class: string;
        school: string;
    }[];
};

/** Zahl mit Einzahl oder Mehrzahl ausgeschrieben, z. B. «1 Einladung», «3 Einladungen». */
function plural(count: number, one: string, many: string): string {
    return `${count} ${count === 1 ? one : many}`;
}

function reviewText(review: Municipality['review']): string {
    if (review.reviewed_at === null) {
        return 'Nicht geprüft';
    }
    const by = `geprüft am ${formatDate(review.reviewed_at)}${review.reviewer ? ` von ${review.reviewer}` : ''}`;

    return review.stale
        ? `Veraltet, bitte erneut prüfen (${by}, danach geändert)`
        : `Geprüft (${by})`;
}

/**
 * Prüfliste Klassen und Klassenlehrpersonen je Gemeinde (#112): Lücken und mögliche Doppelte, Quittung «geprüft»
 * je Gemeinde (zurücknehmbar) und Sammelversand der Einladungen an geprüfte Klassen ohne aktiven Link. Keine Kinder.
 */
export default function ClassReviewList({
    round,
    can_review: canReview,
    with_addresses: withAddresses,
    municipalities,
    bulk,
}: {
    round: { id: string; name: string; status: string; closed: boolean };
    can_review: boolean;
    with_addresses: boolean;
    municipalities: Municipality[];
    bulk: Bulk | null;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [confirming, setConfirming] = useState<Municipality | null>(null);
    const [withdrawing, setWithdrawing] = useState<Municipality | null>(null);
    const [sending, setSending] = useState(false);
    const [busy, setBusy] = useState(false);
    const base = `/verwaltung/einschulungen/${round.id}`;
    const request = (
        method: 'post' | 'delete',
        url: string,
        data: Record<string, string | number | boolean> = {},
    ) =>
        new Promise<void>((resolve, reject) => {
            const options = {
                preserveScroll: true,
                onSuccess: () => resolve(),
                onError: () => reject(new Error('fehlgeschlagen')),
            };
            if (method === 'delete') {
                router.delete(url, options);
            } else {
                router.post(url, data, options);
            }
        });

    return (
        <AdminLayout>
            <Head title={`Prüfliste – ${round.name}`} />
            <PageBand
                title="Klassen und Klassenlehrpersonen prüfen"
                back={{ href: `${base}/ablauf`, label: `Ablauf ${round.name}` }}
                badges={
                    <Badge variant="outline">
                        {municipalities.length === 1
                            ? '1 Schulgemeinde'
                            : `${municipalities.length} Schulgemeinden`}
                    </Badge>
                }
            />
            {round.closed ? (
                <Alert variant="info">
                    Die Einschulung ist abgeschlossen. Die Prüfliste ist nur
                    noch lesbar.
                </Alert>
            ) : !withAddresses ? (
                <Alert variant="info">
                    Bestätigen und versenden können nur Personen mit dem Recht
                    für Einladungen.
                </Alert>
            ) : null}
            {errors.review || errors.bulk ? (
                <Alert variant="destructive" announce>
                    {errors.review ?? errors.bulk}
                </Alert>
            ) : null}
            {municipalities.length === 0 ? (
                <Alert variant="info">
                    In dieser Einschulung gibt es noch keine Klassen. Lesen Sie
                    zuerst eine Liste ein.
                </Alert>
            ) : null}
            {municipalities.length > 0 ? (
                <PageSection
                    number={1}
                    title="Schulgemeinden prüfen"
                    panel={false}
                    description={
                        <p>
                            Prüfen Sie je Schulgemeinde die Klassen und Adressen
                            der Klassenlehrpersonen und bestätigen Sie danach
                            «geprüft». Einladungen gehen gesammelt nur an
                            geprüfte Schulgemeinden. Ändert sich danach etwas
                            (Import, Adresse, neue Klasse), ist die Bestätigung
                            veraltet.
                        </p>
                    }
                >
                    {municipalities.map((m) => (
                        <section
                            key={m.id}
                            aria-labelledby={`municipality-${m.id}`}
                            className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4"
                        >
                            <h2
                                id={`municipality-${m.id}`}
                                className="text-lg font-semibold"
                            >
                                {m.name}
                            </h2>
                            <dl className="grid grid-cols-1 gap-x-6 gap-y-1 text-sm sm:grid-cols-[max-content_1fr]">
                                <dt className="font-medium">Klassen</dt>
                                <dd>{m.classes_count}</dd>
                                <dt className="font-medium">
                                    Klassenlehrpersonen
                                </dt>
                                <dd>{m.teachers_count}</dd>
                                {m.unassigned_count > 0 ? (
                                    <>
                                        <dt className="font-medium">
                                            Kinder ohne Klasse
                                        </dt>
                                        <dd>
                                            {m.unassigned_count} – «geprüft» ist
                                            erst möglich, wenn alle Kinder einer
                                            Klasse zugeteilt sind.
                                        </dd>
                                    </>
                                ) : null}
                                <dt className="font-medium">Stand</dt>
                                <dd>{reviewText(m.review)}</dd>
                            </dl>
                            <Table
                                scrollLabel={`Klassen ohne Lehrperson, ${m.name}`}
                            >
                                <TableCaption>
                                    Klassen ohne Lehrperson
                                </TableCaption>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Klasse</TableHead>
                                        <TableHead>Schulhaus</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {m.classes_without_teacher.length === 0 ? (
                                        <TableEmpty colSpan={2}>
                                            Keine.
                                        </TableEmpty>
                                    ) : (
                                        m.classes_without_teacher.map((c) => (
                                            <TableRow key={c.id}>
                                                <TableCell>{c.name}</TableCell>
                                                <TableCell>
                                                    {c.school}
                                                </TableCell>
                                            </TableRow>
                                        ))
                                    )}
                                </TableBody>
                            </Table>
                            <Table scrollLabel={`Adressen, ${m.name}`}>
                                <TableCaption>
                                    Ungültige oder fehlende E-Mail-Adressen
                                </TableCaption>
                                <TableHeader>
                                    <TableRow>
                                        {withAddresses ? (
                                            <>
                                                <TableHead>
                                                    Lehrperson
                                                </TableHead>
                                                <TableHead>Adresse</TableHead>
                                            </>
                                        ) : null}
                                        <TableHead>Klasse</TableHead>
                                        <TableHead>Hinweis</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {m.address_issues.length === 0 ? (
                                        <TableEmpty
                                            colSpan={withAddresses ? 4 : 2}
                                        >
                                            Keine.
                                        </TableEmpty>
                                    ) : (
                                        m.address_issues.map((t) => (
                                            <TableRow key={t.id}>
                                                {withAddresses ? (
                                                    <>
                                                        <TableCell>
                                                            {t.name}
                                                        </TableCell>
                                                        <TableCell>
                                                            {t.email}
                                                        </TableCell>
                                                    </>
                                                ) : null}
                                                <TableCell>
                                                    {t.classes}
                                                </TableCell>
                                                <TableCell>{t.issue}</TableCell>
                                            </TableRow>
                                        ))
                                    )}
                                </TableBody>
                            </Table>
                            <Table scrollLabel={`Mögliche Doppelte, ${m.name}`}>
                                <TableCaption>Mögliche Doppelte</TableCaption>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Betrifft</TableHead>
                                        <TableHead>Hinweis</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {m.duplicates.length === 0 ? (
                                        <TableEmpty colSpan={2}>
                                            Keine.
                                        </TableEmpty>
                                    ) : (
                                        m.duplicates.map((d) => (
                                            <TableRow key={d.key}>
                                                <TableCell>
                                                    {d.subject}
                                                </TableCell>
                                                <TableCell>{d.hint}</TableCell>
                                            </TableRow>
                                        ))
                                    )}
                                </TableBody>
                            </Table>
                            <Table
                                scrollLabel={`E-Mail-Adressen der Eltern, ${m.name}`}
                            >
                                <TableCaption>
                                    E-Mail-Adressen der Eltern (Mitteilungen an
                                    beide Elternteile)
                                </TableCaption>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Kind</TableHead>
                                        <TableHead>Klasse</TableHead>
                                        <TableHead>Hinweis</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {(m.parent_address_count ?? 0) === 0 ? (
                                        <TableEmpty colSpan={3}>
                                            Keine.
                                        </TableEmpty>
                                    ) : (m.parent_address_issues ?? [])
                                          .length === 0 ? (
                                        <TableEmpty colSpan={3}>
                                            {`Anzahl Kinder mit fehlender, ungültiger oder gleicher Adresse: ${m.parent_address_count} (Namen nur mit Recht «Erweiterte Personalien lesen»).`}
                                        </TableEmpty>
                                    ) : (
                                        (m.parent_address_issues ?? []).map(
                                            (p) => (
                                                <TableRow key={p.id}>
                                                    <TableCell>
                                                        <Link
                                                            href={`/verwaltung/kinder/${p.id}`}
                                                            className="underline underline-offset-4"
                                                        >
                                                            {p.name}
                                                        </Link>
                                                    </TableCell>
                                                    <TableCell>
                                                        {p.class}
                                                    </TableCell>
                                                    <TableCell>
                                                        {p.issues.join('; ')}
                                                    </TableCell>
                                                </TableRow>
                                            ),
                                        )
                                    )}
                                </TableBody>
                            </Table>
                            {canReview ? (
                                <div className="flex flex-wrap gap-2">
                                    <Button onClick={() => setConfirming(m)}>
                                        {m.review.reviewed_at === null
                                            ? 'Als geprüft bestätigen'
                                            : 'Erneut als geprüft bestätigen'}
                                        <span className="sr-only">
                                            , {m.name}
                                        </span>
                                    </Button>
                                    {m.review.reviewed_at !== null ? (
                                        <Button
                                            variant="outline"
                                            onClick={() => setWithdrawing(m)}
                                        >
                                            Bestätigung zurücknehmen
                                            <span className="sr-only">
                                                , {m.name}
                                            </span>
                                        </Button>
                                    ) : null}
                                </div>
                            ) : null}
                        </section>
                    ))}
                </PageSection>
            ) : null}

            {bulk !== null ? (
                <PageSection
                    id="sammelversand"
                    number={2}
                    title="Einladungen gesammelt versenden"
                    panel={false}
                    description={
                        <p>
                            {bulk.count === 0
                                ? 'Keine Einladung offen.'
                                : `${plural(bulk.count, 'Einladung', 'Einladungen')} an Klassenlehrpersonen geprüfter Schulgemeinden ohne gültigen Link.`}{' '}
                            Übersprungen: {bulk.skipped.active_link} mit
                            gültigem Link, {bulk.skipped.invalid_email} mit
                            ungültiger Adresse,{' '}
                            {plural(
                                bulk.skipped.not_reviewed,
                                'Klasse',
                                'Klassen',
                            )}{' '}
                            nicht geprüfter Schulgemeinden,{' '}
                            {plural(
                                bulk.skipped.no_teacher,
                                'Klasse',
                                'Klassen',
                            )}{' '}
                            ohne Lehrperson. Bestehende Links bleiben gültig.
                        </p>
                    }
                >
                    <div>
                        <Button
                            disabled={bulk.count === 0}
                            onClick={() => setSending(true)}
                        >
                            Vorschau und Versand …
                        </Button>
                    </div>
                    <Dialog
                        open={sending}
                        onOpenChange={setSending}
                        size="lg"
                        title="Einladungen versenden?"
                        description="Jede Lehrperson erhält eine E-Mail mit ihrem persönlichen Link, ohne Kindernamen."
                        footer={
                            <>
                                <Button
                                    variant="outline"
                                    onClick={() => setSending(false)}
                                >
                                    Abbrechen
                                </Button>
                                <Button
                                    loading={busy}
                                    onClick={() => {
                                        setBusy(true);
                                        request('post', `${base}/einladungen`, {
                                            expected: bulk.count,
                                        })
                                            .then(() => setSending(false))
                                            .catch(() => setSending(false))
                                            .finally(() => setBusy(false));
                                    }}
                                >
                                    {plural(
                                        bulk.count,
                                        'Einladung',
                                        'Einladungen',
                                    )}{' '}
                                    versenden
                                </Button>
                            </>
                        }
                    >
                        <Table scrollLabel="Empfängerinnen und Empfänger">
                            <TableCaption>
                                Empfängerinnen und Empfänger ({bulk.count})
                            </TableCaption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Lehrperson</TableHead>
                                    <TableHead>Adresse</TableHead>
                                    <TableHead>Klasse</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {bulk.recipients.map((r) => (
                                    <TableRow key={r.key}>
                                        <TableCell>{r.name}</TableCell>
                                        <TableCell>{r.email}</TableCell>
                                        <TableCell>
                                            {r.class}, {r.school}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </Dialog>
                </PageSection>
            ) : null}

            <AlertDialog
                open={confirming !== null}
                onOpenChange={(open) => (open ? null : setConfirming(null))}
                title="Als geprüft bestätigen?"
                description={
                    confirming
                        ? `Sie bestätigen, dass Klassen und Klassenlehrpersonen von ${confirming.name} geprüft sind. Danach können die Einladungen gesammelt versendet werden.`
                        : ''
                }
                confirmLabel="Als geprüft bestätigen"
                onConfirm={() =>
                    confirming === null
                        ? undefined
                        : request(
                              'post',
                              `${base}/gemeinden/${confirming.id}/pruefung`,
                              { confirm: true },
                          ).finally(() => setConfirming(null))
                }
            />
            <AlertDialog
                open={withdrawing !== null}
                onOpenChange={(open) => (open ? null : setWithdrawing(null))}
                title="Bestätigung zurücknehmen?"
                description={
                    withdrawing
                        ? `${withdrawing.name} gilt danach wieder als nicht geprüft. Bereits versendete Einladungen bleiben gültig.`
                        : ''
                }
                confirmLabel="Zurücknehmen"
                tone="destructive"
                onConfirm={() =>
                    withdrawing === null
                        ? undefined
                        : request(
                              'delete',
                              `${base}/gemeinden/${withdrawing.id}/pruefung`,
                          ).finally(() => setWithdrawing(null))
                }
            />
        </AdminLayout>
    );
}
