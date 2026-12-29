import { Head } from '@inertiajs/react';
import {
    Alert,
    Card,
    cn,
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
import {
    CalendarDays,
    Check,
    Clock,
    GraduationCap,
    School,
    Users,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { useId } from 'react';
import { ICON_TONES, type IconTone } from '@/components/icon-card';
import { PageSection, TablePanel } from '@/components/page-layout';
import { PrimaryBand } from '@/components/primary-band';
import {
    DeliveryActionButton,
    DeliveryBadge,
} from '@/components/primary-delivery';
import PrimaryLayout from '@/layouts/primary-layout';
import {
    deliveryHint,
    mainAction,
    otherActions,
    type PrimaryDelivery,
} from '@/lib/primary-delivery';
import { formatDate } from '@/types/shared';

const NO_DELIVERY =
    'Zurzeit gibt es keinen Auftrag. Sie erhalten eine E-Mail, sobald die Sekundarschule Sie einlädt.';

/**
 * Startseite der Schulverwaltung einer Primarschulgemeinde (#111, #903): je Einschulung Stand, Frist, Abschluss, Zahlen und
 * die drei Hauptfunktionen; hervorgehoben ist, was als Nächstes zu tun ist. In «Campus» eine Karte je Einschulung, in
 * «Klassisch» die Tabelle, mit denselben Angaben und Aktionen. Stand immer als Text (WCAG 1.4.1).
 */
export default function PrimaryStart({
    municipality,
    deliveries,
}: {
    municipality: string | null;
    deliveries: PrimaryDelivery[];
}) {
    const classic = useStil() === 'klassisch';

    return (
        <PrimaryLayout>
            <Head title="Listen für die Sekundarschule" />
            <PrimaryBand
                page="primary_overview"
                title="Listen für die Sekundarschule"
                municipality={municipality}
            />
            {municipality === null ? (
                <Alert variant="warning">
                    Ihre Schulgemeinde ist nicht mehr aktiv. Bitte wenden Sie
                    sich an die Sekundarschule.
                </Alert>
            ) : null}
            <PageSection title="Ihre Einschulungen" panel={false}>
                {classic ? (
                    <DeliveryTable deliveries={deliveries} />
                ) : deliveries.length === 0 ? (
                    <Card className="p-5">{NO_DELIVERY}</Card>
                ) : (
                    deliveries.map((d) => (
                        <DeliveryCard key={d.round.id} delivery={d} />
                    ))
                )}
            </PageSection>
        </PrimaryLayout>
    );
}

function DeliveryCard({ delivery: d }: { delivery: PrimaryDelivery }) {
    const id = useId();
    const hint = deliveryHint(d);

    return (
        <Card
            role="group"
            aria-labelledby={id}
            className="flex min-w-0 flex-col gap-0 p-4 sm:p-6"
        >
            <div className="flex flex-wrap items-center gap-x-4 gap-y-3 pb-5">
                <Tile icon={GraduationCap} tone="violet" />
                <h3
                    id={id}
                    className="mr-auto min-w-0 font-title text-xl font-bold wrap-anywhere sm:text-2xl"
                >
                    {d.round.name}
                </h3>
                <DeliveryBadge state={d.state} />
            </div>
            <dl className="grid gap-x-6 gap-y-5 border-y border-border py-5 sm:grid-cols-2 xl:grid-cols-4">
                <Fact
                    icon={CalendarDays}
                    tone="sky"
                    label="Abgabefrist"
                    value={formatDate(d.due_on)}
                />
                <Fact
                    icon={d.completed_on === null ? Clock : Check}
                    tone={d.completed_on === null ? 'amber' : 'emerald'}
                    label="Abgeschlossen am"
                    value={
                        d.completed_on === null
                            ? 'Noch offen'
                            : formatDate(d.completed_on)
                    }
                />
                <Fact
                    icon={School}
                    tone="violet"
                    label="Klassen"
                    value={d.classes ?? '–'}
                />
                <Fact
                    icon={Users}
                    tone="sky"
                    label="Lernende"
                    value={d.students ?? '–'}
                />
            </dl>
            <div className="flex flex-col gap-4 pt-5">
                {hint === null ? null : <p>{hint}</p>}
                {/* gleich gross, die Hauptaktion zuerst; nur Knöpfe und Links, nicht die Rückfrage (`dialog`) */}
                <div className="grid gap-3 md:auto-cols-fr md:grid-flow-col [&>:is(a,button)]:h-auto [&>:is(a,button)]:min-h-11 [&>:is(a,button)]:w-full">
                    <DeliveryActionButton
                        action={mainAction(d)}
                        name={d.round.name}
                        variant="default"
                    />
                    {otherActions(d).map((action) => (
                        <DeliveryActionButton
                            key={action.kind}
                            action={action}
                            name={d.round.name}
                            variant="outline"
                        />
                    ))}
                </div>
            </div>
        </Card>
    );
}

function Tile({ icon: Icon, tone }: { icon: LucideIcon; tone: IconTone }) {
    return (
        <span
            aria-hidden
            className={cn(
                'flex size-12 shrink-0 items-center justify-center rounded-xl',
                ICON_TONES[tone],
            )}
        >
            <Icon className="size-6" />
        </span>
    );
}

function Fact({
    icon,
    tone,
    label,
    value,
}: {
    icon: LucideIcon;
    tone: IconTone;
    label: string;
    value: string | number;
}) {
    return (
        <div className="flex items-center gap-4">
            <Tile icon={icon} tone={tone} />
            <div className="min-w-0">
                <dt className="text-sm text-muted-foreground">{label}</dt>
                <dd className="font-title text-xl font-bold tabular-nums">
                    {value}
                </dd>
            </div>
        </div>
    );
}

/** «Klassisch»: Tabelle wie bisher, mit demselben Stand und denselben Aktionen wie die Karte. */
function DeliveryTable({ deliveries }: { deliveries: PrimaryDelivery[] }) {
    return (
        <TablePanel>
            <Table scrollLabel="Ihre Einschulungen">
                <TableCaption>Ihre Einschulungen</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Einschulung</TableHead>
                        <TableHead>Frist</TableHead>
                        <TableHead>Stand</TableHead>
                        <TableHead>Abgeschlossen am</TableHead>
                        <TableHead numeric>Klassen</TableHead>
                        <TableHead numeric>Lernende</TableHead>
                        <TableHead>Aktion</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {deliveries.length === 0 ? (
                        <TableEmpty colSpan={7}>{NO_DELIVERY}</TableEmpty>
                    ) : (
                        deliveries.map((d) => (
                            <TableRow key={d.round.id}>
                                <TableCell>{d.round.name}</TableCell>
                                <TableCell>{formatDate(d.due_on)}</TableCell>
                                <TableCell className="min-w-56">
                                    <DeliveryBadge state={d.state} />
                                    {deliveryHint(d) === null ? null : (
                                        <span className="mt-1 block text-sm">
                                            {deliveryHint(d)}
                                        </span>
                                    )}
                                </TableCell>
                                <TableCell>
                                    {d.completed_on === null
                                        ? 'Noch offen'
                                        : formatDate(d.completed_on)}
                                </TableCell>
                                <TableCell numeric>
                                    {d.classes ?? '–'}
                                </TableCell>
                                <TableCell numeric>
                                    {d.students ?? '–'}
                                </TableCell>
                                <TableCell>
                                    <div className="grid w-72 gap-2 [&>:is(a,button)]:h-auto [&>:is(a,button)]:min-h-9 [&>:is(a,button)]:w-full">
                                        <DeliveryActionButton
                                            action={mainAction(d)}
                                            name={d.round.name}
                                            variant="default"
                                        />
                                        {otherActions(d).map((action) => (
                                            <DeliveryActionButton
                                                key={action.kind}
                                                action={action}
                                                name={d.round.name}
                                                variant="outline"
                                            />
                                        ))}
                                    </div>
                                </TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>
        </TablePanel>
    );
}
