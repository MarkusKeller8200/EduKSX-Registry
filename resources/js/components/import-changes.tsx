import {
    Button,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { Equal, Plus } from '@eduksx/ui/lucide';
import { useState } from 'react';

type ChangeRow = {
    id: string;
    family_name: string | null;
    given_name: string | null;
    school: string | null;
    class: string | null;
    errors: unknown[];
    duplicate: 'in_file' | 'existing' | null;
    resolution: 'skip' | 'include' | null;
    differences: string[];
};

const STEP = 10;

/** Wird die Zeile als neues Kind erfasst? Wie `ImportRow::willImport` auf dem Server. */
export function willImport(
    row: Pick<ChangeRow, 'errors' | 'duplicate' | 'resolution'>,
): boolean {
    return (
        row.errors.length === 0 &&
        row.resolution !== 'skip' &&
        (row.duplicate === null ||
            (row.duplicate === 'in_file' && row.resolution === 'include'))
    );
}

/**
 * Vorschau der Änderungen vor einem erneuten Import nach dem Abschluss der Lieferung (#903): wer neu dazukommt und bei wem die
 * Liste vom Bestand abweicht. Welche leeren Angaben ergänzt werden, steht bewusst nicht da: Nach dem Abschluss sieht die
 * Schulgemeinde nicht mehr, was erfasst ist (Auflagen 1421, 2261).
 */
export function ImportChanges({
    rows,
    created,
}: {
    rows: ChangeRow[];
    /** neue Einträge je Art, nur mit Namen aus der eigenen Liste */
    created: Record<string, string[]>;
}) {
    const [limit, setLimit] = useState(STEP);
    const existing = rows.filter((row) => row.duplicate === 'existing');
    const listed = [
        ...rows.filter(willImport),
        ...existing.filter((row) => row.differences.length > 0),
    ];
    const same = existing.filter((row) => row.differences.length === 0).length;
    const news = Object.entries(created).filter(
        ([, names]) => names.length > 0,
    );

    return (
        <section
            aria-labelledby="aenderungen"
            className="flex min-w-0 flex-col gap-3"
        >
            <h3 id="aenderungen" className="font-semibold">
                Vorschau der Änderungen
            </h3>
            <p>
                Erfasste Angaben werden nie überschrieben oder gelöscht. Wer in
                der Liste fehlt, bleibt erfasst.
            </p>
            <Table scrollLabel="Vorschau der Änderungen">
                <TableCaption className="sr-only">
                    Lernende, die neu dazukommen oder von den erfassten Angaben
                    abweichen
                </TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Name</TableHead>
                        <TableHead>Schulhaus</TableHead>
                        <TableHead>Klasse</TableHead>
                        <TableHead>Änderung</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {listed.length === 0 ? (
                        <TableEmpty colSpan={4}>
                            Niemand kommt neu dazu, und nichts weicht ab.
                        </TableEmpty>
                    ) : (
                        listed.slice(0, limit).map((row) => (
                            <TableRow key={row.id}>
                                <TableCell>
                                    {[row.family_name, row.given_name]
                                        .filter(Boolean)
                                        .join(' ')}
                                </TableCell>
                                <TableCell>{row.school ?? '–'}</TableCell>
                                <TableCell>{row.class ?? '–'}</TableCell>
                                <TableCell>
                                    {row.duplicate === 'existing' ? (
                                        <span className="flex items-start gap-2">
                                            <Equal
                                                className="mt-0.5 size-4 shrink-0"
                                                aria-hidden
                                            />
                                            <span>
                                                Erfasstes bleibt, höchstens
                                                Fehlendes wird ergänzt.{' '}
                                                {row.differences.join(' ')}
                                            </span>
                                        </span>
                                    ) : (
                                        <span className="flex items-start gap-2 text-success">
                                            <Plus
                                                className="mt-0.5 size-4 shrink-0"
                                                aria-hidden
                                            />
                                            Kommt neu dazu
                                        </span>
                                    )}
                                </TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>
            {listed.length > limit ? (
                <Button
                    variant="outline"
                    className="self-center"
                    onClick={() => setLimit(limit + STEP * 5)}
                >
                    Weitere zeigen ({listed.length - limit})
                </Button>
            ) : null}
            {same > 0 ? (
                <p>
                    {same === 1
                        ? '1 weitere Person ist schon erfasst. Bei ihr'
                        : `${same} weitere Lernende sind schon erfasst. Bei ihnen`}{' '}
                    wird höchstens Fehlendes ergänzt.
                </p>
            ) : null}
            {news.length > 0 ? (
                <ul className="list-disc space-y-1 pl-5">
                    {news.map(([label, names]) => (
                        <li key={label}>
                            Neu erfasste {label}: {names.join(', ')}
                        </li>
                    ))}
                </ul>
            ) : null}
        </section>
    );
}
