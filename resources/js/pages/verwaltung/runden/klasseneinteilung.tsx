import { Head, usePage } from '@inertiajs/react';
import { Alert } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { AssignmentCampus } from '@/components/assignment-campus';
import { AssignmentClassic } from '@/components/assignment-classic';
import {
    AssignmentFigures,
    AssignmentNotes,
    AssignmentViews,
    CompleteBar,
    NoHousesNotice,
} from '@/components/assignment-parts';
import { PictureHero } from '@/components/picture-hero';
import { useAssignmentList } from '@/hooks/use-assignment-list';
import AdminLayout from '@/layouts/admin-layout';
import type {
    AssignmentBoard,
    AssignmentFilters,
} from '@/types/class-assignment';

/**
 * «Lernende einteilen», Listenansicht (#31, #705, #754): nur mit «Einteilen» und «Zuteilung lesen» (Auflage 522). Filter,
 * Auswahl und Speichern für beide Stile aus `useAssignmentList`. Vor dem Speichern zeigt die Seite, was die Wahl bewirkt;
 * gesperrt wird nichts. Wer noch keine massgebende Zuteilung hat, erscheint nur als Zahl.
 */
export default function ClassAssignment({
    filters,
    ...board
}: AssignmentBoard & { filters: AssignmentFilters }) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const classic = useStil() === 'klassisch';
    const list = useAssignmentList(board, filters);
    const { round } = board;
    const error = Object.values(errors)[0];

    return (
        <AdminLayout>
            <Head title={`Lernende einteilen – ${round.name}`} />
            <PictureHero
                eyebrow={round.name}
                title="Lernende einteilen"
                page="assignment"
                back={{
                    href: `/verwaltung/einschulungen/${round.id}`,
                    label: 'Zur Einschulung',
                }}
            />
            <AssignmentViews
                roundId={round.id}
                current="list"
                variants={board.can_variants}
            />
            {error ? (
                <Alert variant="destructive" announce>
                    {error}
                </Alert>
            ) : null}
            <NoHousesNotice roundId={round.id} houses={board.houses} />
            <AssignmentFigures
                counts={board.counts}
                active={list.filters.state}
                compact={!classic}
                onSelect={(state) => list.setFilter({ state, class: '' })}
            />
            {classic ? (
                <>
                    <AssignmentNotes board={board} />
                    <AssignmentClassic board={board} list={list} />
                </>
            ) : (
                <>
                    <AssignmentCampus board={board} list={list} />
                    {/* unter der Liste, damit sie auf dem ersten Bildschirm beginnt (#860) */}
                    <AssignmentNotes board={board} />
                </>
            )}
            <CompleteBar board={board} />
        </AdminLayout>
    );
}
