import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    buttonClasses,
    Checkbox,
    cn,
    Dialog,
    Field,
    Input,
    NativeSelect,
    SearchField,
    type SortDirection,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { ButtonRow, useStil } from '@eduksx/ui/experimental';
import { ChevronRight, FolderInput, Plus } from '@eduksx/ui/lucide';
import { type FormEvent, useState } from 'react';
import {
    CareerEventFields,
    type CareerEventFormData,
    type CareerOptions,
    emptyCareerEvent,
} from '@/components/career-event-fields';
import { CareerPanel, CareerStateBadge } from '@/components/career-parts';
import { EmptyResult } from '@/components/empty-result';
import { PageSection, TablePanel } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';
import type { HouseChoice } from '@/components/learner-house-dialog';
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

type Filters = {
    q: string;
    status: string;
    /** «none» = ohne Schulhaus, sonst die ID eines Schulhauses */
    house: string;
    sort: string;
    dir: string;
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
    /** Filter nach Schulhaus und «ohne Schulhaus»: nur, wer eines zuordnen kann (#805) */
    can_filter_house?: boolean;
    /** Schulhaus beim Erfassen: Pflicht bei mehreren */
    houses?: HouseChoice[];
    filters: Filters;
    options: CareerOptions;
    today: string;
};

type NewLearnerForm = CareerEventFormData & {
    family_name: string;
    given_name: string;
    born_on: string;
    house_id: string;
};

/**
 * Schullaufbahn (#32, #1003): Lernende mit Stand, Suche, Filter, sortierbaren Spalten und «Person erfassen» (mit Eintritt).
 * «Klassisch» behält die ursprüngliche Gliederung, die Funktionen sind gleich.
 */
export default function CareerIndex({
    learners,
    pagination,
    without_house = null,
    can_filter_house = false,
    houses = [],
    filters,
    options,
    today,
}: Props) {
    const { auth } = usePage<SharedProps>().props;
    const canWrite = auth?.can['career_events.write'] === true;
    const canTakeOver =
        canWrite && auth?.can['transition_rounds.admin'] === true;
    const sensitive = auth?.can['career_events.read_sensitive'] === true;
    const classic = useStil() === 'klassisch';
    const [open, setOpen] = useState(false);
    const [q, setQ] = useState(filters.q);
    const [status, setStatus] = useState(filters.status);
    const [house, setHouse] = useState(filters.house);
    const form = useForm<NewLearnerForm>({
        family_name: '',
        given_name: '',
        born_on: '',
        // eine einzige Möglichkeit ist vorgewählt
        house_id: houses.length === 1 ? houses[0].id : '',
        ...emptyCareerEvent(today),
        event_type: 'entry',
    });

    const visit = (change: Partial<Filters>) => {
        const next = { ...filters, q, status, house, ...change };
        setQ(next.q);
        setStatus(next.status);
        setHouse(next.house);
        router.get(
            '/verwaltung/schullaufbahn',
            {
                q: next.q || undefined,
                status: next.status,
                house: next.house || undefined,
                sort: next.sort,
                dir: next.dir,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    const search = (e: FormEvent) => {
        e.preventDefault();
        visit({});
    };
    // Erster Klick sortiert aufsteigend, ein zweiter kehrt um; ungespeicherte Eingaben in der Suche gelten mit
    const sortable = (column: string) => ({
        sort: filters.sort === column ? (filters.dir as SortDirection) : 'none',
        onSort: () =>
            visit({
                sort: column,
                dir:
                    filters.sort === column && filters.dir === 'asc'
                        ? 'desc'
                        : 'asc',
            }),
    });
    const filtered =
        filters.q !== '' || filters.house !== '' || filters.status !== 'active';

    const actions =
        canTakeOver || canWrite ? (
            <ButtonRow className="max-sm:w-full max-sm:flex-col sm:w-fit">
                {canTakeOver ? (
                    <Link
                        href="/verwaltung/schullaufbahn/uebernahme"
                        className={buttonClasses({ variant: 'outline' })}
                    >
                        {classic ? null : (
                            <FolderInput className="size-4" aria-hidden />
                        )}
                        Aus Einschulung übernehmen
                    </Link>
                ) : null}
                {canWrite ? (
                    <Button onClick={() => setOpen(true)}>
                        {classic ? null : (
                            <Plus className="size-4" aria-hidden />
                        )}
                        Person erfassen
                    </Button>
                ) : null}
            </ButtonRow>
        ) : null;

    const filterBar = (
        <form
            onSubmit={search}
            role="search"
            className={cn(
                'grid items-end gap-4 sm:grid-cols-2',
                can_filter_house
                    ? 'lg:grid-cols-[minmax(12rem,1fr)_10rem_14rem_auto_auto]'
                    : 'lg:grid-cols-[minmax(12rem,1fr)_10rem_auto]',
                classic ? null : 'border-b border-border px-4 py-4 sm:px-5',
            )}
        >
            <Field label="Name oder Vorname">
                <SearchField
                    maxLength={100}
                    value={q}
                    onValueChange={setQ}
                    placeholder="Suchen"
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
            {can_filter_house ? (
                <>
                    <Field label="Schulhaus">
                        <NativeSelect
                            value={house}
                            onChange={(e) => setHouse(e.target.value)}
                        >
                            <option value="">Alle</option>
                            {houses.map((h) => (
                                <option key={h.id} value={h.id}>
                                    {h.name}
                                </option>
                            ))}
                            <option value="none">Ohne Schulhaus</option>
                        </NativeSelect>
                    </Field>
                    {/* Schnellfilter: wirkt sofort, ohne «Suchen» */}
                    <div className="flex min-h-9 items-center">
                        <Checkbox
                            label="Ohne Schulhaus"
                            checked={filters.house === 'none'}
                            onChange={(e) =>
                                visit({ house: e.target.checked ? 'none' : '' })
                            }
                        />
                    </div>
                </>
            ) : null}
            <Button type="submit" variant="outline" className="sm:w-fit">
                Suchen
            </Button>
        </form>
    );

    const table = (
        <Table
            scrollLabel="Lernende"
            className="[&_td:first-child]:pl-4 sm:[&_td:first-child]:pl-5 [&_td:last-child]:pr-4 [&_th:first-child]:pl-4 sm:[&_th:first-child]:pl-5 [&_th:last-child]:pr-4"
        >
            <TableCaption className={classic ? 'px-4 pt-3' : 'sr-only'}>
                Lernende mit Stand der Schullaufbahn ({pagination.total})
            </TableCaption>
            <TableHeader className={classic ? undefined : 'bg-value-sky-soft'}>
                <TableRow>
                    <TableHead {...sortable('name')}>Name</TableHead>
                    <TableHead {...sortable('born_on')}>Geburtsdatum</TableHead>
                    <TableHead {...sortable('placement')}>Stufe</TableHead>
                    <TableHead {...sortable('last_event')}>
                        Letztes Ereignis
                    </TableHead>
                    <TableHead {...sortable('status')}>Stand</TableHead>
                    {classic ? null : (
                        <TableHead className="w-12">
                            <span className="sr-only">Öffnen</span>
                        </TableHead>
                    )}
                </TableRow>
            </TableHeader>
            <TableBody>
                {learners.length === 0 ? (
                    <TableEmpty colSpan={classic ? 5 : 6}>
                        {filtered ? (
                            <EmptyResult
                                text="Keine Person gefunden."
                                onReset={() =>
                                    visit({
                                        q: '',
                                        status: 'active',
                                        house: '',
                                    })
                                }
                            />
                        ) : (
                            'Noch keine Person erfasst.'
                        )}
                    </TableEmpty>
                ) : (
                    learners.map((learner) => {
                        const href = `/verwaltung/schullaufbahn/${learner.id}`;

                        return (
                            <TableRow key={learner.id}>
                                <TableCell>
                                    <Link
                                        href={href}
                                        className={cn(
                                            'underline underline-offset-4',
                                            classic ? null : 'font-semibold',
                                        )}
                                    >
                                        {learner.name}
                                    </Link>
                                </TableCell>
                                <TableCell className="tabular-nums">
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
                                    <CareerStateBadge active={learner.active} />
                                </TableCell>
                                {classic ? null : (
                                    <TableCell>
                                        {/* Maus-Abkürzung; Tastatur und Bildschirmleser nehmen den Namen */}
                                        <Link
                                            href={href}
                                            tabIndex={-1}
                                            aria-hidden
                                            className="flex size-9 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
                                        >
                                            <ChevronRight className="size-5" />
                                        </Link>
                                    </TableCell>
                                )}
                            </TableRow>
                        );
                    })
                )}
            </TableBody>
        </Table>
    );

    const pages =
        pagination.last_page > 1 ? (
            <nav
                aria-label="Seiten"
                className={cn(
                    'flex items-center justify-between gap-4 text-sm',
                    classic ? null : 'border-t border-border px-4 py-3 sm:px-5',
                )}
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
                    Seite {pagination.current_page} von {pagination.last_page}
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
        ) : null;

    return (
        <AdminLayout>
            <Head title="Schullaufbahn" />
            <PictureHero
                title="Schullaufbahn"
                page="career"
                badges={
                    <Badge variant="outline">{pagination.total} Lernende</Badge>
                }
                action={classic ? actions : undefined}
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
                    Primarschulhauses
                    {can_filter_house ? (
                        <>
                            {' '}
                            oder lässt sich auf der Seite der Person zuordnen.{' '}
                            <Link
                                href="/verwaltung/schullaufbahn?status=all&house=none"
                                className="underline underline-offset-4"
                            >
                                Personen ohne Schulhaus anzeigen
                            </Link>
                        </>
                    ) : (
                        '.'
                    )}
                </Alert>
            ) : null}
            {classic ? (
                <>
                    <PageSection
                        title="Suchen"
                        description={
                            can_filter_house
                                ? 'Nach Name oder Vorname, Stand und Schulhaus.'
                                : 'Nach Name oder Vorname und Stand.'
                        }
                        columns={1}
                    >
                        {filterBar}
                    </PageSection>
                    <PageSection
                        title="Lernende"
                        description="Mit Stufe, letztem Ereignis und Stand der Schullaufbahn."
                        panel={false}
                    >
                        <TablePanel>{table}</TablePanel>
                        {pages}
                    </PageSection>
                </>
            ) : (
                <CareerPanel title="Lernende" actions={actions}>
                    {filterBar}
                    {table}
                    {pages}
                </CareerPanel>
            )}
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
                    {houses.length > 0 ? (
                        <Field
                            label="Schulhaus"
                            error={form.errors.house_id}
                            hint="Gilt ab dem Datum des Eintritts. Nur die Schulleitung dieses Schulhauses sieht die Person."
                            required
                        >
                            <NativeSelect
                                value={form.data.house_id}
                                onChange={(e) =>
                                    form.setData('house_id', e.target.value)
                                }
                            >
                                <option value="">Bitte wählen</option>
                                {houses.map((h) => (
                                    <option key={h.id} value={h.id}>
                                        {h.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    ) : form.errors.house_id ? (
                        <Alert variant="destructive" announce>
                            {form.errors.house_id}
                        </Alert>
                    ) : null}
                </div>
            </Dialog>
        </AdminLayout>
    );
}
