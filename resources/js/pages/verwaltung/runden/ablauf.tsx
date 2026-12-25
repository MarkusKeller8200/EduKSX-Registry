import { Head, Link } from '@inertiajs/react';
import { Alert, Badge, Field, NativeSelect } from '@eduksx/ui';
import { PageBand, PageSection } from '@/components/page-layout';
import { useState } from 'react';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate } from '@/types/shared';

type Step = {
    number: number;
    total: number;
    key: string;
    label: string;
    office: string;
    state: 'open' | 'running' | 'done' | 'planned';
    state_label: string;
    overdue: boolean;
    progress: string | null;
    deadline: string | null;
    link: { href: string; label: string } | null;
    note: string | null;
    current: boolean;
};

/**
 * Assistent «Ablauf» je Einschulung (#110): die Schritte des Übertritts mit berechnetem Stand, Stelle, Frist und
 * Link auf die bestehende Funktion. Geordnete Liste, aktueller Schritt mit aria-current="step"; Stand immer als Text
 * (nicht nur Farbe). Nur Zahlen, keine Kindernamen.
 */
export default function RoundWorkflow({
    round,
    steps,
    offices,
}: {
    round: { id: string; name: string; status: string; status_label: string };
    steps: Step[];
    offices: string[];
}) {
    const [office, setOffice] = useState('');
    const shown =
        office === '' ? steps : steps.filter((s) => s.office === office);
    const current = steps.find((s) => s.current);

    return (
        <AdminLayout>
            <Head title={`Ablauf – ${round.name}`} />
            <PageBand
                title={`Ablauf ${round.name}`}
                back={{
                    href: `/verwaltung/einschulungen/${round.id}`,
                    label: round.name,
                }}
                badges={
                    <>
                        <Badge variant="outline">{round.status_label}</Badge>
                        {current ? (
                            <Badge variant="info">
                                Nächster Schritt: Schritt {current.number},{' '}
                                {current.label}
                            </Badge>
                        ) : null}
                    </>
                }
            >
                Der Stand jedes Schritts wird aus den erfassten Angaben
                berechnet. Die Seite zeigt nur Zahlen, keine Angaben zu
                einzelnen Kindern.
            </PageBand>
            {round.status === 'closed' ? (
                <Alert variant="info">
                    Die Einschulung ist abgeschlossen. Der Ablauf ist nur noch
                    lesbar.
                </Alert>
            ) : null}
            <PageSection
                title="Schritte"
                panel={false}
                description={
                    <>
                        <p>
                            Jeder Schritt mit Stand, Stelle, Frist und Link auf
                            die Funktion.
                        </p>
                        <Field
                            label="Stelle"
                            hint="Nur die Schritte einer Stelle zeigen."
                        >
                            <NativeSelect
                                value={office}
                                onChange={(e) => setOffice(e.target.value)}
                            >
                                <option value="">Alle Stellen</option>
                                {offices.map((o) => (
                                    <option key={o} value={o}>
                                        {o}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    </>
                }
            >
                <ol
                    className="flex flex-col gap-4"
                    aria-label="Schritte des Ablaufs"
                >
                    {shown.map((step) => (
                        <li
                            key={step.key}
                            aria-current={step.current ? 'step' : undefined}
                            className={
                                step.current
                                    ? 'rounded-lg border-2 border-primary-mark bg-card p-4'
                                    : 'rounded-lg border border-border bg-card p-4'
                            }
                        >
                            <h2 className="text-lg font-semibold">
                                Schritt {step.number} von {step.total}:{' '}
                                {step.label}
                                {step.current ? ' (aktuell)' : ''}
                            </h2>
                            <dl className="mt-2 grid grid-cols-1 gap-x-6 gap-y-1 text-sm sm:grid-cols-[max-content_1fr]">
                                <dt className="font-medium">Stand</dt>
                                <dd>
                                    {step.state_label}
                                    {step.overdue ? ', überfällig' : ''}
                                    {step.progress ? ` – ${step.progress}` : ''}
                                </dd>
                                <dt className="font-medium">Zuständig</dt>
                                <dd>{step.office}</dd>
                                <dt className="font-medium">Frist</dt>
                                <dd>
                                    {step.deadline
                                        ? formatDate(step.deadline)
                                        : 'keine'}
                                </dd>
                                <dt className="font-medium">Funktion</dt>
                                <dd>
                                    {step.link ? (
                                        <Link
                                            href={step.link.href}
                                            className="inline-flex min-h-11 items-center underline underline-offset-4"
                                        >
                                            {step.link.label}
                                        </Link>
                                    ) : (
                                        'keine'
                                    )}
                                </dd>
                            </dl>
                            {step.note ? (
                                <p className="mt-2 text-sm">{step.note}</p>
                            ) : null}
                        </li>
                    ))}
                </ol>
            </PageSection>
        </AdminLayout>
    );
}
