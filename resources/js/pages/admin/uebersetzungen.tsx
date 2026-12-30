import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Field,
    NativeSelect,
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
import AdministrationLayout from '@/layouts/administration-layout';

type Text = {
    german: string;
    /** Übersetzung von EduKSX; bei `outdated` jene beim Speichern */
    standard: string;
    own: string | null;
    /**
     * news: EduKSX hat die eigene Übersetzung seither geändert; outdated: der deutsche Text hat sich geändert, die eigene Fassung
     * gilt nicht mehr; protected: Text zum Datenschutz
     */
    state: 'standard' | 'changed' | 'news' | 'outdated' | 'protected';
};

type View = 'all' | 'own' | 'check';

const VIEWS: Record<View, (text: Text) => boolean> = {
    all: () => true,
    own: (text) => text.own !== null,
    check: (text) => text.state === 'news' || text.state === 'outdated',
};

const STATES = {
    standard: <Badge variant="outline">Standard</Badge>,
    changed: <Badge variant="info">Angepasst</Badge>,
    news: <Badge variant="warning">Neuer Standard</Badge>,
    outdated: <Badge variant="warning">Zu prüfen</Badge>,
    protected: <Badge variant="secondary">Datenschutz, fest</Badge>,
} as const;

/** so viele Zeilen auf einmal */
const STEP = 50;

const lower = (text: string) => text.toLocaleLowerCase('de-CH');

/** Administration › Übersetzungen (#968): Texte des Elternzugangs je Sprache korrigieren und zurückstellen. */
export default function Translations({
    language,
    languages,
    texts,
    locked,
    compare,
    max,
}: {
    language: string;
    languages: {
        code: string;
        label: string;
        own: number;
        released: boolean;
    }[];
    texts: Text[];
    locked: boolean;
    compare: string;
    max: number;
}) {
    const [view, setView] = useState<View>('all');
    const [query, setQuery] = useState('');
    const [rows, setRows] = useState(STEP);
    const [editing, setEditing] = useState<Text | null>(null);
    const [resetting, setResetting] = useState<Text | null>(null);
    const [failed, setFailed] = useState<string | null>(null);

    const current = languages.find(({ code }) => code === language);
    const needle = lower(query.trim());
    const found = texts.filter(
        (text) =>
            VIEWS[view](text) &&
            lower(
                [text.german, text.standard, text.own ?? ''].join('\n'),
            ).includes(needle),
    );
    const count = (key: View) => texts.filter(VIEWS[key]).length;

    return (
        <AdministrationLayout>
            <Head title="Administration – Übersetzungen" />
            <PageBand
                title="Übersetzungen"
                actions={
                    <span className="grid w-full gap-2 sm:w-auto sm:auto-cols-fr sm:grid-flow-col">
                        {count('own') > 0 && !locked ? (
                            <Link
                                href={compare}
                                className={buttonClasses({
                                    variant: 'outline',
                                })}
                            >
                                Mit Standard vergleichen
                            </Link>
                        ) : null}
                        <a
                            href="/verwaltung/elternansicht/uebersicht"
                            target="_blank"
                            rel="noreferrer"
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Vorschau als Eltern
                        </a>
                    </span>
                }
            >
                Texte des Elternzugangs in jeder Sprache. Verbindlich bleibt die
                deutsche Fassung. Texte zum Datenschutz sind fest.
            </PageBand>
            {locked ? (
                <Alert variant="info">
                    Der Server gibt diese Übersetzungen vor. Sie lassen sich
                    hier nur ansehen.
                </Alert>
            ) : null}
            {current !== undefined && !current.released ? (
                <Alert variant="info">
                    {`${current.label} ist im Elternzugang ausgeschaltet. Eltern sehen diese Texte erst, wenn die Sprache unter «Einstellungen» eingeschaltet ist.`}
                </Alert>
            ) : null}
            {failed !== null ? (
                <Alert variant="destructive">{failed}</Alert>
            ) : null}
            {count('check') > 0 ? (
                <Alert variant="warning">
                    {count('check') === 1
                        ? '1 eigene Übersetzung ist zu prüfen: '
                        : `${count('check')} eigene Übersetzungen sind zu prüfen: `}
                    «Zu prüfen» heisst, der deutsche Text hat sich geändert und
                    Ihre Fassung gilt nicht mehr. Bei «Neuer Standard» gilt Ihre
                    Fassung weiter.
                </Alert>
            ) : null}
            <div className="grid items-center gap-4 sm:grid-cols-2 lg:grid-cols-[14rem_auto_1fr]">
                <NativeSelect
                    aria-label="Sprache"
                    value={language}
                    onChange={(e) =>
                        router.get(
                            `/admin/uebersetzungen/${e.target.value}`,
                            {},
                            { preserveScroll: true },
                        )
                    }
                >
                    {languages.map(({ code, label, own }) => (
                        <option key={code} value={code}>
                            {own > 0 ? `${label} (${own} angepasst)` : label}
                        </option>
                    ))}
                </NativeSelect>
                <ToggleGroup
                    label="Anzeige"
                    value={view}
                    onChange={(next) => {
                        setView(next);
                        setRows(STEP);
                    }}
                    options={[
                        { value: 'all', label: `Alle (${texts.length})` },
                        { value: 'own', label: `Angepasst (${count('own')})` },
                        {
                            value: 'check',
                            label: `Zu prüfen (${count('check')})`,
                        },
                    ]}
                />
                <div className="w-full sm:col-span-2 lg:col-span-1 lg:ml-auto lg:w-72">
                    <SearchField
                        aria-label="Übersetzungen durchsuchen"
                        placeholder="Deutsch oder Übersetzung suchen"
                        value={query}
                        onValueChange={(next) => {
                            setQuery(next);
                            setRows(STEP);
                        }}
                    />
                </div>
            </div>
            <TablePanel>
                <Table
                    scrollLabel="Übersetzungen"
                    className="min-w-3xl table-fixed [&_th]:whitespace-normal"
                >
                    <TableCaption className="sr-only">
                        {`${current?.label ?? ''}: deutscher Text, Übersetzung und Stand`}
                    </TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Deutsch</TableHead>
                            <TableHead>{current?.label}</TableHead>
                            <TableHead className="w-44">Stand</TableHead>
                            <TableHead className="w-36">Aktion</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {found.length === 0 ? (
                            <TableEmpty colSpan={4}>
                                <EmptyResult
                                    text="Keine Treffer in dieser Sprache."
                                    onReset={() => {
                                        setQuery('');
                                        setView('all');
                                    }}
                                />
                            </TableEmpty>
                        ) : null}
                        {found.slice(0, rows).map((text) => (
                            <TableRow key={`${text.state}:${text.german}`}>
                                <TableHead
                                    scope="row"
                                    className="font-normal whitespace-normal text-foreground"
                                >
                                    {text.german}
                                </TableHead>
                                <TableCell
                                    lang={language}
                                    className="whitespace-normal"
                                >
                                    {text.own ?? text.standard}
                                </TableCell>
                                <TableCell>{STATES[text.state]}</TableCell>
                                <TableCell>
                                    {locked ||
                                    text.state === 'protected' ? null : (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            aria-label={`${text.state === 'outdated' ? 'Ansehen' : 'Bearbeiten'}: ${text.german.slice(0, 60)}`}
                                            onClick={() => setEditing(text)}
                                        >
                                            {text.state === 'outdated'
                                                ? 'Ansehen'
                                                : 'Bearbeiten'}
                                        </Button>
                                    )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </TablePanel>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p role="status" className="text-sm text-muted-foreground">
                    {`${Math.min(rows, found.length)} von ${found.length} Texten`}
                </p>
                {found.length > rows ? (
                    <Button
                        variant="outline"
                        onClick={() => setRows(rows + STEP)}
                    >
                        Weitere zeigen
                    </Button>
                ) : null}
            </div>
            {editing === null ? null : (
                <TextWindow
                    text={editing}
                    language={language}
                    label={current?.label ?? ''}
                    max={max}
                    onClose={() => setEditing(null)}
                    onReset={() => {
                        setResetting(editing);
                        setEditing(null);
                    }}
                />
            )}
            <AlertDialog
                open={resetting !== null}
                onOpenChange={(open) => (open ? undefined : setResetting(null))}
                title={
                    resetting?.state === 'outdated'
                        ? 'Eigene Übersetzung entfernen?'
                        : 'Übersetzung auf den Standard zurückstellen?'
                }
                description="Ihre eigene Fassung geht verloren, frühere Fassungen gibt es nicht."
                confirmLabel={
                    resetting?.state === 'outdated'
                        ? 'Entfernen'
                        : 'Zurückstellen'
                }
                tone="destructive"
                onConfirm={() => {
                    const german = resetting?.german ?? '';
                    setResetting(null);
                    setFailed(null);
                    router.post(
                        `/admin/uebersetzungen/${language}/standard`,
                        { german },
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

function TextWindow({
    text,
    language,
    label,
    max,
    onClose,
    onReset,
}: {
    text: Text;
    language: string;
    label: string;
    max: number;
    onClose: () => void;
    onReset: () => void;
}) {
    const form = useForm({
        german: text.german,
        own: text.own ?? text.standard,
    });
    const outdated = text.state === 'outdated';
    // bei «Neuer Standard» auch ohne Änderung: hält fest, dass die eigene Fassung bleibt
    const save = () =>
        form.post(`/admin/uebersetzungen/${language}`, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: onClose,
        });
    const holders = [...new Set(text.german.match(/\{\d\}/g) ?? [])];

    return (
        <EditSheet
            open
            onClose={onClose}
            title={label}
            description={
                outdated
                    ? 'Den deutschen Text gibt es so nicht mehr. Übertragen Sie Ihre Fassung bei Bedarf auf den neuen Text und entfernen Sie sie hier.'
                    : 'Gilt sofort für alle Eltern, die diese Sprache lesen. Die Texte sind auch ohne Anmeldung lesbar: keine Namen von Personen eintragen.'
            }
            changed={!outdated && form.isDirty}
            loading={form.processing}
            onSave={save}
        >
            <Passage title="Deutsch" text={text.german} />
            <Passage
                title={
                    outdated
                        ? 'Standard von EduKSX zum früheren Text'
                        : 'Standard von EduKSX'
                }
                text={text.standard}
                lang={language}
            />
            {outdated ? (
                <Passage
                    title="Eigene Übersetzung"
                    text={text.own ?? ''}
                    lang={language}
                />
            ) : (
                <Field
                    label="Eigene Übersetzung"
                    hint={
                        holders.length > 0
                            ? `${holders.join(' ')} muss stehen bleiben: Dort setzt die Registry Angaben ein.`
                            : undefined
                    }
                    error={form.errors.own ?? form.errors.german}
                    required
                >
                    <Textarea
                        rows={5}
                        lang={language}
                        maxLength={max}
                        value={form.data.own}
                        onChange={(e) =>
                            // eine Zeile: Umbrüche gibt es in diesen Texten nicht
                            form.setData(
                                'own',
                                e.target.value.replace(/\s*\n\s*/g, ' '),
                            )
                        }
                    />
                </Field>
            )}
            {text.own !== null ? (
                <div className="grid gap-2 sm:auto-cols-fr sm:grid-flow-col sm:justify-start">
                    {text.state === 'news' && !form.isDirty ? (
                        <Button
                            variant="outline"
                            loading={form.processing}
                            onClick={save}
                        >
                            Eigene Fassung behalten
                        </Button>
                    ) : null}
                    <Button
                        variant="outline"
                        disabled={form.processing}
                        onClick={onReset}
                    >
                        {outdated
                            ? 'Eigene Übersetzung entfernen …'
                            : 'Auf Standard zurückstellen …'}
                    </Button>
                </div>
            ) : null}
        </EditSheet>
    );
}

function Passage({
    title,
    text,
    lang,
}: {
    title: string;
    text: string;
    lang?: string;
}) {
    return (
        <div className="flex flex-col gap-1">
            <span className="text-sm font-medium">{title}</span>
            <p
                lang={lang}
                className="rounded-md border border-border bg-muted/40 px-3 py-2 text-sm"
            >
                {text}
            </p>
        </div>
    );
}
