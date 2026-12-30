import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Field,
    NativeSelect,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
    buttonClasses,
} from '@eduksx/ui';
import { Check, TriangleAlert } from '@eduksx/ui/lucide';
import { useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import {
    AssignmentViews,
    NoHousesNotice,
    assignmentPath,
} from '@/components/assignment-parts';
import { HouseLabel } from '@/components/house-label';
import { PageSection, TablePanel } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';
import {
    AdoptDialog,
    CreateVariant,
    DeviationList,
    LeftHouse,
    learnerAt,
} from '@/components/variant-parts';
import AdminLayout from '@/layouts/admin-layout';
import { ORIGINS, planResult, variantName } from '@/lib/assignment-variants';
import type { Plan, PlanResult } from '@/lib/assignment-variants';
import { indexAssignment, wishTitle } from '@/lib/placement-check';
import type { AssignmentBoard, VariantPlan } from '@/types/class-assignment';
import { formatDate } from '@/types/shared';

/** Zahl, die 0 sein sollte: mit Symbol, nie nur Farbe */
function Problems({ count }: { count: number }) {
    return count === 0 ? (
        <span className="inline-flex items-center gap-1.5">
            <Check className="size-4 text-success" aria-hidden />0
        </span>
    ) : (
        <span className="inline-flex items-center gap-1.5 font-semibold">
            <TriangleAlert className="size-4 text-warning" aria-hidden />
            {count}
        </span>
    );
}

const RULE = 'Abweichung von der Schulhausregel';

const FACTS: { label: string; value: (r: PlanResult) => ReactNode }[] = [
    { label: 'Mit Klasse', value: (r) => r.withClass },
    {
        label: 'Ohne Klasse',
        value: (r) => <Problems count={r.houseOnly + r.unassigned} />,
    },
    {
        label: 'Klassengrösse',
        value: (r) =>
            Number.isFinite(r.smallest)
                ? `${r.smallest} bis ${r.largest}`
                : '–',
    },
    {
        label: 'Klassen über den Plätzen',
        value: (r) => <Problems count={r.overbooked.length} />,
    },
    {
        label: 'Wünsche erfüllt',
        value: (r) =>
            r.wishes.total === 0
                ? '–'
                : `${r.wishes.met} von ${r.wishes.total}`,
    },
    {
        label: 'Wünsche nicht erfüllt',
        value: (r) => <Problems count={r.wishes.missed} />,
    },
    {
        label: 'davon «nicht zusammen» verletzt',
        value: (r) => <Problems count={r.separations} />,
    },
    {
        label: 'Abteilung passt nicht zur Klasse',
        value: (r) => <Problems count={r.otherDivision.length} />,
    },
    {
        label: RULE,
        value: (r) => <Problems count={r.otherHouse.length} />,
    },
];

/**
 * Varianten der Klasseneinteilung vergleichen (#757): Auswirkungen auf Klassengrössen, Wünsche und Regeln nebeneinander, dann
 * eine davon verbindlich übernehmen. Gezählt wird mit denselben Prüfungen wie in der visuellen Einteilung.
 */
export default function ClassAssignmentVariants({
    variants,
    scope,
    scopes,
    ...board
}: AssignmentBoard & {
    variants: VariantPlan[];
    /** Schulhaus, dessen Varianten die Seite zeigt (#801); null = ganze Schule */
    scope: string | null;
    scopes: { id: string | null; name: string }[];
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const { round, students, houses } = board;
    const [adopting, setAdopting] = useState<Plan | null>(null);
    const [deleting, setDeleting] = useState<VariantPlan | null>(null);
    const path = assignmentPath(round.id);
    const error = Object.values(errors)[0];
    const house = scopes.find((s) => s.id === scope && s.id !== null) ?? null;
    // Die Verwaltung legt nur Varianten der ganzen Schule an, eine Schulleitung nur solche ihres Schulhauses
    const canCreate = house === null || scopes.every((s) => s.id !== null);
    // Regeln in andere Schulhäuser zeigt die Variante eines Schulhauses nicht
    const facts = house ? FACTS.filter(({ label }) => label !== RULE) : FACTS;

    const { index, plans } = useMemo(() => {
        const found = indexAssignment(students, houses);
        const all: Plan[] = [
            {
                id: 'aktuell',
                variant: null,
                title: 'Aktuell',
                placeOf: (id) => found.students.get(id),
            },
            ...variants.map((variant): Plan => ({
                id: variant.id,
                variant,
                title: `Variante ${variant.label}`,
                // ohne massgebende Zuteilung bleibt die gültige Einteilung auch bei der Übernahme
                placeOf: (id) => {
                    const learner = found.students.get(id);

                    return learner?.eligible === false
                        ? learner
                        : variant.places[id];
                },
            })),
        ];

        return {
            index: found,
            plans: all.map((plan) => ({
                plan,
                result: planResult(plan, students, found),
            })),
        };
    }, [students, houses, variants]);

    const head = (label: string) => (
        <TableHeader>
            <TableRow>
                <TableHead scope="col">{label}</TableHead>
                {plans.map(({ plan }) => (
                    <TableHead key={plan.id} scope="col">
                        {plan.title}
                    </TableHead>
                ))}
            </TableRow>
        </TableHeader>
    );

    return (
        <AdminLayout>
            <Head title={`Varianten – ${round.name}`} />
            <PictureHero
                eyebrow={round.name}
                title="Varianten vergleichen"
                page="assignment_variants"
                back={{
                    href: `/verwaltung/einschulungen/${round.id}`,
                    label: 'Zur Einschulung',
                }}
            />
            <div className="flex flex-wrap items-end justify-between gap-4">
                <AssignmentViews
                    roundId={round.id}
                    current="variants"
                    variants
                    houseId={scope ?? undefined}
                />
                {scopes.length > 1 ? (
                    <Field label="Varianten für">
                        <NativeSelect
                            value={scope ?? ''}
                            onChange={(e) =>
                                router.visit(
                                    `${path}/varianten${e.target.value ? `?schulhaus=${e.target.value}` : ''}`,
                                )
                            }
                        >
                            {scopes.map(({ id, name }) => (
                                <option key={id ?? ''} value={id ?? ''}>
                                    {name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                ) : null}
            </div>
            {error ? (
                <Alert variant="destructive" announce>
                    {error}
                </Alert>
            ) : null}
            <NoHousesNotice roundId={round.id} houses={houses} />
            {round.completed_at ? (
                <Alert variant="info">
                    {`Einteilung abgeschlossen am ${formatDate(round.completed_at)}. Varianten sind nicht mehr möglich; Umteilungen gehen in der Listenansicht oder der visuellen Einteilung.`}
                </Alert>
            ) : canCreate ? (
                <CreateVariant
                    roundId={round.id}
                    house={house}
                    full={variants.length >= 5}
                />
            ) : (
                <Alert variant="info">
                    {`Hier lassen sich die Varianten für ${house.name} ansehen, ändern und übernehmen. Neue legt eine Schulleitung dieses Schulhauses an, Varianten für alle entstehen unter «Ganze Schule».`}
                </Alert>
            )}
            {house ? (
                <p className="text-sm">
                    {`Gezeigt sind nur Lernende von ${house.name} und jene ohne Schulhaus. Eine Übernahme ändert nur dieses Schulhaus.`}
                </p>
            ) : null}
            {variants.map((v) => (
                <LeftHouse key={v.id} variant={v} />
            ))}
            {variants.length > 0 ? (
                <>
                    <PageSection title="Auswirkungen" panel={false}>
                        <TablePanel>
                            <Table scrollLabel="Auswirkungen der Varianten">
                                <TableCaption className="sr-only">
                                    Auswirkungen der aktuellen Einteilung und
                                    der Varianten
                                </TableCaption>
                                {head('Auswirkung')}
                                <TableBody>
                                    <TableRow>
                                        <TableHead scope="row">
                                            Entstanden aus
                                        </TableHead>
                                        {plans.map(
                                            ({ plan: { id, variant } }) => (
                                                <TableCell key={id}>
                                                    {variant ? (
                                                        <>
                                                            {
                                                                ORIGINS[
                                                                    variant
                                                                        .origin
                                                                ]
                                                            }
                                                            <span className="block text-sm text-muted-foreground">
                                                                {formatDate(
                                                                    variant.created_at,
                                                                )}
                                                            </span>
                                                        </>
                                                    ) : (
                                                        <Badge variant="secondary">
                                                            gilt
                                                        </Badge>
                                                    )}
                                                </TableCell>
                                            ),
                                        )}
                                    </TableRow>
                                    {facts.map(({ label, value }) => (
                                        <TableRow key={label}>
                                            <TableHead scope="row">
                                                {label}
                                            </TableHead>
                                            {plans.map(({ plan, result }) => (
                                                <TableCell key={plan.id}>
                                                    {value(result)}
                                                </TableCell>
                                            ))}
                                        </TableRow>
                                    ))}
                                    <TableRow>
                                        <TableHead scope="row">
                                            Aktionen
                                        </TableHead>
                                        {plans.map(({ plan }) => (
                                            <TableCell
                                                key={plan.id}
                                                className="align-top"
                                            >
                                                <div className="flex w-36 flex-col gap-2 *:w-full">
                                                    <Link
                                                        href={`${path}/planer${plan.variant ? `?variante=${plan.id}` : ''}`}
                                                        className={buttonClasses(
                                                            {
                                                                variant:
                                                                    'outline',
                                                                size: 'sm',
                                                            },
                                                        )}
                                                        aria-label={`${plan.title} bearbeiten`}
                                                    >
                                                        Bearbeiten
                                                    </Link>
                                                    {plan.variant ? (
                                                        <>
                                                            <Button
                                                                size="sm"
                                                                aria-label={`${plan.title} übernehmen`}
                                                                onClick={() =>
                                                                    setAdopting(
                                                                        plan,
                                                                    )
                                                                }
                                                            >
                                                                Übernehmen …
                                                            </Button>
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                aria-label={`${plan.title} löschen`}
                                                                onClick={() =>
                                                                    setDeleting(
                                                                        plan.variant,
                                                                    )
                                                                }
                                                            >
                                                                Löschen
                                                            </Button>
                                                        </>
                                                    ) : null}
                                                </div>
                                            </TableCell>
                                        ))}
                                    </TableRow>
                                </TableBody>
                            </Table>
                        </TablePanel>
                    </PageSection>
                    <PageSection title="Klassengrössen" panel={false}>
                        <TablePanel>
                            <Table scrollLabel="Klassengrössen der Varianten">
                                <TableCaption className="sr-only">
                                    Lernende je Klasse
                                </TableCaption>
                                {head('Klasse')}
                                <TableBody>
                                    {[...index.classes.values()].map((c) => (
                                        <TableRow key={c.id}>
                                            <TableHead scope="row">
                                                {c.name}{' '}
                                                <span className="font-normal">
                                                    <HouseLabel
                                                        name={c.house.name}
                                                    />
                                                </span>
                                                <span className="block text-sm font-normal text-muted-foreground">
                                                    {`${c.division ? `Abteilung ${c.division}` : 'gemischt'}${c.seats === null ? '' : `, ${c.seats} Plätze`}`}
                                                </span>
                                            </TableHead>
                                            {plans.map(({ plan, result }) => {
                                                const count =
                                                    result.sizes[`c:${c.id}`] ??
                                                    0;

                                                return (
                                                    <TableCell key={plan.id}>
                                                        {c.seats !== null &&
                                                        count > c.seats ? (
                                                            <span className="inline-flex items-center gap-1.5 font-semibold">
                                                                <TriangleAlert
                                                                    className="size-4 text-warning"
                                                                    aria-hidden
                                                                />
                                                                {`${count}, ${count - c.seats} zu viel`}
                                                            </span>
                                                        ) : (
                                                            count
                                                        )}
                                                    </TableCell>
                                                );
                                            })}
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </TablePanel>
                    </PageSection>
                    <PageSection
                        title="Nicht erfüllt, im Einzelnen"
                        panel={false}
                    >
                        {plans.map(({ plan, result }) => {
                            const total =
                                result.missed.length +
                                result.otherDivision.length +
                                result.otherHouse.length;

                            return (
                                <details
                                    key={plan.id}
                                    className="rounded-lg border border-border bg-card p-4"
                                >
                                    <summary className="cursor-pointer font-semibold">
                                        {`${plan.title}: ${total === 0 ? 'nichts offen' : total}`}
                                    </summary>
                                    <div className="mt-3 grid gap-4 text-sm md:grid-cols-3">
                                        <DeviationList
                                            title="Wünsche"
                                            items={result.missed.map((w) => ({
                                                id: w.id,
                                                text: `${w.student}: ${wishTitle(w, index)}`,
                                            }))}
                                        />
                                        <DeviationList
                                            title="Abteilung"
                                            items={result.otherDivision.map(
                                                (s) =>
                                                    learnerAt(s, plan, index),
                                            )}
                                        />
                                        <DeviationList
                                            title="Schulhausregel"
                                            items={result.otherHouse.map((s) =>
                                                learnerAt(s, plan, index),
                                            )}
                                        />
                                    </div>
                                </details>
                            );
                        })}
                    </PageSection>
                </>
            ) : null}
            {adopting ? (
                <AdoptDialog
                    plan={adopting}
                    students={students}
                    index={index}
                    overbooked={
                        plans.find(({ plan }) => plan.id === adopting.id)
                            ?.result.overbooked ?? []
                    }
                    onClose={() => setAdopting(null)}
                />
            ) : null}
            <AlertDialog
                open={deleting !== null}
                onOpenChange={(open) => (open ? undefined : setDeleting(null))}
                title={`${deleting ? variantName(deleting) : 'Variante'} löschen?`}
                description="Der Entwurf wird endgültig gelöscht. Die aktuelle Einteilung bleibt unverändert."
                confirmLabel="Löschen"
                tone="destructive"
                onConfirm={() => {
                    router.delete(
                        `/verwaltung/klassenvarianten/${deleting?.id}`,
                        { preserveScroll: true },
                    );
                    setDeleting(null);
                }}
            />
        </AdminLayout>
    );
}
