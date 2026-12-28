import { Head, router, usePage } from '@inertiajs/react';
import { Alert, AlertDialog, Badge, Button } from '@eduksx/ui';
import { useState } from 'react';
import FocusMessage from '@/components/focus-message';
import { PageBand, PageSection, SectionNote } from '@/components/page-layout';
import ParentLayout from '@/layouts/parent-layout';
import type { ParentSessionTime } from '@/layouts/parent-layout';
import { formatDate } from '@/types/shared';

type Slot = {
    id: string;
    date: string;
    time: string;
    duration: number;
    place: string | null;
};

type Props = {
    appointment: {
        date: string;
        time: string;
        place: string | null;
        duration: number | null;
    } | null;
    booking: { online: boolean; changeable: boolean };
    slots: Slot[];
    change_hours: number;
    writable: boolean;
    /** Eltern verzichten auf einen Termin (#294) */
    waived: boolean;
    session: ParentSessionTime;
};

/** «Montag, 18.01.2027» (Datum ohne Zeitzone, Y-m-d) */
function weekday(date: string): string {
    const [y, m, d] = date.split('-').map(Number);
    const name = new Intl.DateTimeFormat('de-CH', { weekday: 'long' }).format(
        new Date(y, m - 1, d),
    );

    return `${name}, ${formatDate(date)}`;
}

/**
 * Gesprächstermin im Elternzugang (#227, Paket E4): eigener Termin und freie Zeitfenster der Klasse. Buchen, umbuchen
 * und absagen bis 48 Stunden vor dem Termin; danach nur über die Klassenlehrperson. Keine Angaben zu anderen Kindern.
 */
export default function ParentBooking({
    appointment,
    booking,
    slots,
    change_hours: changeHours,
    writable,
    waived,
    session,
}: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [busy, setBusy] = useState<string | null>(null);
    const [cancel, setCancel] = useState(false);
    const [waive, setWaive] = useState(false);

    const book = (slot: Slot) =>
        router.post(
            '/eltern/termin',
            {
                slot: slot.id,
                shown: `${slot.date} ${slot.time} ${slot.duration}`,
            },
            {
                preserveScroll: true,
                onStart: () => setBusy(slot.id),
                onFinish: () => setBusy(null),
            },
        );

    return (
        <ParentLayout signedIn session={session}>
            <Head title="Termin – Zugang Übertritt" />
            <PageBand
                title="Gesprächstermin"
                badges={
                    appointment ? (
                        <Badge variant="success">Termin steht</Badge>
                    ) : (
                        <Badge variant="outline">Noch kein Termin</Badge>
                    )
                }
            >
                Termin für das Gespräch mit der Klassenlehrperson über den
                Übertritt.
            </PageBand>
            <FocusMessage trigger={errors.slot ?? errors.shown}>
                <Alert variant="destructive" announce>
                    {errors.slot ?? errors.shown}
                </Alert>
            </FocusMessage>
            <PageSection
                number={1}
                title="Ihr Termin"
                columns={1}
                description={
                    <SectionNote>
                        Bis {changeHours} Stunden vor dem Termin können Sie
                        einen online gebuchten Termin ändern oder absagen.
                    </SectionNote>
                }
            >
                {appointment ? (
                    <>
                        <p className="text-lg font-medium">
                            {weekday(appointment.date)}, {appointment.time} Uhr
                            {appointment.duration
                                ? ` (${appointment.duration} Minuten)`
                                : ''}
                        </p>
                        {appointment.place ? (
                            <p>Ort: {appointment.place}</p>
                        ) : null}
                        {booking.online && booking.changeable ? (
                            <div>
                                <Button
                                    variant="outline"
                                    onClick={() => setCancel(true)}
                                >
                                    Termin absagen
                                </Button>
                            </div>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                {booking.online
                                    ? 'Für eine Änderung wenden Sie sich bitte an die Klassenlehrperson.'
                                    : 'Die Klassenlehrperson hat den Termin festgelegt. Für eine Änderung wenden Sie sich bitte an sie.'}
                            </p>
                        )}
                    </>
                ) : waived ? (
                    <>
                        <p>
                            Sie verzichten auf einen Gesprächstermin. Die
                            Klassenlehrperson sieht das und meldet sich bei
                            Bedarf bei Ihnen.
                        </p>
                        {writable ? (
                            <div>
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        router.delete(
                                            '/eltern/termin/verzicht',
                                            {
                                                preserveScroll: true,
                                            },
                                        )
                                    }
                                >
                                    Verzicht zurücknehmen
                                </Button>
                            </div>
                        ) : null}
                    </>
                ) : (
                    <>
                        <p>
                            {slots.length > 0
                                ? 'Bitte wählen Sie unten einen Termin.'
                                : 'Die Klassenlehrperson teilt Ihnen den Termin mit, oder sie gibt hier bald Termine zur Wahl frei.'}
                        </p>
                        {writable ? (
                            <div>
                                <Button
                                    variant="ghost"
                                    onClick={() => setWaive(true)}
                                >
                                    Auf einen Termin verzichten
                                </Button>
                            </div>
                        ) : null}
                    </>
                )}
                {errors.waiver ? (
                    <p role="alert" className="text-sm text-destructive">
                        {errors.waiver}
                    </p>
                ) : null}
            </PageSection>
            {writable && !waived && slots.length > 0 ? (
                <PageSection
                    number={2}
                    title={
                        appointment ? 'Anderen Termin wählen' : 'Termin wählen'
                    }
                    columns={1}
                    description={
                        <p>
                            Freie Termine Ihrer Klasse. Wählen Sie einen, der
                            Ihnen passt.
                        </p>
                    }
                >
                    <ul className="flex flex-col gap-2">
                        {slots.map((slot) => (
                            <li
                                key={slot.id}
                                className="flex flex-col gap-2 rounded-md border border-border p-3 sm:flex-row sm:items-center sm:justify-between"
                            >
                                <span>
                                    <span className="font-medium">
                                        {weekday(slot.date)}, {slot.time} Uhr
                                    </span>
                                    <span className="block text-sm text-muted-foreground">
                                        {slot.duration} Minuten
                                        {slot.place ? `, ${slot.place}` : ''}
                                    </span>
                                </span>
                                <Button
                                    size="lg"
                                    loading={busy === slot.id}
                                    disabled={busy !== null}
                                    aria-label={`Termin ${weekday(slot.date)}, ${slot.time} Uhr ${appointment ? 'umbuchen' : 'buchen'}`}
                                    onClick={() => book(slot)}
                                >
                                    {appointment ? 'Umbuchen' : 'Buchen'}
                                </Button>
                            </li>
                        ))}
                    </ul>
                </PageSection>
            ) : null}
            <AlertDialog
                open={waive}
                onOpenChange={setWaive}
                title="Auf einen Termin verzichten?"
                description="Die Klassenlehrperson sieht, dass Sie kein Gespräch wünschen. Sie kann trotzdem einen Termin vorschlagen. Den Verzicht können Sie bis zur Frist zurücknehmen."
                confirmLabel="Verzichten"
                onConfirm={() => {
                    router.post(
                        '/eltern/termin/verzicht',
                        { confirm: true },
                        { preserveScroll: true },
                    );
                    setWaive(false);
                }}
            />
            <AlertDialog
                open={cancel}
                onOpenChange={setCancel}
                title="Termin absagen?"
                description="Der Termin wird frei. Danach wählen Sie einen neuen Termin."
                confirmLabel="Absagen"
                tone="destructive"
                onConfirm={() => {
                    router.delete('/eltern/termin', { preserveScroll: true });
                    setCancel(false);
                }}
            />
        </ParentLayout>
    );
}
