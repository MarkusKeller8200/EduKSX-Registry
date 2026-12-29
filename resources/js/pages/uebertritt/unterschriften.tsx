import { Head, Link } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Card,
    Collapsible,
    Progress,
    TableCell,
    TableRow,
    buttonClasses,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import {
    ArrowRight,
    FileText,
    Laptop,
    Printer,
    Users,
} from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { ButtonRow } from '@/components/button-row';
import { PdfPreviewLink } from '@/components/pdf-preview-link';
import { ClassHeader } from '@/components/class-header';
import { ClassicTable } from '@/components/classic-table';
import { PageSection } from '@/components/page-layout';
import { TextLink } from '@/components/text-link';
import TransitionLayout from '@/layouts/transition-layout';
import { kinder, kindern } from '@/lib/kinder';
import type { SignaturesPage } from '@/types/cockpit';
import { formatDate } from '@/types/shared';

const CHANNELS = [
    { key: 'paper', label: 'Papier', icon: FileText },
    { key: 'onsite', label: 'Vor Ort', icon: Users },
    { key: 'digital', label: 'Digital', icon: Laptop },
] as const;

/**
 * Unterschriften der eigenen Klasse (#673): Fortschritt, Wege der Unterschrift und die Kinder, bei denen sie fehlt. Jedes
 * Kind zählt einmal; «Papier» nur, wenn alle nötigen Blätter vorliegen.
 */
export default function ClassSignatures({
    class: klass,
    has_students: hasStudents,
    signatures,
    unsigned,
    sheets,
    special_needs_page: specialNeedsPage,
}: SignaturesPage) {
    const classic = useStil() === 'klassisch';
    const empty = signatures.total === 0;
    const print = (
        <PrintSheets sheets={sheets} specialNeedsPage={specialNeedsPage} />
    );

    return (
        <TransitionLayout>
            <Head title="Unterschriften – Übertritt" />
            <ClassHeader class={klass} page="teacher_signatures" />
            <TextLink href="/uebertritt/uebersicht">
                Zurück zur Übersicht
            </TextLink>
            {empty && hasStudents ? (
                <Alert variant="info" title="Keine Unterschriften nötig">
                    Kein Kind Ihrer Klasse wird eingeteilt.
                </Alert>
            ) : empty ? (
                <Alert variant="warning" title="Noch keine Kinder erfasst">
                    Der Stand der Unterschriften erscheint, sobald die
                    Schulverwaltung die Klassenliste erfasst hat.
                </Alert>
            ) : classic ? (
                <Classic
                    signatures={signatures}
                    unsigned={unsigned}
                    print={print}
                />
            ) : (
                <Campus
                    signatures={signatures}
                    unsigned={unsigned}
                    print={print}
                />
            )}
            <Disagreement paperHint={signatures.paper_hint} />
        </TransitionLayout>
    );
}

type Parts = Pick<SignaturesPage, 'signatures' | 'unsigned'> & {
    print: ReactNode;
};

/** Blätter aller Kinder mit offener Unterschrift in einem PDF (#723); die Rückseite bleibt ein eigenes PDF je Kind. */
function PrintSheets({
    sheets,
    specialNeedsPage,
}: {
    sheets: number;
    specialNeedsPage: boolean;
}) {
    return sheets === 0 ? null : (
        <div className="flex flex-col items-start gap-2">
            <ButtonRow>
                <PdfPreviewLink
                    href="/uebertritt/unterschriften/blaetter.pdf?vorschau=1"
                    subject="Blätter der Klasse"
                />
                <a
                    href="/uebertritt/unterschriften/blaetter.pdf"
                    target="_blank"
                    rel="noreferrer noopener"
                    className={buttonClasses({ variant: 'outline' })}
                >
                    <Printer className="size-4" aria-hidden />
                    Blätter der Klasse drucken (PDF)
                </a>
            </ButtonRow>
            <p className="text-sm text-muted-foreground">
                Enthält {kinder(sheets)} mit abgeschlossenem Formular und
                offener Unterschrift.
                {specialNeedsPage
                    ? ' Die Beilage «Fördermassnahmen» ist nicht dabei. Sie drucken sie vor dem Abschluss beim Kind.'
                    : ''}
            </p>
        </div>
    );
}

function DueBadge({ due }: { due: string | null }) {
    return (
        <Badge variant={due ? 'info' : 'outline'}>
            {due ? `Frist ${formatDate(due)}` : 'Noch keine Frist'}
        </Badge>
    );
}

function SignatureProgress({ signatures }: Pick<Parts, 'signatures'>) {
    return (
        <Progress
            label={`Bei ${signatures.signed} von ${kindern(signatures.total)} vollständig`}
            value={signatures.signed}
            max={signatures.total}
            showValue={false}
            tone={signatures.missing === 0 ? 'success' : 'default'}
        />
    );
}

/** Ob es zusätzlich das Papier braucht, legt die Schule in den Einstellungen fest (#731, Auflage 610). */
function PaperNote({ missing, hint }: { missing: number; hint: string }) {
    return missing > 0 ? (
        <p className="text-sm">
            Bei {kindern(missing)} fehlt noch das unterschriebene Blatt. {hint}
        </p>
    ) : null;
}

function Campus({ signatures, unsigned, print }: Parts) {
    return (
        <Card className="flex flex-col gap-5 p-4 sm:p-6">
            <div className="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-border pb-4">
                <h2 className="font-title text-2xl font-bold">
                    Stand der Unterschriften
                </h2>
                <DueBadge due={signatures.due_on} />
                <Badge
                    className="ml-auto"
                    variant={signatures.missing === 0 ? 'success' : 'warning'}
                >
                    {signatures.missing === 0
                        ? 'Alle vollständig'
                        : `${signatures.missing} ausstehend`}
                </Badge>
            </div>
            <SignatureProgress signatures={signatures} />
            <div className="grid gap-5 lg:grid-cols-2">
                <section
                    aria-labelledby="erfasst"
                    className="flex flex-col gap-3 rounded-xl border border-border p-4 sm:p-5"
                >
                    <h3 id="erfasst" className="font-title text-xl font-bold">
                        Erfasste Unterschriften
                    </h3>
                    <ul className="flex flex-col divide-y divide-border border-y border-border">
                        {CHANNELS.map(({ key, label, icon: Icon }) => (
                            <li
                                key={key}
                                className="flex items-center gap-4 py-3"
                            >
                                <Icon className="size-6 shrink-0" aria-hidden />
                                <span>{label}</span>
                                <span className="ml-auto text-lg font-bold tabular-nums">
                                    {signatures.channels[key]}
                                </span>
                            </li>
                        ))}
                    </ul>
                    <PaperNote
                        missing={signatures.paper_missing}
                        hint={signatures.paper_hint}
                    />
                </section>
                <section
                    aria-labelledby="offen"
                    className="flex flex-col gap-3 rounded-xl border border-border p-4 sm:p-5"
                >
                    <h3 id="offen" className="font-title text-xl font-bold">
                        Offene Unterschriften
                    </h3>
                    <p>
                        {unsigned.length === 0
                            ? 'Es fehlt keine Unterschrift.'
                            : `Bei ${kindern(unsigned.length)} sind die Unterschriften unvollständig.`}
                    </p>
                    {unsigned.length > 0 ? (
                        <ul className="grid gap-x-6 sm:grid-cols-2">
                            {unsigned.map((child) => (
                                <li key={child.id} className="py-1">
                                    <ChildLink child={child} />
                                    <span className="block text-sm text-muted-foreground">
                                        {childState(child)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    ) : null}
                    {print}
                    <Link
                        href="/uebertritt/uebersicht#filter=unterschrift"
                        className={buttonClasses({
                            className: 'mt-auto w-fit',
                        })}
                    >
                        In der Checkliste zeigen
                        <ArrowRight className="size-4" aria-hidden />
                    </Link>
                </section>
            </div>
        </Card>
    );
}

const childState = (child: Parts['unsigned'][number]): string =>
    child.submitted
        ? 'Unterschriften unvollständig'
        : 'Zuerst Formular abschliessen';

function ChildLink({ child }: { child: Parts['unsigned'][number] }) {
    return (
        <TextLink href={`/uebertritt/kinder/${child.id}#schritt=abschluss`}>
            {child.name}
        </TextLink>
    );
}

/** Stil «Klassisch»: nummerierte Abschnitte untereinander, Tabellen. */
function Classic({ signatures, unsigned, print }: Parts) {
    return (
        <>
            <PageSection
                number={1}
                title="Stand der Unterschriften"
                columns={1}
            >
                <div className="flex flex-wrap gap-2">
                    <DueBadge due={signatures.due_on} />
                </div>
                <SignatureProgress signatures={signatures} />
                <dl className="grid w-fit grid-cols-[auto_auto] gap-x-8 gap-y-1">
                    {CHANNELS.map(({ key, label }) => (
                        <div key={key} className="contents">
                            <dt>{label}</dt>
                            <dd className="text-right font-semibold tabular-nums">
                                {signatures.channels[key]}
                            </dd>
                        </div>
                    ))}
                </dl>
                <PaperNote
                    missing={signatures.paper_missing}
                    hint={signatures.paper_hint}
                />
            </PageSection>
            <PageSection number={2} title="Offene Unterschriften" panel={false}>
                {print}
                <ClassicTable
                    title="Kinder mit offenen Unterschriften"
                    note={kinder(unsigned.length)}
                    minWidth="min-w-[30rem]"
                    actions={
                        <TextLink href="/uebertritt/uebersicht#filter=unterschrift">
                            In der Checkliste zeigen
                        </TextLink>
                    }
                    columns={[
                        { label: 'Kind' },
                        { label: 'Stand', width: 'w-[18rem]' },
                    ]}
                    empty="Es fehlt keine Unterschrift."
                >
                    {unsigned.map((child) => (
                        <TableRow key={child.id}>
                            <TableCell>
                                <ChildLink child={child} />
                            </TableCell>
                            <TableCell>{childState(child)}</TableCell>
                        </TableRow>
                    ))}
                </ClassicTable>
            </PageSection>
        </>
    );
}

function Disagreement({ paperHint }: { paperHint: string }) {
    return (
        <Collapsible title="Was tun bei Uneinigkeit?">
            <ol className="flex list-decimal flex-col gap-2 pl-5">
                <li>
                    Sind die Eltern mit dem Zuteilungsentscheid 1 nicht
                    einverstanden oder unterschreiben sie nicht, halten Sie das
                    im Formular des Kindes fest.
                </li>
                <li>
                    Öffnen Sie das Kind in der{' '}
                    <TextLink href="/uebertritt/uebersicht" className="min-h-0">
                        Übersicht
                    </TextLink>{' '}
                    und fragen Sie im Schritt «Zuteilungsentscheid 2» das
                    Zweitgespräch an.
                </li>
                <li>
                    Nach dem Zweitgespräch folgt der Zuteilungsentscheid 2.
                    Kommt auch dann keine Einigung zustande, entscheidet die
                    Schulpflege.
                </li>
                <li>{paperHint}</li>
            </ol>
        </Collapsible>
    );
}
