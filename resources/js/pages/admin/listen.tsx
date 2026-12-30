import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Checkbox,
    Field,
    Input,
    SearchField,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
    Textarea,
    ToggleGroup,
    buttonClasses,
} from '@eduksx/ui';
import { useState } from 'react';
import { EditSheet } from '@/components/edit-sheet';
import { EmptyResult } from '@/components/empty-result';
import { PageBand, TablePanel } from '@/components/page-layout';
import { PageTabs, usePageTab } from '@/components/page-tabs';
import AdministrationLayout from '@/layouts/administration-layout';

type Entry = {
    code: string;
    name: string;
    /** weitere Schreibweisen, die der Import erkennt */
    also: string[];
    hidden: boolean;
    /** own: diesen Eintrag gibt es im Standard nicht */
    state: 'standard' | 'changed' | 'own';
};

type List = {
    path: string;
    label: string;
    /** Form des Kürzels in Worten */
    form: string;
    locked: boolean;
    compare: string;
    entries: Entry[];
};

type View = 'all' | 'changed' | 'hidden';

const VIEWS: Record<View, (entry: Entry) => boolean> = {
    all: () => true,
    changed: (entry) => entry.state !== 'standard',
    hidden: (entry) => entry.hidden,
};

const STATES = {
    standard: <Badge variant="outline">Standard</Badge>,
    changed: <Badge variant="info">Angepasst</Badge>,
    own: <Badge variant="info">Eigener Eintrag</Badge>,
} as const;

const lower = (text: string) => text.toLocaleLowerCase('de-CH');

const spellings = (text: string) =>
    text
        .split(/[\n,]/)
        .map((name) => name.trim())
        .filter((name) => name !== '');

/** Administration › Länder und Sprachen (#965): Listen für Nationalität und Erstsprache in Import, Eingabe und auf Blättern. */
export default function CodeLists({
    lists,
    max,
}: {
    lists: List[];
    max: { name: number; also: number };
}) {
    const [tab, setTab] = usePageTab(lists.map((list) => list.path));
    const [view, setView] = useState<View>('all');
    const [query, setQuery] = useState('');
    /** offener Eintrag; `null` = neuer */
    const [editing, setEditing] = useState<{ entry: Entry | null } | null>(
        null,
    );
    /** Meldung zum letzten Zurückstellen */
    const [failed, setFailed] = useState<string | null>(null);
    const [resetting, setResetting] = useState<Entry | null>(null);

    const list = lists.find((l) => l.path === tab) ?? lists[0];
    const needle = lower(query.trim());
    const shown = list.entries.filter(
        (entry) =>
            VIEWS[view](entry) &&
            lower([entry.code, entry.name, ...entry.also].join(' ')).includes(
                needle,
            ),
    );
    const changed = list.entries.filter(VIEWS.changed).length;

    const panel = (
        <div className="flex min-w-0 flex-col gap-4 pt-4">
            {list.locked ? (
                <Alert variant="info">
                    Der Server gibt diese Liste vor. Sie lässt sich hier nur
                    ansehen.
                </Alert>
            ) : null}
            <div className="flex flex-wrap items-center justify-between gap-4">
                <ToggleGroup
                    label="Anzeige"
                    value={view}
                    onChange={setView}
                    options={[
                        {
                            value: 'all',
                            label: `Alle (${list.entries.length})`,
                        },
                        { value: 'changed', label: `Angepasst (${changed})` },
                        {
                            value: 'hidden',
                            label: `Ausgeblendet (${list.entries.filter(VIEWS.hidden).length})`,
                        },
                    ]}
                />
                <div className="w-full sm:w-72">
                    <SearchField
                        aria-label={`${list.label} durchsuchen`}
                        placeholder="Suchen"
                        value={query}
                        onValueChange={setQuery}
                    />
                </div>
            </div>
            <TablePanel>
                <Table
                    scrollLabel={list.label}
                    className="[&_th]:whitespace-normal"
                >
                    <TableCaption className="sr-only">
                        {list.label} mit Kürzel, Schreibweisen und Stand
                    </TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead className="w-20">Kürzel</TableHead>
                            <TableHead className="w-64">Name</TableHead>
                            <TableHead>Weitere Schreibweisen</TableHead>
                            <TableHead className="w-60">Stand</TableHead>
                            <TableHead className="w-36">Aktion</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {shown.length === 0 ? (
                            <TableEmpty colSpan={5}>
                                <EmptyResult
                                    text="Keine Treffer in dieser Liste."
                                    onReset={() => {
                                        setQuery('');
                                        setView('all');
                                    }}
                                />
                            </TableEmpty>
                        ) : null}
                        {shown.map((entry) => (
                            <TableRow key={entry.code}>
                                <TableCell className="font-mono">
                                    {entry.code}
                                </TableCell>
                                <TableHead
                                    scope="row"
                                    className="font-medium whitespace-normal text-foreground"
                                >
                                    {entry.name}
                                </TableHead>
                                <TableCell className="whitespace-normal text-muted-foreground">
                                    {entry.also.join(', ')}
                                </TableCell>
                                <TableCell>
                                    <span className="flex flex-wrap gap-1">
                                        {STATES[entry.state]}
                                        {entry.hidden ? (
                                            <Badge variant="secondary">
                                                Ausgeblendet
                                            </Badge>
                                        ) : null}
                                    </span>
                                </TableCell>
                                <TableCell>
                                    {list.locked ? null : (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            aria-label={`${entry.name} bearbeiten`}
                                            onClick={() =>
                                                setEditing({ entry })
                                            }
                                        >
                                            Bearbeiten
                                        </Button>
                                    )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </TablePanel>
        </div>
    );

    return (
        <AdministrationLayout>
            <Head title="Administration – Länder und Sprachen" />
            <PageBand
                title="Länder und Sprachen"
                actions={
                    <span className="grid w-full gap-2 sm:w-auto sm:auto-cols-fr sm:grid-flow-col">
                        {changed > 0 && !list.locked ? (
                            <Link
                                href={list.compare}
                                className={buttonClasses({
                                    variant: 'outline',
                                })}
                            >
                                Mit Standard vergleichen
                            </Link>
                        ) : null}
                        {list.locked ? null : (
                            <Button onClick={() => setEditing({ entry: null })}>
                                Eintrag hinzufügen
                            </Button>
                        )}
                    </span>
                }
            >
                Aus diesen Listen kommen die Vorschläge für Nationalität und
                Erstsprache. Der Import der Klassenlisten erkennt Namen und
                weitere Schreibweisen, Blätter zeigen den Namen zum Kürzel.
            </PageBand>
            {failed !== null ? (
                <Alert variant="destructive">{failed}</Alert>
            ) : null}
            <PageTabs
                label="Listen"
                value={list.path}
                onChange={setTab}
                tabs={lists.map((l) => ({
                    id: l.path,
                    title: l.label,
                    content: l === list ? panel : null,
                }))}
            />
            {editing === null ? null : (
                <EntryWindow
                    list={list}
                    entry={editing.entry}
                    max={max}
                    onClose={() => setEditing(null)}
                    onReset={(entry) => {
                        setEditing(null);
                        setResetting(entry);
                    }}
                />
            )}
            <AlertDialog
                open={resetting !== null}
                onOpenChange={(open) => (open ? undefined : setResetting(null))}
                title={`«${resetting?.name ?? ''}» auf den Standard zurückstellen?`}
                description="Name, Schreibweisen und Sichtbarkeit dieses Eintrags entsprechen danach wieder dem Standard von EduKSX."
                confirmLabel="Zurückstellen"
                tone="destructive"
                onConfirm={() => {
                    const code = resetting?.code;
                    setResetting(null);
                    setFailed(null);
                    router.post(
                        `/admin/listen/${list.path}/${code}/standard`,
                        {},
                        {
                            preserveScroll: true,
                            preserveState: true,
                            onError: (errors) =>
                                setFailed(Object.values(errors)[0] ?? null),
                        },
                    );
                }}
            />
        </AdministrationLayout>
    );
}

function EntryWindow({
    list,
    entry,
    max,
    onClose,
    onReset,
}: {
    list: List;
    entry: Entry | null;
    max: { name: number; also: number };
    onClose: () => void;
    onReset: (entry: Entry) => void;
}) {
    const form = useForm({
        code: entry?.code ?? '',
        name: entry?.name ?? '',
        also: entry?.also.join('\n') ?? '',
        hidden: entry?.hidden ?? false,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const alsoError = Object.entries(errors).find(([key]) =>
        key.startsWith('also'),
    )?.[1];

    return (
        <EditSheet
            open
            onClose={onClose}
            title={entry === null ? 'Eintrag hinzufügen' : entry.name}
            description={
                entry === null
                    ? `Neuer Eintrag in der Liste «${list.label}».`
                    : `Kürzel ${entry.code}`
            }
            changed={form.isDirty}
            loading={form.processing}
            onSave={() => {
                form.transform((data) => ({
                    ...data,
                    also: spellings(data.also),
                    new: entry === null,
                }));
                form.post(`/admin/listen/${list.path}`, {
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: onClose,
                });
            }}
        >
            {entry === null ? (
                <Field
                    label="Kürzel"
                    hint={`${list.form}. Nach dem Speichern bleibt es fest.`}
                    error={errors.code}
                    required
                >
                    <Input
                        value={form.data.code}
                        maxLength={3}
                        autoComplete="off"
                        spellCheck={false}
                        onChange={(e) => form.setData('code', e.target.value)}
                    />
                </Field>
            ) : errors.code ? (
                <Alert variant="destructive">{errors.code}</Alert>
            ) : null}
            <Field
                label="Name"
                hint="Keine Namen von Personen. Eltern sehen den Namen als Vorschlag."
                error={errors.name}
                required
            >
                <Input
                    value={form.data.name}
                    maxLength={max.name}
                    autoComplete="off"
                    onChange={(e) => form.setData('name', e.target.value)}
                />
            </Field>
            <Field
                label="Weitere Schreibweisen"
                hint={`Eine je Zeile, höchstens ${max.also}. Daran erkennt der Import den Eintrag ebenfalls.`}
                error={alsoError}
            >
                <Textarea
                    rows={5}
                    value={form.data.also}
                    onChange={(e) => form.setData('also', e.target.value)}
                />
            </Field>
            <Checkbox
                label="Ausblenden"
                hint="Wird nicht mehr vorgeschlagen und beim Import am Namen nicht erkannt. Bei Lernenden, die den Eintrag schon haben, bleibt er."
                checked={form.data.hidden}
                onChange={(e) => form.setData('hidden', e.target.checked)}
            />
            {entry?.state === 'changed' ? (
                <div>
                    <Button
                        variant="outline"
                        disabled={form.processing}
                        onClick={() => onReset(entry)}
                    >
                        Auf Standard zurückstellen …
                    </Button>
                </div>
            ) : null}
        </EditSheet>
    );
}
