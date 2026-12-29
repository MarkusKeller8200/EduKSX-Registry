import {
    Alert,
    Button,
    Card,
    Field,
    Input,
    NativeSelect,
    cn,
} from '@eduksx/ui';
import { Trash2, TriangleAlert, Undo2 } from '@eduksx/ui/lucide';
import { useState } from 'react';
import type { Mark } from '@/components/form-field-layer';
import { fit } from '@/lib/form-placement';
import type { Entry, Spot } from '@/lib/form-placement';

const cardTitle = 'font-title text-lg font-bold';

/** Gewähltes Feld: Seite, Stelle und Grösse als Zahlen, damit alles auch ohne Maus geht. */
export function SelectedField({
    marks,
    mark,
    removable,
    reason,
    onSelect,
    onChange,
    onRemove,
}: {
    marks: Mark[];
    mark: Mark | null;
    removable: boolean;
    /** warum sich das Feld nicht weglassen lässt */
    reason: string | null;
    onSelect: (id: string) => void;
    onChange: (id: string, spot: Spot) => void;
    onRemove: (id: string) => void;
}) {
    return (
        <Card className="gap-4 p-5">
            <h3 className={cardTitle}>Gewähltes Feld</h3>
            <Field label="Inhalt">
                <NativeSelect
                    value={mark?.id ?? ''}
                    onChange={(event) => onSelect(event.target.value)}
                >
                    {mark === null ? (
                        <option value="">Bitte wählen</option>
                    ) : null}
                    {marks.map(({ id, label }) => (
                        <option key={id} value={id}>
                            {label}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            {mark === null ? (
                <p className="text-sm text-muted-foreground">
                    Klicken Sie ein Feld auf dem Formular an, um es zu
                    verschieben: mit der Maus, den Pfeiltasten (mit der
                    Umschalttaste in grösseren Schritten) oder als Zahl.
                </p>
            ) : (
                <>
                    <div className="grid grid-cols-2 gap-3">
                        {(
                            [
                                ['Von links (mm)', 'x'],
                                ['Von oben (mm)', 'y'],
                                ['Breite (mm)', 'w'],
                                ['Höhe (mm)', 'h'],
                            ] as const
                        ).map(([label, side]) => (
                            <NumberField
                                key={`${mark.id}-${side}`}
                                label={label}
                                value={mark.spot[side]}
                                disabled={
                                    !mark.resize &&
                                    (side === 'w' || side === 'h')
                                }
                                onChange={(value) => {
                                    const next = {
                                        ...mark.spot,
                                        [side]: value,
                                    };
                                    if (
                                        mark.kind === 'box' &&
                                        (side === 'w' || side === 'h')
                                    ) {
                                        next.w = next.h = Math.min(10, value);
                                    }
                                    onChange(mark.id, fit(next, mark.min));
                                }}
                            />
                        ))}
                    </div>
                    {mark.kind !== 'code' ? (
                        <Field label="Seite">
                            <NativeSelect
                                value={String(mark.spot.page)}
                                onChange={(event) =>
                                    onChange(mark.id, {
                                        ...mark.spot,
                                        page: Number(event.target.value),
                                    })
                                }
                            >
                                <option value="1">Seite 1</option>
                                <option value="2">Seite 2</option>
                            </NativeSelect>
                        </Field>
                    ) : null}
                    {removable ? (
                        <Button
                            variant="outline"
                            onClick={() => onRemove(mark.id)}
                        >
                            <Trash2 className="size-4" aria-hidden />
                            Feld weglassen
                        </Button>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            {reason}
                        </p>
                    )}
                </>
            )}
        </Card>
    );
}

/** Zahl erst beim Verlassen oder mit der Eingabetaste übernehmen: Zwischenstände wie «1» sollen das Feld nicht verschieben. */
function NumberField({
    label,
    value,
    disabled,
    onChange,
}: {
    label: string;
    value: number;
    disabled: boolean;
    onChange: (value: number) => void;
}) {
    const [text, setText] = useState<string | null>(null);
    const commit = () => {
        const number = Number((text ?? '').replace(',', '.'));
        if (text !== null && text.trim() !== '' && Number.isFinite(number)) {
            onChange(number);
        }
        setText(null);
    };

    return (
        <Field label={label}>
            <Input
                inputMode="decimal"
                disabled={disabled}
                value={text ?? String(value)}
                onChange={(event) => setText(event.target.value)}
                onBlur={commit}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        commit();
                    }
                }}
            />
        </Field>
    );
}

/** Felder ohne Stelle: platzieren oder bewusst weglassen */
export function OpenFields({
    entries,
    onPlace,
    onOmit,
}: {
    entries: Entry[];
    onPlace: (entry: Entry) => void;
    onOmit: (entry: Entry) => void;
}) {
    return (
        <>
            <Alert
                variant="warning"
                title={
                    entries.length === 1
                        ? '1 Feld zuordnen'
                        : `${entries.length} Felder zuordnen`
                }
            >
                Platzieren Sie die fehlenden Felder auf dem Formular oder lassen
                Sie sie bewusst weg.
            </Alert>
            <Card className="gap-3 p-5">
                <h3 className={cardTitle}>Fehlende Felder</h3>
                <ul className="flex max-h-[32rem] flex-col gap-2 overflow-y-auto">
                    {entries.map((entry) => (
                        <li
                            key={entry.id}
                            className="grid grid-cols-[auto_1fr] items-center gap-2 rounded-lg border border-border p-3 text-sm"
                        >
                            <TriangleAlert
                                className="size-4 shrink-0"
                                aria-hidden
                            />
                            <span className="font-semibold">
                                {entry.label}
                                <span className="font-normal text-muted-foreground">
                                    {' '}
                                    (bisher Seite {entry.page})
                                </span>
                            </span>
                            <div className="col-span-2 grid grid-cols-2 gap-2">
                                <Button
                                    size="sm"
                                    onClick={() => onPlace(entry)}
                                >
                                    Platzieren
                                    <span className="sr-only">
                                        : {entry.label}
                                    </span>
                                </Button>
                                {entry.required ? (
                                    <span className="self-center text-center text-muted-foreground">
                                        nötig
                                    </span>
                                ) : (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => onOmit(entry)}
                                    >
                                        Weglassen
                                        <span className="sr-only">
                                            : {entry.label}
                                        </span>
                                    </Button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            </Card>
        </>
    );
}

/** Felder der Seite nach Gruppen, darunter die weggelassenen */
export function FieldList({
    side,
    groups,
    selected,
    omitted,
    onSelect,
    onPlace,
}: {
    side: number;
    groups: { name: string; marks: Mark[] }[];
    selected: string | null;
    omitted: Entry[];
    onSelect: (id: string) => void;
    onPlace: (entry: Entry) => void;
}) {
    return (
        <Card className="gap-4 p-5">
            <h3 className={cardTitle}>Felder auf Seite {side}</h3>
            {groups.map(({ name, marks }) => (
                <div key={name} className="flex flex-col gap-1.5">
                    <h4 className="text-sm font-semibold">{name}</h4>
                    <div className="flex flex-wrap gap-1.5">
                        {marks.map(({ id, label }) => (
                            <button
                                key={id}
                                type="button"
                                aria-pressed={id === selected}
                                onClick={() => onSelect(id)}
                                className={cn(
                                    'min-h-6 rounded-md border px-2 py-1 text-xs',
                                    id === selected
                                        ? 'border-orange-700 bg-orange-100 font-semibold text-orange-950'
                                        : 'border-border hover:bg-muted',
                                )}
                            >
                                {label}
                            </button>
                        ))}
                    </div>
                </div>
            ))}
            {omitted.length > 0 ? (
                <div className="flex flex-col gap-1.5 border-t border-border pt-4">
                    <h4 className="text-sm font-semibold">
                        Weggelassen (beide Seiten)
                    </h4>
                    <div className="flex flex-wrap gap-1.5">
                        {omitted.map((entry) => (
                            <button
                                key={entry.id}
                                type="button"
                                title="Wieder platzieren"
                                onClick={() => onPlace(entry)}
                                className="flex min-h-6 items-center gap-1 rounded-md border border-dashed border-border px-2 py-1 text-xs hover:bg-muted"
                            >
                                <Undo2 className="size-3" aria-hidden />
                                <span className="sr-only">
                                    Wieder platzieren:{' '}
                                </span>
                                {entry.label}
                            </button>
                        ))}
                    </div>
                </div>
            ) : null}
        </Card>
    );
}
