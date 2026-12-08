import { Head, Link, useForm } from '@inertiajs/react';
import {
    Button,
    Dialog,
    Field,
    Input,
    StatCount,
    StatCountLegend,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import type { StatValue } from '@eduksx/ui';
import { useState } from 'react';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate } from '@/types/shared';

type Row = {
    id: string;
    name: string;
    schools_count: number;
    classes_count: number;
    /** Kleinzahlregel (#55): 1–4 kommen als «suppressed» vom Server */
    students_count: StatValue;
    last_import_on: string | null;
    has_agreement: boolean;
    archived: boolean;
};

/**
 * Administration › Primarschulgemeinden (#44, AD15): Kreisgemeinden (Primarschulgemeinden) mit Zahlen der aktuellen Einschulung, ohne
 * Namen von Kindern. Bezeichnung vorläufig bis zum Entscheid AD15.
 */
export default function OrganizationsIndex({
    municipalities,
    roundName,
}: {
    municipalities: Row[];
    roundName: string | null;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({ name: '' });

    return (
        <AdminLayout>
            <Head title="Vorbereitung und Planung – Primarschulgemeinden" />
            <p>
                <Link
                    href="/verwaltung/einschulungen"
                    className="text-sm underline underline-offset-4"
                >
                    Zurück zu Vorbereitung und Planung
                </Link>
            </p>
            <div className="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">
                        Primarschulgemeinden
                    </h1>
                    <p className="text-muted-foreground">
                        Kreisgemeinden (Primarschulgemeinden)
                    </p>
                </div>
                <Button onClick={() => setOpen(true)}>Gemeinde erfassen</Button>
            </div>

            <Table scrollLabel="Kreisgemeinden">
                <TableCaption>
                    {roundName
                        ? `Kreisgemeinden – Zahlen der Einschulung ${roundName}`
                        : 'Kreisgemeinden'}
                </TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Gemeinde</TableHead>
                        <TableHead numeric>Schulen</TableHead>
                        <TableHead numeric>Klassen</TableHead>
                        <TableHead numeric>Kinder</TableHead>
                        <TableHead>Letzter Import</TableHead>
                        <TableHead>Vereinbarung</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {municipalities.length === 0 ? (
                        <TableEmpty colSpan={6}>
                            Noch keine Gemeinde. Der Befehl
                            registry:gemeinden-anlegen legt die fünf
                            Kreisgemeinden an.
                        </TableEmpty>
                    ) : (
                        municipalities.map((m) => (
                            <TableRow key={m.id}>
                                <TableHead scope="row">
                                    <Link
                                        href={`/admin/primarschulgemeinden/${m.id}`}
                                        className="underline underline-offset-4"
                                    >
                                        {m.name}
                                    </Link>
                                    {m.archived ? (
                                        <span className="ml-2 text-xs text-muted-foreground">
                                            (archiviert)
                                        </span>
                                    ) : null}
                                </TableHead>
                                <TableCell numeric>{m.schools_count}</TableCell>
                                <TableCell numeric>{m.classes_count}</TableCell>
                                <TableCell numeric>
                                    <StatCount value={m.students_count} />
                                </TableCell>
                                <TableCell>
                                    {formatDate(m.last_import_on)}
                                </TableCell>
                                <TableCell>
                                    {m.has_agreement ? 'ja' : 'nein'}
                                </TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>
            <StatCountLegend />

            <Dialog
                open={open}
                onOpenChange={setOpen}
                title="Gemeinde erfassen"
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Abbrechen
                        </Button>
                        <Button
                            loading={form.processing}
                            onClick={() =>
                                form.post('/admin/primarschulgemeinden', {
                                    onSuccess: () => setOpen(false),
                                })
                            }
                        >
                            Erfassen
                        </Button>
                    </>
                }
            >
                <Field label="Name" error={form.errors.name} required>
                    <Input
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                    />
                </Field>
            </Dialog>
        </AdminLayout>
    );
}
