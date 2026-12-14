import { Head } from '@inertiajs/react';
import {
    Badge,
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
import { useMemo, useState } from 'react';
import { PageBand, SectionNote, TablePanel } from '@/components/page-layout';
import SettingsTabs from '@/components/settings-tabs';
import AdministrationLayout from '@/layouts/administration-layout';

type State = 'gesetzt' | 'leer' | 'vorgabe';

type Variable = {
    name: string;
    group: string;
    state: State;
    value: string | null;
    hidden: 'geheim' | 'person' | null;
    default: string | null;
    defaultHidden: boolean;
    example: string | null;
    description: string | null;
    sources: string[];
};

const STATE_LABEL: Record<State, string> = {
    gesetzt: 'gesetzt',
    leer: 'leer gesetzt',
    vorgabe: 'nicht gesetzt',
};

function Value({ variable }: { variable: Variable }) {
    if (variable.hidden === 'geheim') {
        return (
            <span className="text-muted-foreground italic">
                verborgen (Geheimnis)
            </span>
        );
    }
    if (variable.hidden === 'person') {
        return (
            <span className="text-muted-foreground italic">
                verborgen (Personenangaben)
            </span>
        );
    }
    if (variable.state === 'leer') {
        return <span className="text-muted-foreground">leer</span>;
    }
    if (variable.state === 'vorgabe') {
        return <span className="text-muted-foreground">–</span>;
    }

    return (
        <code className="font-mono text-sm wrap-anywhere">
            {variable.value}
        </code>
    );
}

/**
 * Administration › Einstellungen › Umgebungsvariablen (#311, KONZEPT-ADMIN AD12): alle bekannten Variablen mit Wert,
 * Herkunft, Vorgabe und Beschreibung. Geheimnisse und Personenangaben verlassen den Server nicht (nur «verborgen»).
 * Tabellenseite: Kopfband, Filter, eine Tabelle in voller Breite, gruppiert nach Präfix.
 */
export default function EnvironmentPage({
    variables,
    environment,
    configCached,
}: {
    variables: Variable[];
    environment: string;
    configCached: boolean;
}) {
    const [query, setQuery] = useState('');
    const [state, setState] = useState<'' | State>('');

    const groups = useMemo(() => {
        const needle = query.trim().toLowerCase();
        const filtered = variables.filter(
            (v) =>
                (state === '' || v.state === state) &&
                (needle === '' ||
                    v.name.toLowerCase().includes(needle) ||
                    (v.description ?? '').toLowerCase().includes(needle)),
        );
        const map = new Map<string, Variable[]>();
        for (const v of filtered) {
            map.set(v.group, [...(map.get(v.group) ?? []), v]);
        }

        return { count: filtered.length, entries: [...map.entries()] };
    }, [variables, query, state]);

    const setCount = variables.filter((v) => v.state !== 'vorgabe').length;

    return (
        <AdministrationLayout>
            <Head title="Administration – Umgebungsvariablen" />
            <PageBand
                title="Umgebungsvariablen"
                badges={
                    <>
                        <Badge variant="secondary">
                            Umgebung: {environment}
                        </Badge>
                        <Badge variant="secondary">
                            {setCount} von {variables.length} gesetzt
                        </Badge>
                        {configCached && (
                            <Badge variant="outline">
                                Konfiguration im Cache
                            </Badge>
                        )}
                    </>
                }
            >
                Werte der Server-Umgebung dieser Instanz. Passwörter, Schlüssel,
                Tokens und Zugangsnamen werden nie angezeigt, ebenso Angaben zu
                Personen. Diese Seite gibt es in der Produktion nicht.
            </PageBand>
            <SettingsTabs />
            <SectionNote>
                «Nicht gesetzt» heisst: Es gilt die Vorgabe im Code. Ändern
                lassen sich die Werte nur auf dem Server (Datei{' '}
                <code>.env</code> bzw. Umgebung des Containers), danach braucht
                es einen Neustart.
                {configCached &&
                    ' Die Konfiguration liegt im Cache: Angezeigt wird die Umgebung des Servers; Werte, die nur in einer .env-Datei stehen, erscheinen hier als «nicht gesetzt».'}
            </SectionNote>
            <div className="flex flex-wrap items-end gap-4">
                <Field label="Suchen" className="min-w-64 flex-1">
                    <Input
                        type="search"
                        value={query}
                        placeholder="Name oder Beschreibung, z. B. MAIL"
                        autoComplete="off"
                        onChange={(e) => setQuery(e.target.value)}
                    />
                </Field>
                <Field label="Herkunft" className="w-56">
                    <NativeSelect
                        value={state}
                        onChange={(e) => setState(e.target.value as '' | State)}
                    >
                        <option value="">alle</option>
                        <option value="gesetzt">gesetzt</option>
                        <option value="leer">leer gesetzt</option>
                        <option value="vorgabe">nicht gesetzt (Vorgabe)</option>
                    </NativeSelect>
                </Field>
            </div>
            <TablePanel>
                <Table scrollLabel="Umgebungsvariablen">
                    <TableCaption>
                        {groups.count} Variablen
                        {groups.count !== variables.length &&
                            ` von ${variables.length}`}
                    </TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Name</TableHead>
                            <TableHead>Wert</TableHead>
                            <TableHead>Herkunft</TableHead>
                            <TableHead>Vorgabe im Code</TableHead>
                            <TableHead>Beschreibung</TableHead>
                        </TableRow>
                    </TableHeader>
                    {groups.count === 0 && (
                        <TableBody>
                            <TableEmpty colSpan={5}>
                                Keine Variable passt zur Suche.
                            </TableEmpty>
                        </TableBody>
                    )}
                    {groups.entries.map(([group, rows]) => (
                        <TableBody key={group}>
                            <TableRow className="bg-muted/60 hover:bg-muted/60">
                                <TableHead
                                    scope="rowgroup"
                                    colSpan={5}
                                    className="font-semibold"
                                >
                                    {group}_
                                </TableHead>
                            </TableRow>
                            {rows.map((v) => (
                                <TableRow key={v.name}>
                                    <TableCell className="align-top whitespace-nowrap">
                                        <code className="font-mono text-sm font-medium">
                                            {v.name}
                                        </code>
                                    </TableCell>
                                    <TableCell className="max-w-96 align-top">
                                        <Value variable={v} />
                                    </TableCell>
                                    <TableCell className="align-top whitespace-nowrap">
                                        {v.state === 'gesetzt' ? (
                                            <Badge>gesetzt</Badge>
                                        ) : (
                                            <span className="text-muted-foreground">
                                                {STATE_LABEL[v.state]}
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="max-w-64 align-top">
                                        {v.defaultHidden ? (
                                            <span className="text-muted-foreground italic">
                                                verborgen
                                            </span>
                                        ) : v.default === null ? (
                                            <span className="text-muted-foreground">
                                                –
                                            </span>
                                        ) : (
                                            <code className="font-mono text-sm wrap-anywhere">
                                                {v.default === ''
                                                    ? '(leer)'
                                                    : v.default}
                                            </code>
                                        )}
                                    </TableCell>
                                    <TableCell className="min-w-64 align-top text-sm">
                                        {v.description && (
                                            <p>{v.description}</p>
                                        )}
                                        {v.example !== null && (
                                            <p className="text-muted-foreground">
                                                Beispiel:{' '}
                                                <code className="wrap-anywhere">
                                                    {v.example}
                                                </code>
                                            </p>
                                        )}
                                        <p className="text-muted-foreground">
                                            {v.sources.join(', ')}
                                        </p>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    ))}
                </Table>
            </TablePanel>
        </AdministrationLayout>
    );
}
