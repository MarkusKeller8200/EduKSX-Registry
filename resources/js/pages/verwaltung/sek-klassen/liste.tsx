import { Head, router } from '@inertiajs/react';
import {
    Avatar,
    Badge,
    Button,
    Card,
    PrintHeader,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { Printer, ShieldCheck, Users } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { assignmentPath } from '@/components/assignment-parts';
import { DivisionBadge } from '@/components/division-badge';
import { EntrySwitch } from '@/components/entry-switch';
import { HouseLabel } from '@/components/house-label';
import { PageSection, TablePanel } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';
import AdminLayout from '@/layouts/admin-layout';
import { learners } from '@/lib/learners';

type Student = {
    id: string;
    family_name: string;
    given_name: string;
    primary_school: string;
    division: string | null;
};

type Props = {
    round: { id: string; name: string };
    class: { id: string; name: string; division: string | null; house: string };
    /** Klassen dieser Einschulung, deren Liste das Konto öffnen darf (Auflage 2550) */
    classes: { id: string; name: string; house: string }[];
    students: Student[];
};

/**
 * Klassenliste einer Sek-Klasse (#31, K4.4, K4.6; neu gestaltet mit #1000) mit Druckansicht: nur mit «Einteilen» und
 * «Zuteilung lesen» (Auflage 525), im Leseprotokoll. Der Klassenwechsler im Kopf führt zu den übrigen Klassen der
 * Einschulung. Druck schwarz auf weiss mit Vermerk «vertraulich».
 */
export default function ClassList(props: Props) {
    const { round, class: sekClass, classes, students } = props;
    const classic = useStil() === 'klassisch';
    const [busy, setBusy] = useState(false);
    const title = `Klassenliste ${sekClass.name}`;
    // Bezeichnungen können sich je Schulhaus wiederholen: Fenster und Ausdruck nennen auch das Schulhaus
    const fullTitle = `${title} – ${sekClass.house} – ${round.name}`;
    const print = (
        <Button
            variant={classic ? 'outline' : undefined}
            data-print="hide"
            // «Klassisch»: neben dem Klassenwechsler gleich breit wie dessen Knopf
            className={classic ? 'min-w-40' : undefined}
            onClick={() => window.print()}
        >
            <Printer className="size-4" aria-hidden />
            Drucken
        </Button>
    );

    const classSwitch =
        classes.length > 1 ? (
            <EntrySwitch
                entries={classes.map((c) => ({
                    id: c.id,
                    name: `${c.name} – ${c.house}`,
                }))}
                current={sekClass.id}
                busy={busy}
                label="Klasse wechseln"
                listLabel="Klassen dieser Einschulung"
                texts={{
                    previous: 'Vorherige Klasse',
                    next: 'Nächste Klasse',
                    noPrevious: 'Keine vorherige Klasse',
                    noNext: 'Keine nächste Klasse',
                }}
                quiet={!classic}
                onSelect={(id) =>
                    router.visit(`/verwaltung/sek-klassen/${id}/liste`, {
                        preserveScroll: true,
                        preserveState: true,
                        onStart: () => setBusy(true),
                        onFinish: () => setBusy(false),
                    })
                }
            />
        ) : undefined;

    return (
        <AdminLayout>
            <Head title={`${title}, ${sekClass.house}`} />
            <PrintHeader title={`${fullTitle} (vertraulich)`} />
            {/* Kopf nur am Bildschirm; im Druck steht der PrintHeader */}
            <div data-print="hide" className="contents">
                <PictureHero
                    title={title}
                    subtitle={
                        <>
                            <HouseLabel name={sekClass.house} />
                            {` · ${round.name}`}
                        </>
                    }
                    page="class_list"
                    back={{
                        href: `${assignmentPath(round.id)}/uebersicht`,
                        label: 'Übersicht je Schulhaus und Klasse',
                    }}
                    badges={
                        <>
                            {sekClass.division ? (
                                <Badge variant="outline">
                                    {`Abteilung ${sekClass.division}`}
                                </Badge>
                            ) : null}
                            <Badge variant="outline">
                                {learners(students.length)}
                            </Badge>
                        </>
                    }
                    tools={
                        classic ? (
                            <div className="flex flex-wrap items-center justify-end gap-2">
                                {classSwitch}
                                {print}
                            </div>
                        ) : (
                            classSwitch
                        )
                    }
                />
            </div>
            {classic ? (
                <PageSection title="Lernende der Klasse" panel={false}>
                    <TablePanel>
                        <StudentTable {...props} title={title} classic />
                    </TablePanel>
                    <Confidential />
                </PageSection>
            ) : (
                <Card
                    role="group"
                    aria-labelledby="class-list-title"
                    className="flex min-w-0 flex-col gap-4 p-4 sm:p-5 print:break-inside-auto! print:border-0 print:p-0"
                >
                    <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
                        <h2
                            id="class-list-title"
                            className="flex min-w-0 items-center gap-3 font-title text-2xl font-bold wrap-anywhere"
                        >
                            <Users
                                className="size-8 shrink-0 text-link"
                                aria-hidden
                            />
                            {`Lernende der Klasse ${sekClass.name}`}
                        </h2>
                        {print}
                    </div>
                    <div className="min-w-0 overflow-hidden rounded-lg border border-border">
                        <StudentTable
                            {...props}
                            title={title}
                            classic={false}
                        />
                    </div>
                    <Confidential />
                </Card>
            )}
        </AdminLayout>
    );
}

function StudentTable({
    class: sekClass,
    students,
    title,
    classic,
}: Props & { title: string; classic: boolean }) {
    return (
        <Table scrollLabel={title}>
            <TableCaption className="sr-only">
                {`Lernende der Klasse ${sekClass.name} – ${sekClass.house}`}
            </TableCaption>
            <TableHeader className={classic ? undefined : 'bg-accent'}>
                <TableRow>
                    <TableHead scope="col">Name</TableHead>
                    <TableHead scope="col">Vorname</TableHead>
                    <TableHead scope="col" className="max-sm:hidden">
                        Primarschule
                    </TableHead>
                    <TableHead scope="col">Abteilung</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {students.length === 0 ? (
                    <TableEmpty colSpan={4}>
                        Noch keine Lernenden in dieser Klasse.
                    </TableEmpty>
                ) : (
                    students.map((s) => (
                        <TableRow key={s.id}>
                            <TableHead
                                scope="row"
                                className={
                                    classic
                                        ? undefined
                                        : 'py-2 max-sm:whitespace-normal'
                                }
                            >
                                {classic ? (
                                    s.family_name
                                ) : (
                                    <span className="flex items-center gap-3 text-base font-semibold text-foreground">
                                        {/* Initialen sind Schmuck, der Name steht daneben; auf Papier und Handy ohne */}
                                        <span
                                            aria-hidden
                                            data-print="hide"
                                            className="contents max-sm:hidden"
                                        >
                                            <Avatar
                                                name={`${s.given_name} ${s.family_name}`}
                                                size="lg"
                                                className="bg-accent! text-accent-foreground!"
                                            />
                                        </span>
                                        <span className="wrap-break-word">
                                            {s.family_name}
                                        </span>
                                    </span>
                                )}
                            </TableHead>
                            <TableCell>
                                {s.given_name}
                                {/* Handy: Primarschule unter dem Vornamen statt in eigener Spalte */}
                                <span className="block text-sm wrap-anywhere text-muted-foreground sm:hidden">
                                    {s.primary_school}
                                </span>
                            </TableCell>
                            <TableCell className="max-sm:hidden">
                                {s.primary_school}
                            </TableCell>
                            <TableCell>
                                {s.division === null ? (
                                    '–'
                                ) : classic ? (
                                    `Abteilung ${s.division}`
                                ) : (
                                    <DivisionBadge division={s.division} />
                                )}
                            </TableCell>
                        </TableRow>
                    ))
                )}
            </TableBody>
        </Table>
    );
}

/** Vertraulichkeitshinweis unter der Liste, auch auf Papier */
function Confidential() {
    return (
        <p className="flex items-center gap-3 rounded-lg bg-accent px-4 py-3 text-accent-foreground">
            <ShieldCheck className="size-5 shrink-0" aria-hidden />
            Vertraulich – nur für den internen Gebrauch.
        </p>
    );
}
