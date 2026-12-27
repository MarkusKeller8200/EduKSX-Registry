import { useForm } from '@inertiajs/react';
import { Alert, Checkbox, SearchField, Skeleton } from '@eduksx/ui';
import { useState } from 'react';
import { EditSheet, SheetError } from '@/components/edit-sheet';
import { useLoaded } from '@/hooks/use-loaded';
import type { AccessClass } from '@/types/class-access';
import { formatDate } from '@/types/shared';

type Candidate = {
    id: string;
    name: string;
    /** nur bei gleichem Namen und mit dem Recht für Personalien */
    born_on: string | null;
    same_name: boolean;
};

/** Bereits erfasste Kinder ohne Klasse zuweisen (#634), nur aus derselben Schulgemeinde und Einschulung. */
export function AssignStudentsSheet({
    klass,
    municipality,
    activeLink,
    open,
    onClose,
}: {
    klass: AccessClass;
    municipality: string;
    /** Eine Lehrperson hat schon Zugang und sieht die Kinder sofort; null = nicht bekannt */
    activeLink: boolean | null;
    open: boolean;
    onClose: () => void;
}) {
    const data = useLoaded<{ students: Candidate[] }>(
        `/verwaltung/klassen/${klass.id}/kinder-ohne-klasse`,
    );
    const [search, setSearch] = useState('');
    const form = useForm<{ student_ids: string[] }>({ student_ids: [] });
    const chosen = form.data.student_ids;
    const students = data?.students ?? [];
    const query = search.trim().toLocaleLowerCase('de');
    const shown = students.filter((s) =>
        s.name.toLocaleLowerCase('de').includes(query),
    );
    const all = shown.length > 0 && shown.every((s) => chosen.includes(s.id));

    return (
        <EditSheet
            open={open}
            onClose={onClose}
            title={`Kinder der Klasse ${klass.name} zuweisen`}
            description={`Bereits erfasste Kinder ohne Klasse, ${municipality}`}
            changed={chosen.length > 0}
            loading={form.processing}
            onSave={() =>
                form.post(`/verwaltung/klassen/${klass.id}/kinder`, {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
        >
            <SheetError errors={form.errors} fields={[]} />
            {data === undefined ? (
                <div role="status" className="flex flex-col gap-3">
                    <span className="sr-only">Kinder werden geladen</span>
                    <Skeleton className="h-10" />
                    <Skeleton className="h-10" />
                    <Skeleton className="h-10" />
                </div>
            ) : data === null ? (
                <Alert variant="destructive">
                    Die Kinder konnten nicht geladen werden. Bitte die Seite neu
                    laden.
                </Alert>
            ) : students.length === 0 ? (
                <p>
                    In dieser Schulgemeinde haben alle erfassten Kinder eine
                    Klasse. Neue Kinder kommen mit einer Klassenliste dazu.
                </p>
            ) : (
                <>
                    {activeLink !== false ? (
                        <Alert variant="info">
                            {activeLink
                                ? 'Die Klassenlehrperson hat schon einen gültigen Link und sieht die zugewiesenen Kinder sofort.'
                                : 'Hat die Klassenlehrperson schon einen gültigen Link, sieht sie die zugewiesenen Kinder sofort.'}
                        </Alert>
                    ) : null}
                    <SearchField
                        aria-label="Kind suchen"
                        placeholder="Kind suchen"
                        value={search}
                        onValueChange={setSearch}
                    />
                    <p role="status" className="text-sm text-muted-foreground">
                        {chosen.length} von {students.length} gewählt
                    </p>
                    {shown.length === 0 ? (
                        <p>Kein Kind gefunden.</p>
                    ) : (
                        <fieldset className="flex flex-col gap-3">
                            <legend className="sr-only">
                                Kinder ohne Klasse
                            </legend>
                            <Checkbox
                                label={
                                    query === ''
                                        ? 'Alle wählen'
                                        : 'Alle gefundenen wählen'
                                }
                                checked={all}
                                onChange={() =>
                                    form.setData(
                                        'student_ids',
                                        all
                                            ? chosen.filter(
                                                  (id) =>
                                                      !shown.some(
                                                          (s) => s.id === id,
                                                      ),
                                              )
                                            : [
                                                  ...new Set([
                                                      ...chosen,
                                                      ...shown.map((s) => s.id),
                                                  ]),
                                              ],
                                    )
                                }
                            />
                            <div className="flex flex-col gap-3 border-t border-border pt-3">
                                {shown.map((s) => (
                                    <Checkbox
                                        key={s.id}
                                        label={s.name}
                                        hint={
                                            s.born_on
                                                ? `Geboren am ${formatDate(s.born_on)}`
                                                : s.same_name
                                                  ? 'Mehrere Kinder mit diesem Namen'
                                                  : undefined
                                        }
                                        checked={chosen.includes(s.id)}
                                        onChange={(e) =>
                                            form.setData(
                                                'student_ids',
                                                e.target.checked
                                                    ? [...chosen, s.id]
                                                    : chosen.filter(
                                                          (id) => id !== s.id,
                                                      ),
                                            )
                                        }
                                    />
                                ))}
                            </div>
                        </fieldset>
                    )}
                </>
            )}
        </EditSheet>
    );
}
