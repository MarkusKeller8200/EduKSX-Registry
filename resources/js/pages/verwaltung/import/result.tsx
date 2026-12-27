import { Link } from '@inertiajs/react';
import { buttonClasses } from '@eduksx/ui';
import { ArrowRight, CircleCheck, Download } from '@eduksx/ui/lucide';
import type { ImportLayout } from '@/components/import-frame';
import type { ImportRun } from '@/components/import-runs';
import { ImportWizard, WizardCard } from '@/components/import-wizard';

type Props = {
    run: Omit<ImportRun, 'municipality'> & {
        round: { id: string; name: string };
        municipality: string;
        unassigned_count: number;
        bista_incomplete_count: number;
    };
    layout: ImportLayout;
    urls: { next: string | null; again: string };
};

/** Ergebnis des Imports (#626, #627): Zahlen, Protokoll zum Herunterladen, nächster Schritt. */
export default function ImportResult({ run, layout, urls }: Props) {
    const numbers = [
        ['Zeilen in der Liste', run.row_count],
        ['Neu importierte Kinder', run.created_count],
        [
            'Nicht importierte Zeilen',
            Math.max(0, run.row_count - run.created_count),
        ],
        ['Ohne Klasse', run.unassigned_count],
        ['Mit fehlenden BISTA-Angaben', run.bista_incomplete_count],
    ] as const;

    return (
        <ImportWizard layout={layout} round={run.round.name} step={4}>
            <WizardCard
                title="Import abgeschlossen"
                subtitle={run.municipality}
                footer={
                    <>
                        <Link
                            href={urls.again}
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Weitere Liste importieren
                        </Link>
                        {urls.next !== null ? (
                            <Link
                                href={urls.next}
                                className={buttonClasses({
                                    className: 'ml-auto',
                                })}
                            >
                                {layout === 'primary'
                                    ? 'Kinder prüfen'
                                    : 'Zu Klassen und Zugängen'}
                                <ArrowRight aria-hidden />
                            </Link>
                        ) : null}
                    </>
                }
            >
                <p className="flex items-center gap-3 text-lg">
                    <CircleCheck
                        className="size-7 shrink-0 text-link"
                        aria-hidden
                    />
                    {run.created_count === 1
                        ? '1 Kind ist neu erfasst.'
                        : `${run.created_count} Kinder sind neu erfasst.`}
                </p>
                <dl className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    {numbers.map(([label, value]) => (
                        <div
                            key={label}
                            className="flex flex-col-reverse justify-end rounded-lg border border-border p-4"
                        >
                            <dt className="text-sm text-muted-foreground">
                                {label}
                            </dt>
                            <dd className="text-2xl font-semibold tabular-nums">
                                {value}
                            </dd>
                        </div>
                    ))}
                </dl>
                {run.report_url !== null ? (
                    <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                        <a
                            href={run.report_url}
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            <Download aria-hidden />
                            Importprotokoll herunterladen
                        </a>
                        <p className="text-sm text-muted-foreground">
                            CSV mit dem Ergebnis je Zeile, ohne Namen.
                        </p>
                    </div>
                ) : null}
            </WizardCard>
        </ImportWizard>
    );
}
