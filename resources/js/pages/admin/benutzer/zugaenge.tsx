import { Head, Link, router } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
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
    ValueBadge,
} from '@eduksx/ui';
import type { ValueColor } from '@eduksx/ui';
import { type FormEvent, useState } from 'react';
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import UserAdminTabs from '@/components/user-admin-tabs';
import AdministrationLayout from '@/layouts/administration-layout';

type State = 'usable' | 'locked' | 'revoked' | 'unusable';

type Row = {
    id: string;
    name: string;
    round: string;
    state: State;
    /** Seite, auf der dieser Zugang verwaltet wird */
    href: string;
    /** nur Klassenlehrpersonen */
    email?: string;
    class_name?: string;
    school?: string;
    via?: 'link' | 'ident';
    can_unlock?: boolean;
    can_revoke?: boolean;
};

type Filters = { q: string; state: State | ''; round: string };

const STATES: Record<State, { label: string; color: ValueColor }> = {
    usable: { label: 'Nutzbar', color: 'emerald' },
    locked: { label: 'Gesperrt', color: 'rose' },
    revoked: { label: 'Widerrufen', color: 'slate' },
    unusable: { label: 'Nicht nutzbar', color: 'slate' },
};

const TEXTS = {
    teachers: {
        title: 'Klassenlehrpersonen',
        url: '/admin/benutzer/klassenlehrpersonen',
        intro: 'Klassenlehrpersonen der Primarschule melden sich mit einem persönlichen Link oder über EduKSX-Ident an. Hier verwalten Sie ihre Zugänge, je Klasse einer.',
        search: 'Name oder E-Mail',
        empty: 'Zurzeit gibt es hier keinen Zugang.',
    },
    parents: {
        title: 'Eltern',
        url: '/admin/benutzer/eltern',
        intro: 'Eltern melden sich mit Link und Code an. «Zugang öffnen» führt zur Seite «Elternzugänge»: Dort sehen Sie das Kind und können entsperren, widerrufen oder neu senden.',
        search: 'Name oder Vorname',
        empty: 'Zurzeit gibt es hier keinen Zugang.',
    },
};

const ACTIONS = {
    unlock: {
        path: 'entsperren',
        title: 'Zugang entsperren?',
        confirm: 'Entsperren',
        done: 'Zugang entsperrt.',
        text: 'kann sich danach wieder anmelden. Die Fehlversuche beginnen bei 0.',
    },
    revoke: {
        path: 'widerrufen',
        title: 'Zugang widerrufen?',
        confirm: 'Widerrufen',
        done: 'Zugang widerrufen.',
        text: 'kann sich danach mit diesem Link nicht mehr anmelden. Bereits erfasste Angaben bleiben erhalten. Einen neuen Link senden Sie auf der Seite der Klasse.',
    },
};

/**
 * Administration › Benutzer, Register «Klassenlehrpersonen» und «Eltern» (#1051): Personen, die sich ohne Konto der Registry anmelden.
 * Bei den Eltern steht kein Kind; gehandelt wird auf der Seite «Elternzugänge».
 */
export default function AccessRegister({
    register,
    people,
    pagination,
    filters,
    rounds,
    identHidden,
}: {
    register: 'teachers' | 'parents';
    people: Row[];
    pagination: { current_page: number; last_page: number; total: number };
    filters: Filters;
    rounds: { value: string; label: string }[];
    /** Zugänge über EduKSX-Ident fehlen, weil das Recht dazu fehlt */
    identHidden?: boolean;
}) {
    const text = TEXTS[register];
    const teachers = register === 'teachers';
    const [q, setQ] = useState(filters.q);
    const [pending, setPending] = useState<{
        kind: keyof typeof ACTIONS;
        row: Row;
    } | null>(null);
    const [result, setResult] = useState<{
        ok: boolean;
        text: string;
    } | null>(null);

    // POST: Der gesuchte Name steht nie in der Adresse
    const visit = (next: Filters, page = 1) => {
        setQ(next.q);
        setResult(null);
        router.post(
            text.url,
            { ...next, page },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    const search = (e: FormEvent) => {
        e.preventDefault();
        visit({ ...filters, q });
    };
    const run = () => {
        if (pending === null) {
            return;
        }
        const { kind, row } = pending;
        // sonst bliebe die alte Meldung stehen, wenn zuerst der zweite Faktor verlangt wird
        setResult(null);
        router.post(
            `${text.url}/${row.id}/${ACTIONS[kind].path}`,
            { ...filters, page: pagination.current_page },
            {
                replace: true,
                preserveState: true,
                preserveScroll: true,
                onSuccess: () =>
                    setResult({
                        ok: true,
                        text: `${row.name}: ${ACTIONS[kind].done}`,
                    }),
                onError: (errors) => {
                    // danach steht die ganze Liste da
                    setQ('');
                    setResult({
                        ok: false,
                        text: `${row.name}: ${Object.values(errors)[0] ?? 'Das hat nicht geklappt.'}`,
                    });
                },
                onFinish: () => setPending(null),
            },
        );
    };
    const total =
        pagination.total === 1 ? '1 Zugang' : `${pagination.total} Zugänge`;
    const filtered =
        filters.q !== '' || filters.state !== '' || filters.round !== '';
    const columns = teachers ? 6 : 4;

    return (
        <AdministrationLayout>
            <Head title={text.title} />
            <PageBand
                title="Benutzer"
                badges={
                    <span role="status">
                        <Badge variant="outline">{total}</Badge>
                    </span>
                }
            >
                {text.intro}
            </PageBand>
            <UserAdminTabs />

            {result ? (
                <Alert variant={result.ok ? 'success' : 'destructive'} announce>
                    {result.text}
                </Alert>
            ) : null}

            <PageSection title="Suchen" columns={1}>
                <form
                    onSubmit={search}
                    role="search"
                    className="grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-[minmax(12rem,1fr)_14rem_16rem_auto]"
                >
                    <Field label={text.search}>
                        <SearchField
                            maxLength={100}
                            value={q}
                            onValueChange={setQ}
                            placeholder="Suchen"
                        />
                    </Field>
                    <Field label="Zustand">
                        <NativeSelect
                            value={filters.state}
                            onChange={(e) =>
                                visit({
                                    ...filters,
                                    q,
                                    state: e.target.value as Filters['state'],
                                })
                            }
                        >
                            <option value="">Alle</option>
                            {Object.entries(STATES).map(([value, state]) => (
                                <option key={value} value={value}>
                                    {state.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label="Einschulung">
                        <NativeSelect
                            value={filters.round}
                            onChange={(e) =>
                                visit({ ...filters, q, round: e.target.value })
                            }
                        >
                            <option value="">Alle</option>
                            {rounds.map((round) => (
                                <option key={round.value} value={round.value}>
                                    {round.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Button type="submit" variant="outline">
                        Suchen
                    </Button>
                </form>
            </PageSection>

            <PageSection
                title={text.title}
                panel={false}
                description={
                    teachers ? (
                        identHidden ? (
                            <p>
                                Zugänge über EduKSX-Ident fehlen hier, weil
                                Ihnen das Recht dazu fehlt.
                            </p>
                        ) : undefined
                    ) : (
                        <p>
                            Die Liste ist nicht vollständig: Personen, die sich
                            nicht anmelden dürfen, und Zugänge einer gesperrten
                            Einschulung stehen nur auf der Seite «Elternzugänge»
                            der Einschulung. Wer für mehrere Kinder einen Zugang
                            hat, steht mehrmals hier.
                        </p>
                    )
                }
            >
                <TablePanel>
                    <Table scrollLabel={text.title}>
                        <TableCaption className="sr-only">
                            {`${text.title} (${total})`}
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Vorname und Name</TableHead>
                                {teachers ? (
                                    <>
                                        <TableHead>Klasse</TableHead>
                                        <TableHead>Anmeldung</TableHead>
                                    </>
                                ) : null}
                                <TableHead>Einschulung</TableHead>
                                <TableHead>Zustand</TableHead>
                                <TableHead>Aktionen</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {people.length === 0 ? (
                                <TableEmpty
                                    colSpan={columns}
                                    onReset={
                                        filtered
                                            ? () =>
                                                  visit({
                                                      q: '',
                                                      state: '',
                                                      round: '',
                                                  })
                                            : undefined
                                    }
                                >
                                    {filtered
                                        ? 'Keine Person gefunden.'
                                        : text.empty}
                                </TableEmpty>
                            ) : (
                                people.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableHead scope="row">
                                            {row.name}
                                            {row.email ? (
                                                <span className="block text-sm font-normal wrap-anywhere text-muted-foreground">
                                                    {row.email}
                                                </span>
                                            ) : null}
                                        </TableHead>
                                        {teachers ? (
                                            <>
                                                <TableCell>
                                                    {row.class_name}
                                                    <span className="block text-sm text-muted-foreground">
                                                        {row.school}
                                                    </span>
                                                </TableCell>
                                                <TableCell>
                                                    {row.via === 'ident'
                                                        ? 'EduKSX-Ident'
                                                        : 'Link'}
                                                </TableCell>
                                            </>
                                        ) : null}
                                        <TableCell>{row.round}</TableCell>
                                        <TableCell>
                                            <ValueBadge
                                                color={STATES[row.state].color}
                                            >
                                                {STATES[row.state].label}
                                            </ValueBadge>
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex flex-wrap gap-2 *:min-w-32">
                                                <Link
                                                    href={row.href}
                                                    className={buttonClasses({
                                                        variant: 'outline',
                                                        size: 'sm',
                                                    })}
                                                    aria-label={`${teachers && row.via === 'link' ? 'Klasse öffnen' : 'Zugang öffnen'}: ${row.name}${row.class_name ? `, ${row.class_name}` : ''}`}
                                                >
                                                    {teachers &&
                                                    row.via === 'link'
                                                        ? 'Klasse öffnen'
                                                        : 'Zugang öffnen'}
                                                </Link>
                                                {row.can_unlock ? (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        aria-label={`Entsperren: ${row.name}, ${row.class_name}`}
                                                        onClick={() =>
                                                            setPending({
                                                                kind: 'unlock',
                                                                row,
                                                            })
                                                        }
                                                    >
                                                        Entsperren
                                                    </Button>
                                                ) : null}
                                                {row.can_revoke ? (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        aria-label={`Widerrufen: ${row.name}, ${row.class_name}`}
                                                        onClick={() =>
                                                            setPending({
                                                                kind: 'revoke',
                                                                row,
                                                            })
                                                        }
                                                    >
                                                        Widerrufen
                                                    </Button>
                                                ) : null}
                                            </div>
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

            <AlertDialog
                open={pending !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPending(null);
                    }
                }}
                title={pending ? ACTIONS[pending.kind].title : ''}
                description={
                    pending
                        ? `${pending.row.name} (${pending.row.class_name}) ${ACTIONS[pending.kind].text}`
                        : ''
                }
                confirmLabel={pending ? ACTIONS[pending.kind].confirm : ''}
                tone={pending?.kind === 'revoke' ? 'destructive' : 'default'}
                onConfirm={run}
            />
        </AdministrationLayout>
    );
}
