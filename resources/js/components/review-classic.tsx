import { Link } from '@inertiajs/react';
import { Alert, Button, TableCell, TableRow } from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import type { ReactNode } from 'react';
import { AssignStudentsButton } from '@/components/assign-students-button';
import { ClassicActions } from '@/components/classic-actions';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { ReviewStatusBadge } from '@/components/review-status';
import {
    LEGACY_CHANGES,
    confirmBlocked,
    issuesOfClass,
    plural,
    reviewedText,
} from '@/lib/class-review';
import type { ReviewActions, ReviewMunicipality } from '@/types/class-review';

/**
 * Schulgemeinde im Stil «Klassisch» (#690): wie bisher ein Abschnitt mit Angaben und Tabellen untereinander. Klassen,
 * fehlende Lehrpersonen und Adressen stehen in einer Tabelle, die Korrektur in der Spalte «Aktionen».
 */
export function ReviewClassic({
    m,
    withNames,
    actions,
}: {
    m: ReviewMunicipality;
    withNames: boolean;
    actions: ReviewActions;
}) {
    const { onAddress, onAssign, onDomain, onStudents } = actions;
    const reviewed = reviewedText(m);
    const blocked = confirmBlocked(m);
    const fact = (label: string, value: ReactNode) => (
        <>
            <dt className="font-medium">{label}</dt>
            <dd>{value}</dd>
        </>
    );

    return (
        <section
            aria-labelledby={`municipality-${m.id}`}
            className="flex flex-col gap-4 rounded-lg border border-border bg-card p-4"
        >
            <div className="flex flex-wrap items-center gap-3">
                <h3
                    id={`municipality-${m.id}`}
                    className="text-lg font-semibold"
                >
                    {m.name}
                </h3>
                <ReviewStatusBadge status={m.status} />
            </div>
            <dl className="grid grid-cols-1 gap-x-6 gap-y-1 text-sm sm:grid-cols-[max-content_1fr]">
                {fact('Klassen', m.classes_count)}
                {fact('Klassenlehrpersonen', m.teachers_count)}
                {reviewed ? fact('Letzte Bestätigung', reviewed) : null}
            </dl>
            {m.review.stale ? (
                <Alert
                    variant="warning"
                    title="Seit der letzten Bestätigung geändert"
                >
                    {m.changes.length > 0 ? (
                        <ul className="list-disc pl-5">
                            {m.changes.map((change, index) => (
                                <li key={`${index}-${change}`}>{change}</li>
                            ))}
                        </ul>
                    ) : null}
                    {m.changes_complete ? null : <p>{LEGACY_CHANGES}</p>}
                </Alert>
            ) : null}
            {m.unassigned_count > 0 ? (
                <Alert variant="destructive">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        {plural(
                            m.unassigned_count,
                            'Kind ist noch ohne Klasse.',
                            'Kinder sind noch ohne Klasse.',
                        )}
                        {onStudents ? (
                            <AssignStudentsButton
                                municipality={m}
                                onStudents={onStudents}
                            />
                        ) : null}
                    </div>
                </Alert>
            ) : null}
            <ClassicTable
                title={`Klassen und Klassenlehrpersonen, ${m.name}`}
                empty="Keine."
                columns={[
                    { label: 'Klasse', width: 'w-20' },
                    { label: 'Schulhaus', width: 'w-44' },
                    { label: 'Lehrperson', width: 'w-44' },
                    { label: 'E-Mail-Adresse' },
                    { label: 'Hinweis', width: 'w-44' },
                    { label: 'Aktionen', width: ACTIONS_WIDTH[1] },
                ]}
            >
                {m.classes.flatMap((klass) => {
                    const rows =
                        klass.teachers.length > 0 ? klass.teachers : [null];

                    return rows.map((teacher) => {
                        const hints = [
                            klass.teachers_count === 0
                                ? 'Lehrperson fehlt'
                                : null,
                            ...(teacher
                                ? m.address_issues
                                      .filter((i) => i.id === teacher.id)
                                      .map((i) => i.issue)
                                : withNames
                                  ? []
                                  : issuesOfClass(m, klass)),
                            klass.changed ? 'Geändert' : null,
                        ].filter((hint) => hint !== null);

                        return (
                            <TableRow key={`${klass.id}-${teacher?.id ?? ''}`}>
                                <TableCell>
                                    <Link
                                        href={`/verwaltung/klassen/${klass.id}`}
                                        className="font-medium underline underline-offset-4"
                                    >
                                        <span className="sr-only">Klasse </span>
                                        {klass.name}
                                    </Link>
                                </TableCell>
                                <TableCell>{klass.school}</TableCell>
                                <TableCell>
                                    {teacher?.name ??
                                        (klass.teachers_count === 0
                                            ? '–'
                                            : plural(
                                                  klass.teachers_count,
                                                  'Lehrperson',
                                                  'Lehrpersonen',
                                              ))}
                                </TableCell>
                                <TableCell>{teacher?.email ?? '–'}</TableCell>
                                <TableCell>
                                    {hints.length > 0 ? hints.join(', ') : '–'}
                                </TableCell>
                                <TableCell>
                                    <ClassicActions
                                        id={`${klass.id}-${teacher?.id ?? ''}`}
                                        name={
                                            teacher
                                                ? `${teacher.name}, Klasse ${klass.name}`
                                                : `Klasse ${klass.name}`
                                        }
                                        columns={1}
                                        items={
                                            teacher && onAddress
                                                ? [
                                                      {
                                                          label: 'Adresse ändern …',
                                                          blocked: null,
                                                          run: () =>
                                                              onAddress(
                                                                  klass,
                                                                  teacher,
                                                              ),
                                                      },
                                                  ]
                                                : klass.teachers_count === 0 &&
                                                    onAssign
                                                  ? [
                                                        {
                                                            label: 'Lehrperson …',
                                                            blocked: null,
                                                            run: () =>
                                                                onAssign(klass),
                                                        },
                                                    ]
                                                  : []
                                        }
                                    />
                                </TableCell>
                            </TableRow>
                        );
                    });
                })}
            </ClassicTable>
            {withNames ? (
                <ClassicTable
                    title={`Nicht freigegebene Domains, ${m.name}`}
                    empty="Keine."
                    columns={[
                        { label: 'Domain' },
                        { label: 'Lehrpersonen', width: 'w-44' },
                        { label: 'Aktionen', width: ACTIONS_WIDTH[1] },
                    ]}
                >
                    {m.domains.map(({ domain, teachers, blocked: reason }) => (
                        <TableRow key={domain}>
                            <TableCell>{domain}</TableCell>
                            <TableCell>{teachers}</TableCell>
                            <TableCell>
                                <ClassicActions
                                    id={`${m.id}-${domain}`}
                                    name={`${domain}, ${m.name}`}
                                    columns={1}
                                    items={
                                        onDomain
                                            ? [
                                                  {
                                                      label: 'Domain prüfen …',
                                                      blocked: reason,
                                                      run: () =>
                                                          onDomain(domain, m),
                                                  },
                                              ]
                                            : []
                                    }
                                />
                            </TableCell>
                        </TableRow>
                    ))}
                </ClassicTable>
            ) : null}
            <ClassicTable
                title={`Mögliche Doppelte, ${m.name}`}
                empty="Keine."
                columns={[{ label: 'Betrifft' }, { label: 'Hinweis' }]}
            >
                {m.duplicates.map((d) => (
                    <TableRow key={d.key}>
                        <TableCell>{d.subject}</TableCell>
                        <TableCell>{d.hint}</TableCell>
                    </TableRow>
                ))}
            </ClassicTable>
            <ClassicTable
                title={`E-Mail-Adressen der Eltern, ${m.name}`}
                note="Mitteilungen an beide Elternteile"
                empty={
                    m.parent_address_count === 0
                        ? 'Keine.'
                        : `Anzahl Kinder mit fehlender, ungültiger oder gleicher Adresse: ${m.parent_address_count} (Namen nur mit Recht «Erweiterte Personalien lesen»).`
                }
                columns={[
                    { label: 'Kind' },
                    { label: 'Klasse', width: 'w-44' },
                    { label: 'Hinweis' },
                ]}
            >
                {m.parent_address_issues.map((p) => (
                    <TableRow key={p.id}>
                        <TableCell>
                            <Link
                                href={`/verwaltung/kinder/${p.id}`}
                                className="underline underline-offset-4"
                            >
                                {p.name}
                            </Link>
                        </TableCell>
                        <TableCell>{p.class}</TableCell>
                        <TableCell>{p.issues.join('; ')}</TableCell>
                    </TableRow>
                ))}
            </ClassicTable>
            {actions.canReview ? (
                <div className="flex flex-col gap-2">
                    <ButtonRow className="max-sm:flex-col sm:w-fit">
                        {m.status === 'checked' ? null : (
                            <Button
                                disabled={blocked !== null}
                                aria-describedby={
                                    blocked ? `grund-${m.id}` : undefined
                                }
                                onClick={() => actions.onConfirm(m)}
                            >
                                {reviewed === null
                                    ? 'Als geprüft bestätigen'
                                    : 'Erneut als geprüft bestätigen'}
                                <span className="sr-only">, {m.name}</span>
                            </Button>
                        )}
                        {reviewed !== null ? (
                            <Button
                                variant="outline"
                                onClick={() => actions.onWithdraw(m)}
                            >
                                Bestätigung zurücknehmen
                                <span className="sr-only">, {m.name}</span>
                            </Button>
                        ) : null}
                    </ButtonRow>
                    {blocked ? (
                        <p
                            id={`grund-${m.id}`}
                            className="text-sm text-muted-foreground"
                        >
                            {blocked}
                        </p>
                    ) : null}
                </div>
            ) : null}
        </section>
    );
}
