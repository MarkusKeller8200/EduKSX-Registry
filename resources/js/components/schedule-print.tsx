import { Button, buttonClasses, DropdownMenu } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { Printer } from '@eduksx/ui/lucide';
import { useEffect, useState } from 'react';
import { createPortal, flushSync } from 'react-dom';
import type { Holiday } from '@/components/month-calendar';
import type { ScheduleEntry } from '@/lib/schedule-format';
import { formatDate } from '@/types/shared';

/** Kopf des Druckblatts (#574): Name der Schule, Logo (#578) und Schuljahr, vom Server. */
export type ScheduleSheetHead = {
    school: string;
    logo: string | null;
    logo_placement: 'right' | 'full';
    school_year: string;
};

const WEEKDAYS = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];

export const printDay = (date: string): string =>
    `${WEEKDAYS[new Date(`${date}T00:00:00Z`).getUTCDay()]}, ${formatDate(date)}`;

const range = (from: string, until: string | null): string =>
    until === null || until === from
        ? printDay(from)
        : `${printDay(from)} bis ${printDay(until)}`;

export const printDate = (): string =>
    new Intl.DateTimeFormat('de-CH', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        timeZone: 'Europe/Zurich',
    }).format(new Date());

export const PRINT_CELL =
    'border-b border-border py-0.5 pr-3 text-left align-top';

/**
 * Druckknöpfe und Druckblatt der Terminliste (#574). Ohne Hinweise ist der Normalfall, auch mit Ctrl+P: Die internen
 * Hinweise stehen nur auf dem Blatt, solange «Mit Hinweisen drucken (intern)» druckt (Auflage 1571). Den Knopf gibt es
 * nur mit `notes`, also wenn der Server die Hinweise liefert (Auflage 1572).
 */
export default function SchedulePrint({
    notes = false,
    menu = false,
    fill = false,
    ...sheet
}: {
    head: ScheduleSheetHead;
    entries: ScheduleEntry[];
    holidays: Holiday[];
    notes?: boolean;
    /** ein Knopf «Drucken» mit Menü statt zweier Knöpfe (#619) */
    menu?: boolean;
    /** Knopf füllt seine Zelle, für `ButtonRow` */
    fill?: boolean;
}) {
    const classic = useStil() === 'klassisch';
    const [internal, setInternal] = useState(false);

    useEffect(() => {
        const reset = () => setInternal(false);
        window.addEventListener('afterprint', reset);
        return () => window.removeEventListener('afterprint', reset);
    }, []);

    const print = (withNotes: boolean) => {
        flushSync(() => setInternal(withNotes));
        window.print();
    };

    return (
        <>
            {menu && notes ? (
                <DropdownMenu
                    label="Terminliste drucken"
                    triggerClassName={
                        classic || fill
                            ? buttonClasses({
                                  variant: 'outline',
                                  className: 'size-full',
                              })
                            : undefined
                    }
                    trigger={
                        <>
                            <Printer className="size-4" aria-hidden />
                            Drucken
                        </>
                    }
                    items={[
                        {
                            id: 'ohne',
                            label: 'Ohne interne Hinweise',
                            onSelect: () => print(false),
                        },
                        {
                            id: 'mit',
                            label: 'Mit Hinweisen (intern)',
                            onSelect: () => print(true),
                        },
                    ]}
                />
            ) : (
                <div className="flex flex-wrap gap-2 print:hidden">
                    <Button
                        variant="outline"
                        className={fill ? 'size-full' : undefined}
                        onClick={() => print(false)}
                    >
                        Terminliste drucken
                    </Button>
                    {notes ? (
                        <Button variant="outline" onClick={() => print(true)}>
                            Mit Hinweisen drucken (intern)
                        </Button>
                    ) : null}
                </div>
            )}
            <ScheduleSheet {...sheet} notes={notes && internal} />
        </>
    );
}

/**
 * Druckblatt, A4 hoch: nur beim Drucken sichtbar und dann allein. Es hängt direkt an `body`, damit `app.css` alles andere
 * (Menü, Meldungen, Seiteninhalt) ausblenden kann.
 */
export function ScheduleSheet({
    head,
    entries,
    holidays,
    notes,
}: {
    head: ScheduleSheetHead;
    entries: ScheduleEntry[];
    holidays: Holiday[];
    notes: boolean;
}) {
    return createPortal(
        <div
            data-print="only"
            data-print-sheet
            className="text-[10pt] leading-snug"
        >
            {notes ? (
                <p className="font-semibold">Intern – nicht weitergeben</p>
            ) : null}
            {head.logo === null ? (
                <p>{head.school}</p>
            ) : (
                <img
                    src={head.logo}
                    alt={head.school}
                    className={
                        head.logo_placement === 'full'
                            ? 'mb-3 h-auto max-h-[35mm] w-full object-contain'
                            : 'mb-2 ml-auto h-auto max-h-[20mm] w-auto max-w-[80mm]'
                    }
                />
            )}
            <h1 className="text-[16pt] font-semibold">
                Terminplan Übertritt {head.school_year}
            </h1>
            <p className="mb-4">Stand: {printDate()}</p>
            <table className="w-full border-collapse">
                <thead>
                    {/* die Kopfzeile wiederholt sich auf jeder Seite */}
                    {notes ? (
                        <tr>
                            <th colSpan={3} className={PRINT_CELL}>
                                Intern – nicht weitergeben
                            </th>
                        </tr>
                    ) : null}
                    <tr>
                        <th scope="col" className={PRINT_CELL}>
                            Datum
                        </th>
                        <th scope="col" className={PRINT_CELL}>
                            Termin
                        </th>
                        {notes ? (
                            <th scope="col" className={PRINT_CELL}>
                                Hinweis
                            </th>
                        ) : null}
                    </tr>
                </thead>
                <tbody>
                    {entries.map((e) => (
                        <tr key={e.key}>
                            <td className={`${PRINT_CELL} whitespace-nowrap`}>
                                {range(e.date, e.until)}
                            </td>
                            <td className={PRINT_CELL}>{e.label}</td>
                            {notes ? (
                                <td className={`${PRINT_CELL} break-words`}>
                                    {e.note}
                                </td>
                            ) : null}
                        </tr>
                    ))}
                </tbody>
            </table>
            {holidays.length > 0 ? (
                <div className="break-inside-avoid">
                    <h2 className="mt-5 mb-1 text-[12pt] font-semibold">
                        Ferien
                    </h2>
                    <table className="border-collapse">
                        <thead>
                            <tr>
                                <th scope="col" className={PRINT_CELL}>
                                    Datum
                                </th>
                                <th scope="col" className={PRINT_CELL}>
                                    Ferien
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {holidays.map((h) => (
                                <tr key={h.from}>
                                    <td
                                        className={`${PRINT_CELL} whitespace-nowrap`}
                                    >
                                        {range(h.from, h.until)}
                                    </td>
                                    <td className={PRINT_CELL}>{h.name}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            ) : null}
        </div>,
        document.body,
    );
}
