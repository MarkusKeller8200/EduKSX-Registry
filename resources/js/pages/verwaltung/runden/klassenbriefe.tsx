import { Head } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    Checkbox,
    TableCell,
    TableRow,
} from '@eduksx/ui';
import { ButtonRow, useStil } from '@eduksx/ui/experimental';
import { Download } from '@eduksx/ui/lucide';
import { useEffect, useId, useRef, useState } from 'react';
import { PdfPreviewLink } from '@/components/pdf-preview-link';
import { assignmentPath } from '@/components/assignment-parts';
import { ClassChoice } from '@/components/class-choice';
import { ClassicTable } from '@/components/classic-table';
import { PageSection } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';
import { TextLink } from '@/components/text-link';
import AdminLayout from '@/layouts/admin-layout';
import { kindern } from '@/lib/kinder';
import { postPdf } from '@/lib/post-pdf';
import { ensureStepUp } from '@/lib/step-up';

type LetterClass = {
    id: string;
    name: string;
    place: string;
    children: number;
    letters: number;
    /** Kinder, bei denen noch etwas offen ist */
    clarify: number;
};

type Child = {
    id: string;
    name: string;
    class: string;
    place: string;
    letters: number;
    state: string;
    label: string;
    /** nach dem Abschluss umgeteilt */
    moved: boolean;
};

type Selected = {
    id: string;
    /** Prüfwert der Anzeige: Der Download verlangt denselben Stand */
    version: string;
    letters: number;
    children: Child[];
    /** Klassen, in deren Briefen keine Klassenlehrperson steht */
    without_teacher: string[];
};

/** ohne offenen Punkt; «ready_child» geht an die Adresse des Kindes (#865) */
const isReady = (child: Child) =>
    child.state === 'ready' || child.state === 'ready_child';

const TITLE = 'Briefe an die Eltern';
const ALL = 'alle';

const briefe = (count: number) => (count === 1 ? '1 Brief' : `${count} Briefe`);

const stateText = ({
    letters,
    clarify,
}: Pick<LetterClass, 'letters' | 'clarify'>) =>
    clarify === 0
        ? briefe(letters)
        : `${briefe(letters)}, bei ${kindern(clarify)} etwas offen`;

/**
 * Lernende einteilen › Briefe an die Eltern (#739): Klasse wählen, sehen, wer keinen Brief erhält, und die Briefe «Klassenzuteilung» als
 * PDF zum Drucken laden. Zustellen muss die Schule selbst.
 */
export default function ClassLetters({
    round,
    refusal,
    classes,
    selected,
    open_points: openPoints,
    approved,
    gaps,
    confirm,
}: {
    round: { id: string; name: string };
    refusal: string | null;
    classes: LetterClass[];
    selected: Selected | null;
    open_points: number;
    /** Wortlaut von der Schule bestätigt (#780) */
    approved: boolean;
    /** fehlende Angaben der Schule */
    gaps: string[];
    confirm: boolean;
}) {
    const classic = useStil() === 'klassisch';
    const base = `${assignmentPath(round.id)}/briefe`;
    const sum = (key: 'children' | 'letters' | 'clarify') =>
        classes.reduce((total, row) => total + row[key], 0);
    const rows = [
        ...(classes.length > 1
            ? [
                  {
                      id: ALL,
                      name: 'Alle Klassen',
                      place: '',
                      children: sum('children'),
                      state: stateText({
                          letters: sum('letters'),
                          clarify: sum('clarify'),
                      }),
                  },
              ]
            : []),
        ...classes.map((row) => ({ ...row, state: stateText(row) })),
    ];

    return (
        <AdminLayout>
            <Head title={`${TITLE} – ${round.name}`} />
            <PictureHero
                eyebrow={round.name}
                title={TITLE}
                page="class_letters"
                back={{
                    href: assignmentPath(round.id),
                    label: 'Lernende einteilen',
                }}
            />
            {refusal !== null ? (
                <Alert variant="info">{refusal}</Alert>
            ) : (
                <>
                    {openPoints > 0 || !approved ? (
                        <Alert
                            variant="warning"
                            title="Die Briefe tragen den Vermerk «ENTWURF»"
                        >
                            {openPoints > 0
                                ? 'Die Vorlage «Klassenzuteilung» hat noch offene Punkte. Die Administration ergänzt sie unter «Mail - Kommunikation», Reiter «Dokumente».'
                                : 'Der Wortlaut der Vorlage «Klassenzuteilung» ist noch nicht bestätigt. Die Administration hält die Bestätigung der Schule unter «Einstellungen», Reiter «Bestätigungen», fest.'}
                        </Alert>
                    ) : null}
                    {gaps.length > 0 ? (
                        <Alert
                            variant="warning"
                            title="Im Brief fehlen Angaben der Schule"
                        >
                            {`${gaps.join(', ')}. Bis sie in den Einstellungen unter «Kontakt und Anschrift Sekundarschule» stehen, tragen die Briefe «ENTWURF».`}
                        </Alert>
                    ) : null}
                    <PageSection
                        number={classic ? 1 : undefined}
                        title="Klasse wählen"
                        panel={false}
                        description={
                            <p>
                                Der Brief nennt Klasse, Schulhaus und
                                Klassenlehrperson. Wer mit dem Kind an derselben
                                Adresse wohnt, erhält einen gemeinsamen Brief,
                                alle anderen einen eigenen. Ist keine Adresse
                                der Eltern erfasst, geht ein Brief «An die
                                Erziehungsberechtigten von …» an die Adresse des
                                Kindes; getrennt lebende Eltern erhalten so
                                keinen eigenen. Bitte prüfen Sie vorher, dass
                                der Name der Klasse nicht ungewollt die
                                Abteilung verrät. Die Registry versendet nichts.
                            </p>
                        }
                    >
                        <ClassChoice
                            classic={classic}
                            title="Sek-Klassen"
                            placeLabel="Schulhaus"
                            empty="Noch keine eingeteilten Kinder."
                            rows={rows}
                            selected={selected?.id ?? null}
                            href={(id) => `${base}?klasse=${id}`}
                        />
                    </PageSection>
                    {selected !== null ? (
                        <Letters
                            key={`${selected.id}-${selected.version}`}
                            selected={selected}
                            title={
                                rows.find((row) => row.id === selected.id)
                                    ?.name ?? ''
                            }
                            action={base}
                            confirm={confirm}
                            number={classic ? 2 : undefined}
                        />
                    ) : null}
                </>
            )}
        </AdminLayout>
    );
}

/** Kinder der gewählten Klasse, zuerst jene, bei denen etwas offen ist, und der Download. */
function Letters({
    selected,
    title,
    action,
    confirm,
    number,
}: {
    selected: Selected;
    title: string;
    action: string;
    confirm: boolean;
    number?: number;
}) {
    const id = useId();
    const [busy, setBusy] = useState(false);
    const [checked, setChecked] = useState(false);
    const [result, setResult] = useState<
        { ok: true } | { ok: false; message: string } | null
    >(null);
    const heading = useRef<HTMLSpanElement>(null);
    // Nach der Wahl steht dieser Abschnitt unter der Liste: dorthin springen, auch für Bildschirmleser
    useEffect(() => {
        heading.current?.focus();
    }, []);
    const ready = selected.children.filter(isReady);
    // geschützt: für die Schulleitung nichts zu klären, den Brief druckt die Administration (#1012)
    const hidden = selected.children.filter((c) => c.state === 'protected');
    const open = selected.children.filter(
        (c) => !isReady(c) && c.state !== 'protected',
    );
    const toChild = selected.children.filter(
        (c) => c.state === 'ready_child',
    ).length;
    const moved = selected.children.filter((c) => c.moved);
    const all = selected.id === ALL;

    const load = async () => {
        setResult(null);
        if ((await ensureStepUp()) === 'cancelled') {
            return;
        }
        setBusy(true);
        const answer = await postPdf(
            action,
            {
                klasse: selected.id,
                stand: selected.version,
                geprueft: checked,
            },
            'briefe-uebertritt.pdf',
        );
        setBusy(false);
        setResult(
            answer.ok
                ? { ok: true }
                : {
                      ok: false,
                      message:
                          answer.message ??
                          'Das Herunterladen hat nicht geklappt. Bitte die Seite neu laden und nochmals versuchen.',
                  },
        );
    };

    return (
        <PageSection
            number={number}
            title={
                <span
                    ref={heading}
                    tabIndex={-1}
                    className="scroll-mt-20 outline-none"
                >
                    {title}: prüfen und herunterladen
                </span>
            }
            panel={false}
            description={
                <p id={`${id}-schutz`}>
                    Die Datei enthält Namen und Adressen. Nur auf schuleigenen
                    Geräten speichern und nach dem Drucken löschen. Jeder
                    Download wird protokolliert.
                </p>
            }
        >
            {open.length > 0 ? (
                <Alert
                    variant="warning"
                    title={`Bei ${kindern(open.length)} ist noch etwas offen`}
                >
                    Diese Kinder stehen in der Liste zuoberst. «Zustellung
                    klären» heisst: Adressen stimmen nicht überein, sind
                    unvollständig, die Kontaktangaben sind geschützt oder jemand
                    soll keine Post erhalten. Bitte auf der Seite des Kindes und
                    unter «Elternzugänge» nachsehen.
                </Alert>
            ) : null}
            {hidden.length > 0 ? (
                <Alert variant="info">
                    {`Bei ${kindern(hidden.length)} sind die Kontaktangaben geschützt: Den Brief erstellt die Administration.`}
                </Alert>
            ) : null}
            {toChild > 0 ? (
                <Alert variant="info">
                    {`Bei ${kindern(toChild)} ist keine Adresse der Eltern erfasst: Der Brief geht an die Adresse des Kindes. Bitte prüfen Sie, ob getrennt lebende Eltern einen eigenen brauchen.`}
                </Alert>
            ) : null}
            {moved.length > 0 ? (
                <Alert variant="info">
                    {`Nach dem Abschluss umgeteilt: ${moved.map((c) => c.name).join(', ')}. Ein früher gedruckter Brief stimmt nicht mehr.`}
                </Alert>
            ) : null}
            {selected.without_teacher.length > 0 ? (
                <Alert variant="info">
                    {`Ohne Klassenlehrperson im Brief: ${selected.without_teacher.join(', ')}. Erfassen lässt sie sich unter «Schulhäuser und Sek-Klassen».`}
                </Alert>
            ) : null}
            {result?.ok === false ? (
                <Alert variant="destructive" announce>
                    {result.message}
                </Alert>
            ) : null}
            {result?.ok === true ? (
                <Alert variant="success" announce>
                    Die Datei ist heruntergeladen. Bitte nach dem Drucken
                    löschen.
                </Alert>
            ) : null}
            {selected.letters > 0 ? (
                <>
                    {confirm ? (
                        <Checkbox
                            checked={checked}
                            onChange={(event) =>
                                setChecked(event.target.checked)
                            }
                            label="Wir haben geprüft, ob alle Personen in dieser Liste den Brief erhalten dürfen."
                        />
                    ) : null}
                    <ButtonRow className="sm:w-fit">
                        <PdfPreviewLink
                            href={`${action}/vorschau.pdf`}
                            subject="Brief mit Beispielangaben"
                        />
                        <Button
                            disabled={confirm && !checked}
                            aria-disabled={busy || undefined}
                            aria-describedby={`${id}-schutz`}
                            onClick={() => {
                                if (!busy) {
                                    void load();
                                }
                            }}
                        >
                            <Download className="size-4" aria-hidden />
                            {busy
                                ? 'Wird erstellt …'
                                : `PDF herunterladen (${briefe(selected.letters)})`}
                        </Button>
                    </ButtonRow>
                </>
            ) : null}
            <ClassicTable
                title="Kinder"
                note={`${ready.length} von ${selected.children.length} bereit`}
                empty="In dieser Klasse ist kein Kind."
                minWidth="min-w-[48rem]"
                columns={[
                    { label: 'Kind', width: 'w-64' },
                    ...(all ? [{ label: 'Klasse', width: 'w-52' }] : []),
                    { label: 'Briefe', width: 'w-24', numeric: true },
                    { label: 'Stand' },
                ]}
            >
                {[...open, ...hidden, ...ready].map((child) => (
                    <TableRow key={child.id}>
                        <TableCell className="font-medium">
                            <TextLink href={`/verwaltung/kinder/${child.id}`}>
                                {child.name}
                            </TextLink>
                        </TableCell>
                        {all ? (
                            <TableCell>
                                {[child.class, child.place]
                                    .filter(Boolean)
                                    .join(', ')}
                            </TableCell>
                        ) : null}
                        <TableCell numeric>{child.letters}</TableCell>
                        <TableCell>
                            <Badge
                                variant={isReady(child) ? 'success' : 'warning'}
                            >
                                {child.label}
                            </Badge>
                        </TableCell>
                    </TableRow>
                ))}
            </ClassicTable>
        </PageSection>
    );
}
