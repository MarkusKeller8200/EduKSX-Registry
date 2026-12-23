import { Head, router, useForm } from '@inertiajs/react';
import {
    Alert,
    Button,
    Checkbox,
    Field,
    Input,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import UserAdminTabs from '@/components/user-admin-tabs';
import AdministrationLayout from '@/layouts/administration-layout';
import { formatDate } from '@/types/shared';

type Props = {
    losing: {
        name: string;
        municipality: string | null;
        functions: string[];
    }[];
    primary: number;
    selfUnlinked: boolean;
    days: number;
    confirmation: {
        count: number;
        reference: string;
        until: string;
        current: boolean;
    } | null;
};

const URL = '/admin/benutzer/ident-zuordnung';

/** Schule EduKSX-Ident zuordnen: prüfen, wer seine Rechte verliert, und bestätigen (#433). */
export default function IdentZuordnung({
    losing,
    primary,
    selfUnlinked,
    days,
    confirmation,
}: Props) {
    const form = useForm({ count: '', reference: '', prepared: false });

    return (
        <AdministrationLayout>
            <Head title="Administration – Zuordnung zu Ident" />
            <PageBand title="Zuordnung zu Ident" />
            <UserAdminTabs />

            {confirmation ? (
                <Alert variant={confirmation.current ? 'info' : 'warning'}>
                    <div className="flex flex-col items-start gap-3">
                        <p>
                            {confirmation.current
                                ? `Bestätigt mit ${confirmation.count} Konten ohne Verknüpfung, Geschäft ${confirmation.reference}, gültig bis ${formatDate(confirmation.until)}. Jetzt kann der Betrieb die Schule zuordnen.`
                                : `Bestätigt waren ${confirmation.count} Konten ohne Verknüpfung, seither hat sich die Liste geändert. Bitte prüfen und neu bestätigen.`}
                        </p>
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                router.delete(URL, { preserveScroll: true })
                            }
                        >
                            Bestätigung zurückziehen
                        </Button>
                    </div>
                </Alert>
            ) : null}
            {selfUnlinked ? (
                <Alert variant="warning">
                    Ihr eigenes Konto ist nicht mit EduKSX-Ident verknüpft. Nach
                    der Zuordnung haben Sie hier keine Rechte mehr.
                </Alert>
            ) : null}
            {primary > 0 ? (
                <Alert variant="warning">
                    {primary === 1
                        ? '1 Konto einer Primarschulgemeinde ist nicht verknüpft. Diese Person kann danach keine Übertritte mehr bearbeiten.'
                        : `${primary} Konten von Primarschulgemeinden sind nicht verknüpft. Diese Personen können danach keine Übertritte mehr bearbeiten.`}
                </Alert>
            ) : null}

            <PageSection
                number={1}
                title="Prüfen"
                description="Nach der Zuordnung vergibt nur noch EduKSX-Ident die Funktionen. Diese Konten haben eine Funktion oder sind dafür beantragt, sind aber nicht verknüpft. Sie verlieren ihre Rechte: erweiterte sofort, die übrigen innert 30 Tagen."
                panel={false}
            >
                {losing.length === 0 ? (
                    <Alert variant="info">
                        Alle Konten mit einer Funktion sind verknüpft. Niemand
                        verliert Rechte.
                    </Alert>
                ) : (
                    <TablePanel>
                        <Table scrollLabel="Konten ohne Verknüpfung">
                            <TableCaption>
                                Konten ohne Verknüpfung ({losing.length})
                            </TableCaption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Name</TableHead>
                                    <TableHead>Primarschulgemeinde</TableHead>
                                    <TableHead>Funktionen</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {losing.map((row, index) => (
                                    <TableRow key={index}>
                                        <TableCell>{row.name}</TableCell>
                                        <TableCell>
                                            {row.municipality ?? '–'}
                                        </TableCell>
                                        <TableCell>
                                            {row.functions.join(', ')}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </TablePanel>
                )}
            </PageSection>

            <PageSection
                number={2}
                title="Bestätigen"
                description={`Damit ändert sich noch nichts. Der Betrieb ordnet die Schule innert ${days} Tagen auf dem Server zu; dann werden alle abgemeldet und die Schulleitung erhält eine Mitteilung.`}
                columns={1}
            >
                <form
                    className="flex flex-col gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(URL, {
                            preserveScroll: true,
                            onSuccess: () => form.reset(),
                        });
                    }}
                >
                    <Field
                        label="Wie viele Konten verlieren ihre Rechte?"
                        error={form.errors.count}
                        hint="Anzahl aus der Liste oben eintippen; 0, wenn die Liste leer ist."
                        required
                    >
                        <Input
                            inputMode="numeric"
                            autoComplete="off"
                            value={form.data.count}
                            onChange={(e) =>
                                form.setData('count', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Referenz des schriftlichen Auftrags"
                        error={form.errors.reference}
                        hint="Geschäfts- oder Beschlussnummer mit mindestens einer Ziffer, keine Namen. Der Betrieb braucht dieselbe Nummer."
                        required
                    >
                        <Input
                            maxLength={50}
                            value={form.data.reference}
                            onChange={(e) =>
                                form.setData('reference', e.target.value)
                            }
                        />
                    </Field>
                    <div className="flex flex-col gap-2">
                        <Checkbox
                            label="In EduKSX-Ident ist alles vorbereitet: Organisations-Admin, zwei Personen für den Halt im Sicherheitsprotokoll und die genehmigende Stelle sind zugewiesen, die Rechte der Registry sind freigegeben."
                            checked={form.data.prepared}
                            onChange={(e) =>
                                form.setData('prepared', e.target.checked)
                            }
                        />
                        {form.errors.prepared ? (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {form.errors.prepared}
                            </p>
                        ) : null}
                    </div>
                    <div>
                        <Button type="submit" loading={form.processing}>
                            Zuordnung bestätigen
                        </Button>
                    </div>
                </form>
            </PageSection>
        </AdministrationLayout>
    );
}
