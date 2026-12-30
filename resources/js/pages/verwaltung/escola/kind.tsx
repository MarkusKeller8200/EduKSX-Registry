import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Badge,
    Alert,
    AlertDialog,
    Button,
    Checkbox,
    Field,
    Input,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { FileText, ScrollText, UserCheck } from '@eduksx/ui/lucide';
import { useState, type FormEvent } from 'react';
import EscolaLogin, {
    type EscolaSetup,
    type EscolaState,
} from '@/components/escola-login';
import {
    AttemptBadge,
    EscolaHero,
    EscolaNotices,
    EscolaSection,
    SpecialNeedsNotice,
} from '@/components/escola-parts';
import { TablePanel } from '@/components/page-layout';
import { useExpired } from '@/hooks/use-expired';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate, type SharedProps } from '@/types/shared';

type Candidate = {
    id: number;
    family_name: string;
    given_name: string;
    born_on: string | null;
    class_name: string | null;
};

type PlanItem = {
    kind: string;
    label: string;
    folder: string | null;
    file_name: string;
    size: number;
    status: string;
    error: string | null;
};

type Transfer = {
    id: string;
    label: string;
    escola_student_id: number;
    dry_run: boolean;
    status: string;
    error: string | null;
    performed_at: string;
    undone_at: string | null;
    undoable: boolean;
};

type Props = {
    escola: EscolaState;
    setup: EscolaSetup;
    student: {
        id: string;
        family_name: string;
        given_name: string;
        born_on: string;
        class_name: string;
        school: string;
    };
    link: {
        escola_student_id: number;
        confirmed_at: string | null;
        confirmed_by: string | null;
    } | null;
    locked: boolean;
    documents: {
        kind: string;
        label: string;
        available: boolean;
        transferred_at: string | null;
    }[];
    /** noch nicht übertragene Dokumente (Server, ohne Art und Anzahl, Z7, #202) */
    pending: boolean;
    transfers: Transfer[];
    candidates: Candidate[] | null;
    searched: boolean;
    plan: {
        ok: boolean;
        error: string | null;
        message: string | null;
        items: PlanItem[];
    } | null;
    dry_run_ready: boolean;
};

function kilobytes(size: number): string {
    return `${Math.max(1, Math.round(size / 1024)).toLocaleString('de-CH')} KB`;
}

/**
 * Escola (#17) für ein Kind: Zuordnung zur Person in Escola (Treffer minimal, Bestätigung protokolliert, Auflage 158),
 * Probelauf mit Ordner, Dateiname, Grösse und Zielperson, Übertragen und Rückgängig. Kein Inhalt und kein Download der
 * Rückseite (U15).
 */
export default function EscolaStudent(props: Props) {
    const { student, link, escola, setup } = props;
    const { errors } = usePage<
        SharedProps & { errors: Record<string, string | undefined> }
    >().props;
    const search = useForm({ name: student.family_name, escola_id: '' });
    const [choice, setChoice] = useState<Candidate | null>(null);
    const [confirmed, setConfirmed] = useState(false);
    const [transferConfirmed, setTransferConfirmed] = useState(false);
    const [undo, setUndo] = useState<Transfer | null>(null);
    const base = `/verwaltung/escola/kinder/${student.id}`;
    // vom Server: auch Dokumente, die hier nicht aufgeführt sind (Rückseite ohne Recht dafür, Z7, #202)
    const pending = props.pending;
    const expired = useExpired(escola.expires_at);
    const canWork = escola.authenticated && !expired;

    const submitSearch = (event: FormEvent) => {
        event.preventDefault();
        search.post(`${base}/suche`, { preserveScroll: true });
    };

    return (
        <AdminLayout>
            <Head title="Escola-Dossier" />
            <EscolaHero
                eyebrow="Escola-Dossier"
                title={`${student.family_name} ${student.given_name}`}
                back={{
                    href: '/verwaltung/escola',
                    label: 'Zurück zur Übersicht Escola',
                }}
                badges={
                    <>
                        <Badge variant="outline">
                            Geburtsdatum {formatDate(student.born_on)}
                        </Badge>
                        <Badge variant="outline">
                            Klasse (Primar) {student.class_name},{' '}
                            {student.school}
                        </Badge>
                    </>
                }
            />

            <EscolaNotices setup={setup} />
            <EscolaLogin escola={escola} setup={setup} number={1} />

            <EscolaSection
                icon={UserCheck}
                tone="violet"
                number={2}
                title="Zuordnung zu Escola"
                description="Person in Escola suchen und die Zuordnung bestätigen. Die Treffer werden nicht gespeichert."
            >
                {errors.link || errors.confirm ? (
                    <Alert variant="destructive" announce>
                        {errors.link ?? errors.confirm}
                    </Alert>
                ) : null}
                {setup.allowlist !== null ? (
                    <p className="text-sm text-muted-foreground">
                        Freigegebene Escola-IDs:{' '}
                        {setup.allowlist.length > 0
                            ? setup.allowlist.join(', ')
                            : 'keine'}
                        .
                    </p>
                ) : null}
                {link ? (
                    <p>
                        Escola-ID {link.escola_student_id}, bestätigt am{' '}
                        {formatDate(link.confirmed_at)}
                        {link.confirmed_by ? ` von ${link.confirmed_by}` : ''}.
                    </p>
                ) : (
                    <p>Noch nicht zugeordnet.</p>
                )}
                {props.locked ? (
                    <p className="text-sm text-muted-foreground">
                        Dokumente sind übertragen. Eine andere Zuordnung ist
                        erst nach «Rückgängig» möglich.
                    </p>
                ) : canWork ? (
                    <form
                        onSubmit={submitSearch}
                        className="flex flex-wrap items-end gap-3"
                        noValidate
                    >
                        <Field
                            label="Nachname in Escola"
                            error={search.errors.name ?? errors.search}
                        >
                            <Input
                                value={search.data.name}
                                onChange={(e) =>
                                    search.setData('name', e.target.value)
                                }
                            />
                        </Field>
                        <Field
                            label="oder Escola-ID"
                            error={search.errors.escola_id}
                        >
                            <Input
                                inputMode="numeric"
                                value={search.data.escola_id}
                                onChange={(e) =>
                                    search.setData('escola_id', e.target.value)
                                }
                            />
                        </Field>
                        <Button
                            type="submit"
                            variant="outline"
                            loading={search.processing}
                        >
                            In Escola suchen
                        </Button>
                    </form>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Für Suche, Probelauf und Übertragung zuerst bei Escola
                        anmelden.
                    </p>
                )}
                {props.candidates !== null ? (
                    <Table scrollLabel="Treffer in Escola">
                        <TableCaption>
                            Treffer in Escola (nur zur Auswahl, werden nicht
                            gespeichert)
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Escola-ID</TableHead>
                                <TableHead>Name</TableHead>
                                <TableHead>Geburtsdatum</TableHead>
                                <TableHead>Klasse bzw. Stand</TableHead>
                                <TableHead>
                                    <span className="sr-only">Aktion</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {props.candidates.length === 0 ? (
                                <TableEmpty colSpan={5}>
                                    Keine Treffer (nur freigegebene Escola-IDs
                                    werden gezeigt).
                                </TableEmpty>
                            ) : (
                                props.candidates.map((candidate) => (
                                    <TableRow key={candidate.id}>
                                        <TableCell>{candidate.id}</TableCell>
                                        <TableCell>
                                            {candidate.family_name}{' '}
                                            {candidate.given_name}
                                        </TableCell>
                                        <TableCell>
                                            {formatDate(candidate.born_on)}
                                            {candidate.born_on ===
                                            student.born_on
                                                ? ' (gleich)'
                                                : ''}
                                        </TableCell>
                                        <TableCell>
                                            {candidate.class_name ?? '–'}
                                        </TableCell>
                                        <TableCell>
                                            <Button
                                                variant="outline"
                                                onClick={() => {
                                                    setConfirmed(false);
                                                    setChoice(candidate);
                                                }}
                                            >
                                                Zuordnen: {candidate.id}
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                ) : null}
            </EscolaSection>

            <EscolaSection
                icon={FileText}
                tone="teal"
                number={3}
                title="Dokumente"
                description="Erst den Probelauf ausführen und prüfen, dann übertragen."
            >
                {errors.transfer ? (
                    <Alert variant="destructive" announce>
                        {errors.transfer}
                    </Alert>
                ) : null}
                <ul className="flex flex-col gap-1">
                    {props.documents.map((doc) => (
                        <li key={doc.kind}>
                            {doc.label}:{' '}
                            {!doc.available
                                ? 'nicht signiert abgelegt'
                                : doc.transferred_at
                                  ? `übertragen am ${formatDate(doc.transferred_at)}`
                                  : 'noch nicht übertragen'}
                        </li>
                    ))}
                </ul>
                {link && canWork && pending && setup.problems.length === 0 ? (
                    <div className="flex flex-wrap gap-2">
                        <Button
                            variant="outline"
                            onClick={() =>
                                router.post(
                                    `${base}/probelauf`,
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            Probelauf
                        </Button>
                    </div>
                ) : null}
                {props.plan ? (
                    <div className="flex flex-col gap-2">
                        <h3 className="font-medium">
                            Probelauf: nichts wurde in Escola geschrieben
                        </h3>
                        {!props.plan.ok ? (
                            <Alert variant="destructive" announce>
                                {`Abgebrochen. ${props.plan.message ? `${props.plan.message} ` : ''}Die Escola-Anmeldung wurde beendet.`}
                            </Alert>
                        ) : null}
                        <Table scrollLabel="Probelauf">
                            <TableCaption>
                                Ziel: Escola-ID {link?.escola_student_id}
                            </TableCaption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Dokument</TableHead>
                                    <TableHead>Ordner in Escola</TableHead>
                                    <TableHead>Dateiname</TableHead>
                                    <TableHead numeric>Grösse</TableHead>
                                    <TableHead>Ergebnis</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {props.plan.items.map((item) => (
                                    <TableRow key={item.kind}>
                                        <TableCell>{item.label}</TableCell>
                                        <TableCell>
                                            {item.folder ?? '–'}
                                        </TableCell>
                                        <TableCell>{item.file_name}</TableCell>
                                        <TableCell numeric>
                                            {kilobytes(item.size)}
                                        </TableCell>
                                        <TableCell>
                                            {item.error ?? 'bereit'}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                ) : null}
                {link && canWork && props.dry_run_ready && pending ? (
                    <div className="flex flex-col gap-3">
                        <Checkbox
                            label={`Ich habe den Probelauf geprüft und übertrage die offenen Dokumente ins Dossier von Escola-ID ${link.escola_student_id}.`}
                            checked={transferConfirmed}
                            onChange={(e) =>
                                setTransferConfirmed(e.target.checked)
                            }
                        />
                        <div>
                            <Button
                                disabled={!transferConfirmed}
                                onClick={() =>
                                    router.post(
                                        `${base}/uebertragen`,
                                        { confirm: transferConfirmed },
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Übertragen
                            </Button>
                        </div>
                    </div>
                ) : null}
            </EscolaSection>

            <EscolaSection
                icon={ScrollText}
                number={4}
                title="Protokoll"
                description="Probeläufe und Übertragungen dieses Kindes."
                panel={false}
            >
                <TablePanel>
                    <Table scrollLabel="Protokoll der Übertragungen">
                        <TableCaption className="sr-only">
                            Protokoll der Übertragungen
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Zeitpunkt</TableHead>
                                <TableHead>Dokument</TableHead>
                                <TableHead>Art</TableHead>
                                <TableHead>Escola-ID</TableHead>
                                <TableHead>Ergebnis</TableHead>
                                <TableHead>
                                    <span className="sr-only">Aktion</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {props.transfers.length === 0 ? (
                                <TableEmpty colSpan={6}>
                                    Noch keine Einträge.
                                </TableEmpty>
                            ) : (
                                props.transfers.map((t) => (
                                    <TableRow key={t.id}>
                                        <TableCell>
                                            {new Date(
                                                t.performed_at,
                                            ).toLocaleString('de-CH')}
                                        </TableCell>
                                        <TableCell>{t.label}</TableCell>
                                        <TableCell>
                                            {t.dry_run
                                                ? 'Probelauf'
                                                : 'Übertragung'}
                                        </TableCell>
                                        <TableCell>
                                            {t.escola_student_id}
                                        </TableCell>
                                        <TableCell>
                                            <AttemptBadge
                                                status={t.status}
                                                dryRun={t.dry_run}
                                            />
                                            {t.error ? (
                                                <span className="mt-1 block">
                                                    {t.error}
                                                </span>
                                            ) : null}
                                        </TableCell>
                                        <TableCell>
                                            {t.undoable && canWork ? (
                                                <Button
                                                    variant="outline"
                                                    onClick={() => setUndo(t)}
                                                >
                                                    Rückgängig
                                                </Button>
                                            ) : null}
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </TablePanel>
            </EscolaSection>

            <SpecialNeedsNotice listed />
            <AlertDialog
                open={choice !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setChoice(null);
                    }
                }}
                title="Zuordnung bestätigen?"
                description="Bestätigen Sie nur, wenn es sich sicher um dasselbe Kind handelt. Die Bestätigung wird mit Ihrem Namen protokolliert."
                confirmLabel="Zuordnung bestätigen"
                onConfirm={() =>
                    choice === null
                        ? undefined
                        : router.post(
                              `${base}/zuordnung`,
                              { escola_id: choice.id, confirm: confirmed },
                              { preserveScroll: true },
                          )
                }
            >
                {choice ? (
                    <Checkbox
                        label={`${student.family_name} ${student.given_name} (${formatDate(student.born_on)}) ist in Escola ${choice.family_name} ${choice.given_name}, ID ${choice.id}.`}
                        checked={confirmed}
                        onChange={(e) => setConfirmed(e.target.checked)}
                    />
                ) : null}
            </AlertDialog>
            <AlertDialog
                open={undo !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setUndo(null);
                    }
                }}
                title="Übertragung rückgängig machen?"
                description="Die übertragene Datei wird im Escola-Dossier gelöscht. Danach wird die Escola-Anmeldung beendet."
                tone="destructive"
                confirmLabel="In Escola löschen"
                onConfirm={() =>
                    undo === null
                        ? undefined
                        : router.post(
                              `/verwaltung/escola/transfers/${undo.id}/rueckgaengig`,
                              { confirm: true },
                              { preserveScroll: true },
                          )
                }
            />
        </AdminLayout>
    );
}
