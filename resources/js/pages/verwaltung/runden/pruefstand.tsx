import { Head, usePage } from '@inertiajs/react';
import { Alert, Badge } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { PageSection } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';
import { REVIEW_STATUS, REVIEW_STATUSES } from '@/components/review-badge';
import {
    ReviewFigures,
    ReviewPanel,
    ReviewTable,
} from '@/components/review-list';
import { RoundPicker } from '@/components/round-picker';
import { RuleDetails } from '@/components/rule-notes';
import { useReviewList } from '@/hooks/use-review-list';
import AdminLayout from '@/layouts/admin-layout';
import type { ReviewRow, ReviewSelection } from '@/types/form-review';
import type { SharedProps } from '@/types/shared';

const RULES = [
    ...REVIEW_STATUSES.map(
        (state) =>
            `${REVIEW_STATUS[state].label}: ${REVIEW_STATUS[state].meaning}`,
    ),
    'Eine Rückfrage öffnet das Formular wieder. Die Klassenlehrperson sieht sie beim Kind und erhält am nächsten Morgen eine E-Mail ohne Angaben zum Kind.',
];

/**
 * Zuteilungsentscheid 1 (#113, #691): Arbeitsliste der Schulverwaltung Sek für die eingereichten Übertrittsformulare.
 * Geprüft wird beim Kind; dort führt der Prüfmodus durch die Formulare der gewählten Liste.
 */
export default function FormReviewList({
    round,
    rounds,
    selection,
    students,
}: {
    round: { id: string; name: string; closed: boolean };
    rounds: { id: string; school_year: string }[];
    selection: ReviewSelection;
    students: ReviewRow[];
}) {
    const { auth } = usePage<SharedProps>().props;
    const classic = useStil() === 'klassisch';
    const list = useReviewList(round.id, students, selection);
    const editable =
        auth?.can['transition_rounds.write'] === true && !round.closed;

    return (
        <AdminLayout>
            <Head title={`Zuteilungsentscheid 1 – ${round.name}`} />
            <PictureHero
                eyebrow={round.name}
                title="Zuteilungsentscheid 1"
                page="decision_1"
                back={{ href: '/verwaltung/zuteilung', label: 'Zuteilung' }}
                badges={
                    classic ? (
                        REVIEW_STATUSES.map((state) => (
                            <Badge key={state} variant="outline">
                                {list.count(state)} {REVIEW_STATUS[state].label}
                            </Badge>
                        ))
                    ) : (
                        <p>Prüfstand der Übertrittsformulare</p>
                    )
                }
                tools={
                    <RoundPicker
                        rounds={rounds}
                        current={round.id}
                        href={(id) =>
                            `/verwaltung/einschulungen/${id}/pruefstand`
                        }
                    />
                }
            />
            {round.closed ? (
                <Alert variant="info">
                    Die Einschulung ist abgeschlossen. Der Prüfstand ist nur
                    noch lesbar.
                </Alert>
            ) : null}
            {classic ? (
                <PageSection
                    number={1}
                    title="Prüfstand der Übertrittsformulare"
                    panel={false}
                    description={RULES.map((rule) => (
                        <p key={rule}>{rule}</p>
                    ))}
                >
                    <ReviewTable list={list} editable={editable} />
                </PageSection>
            ) : (
                <>
                    <ReviewFigures list={list} />
                    <ReviewPanel list={list} editable={editable} />
                    <RuleDetails
                        title="Was die Status bedeuten"
                        rules={RULES}
                    />
                </>
            )}
        </AdminLayout>
    );
}
