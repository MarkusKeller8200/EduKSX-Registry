import { Link } from '@inertiajs/react';
import { Alert, TableCell, TableRow } from '@eduksx/ui';
import { ChevronRight } from '@eduksx/ui/lucide';
import { ClassicTable } from '@/components/classic-table';
import { TaskProgress, TaskStatusBadge } from '@/components/task-status';
import { TextLink } from '@/components/text-link';
import { FOCUS_RING } from '@/lib/focus';
import type { SignatureClass } from '@/types/allocation';

export const COUNTED_NOTE =
    'Gezählt werden bestätigte Papierblätter (ohne Rückseite) und, wo eingeschaltet, Unterschriften vor Ort und digitale Unterschriften. Vor der Frist erhalten die Klassenlehrpersonen von selbst eine Erinnerung.';

/** warum eine Klasse keine Zahlen hat */
const emptyText = (c: SignatureClass): string =>
    c.students === 0 ? 'Noch keine Kinder erfasst' : 'Keine nötig';

/** Unterschriften je Klasse als Liste (#758): unterschrieben, offen, Fortschritt. Nur Zahlen. */
export function SignatureList({ classes }: { classes: SignatureClass[] }) {
    const columns =
        '@3xl:grid-cols-[minmax(0,2fr)_7rem_5rem_minmax(0,1.5fr)_10.5rem_1rem]';

    return (
        <div className="@container">
            <div
                aria-hidden
                className={`hidden gap-x-4 rounded-lg bg-muted px-3 py-2 text-sm font-semibold @3xl:grid ${columns}`}
            >
                <span>Klasse</span>
                <span className="text-right">Unterschrieben</span>
                <span className="text-right">Offen</span>
                <span>Fortschritt</span>
                <span>Status</span>
            </div>
            <ul className="flex flex-col divide-y divide-border">
                {classes.map((c) => (
                    <li key={c.id}>
                        <Link
                            href={`/verwaltung/klassen/${c.id}`}
                            className={`grid min-h-14 grid-cols-2 items-center gap-x-4 gap-y-1 rounded-lg px-3 py-2 hover:bg-muted/60 ${columns} ${FOCUS_RING}`}
                        >
                            <span className="col-span-2 wrap-anywhere @3xl:col-span-1">
                                <span className="font-semibold">{c.name}</span>
                                <span className="text-muted-foreground">
                                    {' '}
                                    · {c.school}
                                </span>
                            </span>
                            {c.status === null ? (
                                <span className="col-span-2 text-sm text-muted-foreground @3xl:col-span-4">
                                    {emptyText(c)}
                                </span>
                            ) : (
                                <>
                                    <span className="tabular-nums @3xl:text-right">
                                        {c.signed}
                                        <span className="@3xl:sr-only">
                                            {' '}
                                            unterschrieben
                                        </span>
                                    </span>
                                    <span className="tabular-nums @3xl:text-right">
                                        {c.missing}
                                        <span className="@3xl:sr-only">
                                            {' '}
                                            offen
                                        </span>
                                    </span>
                                    <TaskProgress
                                        done={c.signed}
                                        total={c.total}
                                        status={c.status}
                                    />
                                    <span>
                                        <TaskStatusBadge
                                            status={c.status}
                                            label={c.status_label ?? ''}
                                        />
                                    </span>
                                </>
                            )}
                            <ChevronRight
                                className="hidden size-4 @3xl:block"
                                aria-hidden
                            />
                        </Link>
                    </li>
                ))}
            </ul>
        </div>
    );
}

/** Dasselbe als Tabelle für den Stil «Klassisch» */
export function SignatureTable({ classes }: { classes: SignatureClass[] }) {
    return (
        <ClassicTable
            title="Unterschriften je Klasse"
            minWidth="min-w-[52rem]"
            columns={[
                { label: 'Schulhaus' },
                { label: 'Klasse', width: 'w-28' },
                { label: 'Unterschrieben', width: 'w-36', numeric: true },
                { label: 'Offen', width: 'w-20', numeric: true },
                { label: 'Fortschritt', width: 'w-48' },
                { label: 'Status', width: 'w-44' },
            ]}
            empty="Noch keine Klassen."
        >
            {classes.map((c) => (
                <TableRow key={c.id}>
                    <TableCell>{c.school}</TableCell>
                    <TableCell>
                        <TextLink href={`/verwaltung/klassen/${c.id}`}>
                            {c.name}
                        </TextLink>
                    </TableCell>
                    {c.status === null ? (
                        <TableCell colSpan={4}>{emptyText(c)}</TableCell>
                    ) : (
                        <>
                            <TableCell numeric>{c.signed}</TableCell>
                            <TableCell numeric>{c.missing}</TableCell>
                            <TableCell>
                                <TaskProgress
                                    done={c.signed}
                                    total={c.total}
                                    status={c.status}
                                />
                            </TableCell>
                            <TableCell>
                                <TaskStatusBadge
                                    status={c.status}
                                    label={c.status_label ?? ''}
                                />
                            </TableCell>
                        </>
                    )}
                </TableRow>
            ))}
        </ClassicTable>
    );
}

export function NotSigningNote() {
    return (
        <Alert variant="info" title="Eltern unterschreiben nicht">
            Sind die Eltern mit dem Zuteilungsentscheid 1 nicht mehr
            einverstanden oder unterschreiben sie nicht, gilt das Verfahren bei
            Uneinigkeit: Die Klassenlehrperson meldet das Kind für ein
            Zweitgespräch, danach folgt der Zuteilungsentscheid 2; ohne Einigung
            entscheidet die Schulpflege. Bis zur Klärung der Rechtslage lässt
            die Klassenlehrperson immer zusätzlich den Papierausdruck
            unterschreiben.
        </Alert>
    );
}
