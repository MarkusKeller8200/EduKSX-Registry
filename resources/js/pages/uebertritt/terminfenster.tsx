import { Head } from '@inertiajs/react';
import { Alert, Badge } from '@eduksx/ui';
import { useState } from 'react';
import CalendarSources from '@/components/calendar-sources';
import type { CalendarFeedProps } from '@/components/calendar-sources';
import { PageBand, PageSection, SectionNote } from '@/components/page-layout';
import SlotCalendar from '@/components/slot-calendar';
import SlotSection from '@/components/slot-section';
import type { Slots } from '@/components/slot-section';
import TransitionLayout from '@/layouts/transition-layout';
import type { BusyBlock } from '@/lib/ics-busy';

/**
 * Terminfenster der Klassenlehrperson (#289, Paket L3; #290 L4): Kalender mit Drag & Drop im 15-Minuten-Raster, eigener
 * Kalender als .ics nur im Browser, darunter die Liste aller Fenster mit Anzahl gegenüber den Kindern der Klasse.
 */
export default function SlotPlanning({
    class: klass,
    children,
    slots,
    calendar_feed,
}: {
    calendar_feed: CalendarFeedProps;
    class: { name: string; school: string };
    children: number;
    slots: NonNullable<Slots>;
}) {
    const [busy, setBusy] = useState<BusyBlock[]>([]);
    const count = slots.items.length;
    const free = slots.items.filter((s) => s.booked_by === null).length;
    const enough = count >= children;

    return (
        <TransitionLayout signedIn>
            <Head title="Terminfenster – Übertritt" />
            <PageBand
                title="Terminfenster"
                badges={
                    <>
                        <Badge variant="outline">
                            Klasse {klass.name}, {klass.school}
                        </Badge>
                        <Badge variant={enough ? 'success' : 'warning'}>
                            {count} Fenster für {children}{' '}
                            {children === 1 ? 'Kind' : 'Kinder'}
                        </Badge>
                        <Badge variant="outline">{free} frei</Badge>
                    </>
                }
            >
                Legen Sie die möglichen Gesprächszeiten an. Die Eltern wählen
                nach der Freigabe online einen Termin.
            </PageBand>
            {slots.locked ? (
                <Alert variant="warning">
                    Die Frist ist abgelaufen. Die Fenster sind nur noch lesbar.
                </Alert>
            ) : null}
            {!enough ? (
                <Alert variant="warning" title="Zu wenige Fenster">
                    Es sollten mindestens so viele Fenster sein, wie die Klasse
                    Kinder hat: noch {children - count} Fenster fehlen.
                </Alert>
            ) : null}
            <PageSection
                number={1}
                title="Kalender"
                columns={1}
                description={
                    <>
                        <SectionNote>
                            Wählen Sie die Fensterlänge und ziehen Sie «Neues
                            Fenster» in den Kalender, oder klicken Sie in eine
                            freie Stelle. Freie Fenster verschieben Sie mit der
                            Maus; alles rastet auf 15 Minuten ein.
                        </SectionNote>
                        <SectionNote>
                            Blenden Sie Ihren Outlook-Kalender ein, damit freie
                            Zeiten sichtbar werden: als Abo (Adresse des
                            veröffentlichten Kalenders) oder als .ics-Datei. Es
                            erscheinen nur belegte Zeiten, keine Titel. Vom
                            Kalender speichert die Registry nichts; die
                            Abo-Adresse bleibt verschlüsselt hinterlegt, bis Sie
                            sie entfernen.
                        </SectionNote>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    <CalendarSources feed={calendar_feed} onLoad={setBusy} />
                    <SlotCalendar
                        slots={slots.items}
                        locked={slots.locked}
                        busy={busy}
                    />
                </div>
            </PageSection>
            <SlotSection slots={slots} number={2} />
        </TransitionLayout>
    );
}
