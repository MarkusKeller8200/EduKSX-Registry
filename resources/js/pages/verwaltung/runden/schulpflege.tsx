import { Head } from '@inertiajs/react';
import { Alert, AlertDialog } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { useState } from 'react';
import { BoardCasesClassic } from '@/components/board-cases-classic';
import {
    HearingDeleteDialog,
    HearingInviteDialog,
} from '@/components/board-hearing';
import { BoardStepForm } from '@/components/board-step-form';
import {
    BoardCaseList,
    BoardFilters,
    NoCases,
    StepPanel,
    stepTitle,
} from '@/components/board-timeline';
import { ReferralPanel } from '@/components/referral-panel';
import { ChoiceGroup } from '@/components/choice-group';
import { InputWindow } from '@/components/input-window';
import { SplitPane } from '@/components/split-pane';
import { PictureHero } from '@/components/picture-hero';
import { RoundPicker } from '@/components/round-picker';
import { RuleDetails } from '@/components/rule-notes';
import { STEP_HEADING, useBoardCases } from '@/hooks/use-board-cases';
import AdminLayout from '@/layouts/admin-layout';
import type {
    BoardCase,
    ReferralOverview,
    SchoolModel,
    StepKey,
} from '@/types/board-case';

const RULES = [
    'Begründung, Akten und Inhalt der Anhörung bleiben bei der Schulpflege.',
    'Der geplante Termin mit den Eingeladenen wird gelöscht, sobald der Entscheid erfasst ist. Das Datum der durchgeführten Anhörung bleibt.',
    'Ändert der Rekursentscheid die Zuteilung, gilt die neue Abteilung als massgebend.',
];

/**
 * Schulpflege und Rekurse (#706, U92): je Kind der Verfahrensverlauf von der Überweisung bis zum Rekursentscheid, daneben
 * die Eingaben des gewählten Schritts. Stil «Klassisch» mit der ursprünglichen Tabelle, Eingaben in der Detailansicht.
 * Seite nur mit «Zuteilung lesen»; Erfassen und Angaben zur Anhörung nur mit dem Recht für die Schulpflege.
 */
export default function BoardCases({
    round,
    rounds,
    cases,
    referrals,
    can_write: canWrite,
    places,
    school_model: model,
}: {
    round: { id: string; name: string };
    rounds: { id: string; school_year: string }[];
    cases: BoardCase[];
    referrals: ReferralOverview;
    can_write: boolean;
    places: string[];
    school_model: SchoolModel;
}) {
    const classic = useStil() === 'klassisch';
    const state = useBoardCases(cases);
    const [sheet, setSheet] = useState(false);
    const [inviting, setInviting] = useState<string | null>(null);
    const [deleting, setDeleting] = useState<string | null>(null);
    const [failed, setFailed] = useState<string | null>(null);
    const byId = (id: string | null) => cases.find((c) => c.id === id) ?? null;
    const { current, currentStep } = state;

    const form =
        current && currentStep ? (
            <BoardStepForm
                row={current}
                step={currentStep}
                model={model}
                places={places}
                onSaved={() => state.saved(current.id)}
                onInvite={() => setInviting(current.id)}
                onDelete={() => setDeleting(current.id)}
                onDirty={state.setDirty}
            />
        ) : null;
    const openSheet = (row: BoardCase, step: StepKey) => {
        state.selectStep(row.id, step);
        setSheet(true);
    };

    return (
        <AdminLayout>
            <Head title={`Schulpflege und Rekurse – ${round.name}`} />
            <PictureHero
                eyebrow={round.name}
                title="Schulpflege und Rekurse"
                page="board"
                back={{ href: '/verwaltung/zuteilung', label: 'Zuteilung' }}
                tools={
                    <RoundPicker
                        rounds={rounds}
                        current={round.id}
                        href={(id) =>
                            `/verwaltung/einschulungen/${id}/schulpflege`
                        }
                    />
                }
            />
            {failed ? (
                <Alert variant="destructive" announce>
                    {failed}
                </Alert>
            ) : null}
            <ReferralPanel
                roundId={round.id}
                referrals={referrals}
                classic={classic}
            />
            {classic ? (
                <BoardCasesClassic
                    total={cases.length}
                    state={state}
                    canWrite={canWrite}
                    onEdit={(row) =>
                        openSheet(row, row.current_step ?? 'decision')
                    }
                    onHearing={(row) => openSheet(row, 'hearing')}
                    onInvite={(row) => setInviting(row.id)}
                    onDelete={(row) => setDeleting(row.id)}
                    rules={RULES}
                />
            ) : cases.length === 0 ? (
                <NoCases />
            ) : (
                <>
                    <BoardFilters state={state} canWrite={canWrite} />
                    <SplitPane
                        name="schulpflege"
                        defaultSize={50}
                        start={
                            <BoardCaseList state={state} canWrite={canWrite} />
                        }
                        end={
                            canWrite && current ? (
                                <StepPanel
                                    row={current}
                                    step={currentStep}
                                    onClose={() => state.closeStep()}
                                >
                                    {form}
                                </StepPanel>
                            ) : null
                        }
                    />
                    <RuleDetails title="Angaben und Löschung" rules={RULES} />
                </>
            )}
            {classic && canWrite ? (
                <InputWindow
                    open={sheet && current !== null}
                    onOpenChange={(open) =>
                        open ? null : state.closeStep(() => setSheet(false))
                    }
                    title={current?.display_name ?? ''}
                    description={
                        current
                            ? `Klasse ${current.class} · ${current.status_label}`
                            : undefined
                    }
                    size="lg"
                >
                    {current ? (
                        <div className="flex flex-col gap-6">
                            <ChoiceGroup
                                legend="Schritt"
                                name="schritt"
                                value={currentStep?.key ?? ''}
                                options={current.steps
                                    .filter((s) => s.open)
                                    .map((s) => ({
                                        value: s.key,
                                        label: s.label,
                                    }))}
                                onChange={(key) =>
                                    state.selectStep(current.id, key as StepKey)
                                }
                            />
                            <h3
                                id={STEP_HEADING}
                                tabIndex={-1}
                                className="rounded-sm border-t border-border pt-5 text-lg font-semibold"
                            >
                                {currentStep
                                    ? stepTitle(current, currentStep.key)
                                    : 'Kein offener Schritt'}
                            </h3>
                            {form}
                        </div>
                    ) : null}
                </InputWindow>
            ) : null}
            <HearingInviteDialog
                row={byId(inviting)}
                onClose={() => {
                    setFailed(null);
                    setInviting(null);
                }}
                onError={setFailed}
            />
            <HearingDeleteDialog
                row={byId(deleting)}
                onClose={() => {
                    setFailed(null);
                    setDeleting(null);
                }}
                onError={setFailed}
            />
            <AlertDialog
                open={state.discard.open}
                onOpenChange={(open) => (open ? null : state.discard.cancel())}
                title="Änderungen verwerfen?"
                description="Die Eingaben sind noch nicht gespeichert."
                confirmLabel="Verwerfen"
                cancelLabel="Weiter bearbeiten"
                tone="destructive"
                onConfirm={state.discard.confirm}
            />
        </AdminLayout>
    );
}
