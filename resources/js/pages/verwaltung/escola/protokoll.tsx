import { Head, router } from '@inertiajs/react';
import {
    Alert,
    Field,
    NativeSelect,
    Pagination,
    TableCell,
    TableRow,
} from '@eduksx/ui';
import { ScrollText } from '@eduksx/ui/lucide';
import { ClassicTable } from '@/components/classic-table';
import {
    AttemptBadge,
    EscolaHero,
    EscolaSection,
    SpecialNeedsNotice,
    dateTime,
} from '@/components/escola-parts';
import { TextLink } from '@/components/text-link';
import AdminLayout from '@/layouts/admin-layout';

type Entry = {
    id: string;
    performed_at: string;
    performed_by: string | null;
    /** leer, wenn die Person nicht eintritt oder gelöscht ist */
    student: { id: string; name: string; class_name: string } | null;
    label: string;
    dry_run: boolean;
    in_batch: boolean;
    status: string;
    undone_at: string | null;
    undone_by: string | null;
    error: string | null;
};

const URL = '/verwaltung/escola/protokoll';

/** Escola › Übertragungsprotokoll (#1002): jeder Versuch mit Ergebnis und Grund, neueste zuerst. */
export default function EscolaLog({
    filter,
    retention_days: days,
    entries,
    page,
    page_count: pageCount,
    total,
}: {
    filter: { result: string | null; batch: string | null };
    retention_days: number;
    entries: Entry[];
    page: number;
    page_count: number;
    total: number;
}) {
    const visit = (result: string | null, to: number) =>
        router.get(
            URL,
            {
                ...(result ? { ergebnis: result } : {}),
                ...(filter.batch ? { lauf: filter.batch } : {}),
                ...(to > 1 ? { page: to } : {}),
            },
            { preserveScroll: true, preserveState: true },
        );

    return (
        <AdminLayout>
            <Head title="Übertragungsprotokoll – Escola" />
            <EscolaHero eyebrow="Escola" title="Übertragungsprotokoll" />
            <EscolaSection
                icon={ScrollText}
                title="Probeläufe und Übertragungen"
                description={`Jeder Versuch je Dokument, der neueste zuerst. Einträge werden in der Regel nach ${days} Tagen gelöscht.`}
                panel={false}
            >
                {filter.batch !== null ? (
                    <Alert
                        variant="info"
                        action={
                            <TextLink href={URL}>Alle Einträge zeigen</TextLink>
                        }
                    >
                        Nur die Einträge eines Sammellaufs.
                    </Alert>
                ) : null}
                <div className="w-full sm:w-72">
                    <Field label="Ergebnis">
                        <NativeSelect
                            value={filter.result ?? ''}
                            onChange={(e) => visit(e.target.value || null, 1)}
                        >
                            <option value="">Alle</option>
                            <option value="uebertragen">Übertragen</option>
                            <option value="fehlgeschlagen">
                                Fehlgeschlagen
                            </option>
                            <option value="rueckgaengig">
                                Rückgängig gemacht
                            </option>
                            <option value="probelauf">Probeläufe</option>
                        </NativeSelect>
                    </Field>
                </div>
                <ClassicTable
                    title="Einträge"
                    note={<span role="status">{total}</span>}
                    empty={
                        filter.result === null && filter.batch === null
                            ? 'Noch keine Einträge.'
                            : 'Keine Einträge mit diesem Filter.'
                    }
                    columns={[
                        { label: 'Zeitpunkt', width: 'w-36' },
                        { label: 'Name', width: 'w-44' },
                        { label: 'Dokument', width: 'w-64' },
                        { label: 'Art', width: 'w-32' },
                        { label: 'Ergebnis' },
                        { label: 'Ausgeführt von', width: 'w-36' },
                    ]}
                >
                    {entries.map((entry) => (
                        <TableRow key={entry.id}>
                            <TableCell>
                                {dateTime(entry.performed_at)}
                            </TableCell>
                            <TableCell className="font-medium">
                                {entry.student ? (
                                    <>
                                        <TextLink
                                            href={`/verwaltung/escola/kinder/${entry.student.id}`}
                                        >
                                            {entry.student.name}
                                        </TextLink>
                                        <span className="block font-normal text-muted-foreground">
                                            {entry.student.class_name}
                                        </span>
                                    </>
                                ) : (
                                    'Nicht mehr geführt'
                                )}
                            </TableCell>
                            <TableCell>{entry.label}</TableCell>
                            <TableCell>
                                {entry.dry_run ? 'Probelauf' : 'Übertragung'}
                                {entry.in_batch ? (
                                    <span className="block text-muted-foreground">
                                        im Sammellauf
                                    </span>
                                ) : null}
                            </TableCell>
                            <TableCell>
                                <AttemptBadge
                                    status={entry.status}
                                    dryRun={entry.dry_run}
                                />
                                {entry.undone_at ? (
                                    <span className="mt-1 block text-muted-foreground">
                                        {dateTime(entry.undone_at)}
                                        {entry.undone_by
                                            ? `, ${entry.undone_by}`
                                            : ''}
                                    </span>
                                ) : null}
                                {entry.error ? (
                                    <span className="mt-1 block">
                                        {entry.error}
                                    </span>
                                ) : null}
                            </TableCell>
                            <TableCell>{entry.performed_by ?? '–'}</TableCell>
                        </TableRow>
                    ))}
                </ClassicTable>
                <Pagination
                    page={page}
                    pageCount={pageCount}
                    onPageChange={(to) => visit(filter.result, to)}
                    label="Seiten des Protokolls"
                />
            </EscolaSection>
            <SpecialNeedsNotice listed />
        </AdminLayout>
    );
}
