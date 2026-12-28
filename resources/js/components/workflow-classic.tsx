import { Link } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Field,
    NativeSelect,
    TableCell,
    TableRow,
} from '@eduksx/ui';
import { PageBand, PageSection } from '@/components/page-layout';
import { useState } from 'react';
import { ButtonRow } from '@/components/button-row';
import { ClassicTable } from '@/components/classic-table';
import { RoundPicker } from '@/components/round-picker';
import { StepStatusBadge } from '@/components/step-status';
import { TextButton } from '@/components/text-button';
import { TextLink } from '@/components/text-link';
import { WorkflowArchived } from '@/components/workflow-archived';
import { useShowStep } from '@/hooks/use-show-step';
import { deadlineText, upcoming } from '@/lib/workflow';
import type { WorkflowPage } from '@/lib/workflow';
import { formatDate } from '@/types/shared';

/** Ablauf im Stil «Klassisch» (#664): alle Schritte untereinander mit allen Angaben, die Fristen als Tabelle. */
export function WorkflowClassic({
    round,
    rounds,
    archived,
    steps,
    offices,
}: WorkflowPage) {
    const [office, setOffice] = useState('');
    const shown =
        office === '' ? steps : steps.filter((s) => s.office === office);
    const done = steps.filter((s) => s.state === 'done').length;
    const deadlines = round.status === 'closed' ? [] : upcoming(steps);
    const show = useShowStep(setOffice);
    const current = steps.find((s) => s.current);

    return (
        <>
            <PageBand
                title={`Ablauf ${round.name}`}
                back={{
                    href: `/verwaltung/einschulungen/${round.id}`,
                    label: round.name,
                }}
                actions={
                    <ButtonRow>
                        <RoundPicker
                            rounds={rounds}
                            current={round.id}
                            href={(id) =>
                                `/verwaltung/einschulungen/${id}/ablauf`
                            }
                        />
                    </ButtonRow>
                }
                badges={
                    <>
                        <Badge variant="outline">{round.status_label}</Badge>
                        {archived ? null : (
                            <Badge variant="outline">
                                {done} von {steps.length} erledigt
                            </Badge>
                        )}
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
            {archived ? (
                <WorkflowArchived roundId={round.id} />
            ) : (
                <>
                    {round.status === 'closed' ? (
                        <Alert variant="info">
                            Die Einschulung ist abgeschlossen. Der Ablauf ist
                            nur noch lesbar.
                        </Alert>
                    ) : null}
                    <PageSection
                        number={1}
                        title="Fristen"
                        panel={false}
                        description={
                            <p>
                                Nach Datum. Einzelne Schritte laufen
                                gleichzeitig, darum kann die Reihenfolge vom
                                Ablauf abweichen.
                            </p>
                        }
                    >
                        <ClassicTable
                            title="Nächste Fristen"
                            minWidth="min-w-[40rem]"
                            actions={
                                <TextLink
                                    href={`/verwaltung/terminplan?einschulung=${round.id}`}
                                >
                                    Zum Terminplan
                                </TextLink>
                            }
                            columns={[
                                { label: 'Frist', width: 'w-[16rem]' },
                                { label: 'Schritt' },
                                { label: 'Stand', width: 'w-[13rem]' },
                            ]}
                            empty="Keine offenen Fristen."
                        >
                            {deadlines.map((step) => (
                                <TableRow key={step.key}>
                                    <TableCell>
                                        {formatDate(step.deadline)} (
                                        {deadlineText(step.deadline)})
                                    </TableCell>
                                    <TableCell>
                                        <TextButton
                                            onClick={() => show(step.key)}
                                        >
                                            {step.label}
                                        </TextButton>
                                    </TableCell>
                                    <TableCell>
                                        <StepStatusBadge step={step} />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </ClassicTable>
                    </PageSection>
                    <PageSection
                        number={2}
                        title="Schritte"
                        panel={false}
                        description={
                            <>
                                <p>
                                    Jeder Schritt mit Stand, Stelle, Frist und
                                    Link auf die Funktion.
                                </p>
                                <Field
                                    label="Stelle"
                                    hint="Nur die Schritte einer Stelle zeigen."
                                >
                                    <NativeSelect
                                        value={office}
                                        onChange={(e) =>
                                            setOffice(e.target.value)
                                        }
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
                                    id={`schritt-${step.key}`}
                                    tabIndex={-1}
                                    aria-current={
                                        step.current ? 'step' : undefined
                                    }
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
                                    <dl className="mt-2 grid grid-cols-1 items-baseline gap-x-6 gap-y-1 text-sm sm:grid-cols-[max-content_1fr]">
                                        <dt className="font-medium">Stand</dt>
                                        <dd className="flex flex-wrap items-center gap-2">
                                            <StepStatusBadge step={step} />
                                            {step.progress}
                                        </dd>
                                        <dt className="font-medium">
                                            Zuständig
                                        </dt>
                                        <dd>{step.office}</dd>
                                        <dt className="font-medium">Frist</dt>
                                        <dd>
                                            {step.deadline
                                                ? formatDate(step.deadline)
                                                : 'keine'}
                                        </dd>
                                        <dt className="font-medium">
                                            Funktion
                                        </dt>
                                        <dd>
                                            {step.link ? (
                                                <Link
                                                    href={step.link.href}
                                                    className="inline-flex min-h-11 items-center underline underline-offset-4"
                                                >
                                                    {step.link.label}
                                                </Link>
                                            ) : (
                                                `Zuständig: ${step.office}`
                                            )}
                                        </dd>
                                    </dl>
                                    {step.note ? (
                                        <p className="mt-2 text-sm">
                                            {step.note}
                                        </p>
                                    ) : null}
                                </li>
                            ))}
                        </ol>
                    </PageSection>
                </>
            )}
        </>
    );
}
