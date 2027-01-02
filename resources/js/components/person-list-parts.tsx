import {
    Alert,
    Button,
    Checkbox,
    Dialog,
    NativeSelect,
    RadioGroup,
} from '@eduksx/ui';
import { Download } from '@eduksx/ui/lucide';
import { useState } from 'react';
import type { DataColumn } from '@eduksx/ui';
import type { ReactNode } from 'react';
import type { Round } from '@/components/municipality-classes';
import { exportPersons } from '@/lib/person-list';
import type { PersonColumn, PersonRow } from '@/lib/person-list';

/** Was die Person mit den Listen darf; entscheidet der Server bei jedem Abruf neu */
export type ListRights = {
    students: boolean;
    staff: boolean;
    protected: boolean;
    export: boolean;
};

/** Spalten vom Server für `DataTable`; Name und Vorname bleiben beim Verschieben stehen */
export const tableColumns = (
    columns: PersonColumn[],
    more: Record<string, Partial<DataColumn<PersonRow>>> = {},
): DataColumn<PersonRow>[] =>
    columns.map(({ key, label, type, main }) => ({
        key,
        label,
        type,
        hidden: !main,
        ...(key === 'family_name' ? { pin: 'left', card: 'title' } : {}),
        ...(key === 'given_name' ? { pin: 'left' } : {}),
        ...more[key],
    }));

/** Zeile über der Tabelle: Einschulung links, gleich grosse Knöpfe rechts */
export function ListBar({
    rounds,
    round,
    onRound,
    children,
}: {
    rounds: Round[];
    round: Round;
    onRound: (id: string) => void;
    children?: ReactNode;
}) {
    return (
        <div className="flex flex-wrap items-start justify-between gap-3">
            <NativeSelect
                aria-label="Einschulung"
                className="w-auto"
                value={round.id}
                onChange={(e) => onRound(e.target.value)}
            >
                {rounds.map((r) => (
                    <option key={r.id} value={r.id}>
                        {r.name}
                    </option>
                ))}
            </NativeSelect>
            <div className="grid auto-cols-fr items-start gap-2 sm:grid-flow-col">
                {children}
            </div>
        </div>
    );
}

/** Excel-Datei: Umfang wählen, bestätigen, speichern. Ohne `options` nur der Hinweis zur Datei. */
export function ExcelExport({
    url,
    count,
    options,
    groups,
}: {
    url: string;
    /** Personen in der Datei; null, solange die Liste lädt */
    count: number | null;
    /** Umfang wählbar; `protected`: auch besondere Angaben, nie die AHV-Nummer */
    options?: { protected: boolean };
    /** geschützte Gruppen, einzeln wählbar, Vorgabe keine */
    groups?: { value: string; label: string }[];
}) {
    const [open, setOpen] = useState(false);
    const [all, setAll] = useState(false);
    const [withProtected, setWithProtected] = useState(false);
    const [chosen, setChosen] = useState<string[]>([]);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [saved, setSaved] = useState(false);

    const save = async () => {
        setError(null);
        setBusy(true);
        // zuerst schliessen: Die Bestätigung öffnet ihr eigenes Fenster
        setOpen(false);
        const result = await exportPersons(
            url,
            groups
                ? { groups: chosen }
                : options
                  ? { all, protected: withProtected }
                  : {},
        );
        setBusy(false);
        if (typeof result === 'string') {
            setError(result);
            setOpen(true);
        } else if (result === true) {
            setSaved(true);
        }
    };

    return (
        <>
            <div className="flex flex-col gap-1">
                <Button
                    variant="outline"
                    loading={busy}
                    disabled={busy || count === null || count === 0}
                    onClick={() => {
                        setAll(false);
                        setWithProtected(false);
                        setChosen([]);
                        setError(null);
                        setSaved(false);
                        setOpen(true);
                    }}
                >
                    <Download />
                    Excel-Datei …
                </Button>
                <p role="status" className="text-right text-sm empty:hidden">
                    {saved ? 'Gespeichert. Bitte nach Gebrauch löschen.' : null}
                </p>
            </div>
            <Dialog
                open={open}
                onOpenChange={setOpen}
                title="Als Excel-Datei exportieren"
                description={`Die Datei enthält ${count === 1 ? '1 Person' : `${count ?? 0} Personen`}, auch wenn die Tabelle gefiltert ist.`}
                closeLabel="Abbrechen"
            >
                <div className="flex flex-col gap-4">
                    {error !== null ? (
                        <Alert variant="destructive">{error}</Alert>
                    ) : null}
                    {options ? (
                        <RadioGroup
                            legend="Spalten"
                            options={[
                                { value: 'main', label: 'Wichtigste Spalten' },
                                { value: 'all', label: 'Alle Felder' },
                            ]}
                            value={all ? 'all' : 'main'}
                            onChange={(value) => setAll(value === 'all')}
                        />
                    ) : null}
                    {options?.protected ? (
                        <Checkbox
                            label="Mit geschützten Angaben"
                            hint="Besondere Angaben wie Allergien oder Konfession. Die AHV-Nummer ist nie in der Datei."
                            checked={withProtected}
                            onChange={(e) => setWithProtected(e.target.checked)}
                        />
                    ) : null}
                    {groups && groups.length > 0 ? (
                        <fieldset className="flex flex-col gap-2">
                            <legend className="mb-2 text-sm font-medium">
                                Geschützte Angaben in der Datei
                            </legend>
                            {groups.map(({ value, label }) => (
                                <Checkbox
                                    key={value}
                                    label={label}
                                    checked={chosen.includes(value)}
                                    onChange={(e) =>
                                        setChosen(
                                            e.target.checked
                                                ? [...chosen, value]
                                                : chosen.filter(
                                                      (v) => v !== value,
                                                  ),
                                        )
                                    }
                                />
                            ))}
                        </fieldset>
                    ) : null}
                    <Alert
                        variant={
                            withProtected || chosen.length > 0
                                ? 'warning'
                                : 'info'
                        }
                    >
                        Die Datei liegt danach ungeschützt auf Ihrem Computer.
                        Nur am dafür vorgesehenen Ort der Schule ablegen, nicht
                        per E-Mail senden und nach Gebrauch löschen.
                    </Alert>
                    <div>
                        <Button onClick={() => void save()}>Exportieren</Button>
                    </div>
                </div>
            </Dialog>
        </>
    );
}
