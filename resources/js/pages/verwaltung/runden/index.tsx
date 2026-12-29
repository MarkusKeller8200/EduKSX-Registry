import { Head, useForm, usePage } from '@inertiajs/react';
import { Button, Card, Dialog } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { Plus } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { EarlierRounds } from '@/components/earlier-rounds';
import { PageSection, TablePanel } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';
import { EarlierRoundList, RoundCard } from '@/components/round-cards';
import { RoundFields, type RoundFormData } from '@/components/round-form';
import { RoundsTable } from '@/components/rounds-table';
import AdminLayout from '@/layouts/admin-layout';
import { splitRounds } from '@/lib/rounds';
import type { RoundSummary } from '@/lib/rounds';
import type { SharedProps } from '@/types/shared';

const DEADLINE_KEYS = [
    'placement_requests_due_on',
    'submission_due_on',
    'second_submission_due_on',
    'links_valid_until_on',
] as const;

type DeadlineKey = (typeof DEADLINE_KEYS)[number];

/**
 * V1 «Vorbereitung und Planung» (#155, Schritt 1 der Info-Seite «Schritte»): eine Karte je Schuljahr, abgeschlossene
 * zugeklappt unter «Frühere Schuljahre» (#925), «Neues Schuljahr anlegen» (Story B1). «Klassisch» behält Kopfband und
 * Tabelle. Die übrigen Bereiche stehen im Menü (#572).
 */
export default function RoundsIndex({
    rounds,
    nextSchoolYear,
    defaultReminderDays,
    defaultDeadlines,
}: {
    rounds: RoundSummary[];
    nextSchoolYear: number;
    defaultReminderDays: number | null;
    /** Vorgaben aus Administration › Einstellungen (#63); null = kein Vorschlag */
    defaultDeadlines: Record<DeadlineKey, string | null>;
}) {
    const { auth } = usePage<SharedProps>().props;
    const classic = useStil() === 'klassisch';
    const { current, earlier } = splitRounds(rounds);
    const canWrite = auth?.can['transition_rounds.write'] === true;
    // «Neues Schuljahr anlegen» im Menü des Schuljahrs öffnet das Formular direkt (#619)
    const [open, setOpen] = useState(
        () =>
            canWrite &&
            new URLSearchParams(window.location.search).get('neu') === '1',
    );
    const form = useForm<RoundFormData>({
        school_year_start: String(nextSchoolYear),
        name: '',
        submission_due_on: defaultDeadlines.submission_due_on ?? '',
        second_submission_due_on:
            defaultDeadlines.second_submission_due_on ?? '',
        links_valid_until_on: defaultDeadlines.links_valid_until_on ?? '',
        placement_requests_due_on:
            defaultDeadlines.placement_requests_due_on ?? '',
        reminder_days_before:
            defaultReminderDays === null ? '' : String(defaultReminderDays),
    });

    // Vorgaben gelten für nextSchoolYear; unveränderte ziehen beim Wechsel des Schuljahrs mit (#607)
    const [defaultsYear, setDefaultsYear] = useState(String(nextSchoolYear));
    const deadlineFor = (key: DeadlineKey, year: string) => {
        const value = defaultDeadlines[key];

        return value === null ? '' : year + value.slice(4);
    };
    const setField = (key: keyof RoundFormData, value: string) => {
        if (key !== 'school_year_start' || !/^20\d\d$/.test(value)) {
            form.setData(key, value);

            return;
        }
        const next = { ...form.data, school_year_start: value };
        for (const field of DEADLINE_KEYS) {
            if (next[field] === deadlineFor(field, defaultsYear)) {
                next[field] = deadlineFor(field, value);
            }
        }
        form.setData(next);
        setDefaultsYear(value);
    };

    const submit = () => {
        form.post('/verwaltung/einschulungen', {
            onSuccess: () => setOpen(false),
        });
    };

    const create = canWrite ? (
        <Button onClick={() => setOpen(true)}>
            <Plus className="size-4" aria-hidden />
            Neues Schuljahr anlegen
        </Button>
    ) : undefined;
    const empty =
        (earlier.length > 0
            ? 'Zurzeit läuft keine Einschulung. '
            : 'Noch keine Einschulung. ') +
        (canWrite
            ? 'Legen Sie das kommende Schuljahr mit «Neues Schuljahr anlegen» an.'
            : 'Das kommende Schuljahr legt die Schulverwaltung Sek oder die Administration an.');

    return (
        <AdminLayout>
            <Head title="Vorbereitung und Planung" />
            <PictureHero
                title="Vorbereitung und Planung"
                picture="planning"
                badges={
                    <p className={classic ? 'text-sm' : undefined}>
                        Pro Schuljahr gibt es eine Einschulung.
                    </p>
                }
                action={classic ? create : undefined}
            />
            {classic ? (
                <PageSection
                    title="Schuljahre"
                    panel={false}
                    description={
                        <p>
                            Über «Ablauf» sehen Sie den Stand der einzelnen
                            Schritte.
                        </p>
                    }
                >
                    <TablePanel>
                        <RoundsTable
                            title="Schuljahre"
                            rounds={current}
                            empty={empty}
                        />
                    </TablePanel>
                </PageSection>
            ) : (
                <section
                    aria-labelledby="schuljahre"
                    className="flex flex-col gap-4"
                >
                    <div className="flex min-h-9 flex-wrap items-center justify-between gap-x-4 gap-y-3">
                        <h2
                            id="schuljahre"
                            className="font-title text-2xl font-bold"
                        >
                            Schuljahre
                        </h2>
                        {create}
                    </div>
                    {current.length === 0 ? (
                        <Card className="p-4 sm:p-6">
                            <p>{empty}</p>
                        </Card>
                    ) : (
                        current.map((round) => (
                            <RoundCard key={round.id} round={round} />
                        ))
                    )}
                </section>
            )}
            {earlier.length > 0 ? (
                <EarlierRounds count={earlier.length}>
                    {classic ? (
                        <RoundsTable
                            title="Frühere Schuljahre"
                            rounds={earlier}
                        />
                    ) : (
                        <EarlierRoundList rounds={earlier} />
                    )}
                </EarlierRounds>
            ) : null}
            <Dialog
                open={open}
                onOpenChange={setOpen}
                title="Neues Schuljahr anlegen"
                description="Eine Einschulung je Schuljahr. Status zuerst «Vorbereitet»."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Abbrechen
                        </Button>
                        <Button onClick={submit} loading={form.processing}>
                            Anlegen
                        </Button>
                    </>
                }
            >
                <p className="mb-4 text-sm text-muted-foreground">
                    Die übrigen Termine des Terminplans, die hier nicht stehen,
                    kommen aus den Standardwerten (Einstellungen ›
                    Stufenübertritt). Sie lassen sich danach unter «Terminplan
                    bearbeiten» ändern.
                </p>
                <RoundFields
                    data={form.data}
                    errors={form.errors}
                    setData={setField}
                />
            </Dialog>
        </AdminLayout>
    );
}
