import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    Dialog,
    Field,
    Input,
    NativeSelect,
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
import {
    CareerEventFields,
    type CareerEventFormData,
    type CareerOptions,
    emptyCareerEvent,
} from '@/components/career-event-fields';
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate, type SharedProps } from '@/types/shared';
import { SaveButton } from '@/components/save-button';

type LearnerRow = {
    id: string;
    name: string;
    born_on: string;
    active: boolean;
    placement: string | null;
    last_event: { type_label: string; occurred_on: string } | null;
};

type Props = {
    learners: LearnerRow[];
    pagination: {
        current_page: number;
        last_page: number;
        total: number;
        prev_url: string | null;
        next_url: string | null;
    };
    /** nur für die Verwaltung bei mehreren Schulhäusern (#439) */
    without_house?: number | null;
    filters: { q: string; status: string };
    options: CareerOptions;
    today: string;
};

type NewLearnerForm = CareerEventFormData & {
    family_name: string;
    given_name: string;
    born_on: string;
};

/** Schullaufbahn (#32): Liste der Lernenden mit Stand, Suche und «Person erfassen» (mit Eintritt). */
export default function CareerIndex({
    learners,
    pagination,
    without_house = null,
    filters,
    options,
    today,
}: Props) {
    const { auth } = usePage<SharedProps>().props;
    const canWrite = auth?.can['career_events.write'] === true;
    const canTakeOver =
        canWrite && auth?.can['transition_rounds.admin'] === true;
    const sensitive = auth?.can['career_events.read_sensitive'] === true;
    const [open, setOpen] = useState(false);
    const [q, setQ] = useState(filters.q);
    const [status, setStatus] = useState(filters.status);
    const form = useForm<NewLearnerForm>({
        family_name: '',
        given_name: '',
        born_on: '',
        ...emptyCareerEvent(today),
        event_type: 'entry',
    });

    const search = (e: FormEvent) => {
        e.preventDefault();
        router.get(
            '/verwaltung/schullaufbahn',
            { q: q || undefined, status },
            { preserveState: true, replace: true },
        );
    };

    return (
        <AdminLayout>
            <Head title="Schullaufbahn" />
            <PageBand
                title="Schullaufbahn"
                badges={
                    <Badge variant="outline">
                        {pagination.total === 1
                            ? '1 Person'
                            : `${pagination.total} Personen`}
                    </Badge>
                }
                actions={
                    <>
                        {canTakeOver ? (
                            <Link
                                href="/verwaltung/schullaufbahn/uebernahme"
                                className="inline-flex min-h-11 items-center text-sm underline underline-offset-4"
                            >
                                Aus Einschulung übernehmen
                            </Link>
                        ) : null}
                        {canWrite ? (
                            <Button onClick={() => setOpen(true)}>
                                Person erfassen
                            </Button>
                        ) : null}
                    </>
                }
            />
            {without_house ? (
                <Alert
                    variant="info"
                    title={
                        without_house === 1
                            ? '1 Person ohne Schulhaus'
                            : `${without_house} Personen ohne Schulhaus`
                    }
                >
                    Personen ohne Schulhaus sehen alle Schulleitungen. Das
                    Schulhaus kommt aus der Klasseneinteilung oder der Regel des
                    Primarschulhauses.
                </Alert>
            ) : null}
            <PageSection
                title="Suchen"
                description="Nach Name oder Vorname und Stand."
                columns={1}
            >
                <form
                    onSubmit={search}
                    className="flex flex-wrap items-end gap-4"
                    role="search"
                >
                    <Field label="Name oder Vorname">
                        <Input
                            type="search"
                            maxLength={100}
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                        />
                    </Field>
                    <Field label="Stand">
                        <NativeSelect
                            value={status}
                            onChange={(e) => setStatus(e.target.value)}
                        >
                            <option value="active">Aktiv</option>
                            <option value="exited">Ausgetreten</option>
                            <option value="all">Alle</option>
                        </NativeSelect>
                    </Field>
                    <Button type="submit" variant="outline">
                        Suchen
                    </Button>
                </form>
            </PageSection>
            <PageSection
                title="Lernende"
                description="Mit Stufe, letztem Ereignis und Stand der Schullaufbahn."
                panel={false}
            >
                <TablePanel>
                    <Table scrollLabel="Lernende">
                        <TableCaption>
                            Lernende mit Stand der Schullaufbahn (
                            {pagination.total})
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Name</TableHead>
                                <TableHead>Geburtsdatum</TableHead>
                                <TableHead>Stufe</TableHead>
                                <TableHead>Letztes Ereignis</TableHead>
                                <TableHead>Stand</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {learners.length === 0 ? (
                                <TableEmpty colSpan={5}>
                                    {filters.q
                                        ? 'Keine Person gefunden.'
                                        : 'Noch keine Person erfasst.'}
                                </TableEmpty>
                            ) : (
                                learners.map((learner) => (
                                    <TableRow key={learner.id}>
                                        <TableCell>
                                            <Link
                                                href={`/verwaltung/schullaufbahn/${learner.id}`}
                                                className="underline underline-offset-4"
                                            >
                                                {learner.name}
                                            </Link>
                                        </TableCell>
                                        <TableCell>
                                            {formatDate(learner.born_on)}
                                        </TableCell>
                                        <TableCell>
                                            {learner.placement ?? '–'}
                                        </TableCell>
                                        <TableCell>
                                            {learner.last_event
                                                ? `${learner.last_event.type_label}, ${formatDate(learner.last_event.occurred_on)}`
                                                : '–'}
                                        </TableCell>
                                        <TableCell>
                                            {learner.active
                                                ? 'Aktiv'
                                                : 'Ausgetreten'}
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </TablePanel>
                {pagination.last_page > 1 ? (
                    <nav
                        aria-label="Seiten"
                        className="flex items-center justify-between gap-4 text-sm"
                    >
                        {pagination.prev_url ? (
                            <Link
                                href={pagination.prev_url}
                                className="underline underline-offset-4"
                            >
                                Vorherige Seite
                            </Link>
                        ) : (
                            <span />
                        )}
                        <span>
                            Seite {pagination.current_page} von{' '}
                            {pagination.last_page}
                        </span>
                        {pagination.next_url ? (
                            <Link
                                href={pagination.next_url}
                                className="underline underline-offset-4"
                            >
                                Nächste Seite
                            </Link>
                        ) : (
                            <span />
                        )}
                    </nav>
                ) : null}
            </PageSection>
            <Dialog
                open={open}
                onOpenChange={setOpen}
                title="Person erfassen"
                description="Mit dem Eintritt beginnt die Schullaufbahn. Nur erfundene Daten in Tests."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={form.isDirty}
                            onClick={() =>
                                form.post('/verwaltung/schullaufbahn', {
                                    onSuccess: () => setOpen(false),
                                })
                            }
                            loading={form.processing}
                        >
                            Erfassen
                        </SaveButton>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            label="Name"
                            error={form.errors.family_name}
                            required
                        >
                            <Input
                                maxLength={100}
                                value={form.data.family_name}
                                onChange={(e) =>
                                    form.setData('family_name', e.target.value)
                                }
                            />
                        </Field>
                        <Field
                            label="Vorname"
                            error={form.errors.given_name}
                            required
                        >
                            <Input
                                maxLength={100}
                                value={form.data.given_name}
                                onChange={(e) =>
                                    form.setData('given_name', e.target.value)
                                }
                            />
                        </Field>
                    </div>
                    <Field
                        label="Geburtsdatum"
                        error={form.errors.born_on}
                        required
                    >
                        <Input
                            type="date"
                            value={form.data.born_on}
                            onChange={(e) =>
                                form.setData('born_on', e.target.value)
                            }
                        />
                    </Field>
                    <h2 className="text-lg font-semibold">Eintritt</h2>
                    <CareerEventFields
                        data={form.data}
                        errors={form.errors}
                        setData={(key, value) => form.setData(key, value)}
                        options={options}
                        sensitive={sensitive}
                        fixedType="entry"
                    />
                </div>
            </Dialog>
        </AdminLayout>
    );
}
