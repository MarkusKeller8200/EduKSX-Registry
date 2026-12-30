import { Link, router } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    Checkbox,
    NativeSelect,
    SearchField,
} from '@eduksx/ui';
import { useEffect, useState } from 'react';
import { InputWindow } from '@/components/input-window';

export type Directory = {
    entries: {
        number: number;
        name: string;
        district: string;
        /** so heisst die Schulgemeinde, falls schon erfasst */
        known: string | null;
    }[];
    /** erfasste Schulgemeinden, die anders geschrieben sind */
    differences: { id: string; name: string; directory: string }[];
    source: string;
};

const FAILED =
    'Das hat nicht geklappt. Bitte laden Sie die Seite neu und versuchen Sie es nochmals.';

/** Gemeinden des Kantons aus dem Verzeichnis wählen (#967): legt nur die gewählten an, nur mit dem Namen. */
export function MunicipalityDirectoryWindow({
    directory,
    onClose,
}: {
    directory?: Directory;
    onClose: () => void;
}) {
    const [query, setQuery] = useState('');
    const [district, setDistrict] = useState('');
    const [chosen, setChosen] = useState<number[]>([]);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    // bei jedem Öffnen neu: inzwischen kann eine Schulgemeinde dazugekommen sein
    useEffect(() => {
        const failed = () => {
            setError(FAILED);

            return false as const;
        };
        router.reload({
            only: ['directory'],
            onHttpException: failed,
            onNetworkError: failed,
        });
    }, []);

    const entries = directory?.entries ?? [];
    const similar = new Set(
        directory?.differences.map((item) => item.directory),
    );
    const needle = query.trim().toLocaleLowerCase('de-CH');
    const shown = entries.filter(
        (entry) =>
            (district === '' || entry.district === district) &&
            entry.name.toLocaleLowerCase('de-CH').includes(needle),
    );
    const save = () =>
        router.post(
            '/verwaltung/schulen/verzeichnis',
            { numbers: chosen },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setBusy(true);
                    setError(null);
                },
                onError: (errors) =>
                    setError(Object.values(errors)[0] ?? FAILED),
                onSuccess: onClose,
                onFinish: () => setBusy(false),
            },
        );

    return (
        <InputWindow
            open
            onOpenChange={(open) => (open ? undefined : onClose())}
            title="Aus dem Gemeindeverzeichnis"
            description="Gemeinden des Kantons Zürich. Angelegt wird nur der Name; Domain und Kontakt ergänzen Sie danach."
            footer={
                <span className="grid w-full gap-2 sm:w-auto sm:auto-cols-fr sm:grid-flow-col">
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <Button
                        disabled={chosen.length === 0}
                        loading={busy}
                        onClick={save}
                    >
                        {chosen.length === 0
                            ? 'Anlegen'
                            : `${chosen.length} anlegen`}
                    </Button>
                </span>
            }
        >
            <div className="flex flex-col gap-4">
                {error === null ? null : (
                    <Alert variant="destructive">{error}</Alert>
                )}
                {directory !== undefined && directory.differences.length > 0 ? (
                    <Alert variant="info" title="Andere Schreibweise">
                        <ul className="flex flex-col gap-1">
                            {directory.differences.map((item) => (
                                <li key={item.id}>
                                    <Link
                                        href={`/verwaltung/schulen/${item.id}`}
                                        className="underline underline-offset-4"
                                    >
                                        {item.name}
                                    </Link>
                                    {`, im Verzeichnis «${item.directory}»`}
                                </li>
                            ))}
                        </ul>
                    </Alert>
                ) : null}
                <div className="grid gap-3 sm:grid-cols-2">
                    <SearchField
                        aria-label="Gemeinde suchen"
                        placeholder="Gemeinde suchen"
                        value={query}
                        onValueChange={setQuery}
                    />
                    <NativeSelect
                        aria-label="Nach Bezirk filtern"
                        value={district}
                        onChange={(e) => setDistrict(e.target.value)}
                    >
                        <option value="">Alle Bezirke</option>
                        {[...new Set(entries.map((entry) => entry.district))]
                            .sort((a, b) => a.localeCompare(b, 'de-CH'))
                            .map((name) => (
                                <option key={name} value={name}>
                                    {name}
                                </option>
                            ))}
                    </NativeSelect>
                </div>
                <p role="status" className="text-sm text-muted-foreground">
                    {directory === undefined
                        ? error === null
                            ? 'Das Verzeichnis wird geladen …'
                            : ''
                        : shown.length === 0
                          ? 'Keine Gemeinde gefunden. Schulgemeinden mit eigenem Namen legen Sie mit «Neue Schulgemeinde» an.'
                          : shown.length === 1
                            ? '1 Gemeinde'
                            : `${shown.length} Gemeinden`}
                </p>
                <ul className="flex max-h-96 flex-col divide-y divide-border overflow-y-auto rounded-lg border border-border empty:hidden">
                    {shown.map((entry) => (
                        <li
                            key={entry.number}
                            className="flex items-center justify-between gap-3 px-3 py-2"
                        >
                            <Checkbox
                                label={entry.name}
                                checked={
                                    entry.known !== null ||
                                    chosen.includes(entry.number)
                                }
                                disabled={entry.known !== null}
                                onChange={(e) =>
                                    setChosen((before) =>
                                        e.target.checked
                                            ? [...before, entry.number]
                                            : before.filter(
                                                  (n) => n !== entry.number,
                                              ),
                                    )
                                }
                            />
                            {entry.known === null ? (
                                <span className="text-sm text-muted-foreground">
                                    {similar.has(entry.name)
                                        ? 'Ähnlich erfasst'
                                        : entry.district}
                                </span>
                            ) : (
                                <Badge variant="secondary">Schon erfasst</Badge>
                            )}
                        </li>
                    ))}
                </ul>
                {directory === undefined ? null : (
                    <p className="text-sm text-muted-foreground">
                        Quelle:{' '}
                        <a
                            href={directory.source}
                            target="_blank"
                            rel="noreferrer"
                            className="underline underline-offset-4"
                        >
                            Gebietsstammdaten, Statistisches Amt des Kantons
                            Zürich
                        </a>
                    </p>
                )}
            </div>
        </InputWindow>
    );
}
