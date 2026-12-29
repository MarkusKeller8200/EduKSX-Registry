import { useForm } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    Dialog,
    Field,
    Input,
    NativeSelect,
    cn,
} from '@eduksx/ui';
import { School, TriangleAlert } from '@eduksx/ui/lucide';
import { HouseDot } from '@/components/house-label';
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';
import { HOUSE_COLORS, type HouseColor, houseMark } from '@/lib/house-colors';
import type {
    Capacity,
    HouseForecast,
    RuleHouse,
    RuleSchool,
    Rules,
} from '@/lib/house-forecast';
import { kinder } from '@/lib/kinder';
import { softHyphens } from '@/lib/soft-hyphens';

export const sizeLabel = (key: string): string =>
    key === 'mixed' ? 'gemischte Klassen' : `Abteilung ${key}`;

const classCount = (count: number): string =>
    count === 1 ? '1 Klasse' : `${count} Klassen`;

export const schoolCount = (count: number): string =>
    count === 1 ? '1 Primarschulhaus' : `${count} Primarschulhäuser`;

/** Plätze eines Standorts als Text; `over` = mehr Kinder als Plätze */
export function capacityText(
    capacity: Capacity,
    children: number,
): { text: string; over: boolean } {
    if (capacity.state === 'no_classes') {
        return { text: 'Noch keine Klassen geplant', over: false };
    }
    if (capacity.state === 'size_missing') {
        return {
            text: `Klassengrösse fehlt: ${capacity.missing.map(sizeLabel).join(', ')}`,
            over: false,
        };
    }
    const free = capacity.seats - children;

    return free < 0
        ? { text: `${-free} über den ${capacity.seats} Plätzen`, over: true }
        : { text: `${free} von ${capacity.seats} Plätzen frei`, over: false };
}

/** Abteilungen, die nach den gespeicherten Regeln zu wenig Plätze haben, auch wenn der Standort insgesamt genügt */
export function DivisionShortages({
    shortages,
}: {
    shortages: Record<string, number>;
}) {
    const items = Object.entries(shortages);

    return items.length === 0 ? null : (
        <ul className="mt-1 text-sm font-semibold text-destructive">
            {items.map(([division, missing]) => (
                <li key={division} className="flex items-center gap-1.5">
                    <TriangleAlert className="size-4 shrink-0" aria-hidden />
                    {`Abteilung ${division}: ${missing === 1 ? '1 Platz' : `${missing} Plätze`} zu wenig`}
                </li>
            ))}
        </ul>
    );
}

export function CapacityNote({
    capacity,
    count,
}: {
    capacity: Capacity;
    count: number;
}) {
    const { text, over } = capacityText(capacity, count);

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5',
                over && 'font-semibold text-destructive',
            )}
        >
            {over ? (
                <TriangleAlert className="size-4 shrink-0" aria-hidden />
            ) : null}
            {text}
        </span>
    );
}

export const deviatingText = (count: number): string =>
    count === 1
        ? '1 Elternwunsch weicht vom Vorschlag ab'
        : `${count} Elternwünsche weichen vom Vorschlag ab`;

/** Standort mit Prognose, Klassen und Plätzen */
export function HouseCard({
    row,
    onColor,
}: {
    row: HouseForecast;
    /** fehlt ohne Recht zum Ändern */
    onColor?: () => void;
}) {
    const { house, capacity } = row;
    const color = HOUSE_COLORS[house.color];
    const over = capacityText(capacity, row.children).over;

    return (
        <li className="flex flex-col gap-4 rounded-xl border border-border bg-card p-4 text-card-foreground shadow-card sm:p-5">
            <div className="flex items-center gap-4">
                <span
                    aria-hidden
                    className="flex size-14 shrink-0 items-center justify-center rounded-xl"
                    style={{ backgroundColor: color.soft, color: color.mark }}
                >
                    <School className="size-8" />
                </span>
                <div className="min-w-0 flex-1">
                    <h3 className="font-title text-xl font-bold wrap-anywhere">
                        {softHyphens(house.name)}
                    </h3>
                    <p className="text-sm text-muted-foreground">
                        {schoolCount(row.schools)}
                        {house.archived ? ', archiviert' : ''}
                    </p>
                </div>
                {onColor ? (
                    <Button
                        variant="ghost"
                        size="sm"
                        aria-label={`Farbe von ${house.name} ändern, jetzt ${color.label}`}
                        onClick={onColor}
                    >
                        Farbe
                    </Button>
                ) : null}
            </div>
            <div className="flex flex-col gap-2">
                <p className="flex flex-wrap items-baseline gap-x-2">
                    <span className="font-title text-3xl leading-tight font-bold tabular-nums">
                        {row.children}
                    </span>
                    <span>
                        {row.children === 1 ? 'Kind' : 'Kinder'} voraussichtlich
                    </span>
                </p>
                {capacity.state === 'ready' ? (
                    <span
                        aria-hidden
                        className="block h-2.5 overflow-hidden rounded-full bg-muted"
                    >
                        <span
                            className="block h-full rounded-full"
                            style={{
                                width: `${Math.min(100, (row.children / capacity.seats) * 100)}%`,
                                backgroundColor: over
                                    ? 'var(--destructive)'
                                    : color.mark,
                            }}
                        />
                    </span>
                ) : null}
                <p className="text-sm">
                    <CapacityNote capacity={capacity} count={row.children} />
                </p>
                <DivisionShortages shortages={row.house.shortages} />
                <p className="text-sm text-muted-foreground">
                    {`${classCount(row.classes)} geplant, ${kinder(row.assigned)} bereits eingeteilt`}
                </p>
                {row.deviating > 0 ? (
                    <p className="text-sm font-semibold">
                        {deviatingText(row.deviating)}
                    </p>
                ) : null}
            </div>
        </li>
    );
}

export function NoRuleCard({
    schools,
    count,
}: {
    schools: number;
    count: number;
}) {
    return (
        <li className="flex flex-col gap-4 rounded-xl border-2 border-dashed border-border bg-card p-4 text-card-foreground sm:p-5">
            <div className="flex items-center gap-4">
                <span
                    aria-hidden
                    className="flex size-14 shrink-0 items-center justify-center rounded-xl bg-muted text-muted-foreground"
                >
                    <School className="size-8" />
                </span>
                <div>
                    <h3 className="font-title text-xl font-bold">Ohne Regel</h3>
                    <p className="text-sm text-muted-foreground">
                        {schoolCount(schools)}
                    </p>
                </div>
            </div>
            <div className="flex flex-col gap-2">
                <p className="flex flex-wrap items-baseline gap-x-2">
                    <span className="font-title text-3xl leading-tight font-bold tabular-nums">
                        {count}
                    </span>
                    <span>
                        {count === 1 ? 'Kind' : 'Kinder'} ohne Vorschlag
                    </span>
                </p>
                <p className="text-sm text-muted-foreground">
                    Diese Kinder teilen Sie von Hand ein.
                </p>
            </div>
        </li>
    );
}

/** Auswahl des vorgeschlagenen Schulhauses mit Farbpunkt */
export function RuleSelect({
    school,
    houses,
    rules,
    disabled,
    onChange,
}: {
    school: RuleSchool;
    houses: RuleHouse[];
    rules: Rules;
    disabled: boolean;
    onChange: (house: string) => void;
}) {
    const value = rules[school.id] ?? '';

    return (
        <span className="relative block min-w-40 sm:min-w-56">
            <span className="pointer-events-none absolute inset-y-0 left-3 z-(--layer-raised) flex items-center">
                <HouseDot color={houses.find((h) => h.id === value)?.color} />
            </span>
            <NativeSelect
                className="w-full pl-9"
                aria-label={`Sek-Schulhaus für ${school.name}, ${school.municipality}`}
                disabled={disabled}
                value={value}
                onChange={(e) => onChange(e.target.value)}
            >
                <option value="">Keine Regel</option>
                {houses
                    .filter((h) => !h.archived || h.id === school.house_id)
                    .map((h) => (
                        <option key={h.id} value={h.id}>
                            {h.archived
                                ? `${h.name} (archiviert, schlägt nichts vor)`
                                : h.name}
                        </option>
                    ))}
            </NativeSelect>
        </span>
    );
}

export function TakenBadge() {
    return <Badge variant="outline">Übernommen, bitte prüfen</Badge>;
}

/** Farbe eines Schulhauses wählen; gilt für alle Einschulungen und Ansichten. */
export function ColorDialog({
    house,
    onClose,
}: {
    house: Pick<RuleHouse, 'id' | 'name' | 'color' | 'lock_version'>;
    onClose: () => void;
}) {
    const form = useForm<{ color: HouseColor; lock_version: number }>({
        color: house.color,
        lock_version: house.lock_version,
    });
    const error = form.errors.lock_version ?? form.errors.color;

    return (
        <Dialog
            open
            onOpenChange={(open) => (open ? null : onClose())}
            title={`Farbe: ${house.name}`}
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <SaveButton
                        changed={form.data.color !== house.color}
                        loading={form.processing}
                        onClick={() =>
                            form.put(
                                `/verwaltung/sek-schulhaeuser/${house.id}/farbe`,
                                { preserveScroll: true, onSuccess: onClose },
                            )
                        }
                    />
                </>
            }
        >
            <div className="flex flex-col gap-4">
                {error ? (
                    <Alert variant="destructive" announce>
                        {error}
                    </Alert>
                ) : null}
                <p className="text-sm text-muted-foreground">
                    Die Farbe gilt für alle Einschulungen und steht überall
                    neben dem Namen des Schulhauses.
                </p>
                <fieldset className="grid gap-2 sm:grid-cols-2">
                    <legend className="sr-only">Farbe wählen</legend>
                    {(Object.keys(HOUSE_COLORS) as HouseColor[]).map((key) => (
                        <label
                            key={key}
                            className="flex min-h-11 cursor-pointer items-center gap-3 rounded-md border border-input px-3 py-2 has-checked:border-foreground has-checked:font-semibold"
                        >
                            <input
                                type="radio"
                                name="color"
                                value={key}
                                checked={form.data.color === key}
                                onChange={() => form.setData('color', key)}
                            />
                            <span
                                aria-hidden
                                className="size-5 rounded-full"
                                style={{ backgroundColor: houseMark(key) }}
                            />
                            {HOUSE_COLORS[key].label}
                        </label>
                    ))}
                </fieldset>
            </div>
        </Dialog>
    );
}

/** Geplante Klassengrösse je Abteilung; daraus entstehen die Plätze je Standort. */
export function ClassSizesDialog({
    roundId,
    lockVersion,
    divisions,
    sizes,
    onClose,
}: {
    roundId: string;
    lockVersion: number;
    divisions: string[];
    sizes: Record<string, number>;
    onClose: () => void;
}) {
    const keys = [...divisions, 'mixed'];
    const initial = Object.fromEntries(
        keys.map((key) => [key, sizes[key]?.toString() ?? '']),
    );
    const form = useForm<{
        sizes: Record<string, string>;
        lock_version: number;
    }>({ sizes: initial, lock_version: lockVersion });
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <Dialog
            open
            onOpenChange={(open) => (open ? null : onClose())}
            title="Geplante Klassengrössen"
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <SaveButton
                        changed={hasChanges(form.data.sizes, initial)}
                        loading={form.processing}
                        onClick={() =>
                            form.put(
                                `/verwaltung/einschulungen/${roundId}/klassengroessen`,
                                { preserveScroll: true, onSuccess: onClose },
                            )
                        }
                    />
                </>
            }
        >
            <div className="flex flex-col gap-4">
                {(errors.sizes ?? errors.lock_version) ? (
                    <Alert variant="destructive" announce>
                        {errors.sizes ?? errors.lock_version}
                    </Alert>
                ) : null}
                <p className="text-sm text-muted-foreground">
                    Mit wie vielen Kindern planen Sie je Klasse? Die Plätze
                    eines Standorts sind die Summe über seine geplanten Klassen.
                    Hat eine Klasse eine eigene Kapazität, geht diese vor.
                </p>
                <div className="grid gap-4 sm:grid-cols-2">
                    {keys.map((key) => (
                        <Field
                            key={key}
                            label={
                                key === 'mixed'
                                    ? 'Gemischte Klassen'
                                    : `Abteilung ${key}`
                            }
                            error={errors[`sizes.${key}`]}
                        >
                            <Input
                                type="number"
                                inputMode="numeric"
                                min={1}
                                max={40}
                                value={form.data.sizes[key]}
                                onChange={(e) =>
                                    form.setData('sizes', {
                                        ...form.data.sizes,
                                        [key]: e.target.value,
                                    })
                                }
                            />
                        </Field>
                    ))}
                </div>
            </div>
        </Dialog>
    );
}
