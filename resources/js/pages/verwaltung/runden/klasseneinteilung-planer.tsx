import { Head, router, usePage } from '@inertiajs/react';
import { Alert, Field, NativeSelect } from '@eduksx/ui';
import {
    AssignmentNotes,
    AssignmentViews,
    NoHousesNotice,
    assignmentPath,
} from '@/components/assignment-parts';
import { ClassPlanner } from '@/components/class-planner';
import { PictureHero } from '@/components/picture-hero';
import { LeftHouse } from '@/components/variant-parts';
import AdminLayout from '@/layouts/admin-layout';
import { ORIGINS, variantName } from '@/lib/assignment-variants';
import type { AssignmentBoard, Variant } from '@/types/class-assignment';
import { formatDate } from '@/types/shared';

/** «Lernende einteilen», visuelle Einteilung (#756), für die gültige Einteilung oder eine Variante (#757) */
export default function ClassAssignmentPlanner({
    variant,
    variants,
    ...board
}: AssignmentBoard & { variant: Variant | null; variants: Variant[] }) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const { round, houses } = board;
    const error = Object.values(errors)[0];
    const path = `${assignmentPath(round.id)}/planer`;

    return (
        <AdminLayout>
            <Head title={`Visuelle Einteilung – ${round.name}`} />
            <PictureHero
                eyebrow={round.name}
                title="Lernende einteilen"
                page="assignment"
                back={{
                    href: `/verwaltung/einschulungen/${round.id}`,
                    label: 'Zur Einschulung',
                }}
            />
            <div className="flex flex-wrap items-end justify-between gap-4">
                <AssignmentViews
                    roundId={round.id}
                    current="board"
                    variants={board.can_variants}
                    houseId={variant?.house?.id}
                />
                {variants.length > 0 ? (
                    <Field label="Bearbeitet wird">
                        <NativeSelect
                            value={variant?.id ?? ''}
                            onChange={(e) =>
                                router.visit(
                                    e.target.value
                                        ? `${path}?variante=${e.target.value}`
                                        : path,
                                )
                            }
                        >
                            <option value="">Aktuelle Einteilung</option>
                            {variants.map((v) => (
                                <option key={v.id} value={v.id}>
                                    {`${variantName(v)} (${ORIGINS[v.origin]})`}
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
            {variant ? (
                <Alert
                    variant="info"
                    title={`${variantName(variant)}: Entwurf`}
                >
                    Verschiebungen hier ändern die aktuelle Einteilung nicht.
                    Verbindlich wird die Variante erst, wenn sie unter
                    «Varianten» übernommen wird.
                    {variant.house
                        ? ' Sie zeigt nur Lernende dieses Schulhauses und jene ohne Schulhaus. Wer im Schulhaus eingeteilt ist, bleibt dort.'
                        : ''}
                </Alert>
            ) : round.completed_at ? (
                <Alert variant="info">
                    {`Einteilung abgeschlossen am ${formatDate(round.completed_at)}. Umteilungen bleiben möglich und werden als «nach Abschluss geändert» markiert.`}
                </Alert>
            ) : null}
            {variant ? <LeftHouse variant={variant} /> : null}
            <NoHousesNotice roundId={round.id} houses={houses} />
            <AssignmentNotes board={board} />
            <ClassPlanner
                key={variant?.id ?? 'aktuell'}
                board={board}
                variant={variant}
            />
        </AdminLayout>
    );
}
