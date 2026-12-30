import { formatDate } from '@/types/shared';
import { useForm } from '@inertiajs/react';
import {
    Alert,
    Avatar,
    Badge,
    Button,
    Checkbox,
    Dialog,
    Field,
    Input,
    NativeSelect,
    cn,
} from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import { TriangleAlert } from '@eduksx/ui/lucide';
import { useEffect, useRef, useState } from 'react';
import { EditSheet, SheetError } from '@/components/edit-sheet';
import { sizeLabel } from '@/components/house-rule-parts';
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';
import { type HouseColor, houseMark } from '@/lib/house-colors';
import {
    type DataSource,
    type House,
    type HouseHead,
    type SekClass,
    seatsText,
} from '@/lib/house-seats';

export type HeadCandidate = { id: string; name: string; self: boolean };

/** Herkunft der Angaben (#710) */
export function SourceBadge({ source }: { source: DataSource }) {
    return (
        <Badge variant="outline">
            <span className="sr-only">Datenherkunft: </span>
            {source === 'connect' ? 'Connect' : 'Manuell'}
        </Badge>
    );
}

/** Auslastung als Balken in der Standortfarbe und als Text; überbelegt zusätzlich mit Symbol. */
export function SeatsBar({
    assigned,
    seats,
    color,
}: {
    assigned: number | null;
    seats: number | null;
    color: HouseColor;
}) {
    if (assigned === null) {
        return (
            <span className="text-sm text-muted-foreground">
                Nur im eigenen Schulhaus
            </span>
        );
    }
    if (seats === null) {
        return (
            <span className="text-sm text-muted-foreground">
                Kapazität fehlt
            </span>
        );
    }
    const over = assigned > seats;

    return (
        <span className="flex min-w-28 flex-col gap-1">
            <span
                aria-hidden
                className="block h-2.5 overflow-hidden rounded-full bg-muted"
            >
                <span
                    className="block h-full rounded-full"
                    style={{
                        width: `${Math.min(100, (assigned / seats) * 100)}%`,
                        backgroundColor: over
                            ? 'var(--destructive)'
                            : houseMark(color),
                    }}
                />
            </span>
            <span
                className={cn(
                    'inline-flex items-center gap-1.5 text-sm',
                    over && 'font-semibold text-destructive-foreground',
                )}
            >
                {over ? (
                    <TriangleAlert className="size-4 shrink-0" aria-hidden />
                ) : null}
                {seatsText(assigned, seats)}
            </span>
        </span>
    );
}

/** Name mit Hinweis, wenn die Rolle fehlt oder hier nicht prüfbar ist (#439 R10) */
export const headName = (head: HouseHead): string =>
    !head.active
        ? `${head.name} (keine Rolle Schulleitung mehr)`
        : head.ident
          ? `${head.name} (Rolle in EduKSX-Ident nicht prüfbar)`
          : head.name;

/**
 * Schulleitung eines Schulhauses wählen (#221): Konten mit der Rolle Schulleitung, Mehrfachauswahl. In «Campus» neben den
 * Klassen, in «Klassisch» als Dialog.
 */
export function useHeadsForm(
    house: House,
    onSaved?: () => void,
    onDirty?: (dirty: boolean) => void,
) {
    const active = house.heads.filter((h) => h.active).map((h) => h.id);
    const form = useForm({ user_ids: active });
    // Gesperrte Konten sind nicht mehr wählbar; das Speichern entfernt sie, auch ohne andere Änderung
    const changed = hasChanges(
        [...form.data.user_ids].sort(),
        house.heads.map((h) => h.id).sort(),
    );
    const dirty = hasChanges(
        [...form.data.user_ids].sort(),
        [...active].sort(),
    );
    useEffect(() => {
        onDirty?.(dirty);

        return () => onDirty?.(false);
    }, [dirty, onDirty]);

    return {
        changed,
        processing: form.processing,
        selected: form.data.user_ids,
        error: (form.errors as Record<string, string | undefined>).user_ids,
        toggle: (id: string, on: boolean) =>
            form.setData(
                'user_ids',
                on
                    ? [...form.data.user_ids, id]
                    : form.data.user_ids.filter((x) => x !== id),
            ),
        save: () =>
            form.put(`/verwaltung/sek-schulhaeuser/${house.id}/schulleitung`, {
                preserveScroll: true,
                onSuccess: onSaved,
            }),
    };
}

/** «zugeordnet seit …» bzw. warum die eigene Person nicht wählbar ist (#439 R9, Auflage 1552) */
const headNote = (c: HeadCandidate, house: House): string | undefined => {
    const head = house.heads.find((h) => h.id === c.id);
    if (head) {
        return head.since
            ? `Zugeordnet seit ${formatDate(head.since)}`
            : undefined;
    }

    return c.self
        ? 'Sich selbst können Sie nicht zuordnen. Das macht eine andere Person der Verwaltung.'
        : undefined;
};

export function HeadsFields({
    house,
    candidates,
    form,
}: {
    house: House;
    candidates: HeadCandidate[];
    form: ReturnType<typeof useHeadsForm>;
}) {
    const inactive = house.heads.filter((h) => !h.active);

    return (
        <div className="flex flex-col gap-4">
            {form.error ? (
                <Alert variant="destructive" announce>
                    {form.error}
                </Alert>
            ) : null}
            <p className="text-sm">
                Anfragen für Zweitgespräche von Kindern dieses Schulhauses gehen
                an die ausgewählten Personen. Für eine Stellvertretung wählen
                Sie die Person zusätzlich und entfernen sie danach wieder.
            </p>
            {candidates.length > 0 ? (
                <fieldset className="flex flex-col gap-2">
                    <legend className="sr-only">Schulleitung wählen</legend>
                    {candidates.map((c) => (
                        <div
                            key={c.id}
                            className="flex min-h-14 items-center gap-3 rounded-lg border border-border px-3 has-checked:border-foreground has-checked:bg-muted/60"
                        >
                            <Checkbox
                                label={c.name}
                                hint={headNote(c, house)}
                                disabled={
                                    c.self &&
                                    !house.heads.some((h) => h.id === c.id)
                                }
                                checked={form.selected.includes(c.id)}
                                onChange={(e) =>
                                    form.toggle(c.id, e.target.checked)
                                }
                            />
                            <span aria-hidden className="ml-auto">
                                <Avatar name={c.name} />
                            </span>
                        </div>
                    ))}
                </fieldset>
            ) : null}
            {inactive.length > 0 ? (
                <Alert variant="warning">
                    {`${inactive.map((h) => h.name).join(', ')}: keine Rolle Schulleitung mehr. Beim Speichern entfällt die Zuweisung.`}
                </Alert>
            ) : null}
            <Alert variant="info">
                {candidates.length === 0
                    ? 'Es gibt noch kein Konto mit der Rolle Schulleitung. Konten und Rollen vergibt die Administration.'
                    : 'Zur Auswahl stehen aktive Konten mit der Rolle Schulleitung.'}
            </Alert>
        </div>
    );
}

export function HeadsDialog({
    house,
    candidates,
    onClose,
}: {
    house: House;
    candidates: HeadCandidate[];
    onClose: () => void;
}) {
    const form = useHeadsForm(house, onClose);

    return (
        <Dialog
            open
            onOpenChange={(open) => (open ? null : onClose())}
            title={`Schulleitung: ${house.name}`}
            footer={
                <ButtonRow className="sm:w-fit">
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <SaveButton
                        changed={form.changed}
                        loading={form.processing}
                        onClick={form.save}
                    />
                </ButtonRow>
            }
        >
            <HeadsFields house={house} candidates={candidates} form={form} />
        </Dialog>
    );
}

/** Dialog Schulhaus anlegen bzw. umbenennen. */
export function HouseDialog({
    house,
    unplacedHeads = [],
    onClose,
}: {
    house: House | null;
    /** Schulleitungen ohne Schulhaus, wenn mit dem neuen Schulhaus die Beschränkung beginnt (#439 R7) */
    unplacedHeads?: string[];
    onClose: () => void;
}) {
    const form = useForm({
        name: house?.name ?? '',
        lock_version: house?.lock_version ?? 0,
    });
    const options = { preserveScroll: true, onSuccess: onClose };

    return (
        <Dialog
            open
            onOpenChange={(open) => (open ? null : onClose())}
            title={
                house
                    ? `Schulhaus umbenennen: ${house.name}`
                    : 'Schulhaus hinzufügen'
            }
            footer={
                <ButtonRow className="sm:w-fit">
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <SaveButton
                        changed={form.isDirty}
                        loading={form.processing}
                        onClick={() =>
                            house
                                ? form.put(
                                      `/verwaltung/sek-schulhaeuser/${house.id}`,
                                      options,
                                  )
                                : form.post(
                                      '/verwaltung/sek-schulhaeuser',
                                      options,
                                  )
                        }
                    />
                </ButtonRow>
            }
        >
            <div className="flex flex-col gap-4">
                {form.errors.lock_version ? (
                    <Alert variant="destructive" announce>
                        {form.errors.lock_version}
                    </Alert>
                ) : null}
                {unplacedHeads.length > 0 ? (
                    <Alert variant="warning" title="Schulleitung zuordnen">
                        {`Ab zwei Schulhäusern braucht jede Schulleitung ein Schulhaus. Noch ohne: ${unplacedHeads.join(', ')}.`}
                    </Alert>
                ) : null}
                <Field
                    label="Name des Schulhauses"
                    hint={`Gilt für alle Einschulungen. Höchstens 120 Zeichen.${house ? '' : ' Die Farbe wird automatisch gewählt und lässt sich danach ändern.'}`}
                    error={form.errors.name}
                    required
                >
                    <Input
                        maxLength={120}
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                    />
                </Field>
            </div>
        </Dialog>
    );
}

const CLASS_FIELDS = ['name', 'division', 'teacher_name', 'capacity'] as const;

/** Klasse anlegen bzw. ändern: Bezeichnung, Abteilung, Klassenlehrperson und Kapazität (Hinweis Auflage 526). */
export function ClassSheet({
    open,
    roundId,
    house,
    sekClass,
    divisions,
    sizes,
    hint,
    onClose,
}: {
    open: boolean;
    roundId: string;
    house: House;
    sekClass: SekClass | null;
    divisions: string[];
    /** geplante Klassengrösse je Abteilung bzw. «mixed» (#709) */
    sizes: Record<string, number>;
    hint: string;
    onClose: () => void;
}) {
    const form = useForm({
        house_id: house.id,
        name: sekClass?.name ?? '',
        division: sekClass?.division ?? '',
        teacher_name: sekClass?.teacher_name ?? '',
        capacity: sekClass?.capacity?.toString() ?? '',
        lock_version: sekClass?.lock_version ?? 0,
    });
    const key = form.data.division === '' ? 'mixed' : form.data.division;
    const planned = sizes[key];
    const nameRef = useRef<HTMLInputElement>(null);
    const [added, setAdded] = useState<string[]>([]);
    /** nächste Klasse: Abteilung und Kapazität bleiben, Bezeichnung und Lehrperson sind leer (#724) */
    const next = () => {
        setAdded((names) => [...names, form.data.name.trim()]);
        const values = { ...form.data, name: '', teacher_name: '' };
        form.setDefaults(values);
        form.setData(values);
        form.clearErrors();
        nameRef.current?.focus();
    };
    const save = (more = false) => {
        form.transform((data) => ({
            ...data,
            division: data.division || null,
            teacher_name: data.teacher_name || null,
            capacity: data.capacity || null,
        }));
        const options = {
            preserveScroll: true,
            onSuccess: more ? next : onClose,
        };
        if (sekClass) {
            form.put(`/verwaltung/sek-klassen/${sekClass.id}`, options);
        } else {
            form.post(
                `/verwaltung/einschulungen/${roundId}/sek-klassen`,
                options,
            );
        }
    };

    return (
        <EditSheet
            open={open}
            onClose={onClose}
            title={
                sekClass
                    ? `Klasse ${sekClass.name} bearbeiten`
                    : 'Klasse hinzufügen'
            }
            description={house.name}
            changed={form.isDirty}
            loading={form.processing}
            onSave={() => save()}
            onSaveMore={sekClass ? undefined : () => save(true)}
        >
            <SheetError errors={form.errors} fields={CLASS_FIELDS} />
            <p role="status" className="text-sm empty:hidden">
                {added.length > 0 ? `Angelegt: ${added.join(', ')}` : ''}
            </p>
            <Field
                label="Bezeichnung"
                hint={`${hint} Höchstens 40 Zeichen.`}
                error={form.errors.name}
                required
            >
                <Input
                    ref={nameRef}
                    maxLength={40}
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                />
            </Field>
            <Field
                label="Abteilung der Klasse (optional)"
                hint="Nur, wenn die Schule nach Abteilungen getrennte Klassen führt. Passt die Abteilung eines Kindes nicht, erscheint beim Einteilen eine Warnung."
                error={form.errors.division}
            >
                <NativeSelect
                    value={form.data.division}
                    onChange={(e) => form.setData('division', e.target.value)}
                >
                    <option value="">Gemischt (keine Abteilung)</option>
                    {divisions.map((d) => (
                        <option key={d} value={d}>
                            {`Abteilung ${d}`}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            <Field
                label="Kapazität (optional)"
                hint={
                    planned === undefined
                        ? `Höchstzahl der Kinder, 1 bis 40. Für ${sizeLabel(key)} ist noch keine Klassengrösse geplant.`
                        : `Höchstzahl der Kinder, 1 bis 40. Leer gilt die geplante Klassengrösse für ${sizeLabel(key)}: ${planned}.`
                }
                error={form.errors.capacity}
            >
                <Input
                    type="number"
                    inputMode="numeric"
                    min={1}
                    max={40}
                    value={form.data.capacity}
                    onChange={(e) => form.setData('capacity', e.target.value)}
                />
            </Field>
            <Field
                label="Klassenlehrperson (optional)"
                hint="Vorname und Nachname. Damit zeigt die Klasseneinteilung, ob der Wunsch «Bei Lehrperson» erfüllt ist. Der Name steht auch im Brief an die Eltern."
                error={form.errors.teacher_name}
            >
                <Input
                    maxLength={100}
                    autoComplete="off"
                    value={form.data.teacher_name}
                    onChange={(e) =>
                        form.setData('teacher_name', e.target.value)
                    }
                />
            </Field>
        </EditSheet>
    );
}
