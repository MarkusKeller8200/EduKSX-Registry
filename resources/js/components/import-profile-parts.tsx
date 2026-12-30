import { Alert, Badge, Button, Input, NativeSelect, cn } from '@eduksx/ui';
import { TextButton } from '@eduksx/ui/experimental';
import {
    ArrowLeft,
    ChevronDown,
    CircleCheck,
    Lock,
    PencilLine,
    TriangleAlert,
} from '@eduksx/ui/lucide';
import { useState } from 'react';
import { plural } from '@/lib/class-review';
import { FOCUS_RING } from '@/lib/focus';
import type {
    Columns,
    Duplicate,
    PlacedField,
    ProfileArea,
    ProfileField,
} from '@/lib/import-profile';

export const fieldId = (key: string): string => `spaltenname-${key}`;

/** Was die Zeilen und die Bereichsliste über den Stand des Formulars wissen müssen */
export type ProfileState = {
    columns: Columns;
    changed: Set<string>;
    duplicated: Set<string>;
    errors: Record<string, string | undefined>;
    onChange: (key: string, column: string) => void;
};

const areaFields = (area: ProfileArea) =>
    area.groups.flatMap((group) => group.fields);

/** Bereiche mit Nummer; auf schmalen Bildschirmen eine Auswahl, gewechselt wird erst mit «Öffnen» (WCAG 3.2.2). */
export function AreaNav({
    areas,
    current,
    state,
    onSelect,
    row = false,
}: {
    areas: ProfileArea[];
    /** ohne Angabe ist kein Bereich hervorgehoben, z. B. in den Suchergebnissen */
    current?: string;
    state: ProfileState;
    onSelect: (key: string) => void;
    /** nebeneinander, in «Klassisch» über den Abschnitten */
    row?: boolean;
}) {
    const [chosen, setChosen] = useState(current ?? areas[0]?.key ?? '');
    const [shown, setShown] = useState(current);
    if (shown !== current) {
        setShown(current);
        if (current !== undefined) {
            setChosen(current);
        }
    }
    const warned = (area: ProfileArea) =>
        areaFields(area).some((field) => state.duplicated.has(field.key));

    return (
        <nav aria-label="Bereiche">
            <div className="flex items-center gap-2 lg:hidden">
                <NativeSelect
                    aria-label="Bereich"
                    value={chosen}
                    onChange={(e) => setChosen(e.target.value)}
                >
                    {areas.map((area, index) => (
                        <option key={area.key} value={area.key}>
                            {`${index + 1}. ${area.label}${area.restricted ? ' (Werte nur für Sekretariat)' : ''}${warned(area) ? ' – doppelter Spaltenname' : ''}`}
                        </option>
                    ))}
                </NativeSelect>
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => onSelect(chosen)}
                >
                    Öffnen
                </Button>
            </div>
            <ol
                className={cn(
                    'hidden gap-2 lg:grid',
                    row && 'auto-rows-fr grid-cols-4',
                )}
            >
                {areas.map((area, index) => {
                    const active = area.key === current;

                    return (
                        <li key={area.key}>
                            <button
                                type="button"
                                aria-current={active ? 'true' : undefined}
                                onClick={() => onSelect(area.key)}
                                className={cn(
                                    'flex h-full min-h-12 w-full items-center gap-3 rounded-lg border px-3 py-2 text-left',
                                    active
                                        ? 'border-primary bg-primary font-semibold text-primary-foreground'
                                        : 'border-border bg-card text-card-foreground hover:bg-muted',
                                    FOCUS_RING,
                                )}
                            >
                                <span
                                    aria-hidden
                                    className={cn(
                                        'flex size-7 shrink-0 items-center justify-center rounded-md text-sm font-semibold',
                                        active
                                            ? 'bg-primary-foreground text-primary'
                                            : 'bg-muted text-foreground',
                                    )}
                                >
                                    {index + 1}
                                </span>
                                <span className="min-w-0 flex-1 hyphens-auto">
                                    {area.label}
                                    {area.restricted ? (
                                        <span
                                            className={cn(
                                                'block text-sm font-normal',
                                                active
                                                    ? ''
                                                    : 'text-muted-foreground',
                                            )}
                                        >
                                            Werte nur für Sekretariat
                                        </span>
                                    ) : null}
                                </span>
                                {warned(area) ? (
                                    <>
                                        <TriangleAlert
                                            className="size-5 shrink-0"
                                            aria-hidden
                                        />
                                        <span className="sr-only">
                                            doppelter Spaltenname
                                        </span>
                                    </>
                                ) : null}
                                {area.restricted ? (
                                    <Lock
                                        className="size-5 shrink-0"
                                        aria-hidden
                                    />
                                ) : null}
                            </button>
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}

/** Aufklappbare Untergruppe mit Anzahl; ein doppelter Spaltenname darin ist auch zugeklappt zu sehen. */
export function FieldGroup({
    area,
    title,
    fields,
    state,
    open,
    onToggle,
}: {
    /** Name des Bereichs */
    area: string;
    title: string;
    fields: ProfileField[];
    state: ProfileState;
    open: boolean;
    onToggle: (open: boolean) => void;
}) {
    const filled = fields.filter(
        (field) => (state.columns[field.key] ?? '').trim() !== '',
    ).length;

    return (
        <details
            open={open}
            onToggle={(e) => onToggle(e.currentTarget.open)}
            className="group min-w-0 rounded-lg border border-border"
        >
            <summary
                className={cn(
                    'flex cursor-pointer list-none flex-wrap items-center gap-x-3 gap-y-1 rounded-lg bg-muted/60 px-4 py-2.5 [&::-webkit-details-marker]:hidden',
                    FOCUS_RING,
                )}
            >
                <ChevronDown
                    className="size-5 shrink-0 -rotate-90 transition-transform group-open:rotate-0 motion-reduce:transition-none"
                    aria-hidden
                />
                <h3 className="font-semibold">{title}</h3>
                <span className="text-sm text-muted-foreground">
                    {filled} von {fields.length} zugeordnet
                </span>
                {fields.some((field) => state.duplicated.has(field.key)) ? (
                    <Badge variant="warning">Doppelter Spaltenname</Badge>
                ) : null}
            </summary>
            <FieldRows
                label={`${area} › ${title}`}
                fields={fields}
                state={state}
            />
        </details>
    );
}

const ROW =
    'sm:grid sm:grid-cols-[minmax(0,1fr)_1.25rem_minmax(0,1.4fr)_10.5rem] sm:items-center sm:gap-x-3';

/** Zweispaltige Zuordnung: Feld der Registry links, Spaltenname der Liste rechts. */
export function FieldRows({
    label,
    fields,
    state,
}: {
    /** Bereich und Untergruppe für Bildschirmleser: «Name» gibt es mehrfach */
    label: string;
    fields: ProfileField[];
    state: ProfileState;
}) {
    return (
        <div role="group" aria-label={label}>
            <div
                aria-hidden
                className={cn(
                    'hidden border-t border-border px-4 pt-2 text-sm font-semibold',
                    ROW,
                )}
            >
                <span>Registry-Feld</span>
                <span />
                <span>Spaltenname in der Liste</span>
                <span />
            </div>
            <ul className="divide-y divide-border px-4">
                {fields.map((field) => (
                    <FieldRow key={field.key} field={field} state={state} />
                ))}
            </ul>
        </div>
    );
}

function FieldRow({
    field,
    state,
}: {
    field: ProfileField;
    state: ProfileState;
}) {
    const id = fieldId(field.key);
    const error = state.errors[`columns.${field.key}`];

    return (
        <li className={cn('flex flex-col gap-1 py-1.5', ROW)}>
            <label htmlFor={id} className="font-medium wrap-anywhere">
                {field.label}
            </label>
            <ArrowLeft
                className="hidden size-4 text-link sm:block"
                aria-hidden
            />
            <Input
                id={id}
                value={state.columns[field.key] ?? ''}
                maxLength={120}
                autoComplete="off"
                aria-invalid={error !== undefined}
                aria-describedby={`${id}-stand`}
                onChange={(e) => state.onChange(field.key, e.target.value)}
            />
            <span id={`${id}-stand`} className="text-sm">
                {error ? (
                    <span className="text-destructive-foreground">{error}</span>
                ) : (
                    <FieldStatus field={field} state={state} />
                )}
            </span>
        </li>
    );
}

function FieldStatus({
    field,
    state,
}: {
    field: ProfileField;
    state: ProfileState;
}) {
    const [Icon, color, text] = state.duplicated.has(field.key)
        ? [TriangleAlert, 'text-value-amber-foreground', 'Mehrfach verwendet']
        : state.changed.has(field.key)
          ? [PencilLine, 'text-muted-foreground', 'Nicht gespeichert']
          : field.recognized
            ? [CircleCheck, 'text-link', 'Automatisch erkannt']
            : [null, '', ''];

    return Icon ? (
        <span className="flex items-center gap-1.5">
            <Icon className={cn('size-4 shrink-0', color)} aria-hidden />
            {text}
        </span>
    ) : null;
}

/** Warnung mit Sprung zu jedem betroffenen Feld; Speichern bleibt möglich. */
export function DuplicateWarning({
    duplicates,
    onOpen,
}: {
    duplicates: Duplicate[];
    onOpen: (field: PlacedField) => void;
}) {
    return (
        // Bereich bleibt im Dokument, damit Bildschirmleser eine neue Warnung melden
        <div role="status">
            {duplicates.length > 0 ? (
                <Alert
                    variant="warning"
                    className="mt-6"
                    title={
                        duplicates.length === 1
                            ? 'Ein Spaltenname ist mehrfach verwendet'
                            : `${duplicates.length} Spaltennamen sind mehrfach verwendet`
                    }
                >
                    <p>
                        Der Import ordnet jede Spalte nur einem Feld zu. Die
                        übrigen Felder bleiben ohne Vorschlag.
                    </p>
                    <ul className="mt-2 flex flex-col gap-2">
                        {duplicates.map(({ column, fields }) => (
                            <li
                                key={fields[0]?.key}
                                className="flex flex-wrap items-center gap-x-3 gap-y-1"
                            >
                                <span className="font-semibold wrap-anywhere">
                                    «{column}»:
                                </span>
                                {fields.map((field) => (
                                    <TextButton
                                        key={field.key}
                                        onClick={() => onOpen(field)}
                                    >
                                        {field.areaLabel} › {field.label}
                                    </TextButton>
                                ))}
                            </li>
                        ))}
                    </ul>
                </Alert>
            ) : null}
        </div>
    );
}

/** Anzahl Treffer; steht immer im Dokument, damit Bildschirmleser schon die erste Suche melden. */
export function SearchCount({
    query,
    count,
}: {
    query: string;
    count: number;
}) {
    return (
        <p
            role="status"
            className={
                query === '' ? 'sr-only' : 'text-sm text-muted-foreground'
            }
        >
            {query === ''
                ? ''
                : count === 0
                  ? `Kein Feld zu «${query}» gefunden.`
                  : `${plural(count, 'Feld', 'Felder')} in allen Bereichen gefunden`}
        </p>
    );
}

/** Treffer der Suche, nach Bereich und Untergruppe */
export function SearchResults({
    found,
    state,
}: {
    found: PlacedField[];
    state: ProfileState;
}) {
    const places = [
        ...new Set(found.map((field) => `${field.areaLabel} › ${field.group}`)),
    ];

    return (
        <div className="flex flex-col gap-3">
            {places.map((place) => (
                <div
                    key={place}
                    className="min-w-0 rounded-lg border border-border"
                >
                    <h3 className="rounded-t-lg bg-muted/60 px-4 py-2.5 font-semibold">
                        {place}
                    </h3>
                    <FieldRows
                        label={place}
                        fields={found.filter(
                            (field) =>
                                `${field.areaLabel} › ${field.group}` === place,
                        )}
                        state={state}
                    />
                </div>
            ))}
        </div>
    );
}
