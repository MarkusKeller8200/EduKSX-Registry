import { Head, Link, router } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    buttonClasses,
    Field,
    NativeSelect,
    Pagination,
    SearchField,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { type FormEvent, useState } from 'react';
import { EmptyResult } from '@/components/empty-result';
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import AdministrationLayout from '@/layouts/administration-layout';

type Filters = { q: string; art: string };

/**
 * Administration › Personen und Auskunft (#1024): alle erfassten Personen, nur mit Name und Datensatzart. Von hier startet die
 * Auskunft nach § 20 IDG auf der Seite der jeweiligen Art. Welche Arten erscheinen, bestimmt der Server nach den Leserechten.
 */
export default function PeopleIndex({
    people,
    pagination,
    filters,
    kinds,
    missing,
    limited,
}: {
    people: {
        id: string;
        name: string;
        kind: string;
        href: string;
        /** weshalb diese Person hier keine Auskunft erstellen kann */
        blocked: string | null;
    }[];
    pagination: { current_page: number; last_page: number; total: number };
    filters: Filters;
    kinds: { value: string; label: string }[];
    /** Arten, für die Leserechte fehlen */
    missing: string[];
    /** Schutz oder Schulhaus kann einzelne Personen ausblenden */
    limited: boolean;
}) {
    const [q, setQ] = useState(filters.q);
    const visit = (next: Filters, page = 1) => {
        setQ(next.q);
        // POST: Der gesuchte Name steht nie in der Adresse (Auflage 2622)
        router.post(
            '/admin/personen',
            { ...next, page },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    const search = (e: FormEvent) => {
        e.preventDefault();
        visit({ ...filters, q });
    };
    const total =
        pagination.total === 1 ? '1 Eintrag' : `${pagination.total} Einträge`;

    return (
        <AdministrationLayout>
            <Head title="Administration – Personen und Auskunft" />
            <PageBand
                title="Personen und Auskunft"
                badges={
                    <span role="status">
                        <Badge variant="outline">{total}</Badge>
                    </span>
                }
            >
                Verlangt eine Person Auskunft über ihre Daten (§ 20 IDG), suchen
                Sie sie hier und starten die Auskunft. Wer mehrfach erfasst ist,
                steht mehrmals in der Liste: Prüfen Sie alle Einträge.
            </PageBand>

            <Alert
                variant="info"
                title="Kein Treffer heisst nicht: nichts erfasst"
            >
                <ul className="list-disc pl-5">
                    <li>
                        Die Liste enthält keine Personen, die nur als Text
                        vorkommen: in Planungen, Anhörungen, Klassen, Wünschen,
                        Einladungen, Importdateien, bei den Schulgemeinden oder
                        im Versandprotokoll. Dort von Hand nachsehen.
                    </li>
                    {missing.length > 0 ? (
                        <li>
                            {`Für diese Arten fehlen Ihnen Leserechte: ${missing.join(', ')}. Eine Auskunft dazu erstellt jemand mit diesen Rechten.`}
                        </li>
                    ) : null}
                    {limited ? (
                        <li>
                            Einzelne Personen zeigt nur die Schulverwaltung, zum
                            Beispiel bei geschützten Angaben oder aus anderen
                            Schulhäusern. Fragen Sie bei keinem Treffer dort
                            nach.
                        </li>
                    ) : null}
                </ul>
            </Alert>

            <PageSection title="Suchen" columns={1}>
                <form
                    onSubmit={search}
                    role="search"
                    className="grid items-end gap-4 sm:grid-cols-[minmax(12rem,1fr)_minmax(12rem,18rem)_auto]"
                >
                    <Field label="Name oder Vorname">
                        <SearchField
                            maxLength={100}
                            value={q}
                            onValueChange={setQ}
                            placeholder="Suchen"
                        />
                    </Field>
                    <Field label="Datensatzart">
                        <NativeSelect
                            value={filters.art}
                            onChange={(e) => visit({ q, art: e.target.value })}
                        >
                            <option value="">Alle</option>
                            {kinds.map((kind) => (
                                <option key={kind.value} value={kind.value}>
                                    {kind.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Button type="submit" variant="outline">
                        Suchen
                    </Button>
                </form>
            </PageSection>

            <PageSection title="Personen" panel={false}>
                <TablePanel>
                    <Table scrollLabel="Personen">
                        <TableCaption className="sr-only">
                            {`Erfasste Personen (${total})`}
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Vorname und Name</TableHead>
                                <TableHead>Datensatzart</TableHead>
                                <TableHead>Auskunft</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {people.length === 0 ? (
                                <TableEmpty colSpan={3}>
                                    {filters.q !== '' || filters.art !== '' ? (
                                        <EmptyResult
                                            text="Keine Person gefunden."
                                            onReset={() =>
                                                visit({ q: '', art: '' })
                                            }
                                        />
                                    ) : kinds.length === 0 ? (
                                        'Ihnen fehlen die Leserechte für alle Datensatzarten.'
                                    ) : (
                                        'Noch keine Person erfasst.'
                                    )}
                                </TableEmpty>
                            ) : (
                                people.map((person) => (
                                    <TableRow key={person.id}>
                                        <TableHead scope="row">
                                            {person.name}
                                        </TableHead>
                                        <TableCell>{person.kind}</TableCell>
                                        <TableCell>
                                            {person.blocked ?? (
                                                <Link
                                                    href={person.href}
                                                    className={buttonClasses({
                                                        variant: 'outline',
                                                        size: 'sm',
                                                    })}
                                                    aria-label={`Auskunft starten: ${person.name}, ${person.kind}`}
                                                >
                                                    Auskunft starten
                                                </Link>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </TablePanel>
                {pagination.last_page > 1 ? (
                    <Pagination
                        page={pagination.current_page}
                        pageCount={pagination.last_page}
                        onPageChange={(page) => visit(filters, page)}
                        label="Seiten der Liste"
                    />
                ) : null}
            </PageSection>
        </AdministrationLayout>
    );
}
