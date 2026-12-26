import { createPortal } from 'react-dom';
import type { Holiday } from '@/components/month-calendar';
import type { ScheduleEntry } from '@/lib/schedule-format';
import { formatDate } from '@/types/shared';

/** Kopf des Druckblatts (#574): Name der Schule, Logo (#578) und Schuljahr, vom Server. */
export type ScheduleSheetHead = {
    school: string;
    logo: string | null;
    school_year: string;
};

const WEEKDAYS = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];

const day = (date: string): string =>
    `${WEEKDAYS[new Date(`${date}T00:00:00Z`).getUTCDay()]}, ${formatDate(date)}`;

const range = (from: string, until: string | null): string =>
    until === null || until === from
        ? day(from)
        : `${day(from)} bis ${day(until)}`;

const today = (): string =>
    new Intl.DateTimeFormat('de-CH', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        timeZone: 'Europe/Zurich',
    }).format(new Date());

const CELL = 'border-b border-border py-0.5 pr-3 text-left align-top';

/**
 * Druckblatt der Terminliste, A4 hoch (#574): nur beim Drucken sichtbar und dann allein. Es hängt direkt an `body`, damit
 * `app.css` alles andere (Menü, Meldungen, Seiteninhalt) ausblenden kann. Hinweise nur mit `notes` (Verwaltung Sek).
 */
export default function SchedulePrintSheet({
    head,
    entries,
    holidays,
    notes = false,
}: {
    head: ScheduleSheetHead;
    entries: ScheduleEntry[];
    holidays: Holiday[];
    notes?: boolean;
}) {
    return createPortal(
        <div
            data-print="only"
            data-print-sheet
            className="text-[10pt] leading-snug"
        >
            {head.logo === null ? (
                <p>{head.school}</p>
            ) : (
                <img
                    src={head.logo}
                    alt={head.school}
                    className="mb-2 h-auto max-h-[20mm] w-auto max-w-[80mm]"
                />
            )}
            <h1 className="text-[16pt] font-semibold">
                Terminplan Übertritt {head.school_year}
            </h1>
            <p className="mb-4">Stand: {today()}</p>
            <table className="w-full border-collapse">
                <thead>
                    <tr>
                        <th scope="col" className={CELL}>
                            Datum
                        </th>
                        <th scope="col" className={CELL}>
                            Termin
                        </th>
                        {notes ? (
                            <th scope="col" className={CELL}>
                                Hinweis
                            </th>
                        ) : null}
                    </tr>
                </thead>
                <tbody>
                    {entries.map((e) => (
                        <tr key={e.key}>
                            <td className={`${CELL} whitespace-nowrap`}>
                                {range(e.date, e.until)}
                            </td>
                            <td className={CELL}>{e.label}</td>
                            {notes ? (
                                <td className={`${CELL} break-words`}>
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
                                <th scope="col" className={CELL}>
                                    Datum
                                </th>
                                <th scope="col" className={CELL}>
                                    Ferien
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {holidays.map((h) => (
                                <tr key={h.from}>
                                    <td className={`${CELL} whitespace-nowrap`}>
                                        {range(h.from, h.until)}
                                    </td>
                                    <td className={CELL}>{h.name}</td>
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
