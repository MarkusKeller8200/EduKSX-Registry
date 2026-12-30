import { Head, Link, useForm } from '@inertiajs/react';
import {
    Alert,
    Badge,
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
    buttonClasses,
} from '@eduksx/ui';
import { useState } from 'react';
import { EditSheet } from '@/components/edit-sheet';
import { PageBand, TablePanel } from '@/components/page-layout';
import AdministrationLayout from '@/layouts/administration-layout';
import { formatDate } from '@/types/shared';

type Period = { name: string; from: string; until: string };

type Year = {
    year: number;
    label: string;
    past: boolean;
    periods: Period[];
    /** Standard von EduKSX; leer = keiner für dieses Schuljahr */
    standard: Period[];
};

const SPORT = /sportferien/i;

const same = (a: Period[], b: Period[]) =>
    JSON.stringify(a) === JSON.stringify(b);

const span = ({ from, until }: Period) =>
    from === until
        ? formatDate(from)
        : `${formatDate(from)} bis ${formatDate(until)}`;

function YearBadges({ year }: { year: Year }) {
    return (
        <span className="flex flex-wrap items-center gap-1">
            {year.standard.length === 0 ? null : same(
                  year.periods,
                  year.standard,
              ) ? (
                <Badge variant="outline">Standard</Badge>
            ) : (
                <Badge variant="info">Angepasst</Badge>
            )}
            {year.periods.length > 0 &&
            !year.periods.some((p) => SPORT.test(p.name)) ? (
                <Badge variant="warning">Sportferien fehlen</Badge>
            ) : null}
        </span>
    );
}

/** Administration › Ferien (#966): Ferien je Schuljahr, Vorschlag nach dem Ferienkalender des Kantons. */
export default function Holidays({
    years,
    locked,
    source,
    compare,
    max,
}: {
    years: Year[];
    locked: boolean;
    source: string;
    compare: string;
    max: { name: number; periods: number };
}) {
    const [editing, setEditing] = useState<Year | null>(null);
    const [past, setPast] = useState(false);
    const shown = years.filter((year) => past || !year.past);
    const customized = years.some((year) => !same(year.periods, year.standard));

    return (
        <AdministrationLayout>
            <Head title="Administration – Ferien" />
            <PageBand
                title="Ferien"
                actions={
                    customized && !locked ? (
                        <Link
                            href={compare}
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Mit Standard vergleichen
                        </Link>
                    ) : undefined
                }
            >
                Der Terminplan warnt, wenn ein Termin in die Ferien fällt, und
                Briefe nennen die Daten. Der Standard folgt dem{' '}
                <a
                    href={source}
                    target="_blank"
                    rel="noreferrer"
                    className="underline underline-offset-4"
                >
                    Ferienkalender des Kantons Zürich
                </a>
                . Die Sportferien legt jede Schule selbst fest: Tragen Sie sie
                bitte ein.
            </PageBand>
            {locked ? (
                <Alert variant="info">
                    Der Server gibt die Ferien vor. Sie lassen sich hier nur
                    ansehen.
                </Alert>
            ) : null}
            {years.some((year) => year.past) ? (
                <Checkbox
                    label="Vergangene Schuljahre zeigen"
                    checked={past}
                    onChange={(e) => setPast(e.target.checked)}
                />
            ) : null}
            <TablePanel>
                <Table scrollLabel="Ferien je Schuljahr">
                    <TableCaption className="sr-only">
                        Ferien je Schuljahr mit Name und Zeitraum
                    </TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Abschnitt</TableHead>
                            <TableHead className="w-72">Zeitraum</TableHead>
                        </TableRow>
                    </TableHeader>
                    {shown.map((year) => (
                        <TableBody key={year.year}>
                            <TableRow className="bg-muted/60">
                                <TableHead
                                    scope="rowgroup"
                                    colSpan={2}
                                    className="whitespace-normal text-foreground"
                                >
                                    <span className="flex flex-wrap items-center justify-between gap-2">
                                        <span className="flex flex-wrap items-center gap-3">
                                            <span className="font-semibold">
                                                Schuljahr {year.label}
                                            </span>
                                            <YearBadges year={year} />
                                        </span>
                                        {locked ? null : (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                aria-label={`Ferien ${year.label} bearbeiten`}
                                                onClick={() => setEditing(year)}
                                            >
                                                Bearbeiten
                                            </Button>
                                        )}
                                    </span>
                                </TableHead>
                            </TableRow>
                            {year.periods.length === 0 ? (
                                <TableEmpty colSpan={2}>
                                    Noch keine Ferien erfasst.
                                </TableEmpty>
                            ) : null}
                            {year.periods.map((period) => (
                                <TableRow key={period.name + period.from}>
                                    <TableHead
                                        scope="row"
                                        className="font-normal text-foreground"
                                    >
                                        {period.name}
                                    </TableHead>
                                    <TableCell>{span(period)}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    ))}
                </Table>
            </TablePanel>
            {editing === null ? null : (
                <YearWindow
                    year={editing}
                    max={max}
                    onClose={() => setEditing(null)}
                />
            )}
        </AdministrationLayout>
    );
}

function YearWindow({
    year,
    max,
    onClose,
}: {
    year: Year;
    max: { name: number; periods: number };
    onClose: () => void;
}) {
    const form = useForm({ periods: year.periods });
    const errors = form.errors as Record<string, string | undefined>;
    const { periods } = form.data;
    const change = (index: number, part: Partial<Period>) =>
        form.setData(
            'periods',
            periods.map((p, i) => (i === index ? { ...p, ...part } : p)),
        );

    return (
        <EditSheet
            open
            onClose={onClose}
            title={`Ferien ${year.label}`}
            description="Der letzte Ferientag zählt mit. Ein einzelner freier Tag hat zweimal dasselbe Datum. Keine Namen von Personen eintragen."
            changed={form.isDirty}
            loading={form.processing}
            onSave={() =>
                form.put(`/admin/ferien/${year.year}`, {
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: onClose,
                })
            }
        >
            {errors.periods ? (
                <Alert variant="destructive">{errors.periods}</Alert>
            ) : null}
            {periods.map((period, index) => (
                <fieldset
                    // Zeilen haben keine Kennung; Einfügen und Entfernen ändert nur Werte
                    key={index}
                    className="grid gap-3 border-b border-border pb-5 sm:grid-cols-2"
                >
                    <legend className="sr-only">
                        Abschnitt {index + 1}: {period.name || 'neu'}
                    </legend>
                    <div className="flex items-start gap-3 sm:col-span-2">
                        <div className="min-w-0 flex-1">
                            <Field
                                label="Name"
                                error={errors[`periods.${index}.name`]}
                                required
                            >
                                <Input
                                    value={period.name}
                                    maxLength={max.name}
                                    placeholder="z. B. Sportferien"
                                    onChange={(e) =>
                                        change(index, { name: e.target.value })
                                    }
                                />
                            </Field>
                        </div>
                        <Button
                            variant="outline"
                            className="mt-7"
                            aria-label={`${period.name || `Abschnitt ${index + 1}`} entfernen`}
                            onClick={() =>
                                form.setData(
                                    'periods',
                                    periods.filter((_, i) => i !== index),
                                )
                            }
                        >
                            Entfernen
                        </Button>
                    </div>
                    <Field
                        label="Erster Tag"
                        error={errors[`periods.${index}.from`]}
                        required
                    >
                        <Input
                            type="date"
                            value={period.from}
                            min={`${year.year}-08-01`}
                            max={`${year.year + 1}-07-31`}
                            onChange={(e) =>
                                change(index, { from: e.target.value })
                            }
                        />
                    </Field>
                    <Field
                        label="Letzter Tag"
                        error={errors[`periods.${index}.until`]}
                        required
                    >
                        <Input
                            type="date"
                            value={period.until}
                            min={period.from || undefined}
                            onChange={(e) =>
                                change(index, { until: e.target.value })
                            }
                        />
                    </Field>
                </fieldset>
            ))}
            <span className="grid gap-2 sm:auto-cols-fr sm:grid-flow-col">
                <Button
                    variant="outline"
                    disabled={periods.length >= max.periods}
                    onClick={() =>
                        form.setData('periods', [
                            ...periods,
                            { name: '', from: '', until: '' },
                        ])
                    }
                >
                    Abschnitt hinzufügen
                </Button>
                {year.standard.length > 0 ? (
                    <Button
                        variant="outline"
                        disabled={same(periods, year.standard)}
                        onClick={() => form.setData('periods', year.standard)}
                    >
                        Standard einsetzen
                    </Button>
                ) : null}
            </span>
        </EditSheet>
    );
}
