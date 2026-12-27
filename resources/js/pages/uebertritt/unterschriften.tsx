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
import { ArrowRight, FileText, Laptop, Users } from '@eduksx/ui/lucide';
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
}: SignaturesPage) {
    const classic = useStil() === 'klassisch';
    const empty = signatures.total === 0;

    return (
        <TransitionLayout>
            <Head title="Unterschriften – Übertritt" />
            <ClassHeader class={klass} />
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
                <Classic signatures={signatures} unsigned={unsigned} />
            ) : (
                <Campus signatures={signatures} unsigned={unsigned} />
            )}
            <Disagreement />
        </TransitionLayout>
    );
}

type Parts = Pick<SignaturesPage, 'signatures' | 'unsigned'>;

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
            label={`${signatures.signed} von ${kindern(signatures.total)} vollständig unterschrieben`}
            value={signatures.signed}
            max={signatures.total}
            showValue={false}
            tone={signatures.missing === 0 ? 'success' : 'default'}
        />
    );
}

/** Bis zur Klärung der Rechtslage gilt in jedem Fall das Papier (U75, Auflage 610). */
function PaperNote({
    channels,
}: {
    channels: Parts['signatures']['channels'];
}) {
    const without = channels.onsite + channels.digital;

    return without > 0 ? (
        <p className="text-sm">
            Bei {kindern(without)} fehlt noch das unterschriebene Blatt. Lassen
            Sie immer zusätzlich auf Papier unterschreiben.
        </p>
    ) : null;
}

function Campus({ signatures, unsigned }: Parts) {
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
                    <PaperNote channels={signatures.channels} />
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
function Classic({ signatures, unsigned }: Parts) {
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
                <PaperNote channels={signatures.channels} />
            </PageSection>
            <PageSection number={2} title="Offene Unterschriften" panel={false}>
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

function Disagreement() {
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
                <li>
                    Lassen Sie in jedem Fall auch den Papierausdruck
                    unterschreiben. Er gilt, bis die Rechtslage geklärt ist.
                </li>
            </ol>
        </Collapsible>
    );
}
