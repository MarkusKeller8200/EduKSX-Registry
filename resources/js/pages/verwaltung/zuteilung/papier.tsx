import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Alert, AlertDialog, Button, Field, Input } from '@eduksx/ui';
import { useState } from 'react';
import { PageBand, PageSection } from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate } from '@/types/shared';

type Result = {
    student: {
        id: string;
        name: string;
        class: string | null;
        school: string;
        round: string;
    };
    document: string;
    document_label: string;
    printed_on: string | null;
    current: boolean;
    confirmable: boolean;
    paper_confirmed: boolean;
    note: string | null;
};

/**
 * Zuteilung › Papier zuordnen (#199, Z5 aus #189): Dokumentcode unten auf dem Blatt eingeben oder scannen, Kind,
 * Dokument und Stand prüfen und «Papier liegt vor» bestätigen (Formular, Rückseite, ZE1, ZE2; Entscheid 11.12.2026). Der Code steht nie in der Adresse;
 * bestätigt wird der zuletzt geprüfte Code (Sitzung). Stapel-Scan: «Scan einlesen» (#231, PaperScanController).
 */
export default function PaperCodes({ result }: { result: Result | null }) {
    const { errors } = usePage<{ errors: Record<string, string | undefined> }>()
        .props;
    const form = useForm({ code: '' });
    const [confirming, setConfirming] = useState(false);
    const confirmForm = useForm({ confirm: true });
    const problem = errors.form ?? errors.confirm;

    return (
        <AdminLayout>
            <Head title="Zuteilung – Papier zuordnen" />
            <PageBand
                title="Papier zuordnen"
                back={{ href: '/verwaltung/zuteilung', label: 'Zuteilung' }}
            />
            {problem ? (
                <Alert variant="destructive" announce>
                    {problem}
                </Alert>
            ) : null}
            <PageSection
                number={1}
                title="Code prüfen"
                description={
                    <p>
                        Jedes Blatt aus der Registry trägt unten einen
                        Dokumentcode «Dokumentcode (für die Verwaltung)» und
                        einen QR-Code. Geben Sie den Code ein oder lesen Sie ihn
                        mit dem Scanner ein. Gross- und Kleinschreibung,
                        Leerzeichen und Bindestriche spielen keine Rolle.
                    </p>
                }
                columns={1}
            >
                <form
                    className="flex max-w-md flex-col gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/verwaltung/zuteilung/papier', {
                            preserveScroll: true,
                            onSuccess: () => form.reset('code'),
                        });
                    }}
                >
                    <Field
                        label="Dokumentcode"
                        hint="Zum Beispiel 7K4M-Q2PX-R9TB"
                        error={errors.code}
                        required
                    >
                        <Input
                            value={form.data.code}
                            onChange={(e) =>
                                form.setData('code', e.target.value)
                            }
                            maxLength={64}
                            autoComplete="off"
                            autoCapitalize="characters"
                            spellCheck={false}
                            className="font-mono"
                            autoFocus
                        />
                    </Field>
                    <div>
                        <Button type="submit" loading={form.processing}>
                            Code prüfen
                        </Button>
                    </div>
                </form>
            </PageSection>

            {result ? (
                <PageSection
                    number={2}
                    id="paper-result"
                    title="Zuordnung"
                    description="Kind, Dokument und Stand prüfen, dann bestätigen."
                    columns={1}
                >
                    <dl className="grid grid-cols-1 gap-x-6 gap-y-1 text-sm sm:grid-cols-[max-content_1fr]">
                        <dt className="font-medium">Kind</dt>
                        <dd>{result.student.name}</dd>
                        <dt className="font-medium">Klasse</dt>
                        <dd>
                            {[result.student.school, result.student.class]
                                .filter(Boolean)
                                .join(', ') || '–'}
                        </dd>
                        <dt className="font-medium">Einschulung</dt>
                        <dd>{result.student.round}</dd>
                        <dt className="font-medium">Dokument</dt>
                        <dd>{result.document_label}</dd>
                        <dt className="font-medium">Stand</dt>
                        <dd>
                            gedruckt am {formatDate(result.printed_on)},{' '}
                            {result.current ? 'aktuell' : 'älterer Stand'}
                        </dd>
                    </dl>
                    {result.current && result.confirmable ? (
                        result.paper_confirmed ? (
                            <Alert variant="success">
                                Die Unterschrift auf Papier ist bereits
                                bestätigt.
                            </Alert>
                        ) : (
                            <div>
                                <Button onClick={() => setConfirming(true)}>
                                    Papier liegt vor
                                </Button>
                            </div>
                        )
                    ) : null}
                    {result.note ? (
                        <Alert variant="info">{result.note}</Alert>
                    ) : null}
                    <p className="text-sm">
                        <Link
                            href={`/verwaltung/kinder/${result.student.id}`}
                            className="inline-flex min-h-11 items-center underline underline-offset-4"
                        >
                            Zur Seite des Kindes
                        </Link>
                    </p>
                </PageSection>
            ) : null}

            <AlertDialog
                open={confirming}
                onOpenChange={setConfirming}
                title="Papier liegt vor?"
                description="Bestätigen Sie nur, wenn das von den Eltern unterschriebene Blatt auf Papier vorliegt. Eine laufende digitale Unterschrift dieses Dokuments wird zurückgezogen. Die Bestätigung wird mit Ihrem Namen protokolliert."
                confirmLabel="Bestätigen"
                onConfirm={() => {
                    confirmForm.post(
                        '/verwaltung/zuteilung/papier/bestaetigen',
                        {
                            preserveScroll: true,
                            onFinish: () => setConfirming(false),
                        },
                    );
                }}
            />
        </AdminLayout>
    );
}
