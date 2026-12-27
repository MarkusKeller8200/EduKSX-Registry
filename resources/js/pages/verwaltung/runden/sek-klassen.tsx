import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    buttonClasses,
    Checkbox,
    Dialog,
    Field,
    Input,
    NativeSelect,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { useState } from 'react';
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import { HouseLabel } from '@/components/house-label';
import AdminLayout from '@/layouts/admin-layout';
import { kinder } from '@/lib/kinder';
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';

type SekClass = {
    id: string;
    name: string;
    division: string | null;
    /** vorgesehene Klassenlehrperson (#705), freiwillig */
    teacher_name: string | null;
    lock_version: number;
    assigned: number;
};

type House = {
    id: string;
    name: string;
    archived: boolean;
    lock_version: number;
    assigned: number;
    has_classes: boolean;
    heads: HouseHead[];
    classes: SekClass[];
};

/** Schulleitung eines Schulhauses (#221); active = Rolle Schulleitung und nicht gesperrt */
type HouseHead = { id: string; name: string; active: boolean };

type Props = {
    round: { id: string; name: string };
    houses: House[];
    divisions: string[];
    previous_round: { id: string; name: string } | null;
    class_name_hint: string;
    head_candidates: { id: string; name: string }[];
};

/** Dialog Schulleitung des Schulhauses (#221): Konten mit Rolle Schulleitung, Mehrfachauswahl. */
function HeadsDialog({
    house,
    candidates,
    onClose,
}: {
    house: House;
    candidates: { id: string; name: string }[];
    onClose: () => void;
}) {
    const form = useForm({
        user_ids: house.heads.filter((h) => h.active).map((h) => h.id),
    });
    const errors = form.errors as Record<string, string | undefined>;
    // Gesperrte Konten sind nicht mehr wählbar; das Speichern entfernt sie, auch ohne andere Änderung
    const changed = hasChanges(
        [...form.data.user_ids].sort(),
        house.heads.map((h) => h.id).sort(),
    );
    const toggle = (id: string, on: boolean) =>
        form.setData(
            'user_ids',
            on
                ? [...form.data.user_ids, id]
                : form.data.user_ids.filter((x) => x !== id),
        );

    return (
        <Dialog
            open
            onOpenChange={(open) => (open ? null : onClose())}
            title={`Schulleitung: ${house.name}`}
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <SaveButton
                        changed={changed}
                        loading={form.processing}
                        onClick={() =>
                            form.put(
                                `/verwaltung/sek-schulhaeuser/${house.id}/schulleitung`,
                                { preserveScroll: true, onSuccess: onClose },
                            )
                        }
                    >
                        Speichern
                    </SaveButton>
                </>
            }
        >
            <div className="flex flex-col gap-3">
                {errors.user_ids ? (
                    <Alert variant="destructive" announce>
                        {errors.user_ids}
                    </Alert>
                ) : null}
                <p className="text-sm text-muted-foreground">
                    Anfragen zu Zweitgesprächen für Kinder dieses Schulhauses
                    gehen an die gewählten Personen. Wählbar sind aktive Konten
                    mit der Rolle Schulleitung.
                </p>
                {candidates.length === 0 ? (
                    <p className="text-sm">
                        Es gibt noch kein Konto mit der Rolle Schulleitung.
                    </p>
                ) : (
                    <fieldset className="flex flex-col gap-2">
                        <legend className="sr-only">Schulleitung wählen</legend>
                        {candidates.map((c) => (
                            <Checkbox
                                key={c.id}
                                label={c.name}
                                checked={form.data.user_ids.includes(c.id)}
                                onChange={(e) => toggle(c.id, e.target.checked)}
                            />
                        ))}
                    </fieldset>
                )}
            </div>
        </Dialog>
    );
}

/** Dialog Schulhaus anlegen bzw. umbenennen. */
function HouseDialog({
    house,
    onClose,
}: {
    house: House | null;
    onClose: () => void;
}) {
    const form = useForm({
        name: house?.name ?? '',
        lock_version: house?.lock_version ?? 0,
    });
    const errors = form.errors as Record<string, string | undefined>;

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
                <>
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
                                      {
                                          preserveScroll: true,
                                          onSuccess: onClose,
                                      },
                                  )
                                : form.post('/verwaltung/sek-schulhaeuser', {
                                      preserveScroll: true,
                                      onSuccess: onClose,
                                  })
                        }
                    >
                        Speichern
                    </SaveButton>
                </>
            }
        >
            <div className="flex flex-col gap-4">
                {errors.lock_version ? (
                    <Alert variant="destructive" announce>
                        {errors.lock_version}
                    </Alert>
                ) : null}
                <Field
                    label="Name des Schulhauses"
                    hint="Gilt für alle Einschulungen. Höchstens 120 Zeichen."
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

/** Dialog Klasse anlegen bzw. ändern (Bezeichnung, Abteilung optional, Hinweis Auflage 526). */
function ClassDialog({
    roundId,
    house,
    sekClass,
    divisions,
    hint,
    onClose,
}: {
    roundId: string;
    house: House;
    sekClass: SekClass | null;
    divisions: string[];
    hint: string;
    onClose: () => void;
}) {
    const form = useForm({
        house_id: house.id,
        name: sekClass?.name ?? '',
        division: sekClass?.division ?? '',
        teacher_name: sekClass?.teacher_name ?? '',
        lock_version: sekClass?.lock_version ?? 0,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const submit = () => {
        form.transform((data) => ({
            ...data,
            division: data.division === '' ? null : data.division,
            teacher_name: data.teacher_name.trim() || null,
        }));
        if (sekClass) {
            form.put(`/verwaltung/sek-klassen/${sekClass.id}`, {
                preserveScroll: true,
                onSuccess: onClose,
            });
        } else {
            form.post(`/verwaltung/einschulungen/${roundId}/sek-klassen`, {
                preserveScroll: true,
                onSuccess: onClose,
            });
        }
    };

    return (
        <Dialog
            open
            onOpenChange={(open) => (open ? null : onClose())}
            title={
                sekClass
                    ? `Klasse ändern: ${sekClass.name}`
                    : `Klasse hinzufügen: ${house.name}`
            }
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <SaveButton
                        changed={form.isDirty}
                        loading={form.processing}
                        onClick={submit}
                    >
                        Speichern
                    </SaveButton>
                </>
            }
        >
            <div className="flex flex-col gap-4">
                {errors.lock_version || errors.house_id ? (
                    <Alert variant="destructive" announce>
                        {errors.lock_version ?? errors.house_id}
                    </Alert>
                ) : null}
                <Field
                    label="Bezeichnung"
                    hint={`${hint} Höchstens 40 Zeichen.`}
                    error={form.errors.name}
                    required
                >
                    <Input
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
                        onChange={(e) =>
                            form.setData('division', e.target.value)
                        }
                    >
                        <option value="">gemischt (keine Abteilung)</option>
                        {divisions.map((d) => (
                            <option key={d} value={d}>
                                {`Abteilung ${d}`}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    label="Klassenlehrperson (optional)"
                    hint="Vorname und Name der vorgesehenen Lehrperson. Damit lässt sich der Wunsch «Bei Lehrperson» beim Einteilen prüfen."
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
            </div>
        </Dialog>
    );
}

/**
 * Schulhäuser und Sek-Klassen einer Einschulung (#31, K1): Schulhäuser gelten dauerhaft (mit Klassen nur archivieren),
 * Klassen je Einschulung. Übergangslösung, bis connect Schulhäuser und Klassen liefert (KONZEPT-REGISTRY R6). Nur mit
 * «Einteilen» und «Zuteilung lesen» erreichbar (Auflage 521).
 */
export default function SecondaryClasses({
    round,
    houses,
    divisions,
    previous_round,
    class_name_hint,
    head_candidates,
}: Props) {
    const { errors, features } = usePage<{
        errors: Record<string, string>;
        features?: Record<string, boolean> | null;
    }>().props;
    const [houseDialog, setHouseDialog] = useState<House | 'new' | null>(null);
    const [headsDialog, setHeadsDialog] = useState<House | null>(null);
    const [classDialog, setClassDialog] = useState<{
        house: House;
        sekClass: SekClass | null;
    } | null>(null);
    const [deleteHouse, setDeleteHouse] = useState<House | null>(null);
    const [deleteClass, setDeleteClass] = useState<SekClass | null>(null);
    const [copying, setCopying] = useState(false);
    const pageError =
        errors.class ?? errors.copy ?? errors.lock_version ?? errors.house_id;

    return (
        <AdminLayout>
            <Head title={`Schulhäuser und Sek-Klassen – ${round.name}`} />
            <PageBand
                title="Schulhäuser und Sek-Klassen"
                back={{
                    href: `/verwaltung/einschulungen/${round.id}`,
                    label: round.name,
                }}
                badges={
                    <Badge variant="outline">
                        {houses.length === 1
                            ? '1 Schulhaus'
                            : `${houses.length} Schulhäuser`}
                    </Badge>
                }
                actions={
                    <>
                        {features?.class_assignment === true ? (
                            <Link
                                href={`/verwaltung/einschulungen/${round.id}/klasseneinteilung`}
                                className={buttonClasses({
                                    variant: 'outline',
                                })}
                            >
                                Zur Klasseneinteilung
                            </Link>
                        ) : null}
                        {previous_round ? (
                            <Button
                                variant="outline"
                                onClick={() => setCopying(true)}
                            >
                                Aus letzter Einschulung übernehmen
                            </Button>
                        ) : null}
                        <Button onClick={() => setHouseDialog('new')}>
                            Schulhaus hinzufügen
                        </Button>
                    </>
                }
            >
                Übergangslösung: Schulhäuser und Klassen kommen später aus
                connect. Schulhäuser gelten für alle Einschulungen, die Klassen
                nur für diese Einschulung.
            </PageBand>
            {pageError ? (
                <Alert variant="destructive" announce>
                    {pageError}
                </Alert>
            ) : null}

            {houses.length === 0 ? (
                <p>
                    Noch kein Schulhaus erfasst. Zuerst die Schulhäuser der
                    Sekundarschule hinzufügen, dann je Schulhaus die Klassen.
                </p>
            ) : null}

            {houses.map((house, index) => (
                <PageSection
                    key={house.id}
                    number={index + 1}
                    panel={false}
                    title={
                        <span>
                            <HouseLabel name={house.name} />{' '}
                            {house.archived ? (
                                <Badge variant="outline">archiviert</Badge>
                            ) : null}
                        </span>
                    }
                    description={
                        <>
                            <p>
                                <span className="font-medium text-foreground">
                                    Schulleitung:{' '}
                                </span>
                                {house.heads.length === 0
                                    ? 'noch nicht festgelegt'
                                    : house.heads
                                          .map((h) =>
                                              h.active
                                                  ? h.name
                                                  : `${h.name} (keine Rolle Schulleitung mehr)`,
                                          )
                                          .join(', ')}
                            </p>
                            <div className="flex flex-wrap gap-2">
                                {house.archived ? (
                                    <Button
                                        variant="outline"
                                        aria-label={`Schulhaus ${house.name} wieder aktivieren`}
                                        onClick={() =>
                                            router.post(
                                                `/verwaltung/sek-schulhaeuser/${house.id}/reaktivieren`,
                                                {
                                                    lock_version:
                                                        house.lock_version,
                                                },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        Wieder aktivieren
                                    </Button>
                                ) : (
                                    <>
                                        <Button
                                            variant="outline"
                                            aria-label={`Schulleitung für ${house.name} wählen`}
                                            onClick={() =>
                                                setHeadsDialog(house)
                                            }
                                        >
                                            Schulleitung
                                        </Button>
                                        <Button
                                            variant="outline"
                                            aria-label={`Klasse hinzufügen im Schulhaus ${house.name}`}
                                            onClick={() =>
                                                setClassDialog({
                                                    house,
                                                    sekClass: null,
                                                })
                                            }
                                        >
                                            Klasse hinzufügen
                                        </Button>
                                        <Button
                                            variant="outline"
                                            aria-label={`Schulhaus ${house.name} umbenennen`}
                                            onClick={() =>
                                                setHouseDialog(house)
                                            }
                                        >
                                            Umbenennen
                                        </Button>
                                        <Button
                                            variant="outline"
                                            aria-label={`Schulhaus ${house.name} ${house.has_classes ? 'archivieren' : 'löschen'}`}
                                            onClick={() =>
                                                setDeleteHouse(house)
                                            }
                                        >
                                            {house.has_classes
                                                ? 'Archivieren'
                                                : 'Löschen'}
                                        </Button>
                                    </>
                                )}
                            </div>
                        </>
                    }
                >
                    <TablePanel>
                        <Table scrollLabel={`Klassen – ${house.name}`}>
                            <TableCaption>
                                {`Klassen – ${house.name} (${kinder(house.assigned)} eingeteilt)`}
                            </TableCaption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead scope="col">Klasse</TableHead>
                                    <TableHead scope="col">Abteilung</TableHead>
                                    <TableHead scope="col">
                                        Klassenlehrperson
                                    </TableHead>
                                    <TableHead scope="col" numeric>
                                        Zugeteilte Kinder
                                    </TableHead>
                                    <TableHead scope="col">Aktion</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {house.classes.length === 0 ? (
                                    <TableEmpty colSpan={5}>
                                        Noch keine Klasse in dieser Einschulung.
                                    </TableEmpty>
                                ) : (
                                    house.classes.map((c) => (
                                        <TableRow key={c.id}>
                                            <TableHead scope="row">
                                                {c.name}
                                            </TableHead>
                                            <TableCell>
                                                {c.division
                                                    ? `Abteilung ${c.division}`
                                                    : 'gemischt'}
                                            </TableCell>
                                            <TableCell>
                                                {c.teacher_name ?? '–'}
                                            </TableCell>
                                            <TableCell numeric>
                                                {c.assigned}
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex flex-wrap gap-2">
                                                    <Button
                                                        variant="outline"
                                                        aria-label={`Klasse ${c.name} ändern`}
                                                        onClick={() =>
                                                            setClassDialog({
                                                                house,
                                                                sekClass: c,
                                                            })
                                                        }
                                                    >
                                                        Ändern
                                                    </Button>
                                                    {c.assigned > 0 ? (
                                                        // mit Kindern nicht löschbar: Grund statt Knopf
                                                        <span className="self-center text-sm text-muted-foreground">
                                                            {`Löschen erst ohne Kinder (${kinder(c.assigned)} zugeteilt)`}
                                                        </span>
                                                    ) : (
                                                        <Button
                                                            variant="outline"
                                                            aria-label={`Klasse ${c.name} löschen`}
                                                            onClick={() =>
                                                                setDeleteClass(
                                                                    c,
                                                                )
                                                            }
                                                        >
                                                            Löschen
                                                        </Button>
                                                    )}
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </TablePanel>
                </PageSection>
            ))}

            {houseDialog !== null ? (
                <HouseDialog
                    house={houseDialog === 'new' ? null : houseDialog}
                    onClose={() => setHouseDialog(null)}
                />
            ) : null}
            {headsDialog !== null ? (
                <HeadsDialog
                    house={headsDialog}
                    candidates={head_candidates}
                    onClose={() => setHeadsDialog(null)}
                />
            ) : null}
            {classDialog !== null ? (
                <ClassDialog
                    roundId={round.id}
                    house={classDialog.house}
                    sekClass={classDialog.sekClass}
                    divisions={divisions}
                    hint={class_name_hint}
                    onClose={() => setClassDialog(null)}
                />
            ) : null}
            <AlertDialog
                open={deleteHouse !== null}
                onOpenChange={(open) => (open ? null : setDeleteHouse(null))}
                title={
                    deleteHouse?.has_classes
                        ? 'Schulhaus archivieren?'
                        : 'Schulhaus löschen?'
                }
                description={
                    deleteHouse?.has_classes
                        ? `${deleteHouse.name} hat Klassen und wird deshalb archiviert: Es nimmt keine neuen Kinder auf, bestehende Einteilungen bleiben.`
                        : `${deleteHouse?.name ?? ''} wird endgültig gelöscht.`
                }
                confirmLabel={
                    deleteHouse?.has_classes ? 'Archivieren' : 'Löschen'
                }
                tone={deleteHouse?.has_classes ? 'default' : 'destructive'}
                onConfirm={() => {
                    if (deleteHouse) {
                        router.delete(
                            `/verwaltung/sek-schulhaeuser/${deleteHouse.id}?lock_version=${deleteHouse.lock_version}`,
                            { preserveScroll: true },
                        );
                    }
                    setDeleteHouse(null);
                }}
            />
            <AlertDialog
                open={deleteClass !== null}
                onOpenChange={(open) => (open ? null : setDeleteClass(null))}
                title="Klasse löschen?"
                description={`Die Klasse ${deleteClass?.name ?? ''} wird gelöscht.`}
                confirmLabel="Löschen"
                tone="destructive"
                onConfirm={() => {
                    if (deleteClass) {
                        router.delete(
                            `/verwaltung/sek-klassen/${deleteClass.id}?lock_version=${deleteClass.lock_version}`,
                            { preserveScroll: true },
                        );
                    }
                    setDeleteClass(null);
                }}
            />
            <AlertDialog
                open={copying}
                onOpenChange={(open) => (open ? null : setCopying(false))}
                title="Klassen übernehmen?"
                description={`Die Klassen aus «${previous_round?.name ?? ''}» werden in diese Einschulung übernommen (ohne Kinder). Klassen, die es hier schon gibt, und Klassen archivierter Schulhäuser werden übersprungen.`}
                confirmLabel="Übernehmen"
                onConfirm={() => {
                    router.post(
                        `/verwaltung/einschulungen/${round.id}/sek-klassen/uebernehmen`,
                        {},
                        { preserveScroll: true },
                    );
                    setCopying(false);
                }}
            />
        </AdminLayout>
    );
}
