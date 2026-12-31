import { Head, useForm } from '@inertiajs/react';
import { Alert, AlertDialog, Button, SearchField } from '@eduksx/ui';
import { ButtonRow, useStil } from '@eduksx/ui/experimental';
import { useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';
import {
    AreaNav,
    DuplicateWarning,
    FieldGroup,
    SearchCount,
    SearchResults,
    fieldId,
} from '@/components/import-profile-parts';
import type { ProfileState } from '@/components/import-profile-parts';
import { PageSection } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';
import { SaveButton } from '@/components/save-button';
import { SaveConflict, showSaveConflict } from '@/components/save-conflict';
import { StickyActions } from '@/components/sticky-actions';
import { useLeaveGuard } from '@/hooks/use-leave-guard';
import AdminLayout from '@/layouts/admin-layout';
import { afterSave } from '@/lib/after-save';
import {
    changedKeys,
    duplicateColumns,
    groupId,
    placedFields,
    searchFields,
} from '@/lib/import-profile';
import type { Columns, PlacedField, ProfileArea } from '@/lib/import-profile';

const RESTRICTED =
    'In der Registry sieht nur das Sekretariat diese Angaben, in der Liste der Schulgemeinde auch die Administration. Hier stehen nur die Namen der Spalten.';

const areaId = (key: string) => `bereich-${key}`;

/** Nach dem Umschalten der Ansicht: erst zeichnen lassen, dann hinspringen */
const afterRender = (run: () => void) =>
    requestAnimationFrame(() => requestAnimationFrame(run));

/**
 * Schulgemeinde › Importprofil (#44, #158, #998, AD115, Auflage 97): Spaltennamen der Liste je Feld, keine Werte. Sieben
 * Bereiche mit Untergruppen; in «Klassisch» stehen sie als Abschnitte untereinander.
 */
export default function SchoolImportProfile({
    municipality,
    areas,
}: {
    municipality: { id: string; name: string; lock_version: number };
    areas: ProfileArea[];
}) {
    const base = `/verwaltung/schulen/${municipality.id}`;
    const classic = useStil() === 'klassisch';
    const fields = placedFields(areas);
    const stored: Columns = Object.fromEntries(
        fields.map((field) => [field.key, field.column]),
    );
    const form = useForm({
        columns: stored,
        lock_version: municipality.lock_version,
    });
    const { columns } = form.data;
    const errors = form.errors as Record<string, string | undefined>;

    const [current, setCurrent] = useState(areas[0]?.key ?? '');
    // die erste Untergruppe jedes Bereichs steht offen
    const [open, setOpen] = useState<Set<string>>(
        () =>
            new Set(
                areas.map((area) =>
                    groupId(area.key, area.groups[0]?.label ?? ''),
                ),
            ),
    );
    // Treffer bleiben beim Bearbeiten stehen, bis die Suche ändert
    const [search, setSearch] = useState<{
        query: string;
        found: string[];
    }>({ query: '', found: [] });
    const [discarding, setDiscarding] = useState(false);
    const heading = useRef<HTMLHeadingElement>(null);

    const changed = changedKeys(fields, columns);
    const duplicates = duplicateColumns(fields, columns);
    const query = search.query.trim();
    const searching = query !== '';
    const found = fields.filter((field) => search.found.includes(field.key));
    const area = areas.find((entry) => entry.key === current);
    const leaveDialog = useLeaveGuard(
        changed.length > 0,
        'Die Änderungen am Importprofil sind noch nicht gespeichert.',
    );
    const state: ProfileState = {
        columns,
        changed: new Set(changed),
        duplicated: new Set(
            duplicates.flatMap((entry) =>
                entry.fields.map((field) => field.key),
            ),
        ),
        errors,
        onChange: (key, column) =>
            form.setData('columns', { ...columns, [key]: column }),
    };

    const toggle = (id: string, show: boolean) =>
        setOpen((before) => {
            if (before.has(id) === show) {
                return before;
            }
            const next = new Set(before);
            if (show) {
                next.add(id);
            } else {
                next.delete(id);
            }

            return next;
        });
    const find = (query: string) =>
        setSearch({
            query,
            found: searchFields(fields, columns, query).map(({ key }) => key),
        });
    const select = (key: string) => {
        find('');
        setCurrent(key);
        afterRender(() => {
            const target = classic
                ? document.getElementById(areaId(key))
                : heading.current;
            target?.focus({ preventScroll: !classic });
            target?.scrollIntoView({ block: classic ? 'start' : 'nearest' });
        });
    };
    const openField = (field: PlacedField) => {
        find('');
        setCurrent(field.area);
        toggle(groupId(field.area, field.group), true);
        afterRender(() => {
            const input = document.getElementById(fieldId(field.key));
            input?.scrollIntoView({ block: 'center' });
            input?.focus({ preventScroll: true });
        });
    };

    const groups = (entry: ProfileArea) =>
        entry.groups.map((group) => {
            const id = groupId(entry.key, group.label);

            return (
                <FieldGroup
                    key={id}
                    area={entry.label}
                    title={group.label}
                    fields={group.fields}
                    state={state}
                    open={open.has(id)}
                    onToggle={(show) => toggle(id, show)}
                />
            );
        });
    const searchField = (
        <SearchField
            aria-label="Feld suchen"
            placeholder="Feld suchen"
            value={search.query}
            onValueChange={find}
            // sonst speichert die Eingabetaste das Formular
            onKeyDown={(event: KeyboardEvent) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                }
            }}
        />
    );
    const count = <SearchCount query={query} count={found.length} />;
    const results = <SearchResults found={found} state={state} />;

    return (
        <AdminLayout>
            <Head title={`Importprofil – ${municipality.name}`} />
            <PictureHero
                page="import_profile"
                eyebrow={municipality.name}
                title="Importprofil"
                back={{ href: base, label: 'Zurück zur Schulgemeinde' }}
            />
            <div>
                <Alert variant="info">
                    <p>
                        Die Registry merkt sich bestätigte Zuordnungen beim
                        Import. Hier können Sie diese bei Bedarf ändern.
                        «Automatisch erkannt» heisst: Diesen Spaltennamen kennt
                        die Registry auch ohne Importprofil.
                    </p>
                    <p className="font-semibold">
                        Bitte nur Spaltennamen eingeben, keine Personendaten.
                    </p>
                </Alert>
                <DuplicateWarning duplicates={duplicates} onOpen={openField} />
            </div>
            <SaveConflict message={errors.lock_version} />
            <form
                className="flex flex-col gap-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (changed.length === 0) {
                        return;
                    }
                    form.put(`${base}/import-profil`, {
                        preserveScroll: true,
                        onSuccess: afterSave(
                            form,
                            (props) =>
                                (props.municipality as { lock_version: number })
                                    .lock_version,
                        ),
                        onError: (rejected) => {
                            const failed = fields.find(
                                (field) => `columns.${field.key}` in rejected,
                            );
                            if (failed) {
                                openField(failed);
                            } else {
                                showSaveConflict();
                            }
                        },
                    });
                }}
            >
                {classic ? (
                    <>
                        <div className="flex flex-col gap-4">
                            <div className="w-full sm:max-w-sm">
                                {searchField}
                            </div>
                            <AreaNav
                                areas={areas}
                                state={state}
                                onSelect={select}
                                row
                            />
                        </div>
                        {count}
                        {searching
                            ? results
                            : areas.map((entry, index) => (
                                  <PageSection
                                      key={entry.key}
                                      number={index + 1}
                                      title={
                                          <span
                                              id={areaId(entry.key)}
                                              tabIndex={-1}
                                              className="scroll-mt-24 outline-none"
                                          >
                                              {entry.label}
                                          </span>
                                      }
                                      description={
                                          entry.restricted
                                              ? RESTRICTED
                                              : undefined
                                      }
                                      panel={false}
                                  >
                                      {groups(entry)}
                                  </PageSection>
                              ))}
                    </>
                ) : (
                    <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,17rem)_minmax(0,1fr)]">
                        <section
                            aria-labelledby="bereiche-titel"
                            className="flex min-w-0 flex-col gap-4 rounded-xl border border-border bg-card p-4 text-card-foreground shadow-card"
                        >
                            <h2
                                id="bereiche-titel"
                                className="text-xl font-semibold tracking-tight"
                            >
                                Bereiche
                            </h2>
                            <AreaNav
                                areas={areas}
                                current={searching ? undefined : current}
                                state={state}
                                onSelect={select}
                            />
                        </section>
                        <section
                            aria-labelledby="bereich-titel"
                            className="flex min-w-0 flex-col gap-4 rounded-xl border border-border bg-card p-4 text-card-foreground shadow-card sm:p-5"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <h2
                                    id="bereich-titel"
                                    ref={heading}
                                    tabIndex={-1}
                                    className="min-w-0 scroll-mt-24 text-xl font-semibold tracking-tight outline-none"
                                >
                                    {searching ? 'Suchergebnisse' : area?.label}
                                </h2>
                                <div className="w-full sm:w-72">
                                    {searchField}
                                </div>
                            </div>
                            {!searching && area?.restricted ? (
                                <p className="text-sm text-muted-foreground">
                                    {RESTRICTED}
                                </p>
                            ) : null}
                            {count}
                            {searching ? results : area ? groups(area) : null}
                        </section>
                    </div>
                )}
                <StickyActions className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-card p-4 text-card-foreground shadow-card">
                    <p role="status" className="text-sm">
                        {changed.length === 0
                            ? 'Alles gespeichert'
                            : changed.length === 1
                              ? '1 Änderung nicht gespeichert'
                              : `${changed.length} Änderungen nicht gespeichert`}
                    </p>
                    <ButtonRow className="sm:w-fit">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={changed.length === 0 || form.processing}
                            onClick={() => setDiscarding(true)}
                        >
                            Verwerfen
                        </Button>
                        <SaveButton
                            changed={changed.length > 0}
                            loading={form.processing}
                        >
                            Importprofil speichern
                        </SaveButton>
                    </ButtonRow>
                </StickyActions>
            </form>
            <AlertDialog
                open={discarding}
                onOpenChange={setDiscarding}
                title="Änderungen verwerfen?"
                description="Es gilt wieder das zuletzt gespeicherte Importprofil."
                confirmLabel="Verwerfen"
                cancelLabel="Weiter bearbeiten"
                tone="destructive"
                onConfirm={() => {
                    setDiscarding(false);
                    form.clearErrors();
                    form.setData({
                        columns: stored,
                        lock_version: municipality.lock_version,
                    });
                }}
            />
            {leaveDialog}
        </AdminLayout>
    );
}
