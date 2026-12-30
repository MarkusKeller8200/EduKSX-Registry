import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    Button,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
    buttonClasses,
} from '@eduksx/ui';
import { ButtonRow, useStil } from '@eduksx/ui/experimental';
import {
    ArrowRight,
    Check,
    Info,
    Layers,
    Network,
    School,
} from '@eduksx/ui/lucide';
import { useState } from 'react';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { HouseFlow } from '@/components/house-flow';
import { HouseLabel } from '@/components/house-label';
import {
    CapacityNote,
    DivisionShortages,
    ClassSizesDialog,
    ColorDialog,
    HouseCard,
    NoRuleCard,
    RuleSelect,
    TakenBadge,
    deviatingText,
} from '@/components/house-rule-parts';
import { IconCard } from '@/components/icon-card';
import { PageSection, SectionNote } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';
import { SaveButton } from '@/components/save-button';
import { TextLink } from '@/components/text-link';
import { useFooterHeight } from '@/hooks/use-footer-height';
import AdminLayout from '@/layouts/admin-layout';
import { BUTTON_COLUMNS } from '@/lib/button-columns';
import { forecast, suggestion, takeOver, totalOf } from '@/lib/house-forecast';
import type {
    Elsewhere,
    RuleHouse,
    RuleSchool,
    Rules,
    SchoolCounts,
} from '@/lib/house-forecast';
import type { SharedProps } from '@/types/shared';

type Props = {
    round: { id: string; name: string; status: string; lock_version: number };
    schools: RuleSchool[];
    without_school: SchoolCounts;
    elsewhere: Elsewhere;
    houses: RuleHouse[];
    divisions: string[];
    class_sizes: Record<string, number>;
    previous: { name: string; rules: Rules } | null;
    can_manage: boolean;
};

const SUGGESTION_NOTE =
    'Die Vorschläge gelten nur für Kinder ohne Einteilung. Bestehende Einteilungen bleiben unverändert.';

/**
 * Schulhausregeln (#223, neu gestaltet mit Prognose, Plätzen, Farben und Verteilung #709): Regel je Primarschulhaus, nur
 * als Vorschlag für «Lernende einteilen». Prognose und Verteilung folgen der Auswahl auf dem Bildschirm, gespeichert wird
 * erst mit «Regeln speichern». Nur Anzahlen, keine Namen. Mit einem einzigen Standort braucht es keine Regel.
 */
export default function SchoolHouseRules({
    round,
    schools,
    without_school: withoutSchool,
    elsewhere,
    houses,
    divisions,
    class_sizes: sizes,
    previous,
    can_manage: manage,
}: Props) {
    const { features, auth } = usePage<SharedProps>().props;
    const footerHeight = useFooterHeight();
    const classic = useStil() === 'klassisch';
    const closed = round.status === 'closed';
    // Ändern nur die Verwaltung (#439)
    const locked = closed || !manage;
    const form = useForm<{ rules: Rules }>({
        rules: Object.fromEntries(schools.map((s) => [s.id, s.house_id ?? ''])),
    });
    const rules = form.data.rules;
    const error = (form.errors as Record<string, string | undefined>).rules;
    const [taken, setTaken] = useState<Set<string>>(new Set());
    const [notice, setNotice] = useState<string | null>(null);
    const [colorOf, setColorOf] = useState<RuleHouse | null>(null);
    const [sizesOpen, setSizesOpen] = useState(false);

    const active = houses.filter((h) => !h.archived);
    // eine Regel auf ein archiviertes Schulhaus schlägt nichts vor und zählt darum nicht
    const withRule = schools.filter(
        (s) => suggestion(rules, houses, s.id) !== null,
    ).length;
    const note =
        elsewhere === null
            ? SUGGESTION_NOTE
            : `${SUGGESTION_NOTE} Je Primarschulhaus zählen nur Kinder, die Sie sehen; andere Schulhäuser erscheinen nur mit der Gesamtzahl.`;
    const changed = schools.some(
        (s) => (rules[s.id] ?? '') !== (s.house_id ?? ''),
    );
    const result = forecast(
        schools,
        withoutSchool,
        houses,
        rules,
        sizes,
        elsewhere,
    );
    const deviating = result.houses.reduce((n, h) => n + h.deviating, 0);
    const canAssign = features?.class_assignment === true;
    const ruleCount = `${withRule} von ${schools.length} Primarschulhäusern mit Regel`;

    const choose = (school: string, house: string) => {
        form.setData('rules', { ...rules, [school]: house });
        setTaken((prev) => new Set([...prev].filter((id) => id !== school)));
    };
    const save = () =>
        form.put(`/verwaltung/einschulungen/${round.id}/schulhaus-regeln`, {
            preserveScroll: true,
            onSuccess: () => {
                setTaken(new Set());
                setNotice(null);
            },
        });
    const takePrevious = () => {
        if (previous === null) {
            return;
        }
        const found = takeOver(previous.rules, schools, houses, rules);
        const count = Object.keys(found.taken).length;
        form.setData('rules', { ...rules, ...found.taken });
        setTaken((prev) => new Set([...prev, ...Object.keys(found.taken)]));
        setNotice(
            [
                count === 0
                    ? `Aus «${previous.name}» gibt es nichts zu übernehmen.`
                    : `${count === 1 ? '1 Regel' : `${count} Regeln`} aus «${previous.name}» eingetragen, noch nicht gespeichert. Bitte prüfen und dann «Regeln speichern».`,
                found.archived.length > 0
                    ? `Nicht übernommen: ${found.archived.map((a) => `${a.school} (${a.house} ist archiviert)`).join(', ')}.`
                    : '',
                found.unknown.length > 0
                    ? `Ohne frühere Regel: ${found.unknown.join(', ')}.`
                    : '',
            ]
                .filter(Boolean)
                .join(' '),
        );
    };

    const picker = (school: RuleSchool) => (
        <>
            <RuleSelect
                school={school}
                houses={houses}
                rules={rules}
                disabled={locked}
                onChange={(house) => choose(school.id, house)}
            />
            {taken.has(school.id) ? (
                <span className="mt-1.5 block">
                    <TakenBadge />
                </span>
            ) : null}
        </>
    );
    const takeButton =
        previous !== null && !locked && withRule < schools.length ? (
            <Button variant="outline" onClick={takePrevious}>
                Letzte Regeln übernehmen
            </Button>
        ) : null;
    const sizesButton = locked ? null : (
        <Button variant="outline" onClick={() => setSizesOpen(true)}>
            Klassengrössen
        </Button>
    );
    const assignLink = canAssign ? (
        <Link
            href={`/verwaltung/einschulungen/${round.id}/klasseneinteilung`}
            className={buttonClasses({ variant: 'outline' })}
        >
            Lernende einteilen
        </Link>
    ) : null;
    const saveButton = locked ? null : (
        <SaveButton changed={changed} loading={form.processing} onClick={save}>
            <Check className="size-4" aria-hidden />
            Regeln speichern
        </SaveButton>
    );
    const wishNote =
        deviating > 0 ? (
            <Alert variant="warning">
                {deviatingText(deviating)}. Die Regel ändert daran nichts;
                entschieden wird je Kind.{' '}
                {auth?.can['placement_wishes.write'] === true ? (
                    <Link
                        href="/verwaltung/zuteilung/wuensche"
                        className="underline underline-offset-4"
                    >
                        Zu den Zuteilungswünschen
                    </Link>
                ) : null}
            </Alert>
        ) : null;

    return (
        <AdminLayout>
            <Head title={`Schulhausregeln – ${round.name}`} />
            <PictureHero
                eyebrow={round.name}
                title="Schulhausregeln"
                page="house_rules"
                back={{
                    href: `/verwaltung/einschulungen/${round.id}`,
                    label: 'Vorbereitung und Planung',
                }}
                action={
                    active.length > 1 ? (
                        classic ? (
                            <>
                                {assignLink}
                                {saveButton}
                            </>
                        ) : (
                            assignLink
                        )
                    ) : null
                }
            />
            {closed ? (
                <Alert variant="info">
                    Die Einschulung ist abgeschlossen. Die Regeln sind nur noch
                    lesbar.
                </Alert>
            ) : !manage ? (
                <Alert variant="info">
                    Die Regeln pflegt die Administration. Sie können sie hier
                    ansehen.
                </Alert>
            ) : null}
            {error ? (
                <Alert variant="destructive" announce>
                    {error}
                </Alert>
            ) : null}

            {active.length < 2 ? (
                <Alert
                    variant="info"
                    title={
                        active.length === 1
                            ? 'Keine Regeln nötig'
                            : 'Noch kein aktives Schulhaus'
                    }
                >
                    {active.length === 1
                        ? `${active[0].name} ist das einzige aktive Schulhaus und wird unter «Lernende einteilen» vorgeschlagen, sobald die Zuteilung eines Kindes feststeht. Regeln braucht es ab zwei Schulhäusern. `
                        : 'Regeln braucht es ab zwei aktiven Schulhäusern der Sekundarschule. '}
                    <Link
                        href={`/verwaltung/einschulungen/${round.id}/sek-klassen`}
                        className="underline underline-offset-4"
                    >
                        Klassen der Sekundarschule
                    </Link>
                </Alert>
            ) : classic ? (
                <>
                    <PageSection
                        number={1}
                        title="Sek-Schulhaus je Primarschulhaus"
                        panel={false}
                        description={<SectionNote>{note}</SectionNote>}
                    >
                        {notice ? (
                            <Alert variant="info" announce>
                                {notice}
                            </Alert>
                        ) : null}
                        <ClassicTable
                            title="Vorschläge je Primarschulhaus"
                            note={ruleCount}
                            actions={takeButton}
                            empty="Noch keine Primarklassen in dieser Einschulung."
                            minWidth="min-w-[52rem]"
                            columns={[
                                { label: 'Primarschulhaus' },
                                { label: 'Schulgemeinde' },
                                {
                                    label: 'Kinder',
                                    width: 'w-24',
                                    numeric: true,
                                },
                                { label: 'Sek-Schulhaus', width: 'w-80' },
                            ]}
                        >
                            {schools.map((s) => (
                                <TableRow key={s.id}>
                                    <TableHead scope="row">{s.name}</TableHead>
                                    <TableCell>{s.municipality}</TableCell>
                                    <TableCell numeric>{totalOf(s)}</TableCell>
                                    <TableCell>{picker(s)}</TableCell>
                                </TableRow>
                            ))}
                        </ClassicTable>
                    </PageSection>
                    <PageSection
                        number={2}
                        title="Prognose und Plätze je Sek-Schulhaus"
                        panel={false}
                        description={
                            <p>
                                Eingeteilte Kinder zählen nach ihrer Einteilung,
                                übrige nach der Regel.
                            </p>
                        }
                    >
                        {wishNote}
                        <ClassicTable
                            title="Standorte"
                            actions={sizesButton}
                            empty=""
                            columns={[
                                { label: 'Sek-Schulhaus' },
                                {
                                    label: 'Primarschulhäuser',
                                    width: 'w-40',
                                    numeric: true,
                                },
                                {
                                    label: 'Kinder',
                                    width: 'w-24',
                                    numeric: true,
                                },
                                {
                                    label: 'Klassen',
                                    width: 'w-24',
                                    numeric: true,
                                },
                                { label: 'Plätze' },
                                { label: 'Elternwünsche' },
                                { label: 'Aktion', width: ACTIONS_WIDTH[1] },
                            ]}
                        >
                            {[
                                ...result.houses.map((row) => (
                                    <TableRow key={row.house.id}>
                                        <TableHead scope="row">
                                            <HouseLabel name={row.house.name} />
                                            {row.house.archived
                                                ? ' (archiviert)'
                                                : ''}
                                        </TableHead>
                                        <TableCell numeric>
                                            {row.schools}
                                        </TableCell>
                                        <TableCell numeric>
                                            {row.children}
                                        </TableCell>
                                        <TableCell numeric>
                                            {row.classes}
                                        </TableCell>
                                        <TableCell>
                                            <CapacityNote
                                                capacity={row.capacity}
                                                count={row.children}
                                            />
                                            <DivisionShortages
                                                shortages={row.house.shortages}
                                            />
                                        </TableCell>
                                        <TableCell>
                                            {row.deviating > 0
                                                ? deviatingText(row.deviating)
                                                : '–'}
                                        </TableCell>
                                        <TableCell>
                                            {manage ? (
                                                <ButtonRow
                                                    stack={false}
                                                    className={
                                                        BUTTON_COLUMNS[1]
                                                    }
                                                >
                                                    <Button
                                                        variant="outline"
                                                        aria-label={`Farbe von ${row.house.name} ändern`}
                                                        onClick={() =>
                                                            setColorOf(
                                                                row.house,
                                                            )
                                                        }
                                                    >
                                                        Farbe
                                                    </Button>
                                                </ButtonRow>
                                            ) : (
                                                '–'
                                            )}
                                        </TableCell>
                                    </TableRow>
                                )),
                                <TableRow key="ohne">
                                    <TableHead scope="row">
                                        Ohne Regel
                                    </TableHead>
                                    <TableCell numeric>
                                        {schools.length - withRule}
                                    </TableCell>
                                    <TableCell numeric>{result.open}</TableCell>
                                    <TableCell numeric>–</TableCell>
                                    <TableCell>–</TableCell>
                                    <TableCell>–</TableCell>
                                    <TableCell>–</TableCell>
                                </TableRow>,
                            ]}
                        </ClassicTable>
                    </PageSection>
                    <PageSection number={3} title="Verteilung" columns={1}>
                        <HouseFlow
                            withoutSchool={withoutSchool}
                            schools={schools}
                            houses={result.houses}
                            flows={result.flows}
                        />
                    </PageSection>
                </>
            ) : (
                <div className="flex flex-col gap-5">
                    <section
                        aria-labelledby="standorte-titel"
                        className="flex flex-col gap-3"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <h2
                                id="standorte-titel"
                                className="font-title text-xl font-bold"
                            >
                                Prognose je Standort
                            </h2>
                            {sizesButton}
                        </div>
                        <ul className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {result.houses.map((row) => (
                                <HouseCard
                                    key={row.house.id}
                                    row={row}
                                    onColor={
                                        manage
                                            ? () => setColorOf(row.house)
                                            : undefined
                                    }
                                />
                            ))}
                            <NoRuleCard
                                schools={schools.length - withRule}
                                count={result.open}
                            />
                        </ul>
                        {wishNote}
                    </section>

                    <IconCard
                        icon={Layers}
                        title="Vorschläge je Primarschulhaus"
                        action={takeButton}
                    >
                        {notice ? (
                            <Alert variant="info" announce>
                                {notice}
                            </Alert>
                        ) : null}
                        <Table scrollLabel="Vorschläge je Primarschulhaus">
                            <TableCaption className="sr-only">
                                Vorgeschlagenes Sek-Schulhaus je Primarschulhaus
                            </TableCaption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead scope="col">
                                        Primarschulhaus
                                    </TableHead>
                                    <TableHead
                                        scope="col"
                                        className="max-md:hidden"
                                    >
                                        Schulgemeinde
                                    </TableHead>
                                    <TableHead scope="col" numeric>
                                        Kinder
                                    </TableHead>
                                    <TableHead
                                        scope="col"
                                        className="max-md:hidden"
                                    >
                                        Vorschlag Sek-Schulhaus
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {schools.length === 0 ? (
                                    <TableEmpty colSpan={4}>
                                        Noch keine Primarklassen in dieser
                                        Einschulung.
                                    </TableEmpty>
                                ) : (
                                    schools.map((s) => (
                                        <TableRow key={s.id}>
                                            <TableHead scope="row">
                                                <span className="flex items-center gap-3">
                                                    <School
                                                        className="size-6 shrink-0 text-primary-mark max-md:hidden"
                                                        aria-hidden
                                                    />
                                                    <span>
                                                        {s.name}
                                                        <span className="block text-sm font-normal text-muted-foreground md:hidden">
                                                            {s.municipality}
                                                        </span>
                                                        <span className="mt-2 mb-3 block font-normal md:hidden">
                                                            {picker(s)}
                                                        </span>
                                                    </span>
                                                </span>
                                            </TableHead>
                                            <TableCell className="max-md:hidden">
                                                {s.municipality}
                                            </TableCell>
                                            <TableCell numeric>
                                                {totalOf(s)}
                                            </TableCell>
                                            <TableCell className="max-md:hidden">
                                                <span className="flex items-center gap-4">
                                                    <ArrowRight
                                                        className="size-5 shrink-0 text-muted-foreground max-md:hidden"
                                                        aria-hidden
                                                    />
                                                    <span className="flex-1">
                                                        {picker(s)}
                                                    </span>
                                                </span>
                                            </TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                        <p className="flex items-start gap-3 rounded-lg bg-secondary p-4 text-secondary-foreground">
                            <Info
                                className="mt-0.5 size-5 shrink-0"
                                aria-hidden
                            />
                            <span>
                                {note}
                                {canAssign
                                    ? ' Die Zuteilung erfolgt unter «Lernende einteilen».'
                                    : ''}
                            </span>
                        </p>
                    </IconCard>

                    <IconCard
                        icon={Network}
                        tone="violet"
                        title="Verteilung"
                        action={
                            <TextLink
                                href={`/verwaltung/einschulungen/${round.id}/sek-klassen`}
                            >
                                Klassen der Sekundarschule
                            </TextLink>
                        }
                    >
                        <HouseFlow
                            withoutSchool={withoutSchool}
                            schools={schools}
                            houses={result.houses}
                            flows={result.flows}
                        />
                    </IconCard>

                    <div
                        style={{ bottom: footerHeight }}
                        className="sticky z-(--layer-raised) flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-card p-4 text-card-foreground shadow-card"
                    >
                        <p
                            className="flex items-center gap-3 font-semibold"
                            role="status"
                        >
                            <Layers
                                className="size-6 shrink-0 text-primary-mark"
                                aria-hidden
                            />
                            {ruleCount}
                            {changed ? ', noch nicht gespeichert' : ''}
                        </p>
                        {saveButton}
                    </div>
                </div>
            )}

            {colorOf ? (
                <ColorDialog house={colorOf} onClose={() => setColorOf(null)} />
            ) : null}
            {sizesOpen ? (
                <ClassSizesDialog
                    roundId={round.id}
                    lockVersion={round.lock_version}
                    divisions={divisions}
                    sizes={sizes}
                    onClose={() => setSizesOpen(false)}
                />
            ) : null}
        </AdminLayout>
    );
}
