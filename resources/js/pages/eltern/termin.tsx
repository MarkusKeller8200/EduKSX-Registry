import { Head, router, usePage } from '@inertiajs/react';
import { Alert, AlertDialog, Button, buttonClasses, cn } from '@eduksx/ui';
import type { ValueColor } from '@eduksx/ui';
import {
    Ban,
    CalendarCheck,
    CalendarDays,
    CalendarPlus,
    Check,
    Clock,
    Lock,
    MapPin,
    User,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { useState } from 'react';
import type { FormEvent } from 'react';
import FocusMessage from '@/components/focus-message';
import {
    PORTAL_BUTTON,
    PortalNote,
    PortalPanel,
    PortalStatus,
    TeacherContact,
} from '@/components/parent-portal';
import ParentLayout from '@/layouts/parent-layout';
import type { ParentSessionTime } from '@/layouts/parent-layout';
import {
    bookingState,
    longDate,
    slotsByDay,
    timeSpan,
} from '@/lib/parent-portal';
import { useParentPreview } from '@/lib/parent-preview';
import type {
    BookingState,
    PortalAppointment,
    PortalHeader,
    PortalTeacher,
} from '@/lib/parent-portal';
import { msg, useParentText } from '@/lib/parent-language';

type Slot = {
    id: string;
    date: string;
    time: string;
    duration: number;
    place: string | null;
};

type Props = {
    portal: PortalHeader;
    teachers: PortalTeacher[];
    appointment: (PortalAppointment & { duration: number | null }) | null;
    booking: {
        online: boolean;
        changeable: boolean;
        /** die Buchung hat einen Verzicht aufgehoben (#1046) */
        waiver_lifted: boolean;
    };
    slots: Slot[];
    change_hours: number;
    writable: boolean;
    /** Eltern verzichten auf einen Termin (#294) */
    waived: boolean;
    /** ohne Brief gesendet, noch nicht bestätigt (#1046) */
    waiver_pending: 'waiver' | 'waiver_withdrawal' | null;
    session: ParentSessionTime;
};

const STATES: Record<
    BookingState,
    { icon: LucideIcon; color: ValueColor; label: string }
> = {
    none: { icon: Clock, color: 'amber', label: msg('Noch kein Termin') },
    available: {
        icon: CalendarDays,
        color: 'sky',
        label: msg('Termine verfügbar'),
    },
    booked: {
        icon: CalendarCheck,
        color: 'emerald',
        label: msg('Termin bestätigt'),
    },
    assigned: { icon: User, color: 'violet', label: msg('Termin zugewiesen') },
    locked: {
        icon: Lock,
        color: 'emerald',
        label: msg('Termin bestätigt, Änderungsfrist abgelaufen'),
    },
    past: { icon: Check, color: 'slate', label: msg('Gespräch vorbei') },
    waived: { icon: Ban, color: 'slate', label: msg('Kein Termin gewünscht') },
};

/**
 * Gesprächstermin im Elternzugang (#227, #839, U120): Zustand zuoberst, darunter die freien Zeiten der Klasse nach Tagen.
 * Buchen, umbuchen und absagen bis 48 Stunden vor dem Termin; danach nur über die Klassenlehrperson. Keine Angaben zu
 * anderen Kindern.
 */
export default function ParentBooking({
    portal,
    teachers,
    appointment,
    booking,
    slots,
    change_hours: changeHours,
    writable,
    waived,
    waiver_pending: waiverPending,
    session,
}: Props) {
    const { t, ts } = useParentText();
    const { path } = useParentPreview();
    const { errors, parentLimited: limited } = usePage<{
        errors: Record<string, string>;
        parentLimited?: boolean;
    }>().props;
    const canWaive = writable && waiverPending !== 'waiver';
    const [cancel, setCancel] = useState(false);
    const [waive, setWaive] = useState(false);
    const [changing, setChanging] = useState(false);
    const state = bookingState({
        appointment,
        booking,
        waived,
        slots: slots.length,
    });
    const { icon, color, label } = STATES[state];
    const choosing =
        writable && (state === 'available' || (state === 'booked' && changing));

    return (
        <ParentLayout
            signedIn
            session={session}
            hero={{
                title: t('Gesprächstermin'),
                subtitle: t(
                    'Übertritt von {0} · {1}',
                    portal.given_name,
                    ts(portal.school_year),
                ),
            }}
        >
            <Head title={t('Termin – Zugang Übertritt')} />
            <FocusMessage trigger={errors.slot ?? errors.shown}>
                <Alert variant="destructive" announce>
                    {ts(errors.slot ?? errors.shown)}
                </Alert>
            </FocusMessage>
            <PortalPanel title={t('Ihr Termin')}>
                <PortalStatus icon={icon} color={color}>
                    {t(label)}
                </PortalStatus>
                {appointment ? (
                    <AppointmentDetails
                        appointment={appointment}
                        teachers={teachers}
                    />
                ) : null}
                <StateText state={state} />
                {booking.waiver_lifted && !appointment?.past ? (
                    <p>
                        {t(
                            'Mit der Buchung gilt ein früherer Verzicht auf diesen Termin nicht mehr.',
                        )}
                    </p>
                ) : null}
                {appointment && !appointment.past ? (
                    <div className="grid gap-3 md:w-fit md:auto-cols-fr md:grid-flow-col">
                        <a
                            href={path('/eltern/termin/kalender')}
                            download
                            className={buttonClasses({
                                size: 'lg',
                                className: PORTAL_BUTTON,
                            })}
                        >
                            <CalendarPlus className="size-5" aria-hidden />
                            {t('In den Kalender übernehmen')}
                        </a>
                        {state === 'booked' ? (
                            <>
                                {slots.length > 0 ? (
                                    <Button
                                        variant="outline"
                                        size="lg"
                                        className={PORTAL_BUTTON}
                                        aria-expanded={changing}
                                        onClick={() => setChanging(!changing)}
                                    >
                                        {t('Anderen Termin wählen')}
                                    </Button>
                                ) : null}
                                <Button
                                    variant="outline"
                                    size="lg"
                                    className={PORTAL_BUTTON}
                                    onClick={() => setCancel(true)}
                                >
                                    {t('Termin absagen')}
                                </Button>
                            </>
                        ) : null}
                    </div>
                ) : null}
                {writable &&
                (waiverPending === 'waiver' ||
                    (state === 'waived' && waiverPending === null)) ? (
                    <Button
                        variant="outline"
                        size="lg"
                        className={cn(PORTAL_BUTTON, 'self-start')}
                        onClick={() =>
                            router.delete('/eltern/termin/verzicht', {
                                preserveScroll: true,
                            })
                        }
                    >
                        {t('Verzicht zurücknehmen')}
                    </Button>
                ) : null}
                {canWaive && state === 'none' ? (
                    <WaiveButton onClick={() => setWaive(true)} />
                ) : null}
                {errors.waiver ? (
                    <p role="alert" className="text-destructive">
                        {ts(errors.waiver)}
                    </p>
                ) : null}
            </PortalPanel>
            {choosing ? (
                <SlotPicker
                    slots={slots}
                    rebook={appointment !== null}
                    onBooked={() => setChanging(false)}
                />
            ) : null}
            {canWaive && state === 'available' ? (
                <WaiveButton onClick={() => setWaive(true)} />
            ) : null}
            {state === 'none' || state === 'available' || state === 'booked' ? (
                <PortalNote>
                    <p>
                        {t(
                            'Online gebuchte Termine können Sie bis {0} Stunden vorher ändern oder absagen.',
                            changeHours,
                        )}{' '}
                        {t(
                            'Fragen? Bitte wenden Sie sich an die Klassenlehrperson.',
                        )}
                    </p>
                </PortalNote>
            ) : null}
            <TeacherContact teachers={teachers} />
            <AlertDialog
                open={waive}
                onOpenChange={setWaive}
                title={t('Auf einen Termin verzichten?')}
                description={
                    limited
                        ? t(
                              'Ihr Verzicht gilt erst, wenn die Klassenlehrperson ihn mit Ihnen bestätigt hat. Sie kann trotzdem einen Termin vorschlagen. Den Verzicht können Sie bis zur Frist zurücknehmen.',
                          )
                        : t(
                              'Die Klassenlehrperson sieht, dass Sie kein Gespräch wünschen. Sie kann trotzdem einen Termin vorschlagen. Den Verzicht können Sie bis zur Frist zurücknehmen.',
                          )
                }
                confirmLabel={t('Verzichten')}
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
                title={t('Termin absagen?')}
                description={t(
                    'Der Termin wird frei. Danach wählen Sie einen neuen Termin.',
                )}
                confirmLabel={t('Absagen')}
                tone="destructive"
                onConfirm={() => {
                    router.delete('/eltern/termin', { preserveScroll: true });
                    setCancel(false);
                }}
            />
        </ParentLayout>
    );
}

function WaiveButton({ onClick }: { onClick: () => void }) {
    const { t } = useParentText();
    return (
        <Button
            variant="link"
            className="min-h-11 self-start px-0 text-base"
            onClick={onClick}
        >
            {t('Auf einen Termin verzichten')}
        </Button>
    );
}

function AppointmentDetails({
    appointment,
    teachers,
}: {
    appointment: NonNullable<Props['appointment']>;
    teachers: PortalTeacher[];
}) {
    const { locale, t } = useParentText();
    const rows: { icon: LucideIcon; label: string; value: string }[] = [
        {
            icon: CalendarDays,
            label: t('Datum'),
            value: longDate(appointment.date, locale),
        },
        {
            icon: Clock,
            label: t('Uhrzeit'),
            value: t(
                '{0} Uhr',
                timeSpan(appointment.time, appointment.duration),
            ),
        },
        ...(appointment.place
            ? [
                  {
                      icon: MapPin,
                      // nicht «Ort»: Das ist in den Übersetzungen der Wohnort
                      label: t('Ort:').replace(/:$/, ''),
                      value: appointment.place,
                  },
              ]
            : []),
        ...(teachers && teachers.length > 0
            ? [
                  {
                      icon: User,
                      label: t('Klassenlehrperson'),
                      value: teachers.map((t) => t.name).join(', '),
                  },
              ]
            : []),
    ];

    return (
        <dl className="flex flex-col gap-3">
            {rows.map(({ icon: Icon, label, value }) => (
                <div key={label} className="flex items-start gap-3">
                    <Icon
                        className="mt-1 size-5 shrink-0 text-muted-foreground"
                        aria-hidden
                    />
                    <div className="min-w-0">
                        <dt className="text-sm text-muted-foreground">
                            {label}
                        </dt>
                        <dd className="text-lg font-semibold wrap-anywhere">
                            {value}
                        </dd>
                    </div>
                </div>
            ))}
        </dl>
    );
}

function StateText({ state }: { state: BookingState }) {
    const { t } = useParentText();
    switch (state) {
        case 'none':
            return (
                <>
                    <p>
                        {t(
                            'Die Klassenlehrperson teilt Ihnen den Termin mit oder gibt hier Termine zur Auswahl frei.',
                        )}
                    </p>
                    <p className="font-semibold">
                        {t('Sie müssen momentan nichts tun.')}
                    </p>
                </>
            );
        case 'available':
            return (
                <p>{t('Bitte wählen Sie unten eine Zeit, die Ihnen passt.')}</p>
            );
        case 'assigned':
            return (
                <p>
                    {t(
                        'Die Klassenlehrperson hat den Termin festgelegt. Passt er nicht, wenden Sie sich bitte an sie.',
                    )}
                </p>
            );
        case 'locked':
            return (
                <p>
                    {t(
                        'Für eine Änderung wenden Sie sich bitte an die Klassenlehrperson.',
                    )}
                </p>
            );
        case 'waived':
            return (
                <p>
                    {t(
                        'Sie verzichten auf einen Termin. Die Klassenlehrperson sieht das und meldet sich bei Bedarf bei Ihnen.',
                    )}
                </p>
            );
        default:
            return null;
    }
}

/** Freie Zeiten nach Tagen als Auswahl, darunter die gewählte Zeit und der Knopf: Gebucht wird erst mit dem Knopf. */
function SlotPicker({
    slots,
    rebook,
    onBooked,
}: {
    slots: Slot[];
    rebook: boolean;
    onBooked: () => void;
}) {
    const { locale, t } = useParentText();
    const [chosen, setChosen] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const slot = slots.find((s) => s.id === chosen) ?? null;
    const places = [...new Set(slots.map((s) => s.place))];
    const samePlace = places.length === 1 ? places[0] : null;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (!slot) {
            return;
        }
        router.post(
            '/eltern/termin',
            {
                slot: slot.id,
                shown: `${slot.date} ${slot.time} ${slot.duration}`,
            },
            {
                preserveScroll: 'errors',
                onStart: () => setBusy(true),
                onSuccess: onBooked,
                onFinish: () => setBusy(false),
            },
        );
    };

    return (
        <PortalPanel
            title={rebook ? t('Anderen Termin wählen') : t('Termin wählen')}
        >
            <form className="flex flex-col gap-6" onSubmit={submit}>
                {samePlace ? (
                    <p className="flex items-center gap-2">
                        <MapPin
                            className="size-5 shrink-0 text-muted-foreground"
                            aria-hidden
                        />
                        <span className="sr-only">{t('Ort:')} </span>
                        {samePlace}
                    </p>
                ) : null}
                {slotsByDay(slots).map((day) => (
                    <fieldset key={day.date} className="min-w-0">
                        <legend className="mb-3 text-lg font-semibold">
                            {longDate(day.date, locale)}
                        </legend>
                        <div className="grid grid-cols-[repeat(auto-fill,minmax(6.5rem,1fr))] gap-3">
                            {day.slots.map((s) => (
                                <label
                                    key={s.id}
                                    className="group relative flex min-h-14 cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-input bg-background px-2 py-2 text-center hover:bg-muted has-checked:border-primary has-checked:bg-primary has-checked:text-primary-foreground has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring"
                                >
                                    <input
                                        type="radio"
                                        name="slot"
                                        value={s.id}
                                        checked={chosen === s.id}
                                        onChange={() => setChosen(s.id)}
                                        // so gross wie das Feld, damit es beim Fokus ganz ins Bild rollt
                                        className="absolute inset-0 size-full cursor-pointer opacity-0"
                                    />
                                    <span className="flex items-center gap-1.5 text-lg font-semibold">
                                        <Check
                                            className="hidden size-5 group-has-checked:block"
                                            aria-hidden
                                        />
                                        {s.time}
                                        <span className="sr-only">
                                            {' '}
                                            {t('Uhr, {0} Minuten', s.duration)}
                                        </span>
                                    </span>
                                    {!samePlace && s.place ? (
                                        <span className="text-sm wrap-anywhere">
                                            {s.place}
                                        </span>
                                    ) : null}
                                </label>
                            ))}
                        </div>
                    </fieldset>
                ))}
                {/* auf dem Handy über dem Menü sichtbar, sobald eine Zeit gewählt ist */}
                <div
                    data-booking-bar={slot ? '' : undefined}
                    className={cn(
                        'flex flex-col gap-3 border-t border-border bg-card pt-4 sm:flex-row sm:items-center sm:justify-between',
                        slot &&
                            'max-lg:bottom-[calc(4rem+env(safe-area-inset-bottom))] max-lg:z-(--layer-raised) max-lg:-mb-4 max-lg:pb-4 sm:max-lg:-mb-6 max-lg:[@media(min-height:30rem)]:sticky',
                    )}
                >
                    <p aria-live="polite" className="font-semibold">
                        {slot
                            ? t(
                                  '{0}, {1} Uhr',
                                  longDate(slot.date, locale),
                                  timeSpan(slot.time, slot.duration),
                              )
                            : t('Noch keine Zeit gewählt')}
                    </p>
                    <Button
                        type="submit"
                        size="lg"
                        className={PORTAL_BUTTON}
                        loading={busy}
                        disabled={!slot}
                    >
                        {rebook ? t('Termin umbuchen') : t('Termin buchen')}
                    </Button>
                </div>
            </form>
        </PortalPanel>
    );
}
