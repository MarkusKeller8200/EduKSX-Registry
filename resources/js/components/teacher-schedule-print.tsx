import { DropdownMenu, buttonClasses } from '@eduksx/ui';
import { Printer } from '@eduksx/ui/lucide';
import { useEffect, useState } from 'react';
import { createPortal, flushSync } from 'react-dom';
import type { Holiday } from '@/components/month-calendar';
import {
    PRINT_CELL,
    ScheduleSheet,
    printDate,
    printDay,
} from '@/components/schedule-print';
import type { ScheduleSheetHead } from '@/components/schedule-print';
import type { ScheduleEntry } from '@/lib/schedule-format';
import { timeRange } from '@/lib/teacher-calendar';
import type { Conversation } from '@/lib/teacher-calendar';

type Print = 'terminplan' | 'liste' | 'namen';

/**
 * Drucken im Terminplan der Klassenlehrperson (#676): Terminplan oder Gesprächsliste. Namen stehen nur auf dem Blatt,
 * solange «mit Namen» druckt; Ctrl+P druckt den Terminplan ohne Gespräche (Auflage 1818).
 */
export function TeacherSchedulePrint({
    head,
    className,
    entries,
    holidays,
    conversations,
    presentation,
}: {
    head: ScheduleSheetHead;
    /** Name der Klasse */
    className: string;
    entries: ScheduleEntry[];
    holidays: Holiday[];
    conversations: Conversation[];
    /** Präsentationsmodus: weder Namen noch Orte */
    presentation: boolean;
}) {
    const [printing, setPrinting] = useState<Print>('terminplan');

    useEffect(() => {
        const reset = () => setPrinting('terminplan');
        // «focus», falls ein Browser `afterprint` auslässt: Ctrl+P druckt nie Namen
        const events = ['afterprint', 'focus'];
        events.forEach((e) => window.addEventListener(e, reset));

        return () =>
            events.forEach((e) => window.removeEventListener(e, reset));
    }, []);

    const item = (id: Print, label: string) => ({
        id,
        label,
        onSelect: () => {
            flushSync(() => setPrinting(id));
            window.print();
        },
    });

    return (
        <>
            <DropdownMenu
                label="Drucken"
                triggerClassName={buttonClasses({
                    variant: 'outline',
                    className: 'size-full',
                })}
                trigger={
                    <>
                        <Printer className="size-4" aria-hidden />
                        Drucken
                    </>
                }
                items={[
                    item('terminplan', 'Terminplan'),
                    item('liste', 'Gesprächsliste ohne Namen'),
                    ...(presentation
                        ? []
                        : [
                              item(
                                  'namen',
                                  'Gesprächsliste mit Namen (vertraulich)',
                              ),
                          ]),
                ]}
            />
            {printing === 'terminplan' ? (
                <ScheduleSheet
                    head={head}
                    entries={entries}
                    holidays={holidays}
                    notes={false}
                />
            ) : (
                <ConversationSheet
                    head={head}
                    className={className}
                    conversations={conversations}
                    names={printing === 'namen' && !presentation}
                    places={!presentation}
                />
            )}
        </>
    );
}

const CONFIDENTIAL =
    'Vertraulich – nicht weitergeben, nach Gebrauch vernichten';

function ConversationSheet({
    head,
    className,
    conversations,
    names,
    places,
}: {
    head: ScheduleSheetHead;
    className: string;
    conversations: Conversation[];
    names: boolean;
    places: boolean;
}) {
    const columns = [
        'Datum',
        'Zeit',
        'Dauer',
        ...(names ? ['Kind'] : []),
        ...(places ? ['Ort'] : []),
    ];

    return createPortal(
        <div
            data-print="only"
            data-print-sheet
            className="text-[10pt] leading-snug"
        >
            <h1 className="text-[16pt] font-semibold">
                Gesprächsliste Klasse {className}
            </h1>
            <p className="mb-4">
                Übertritt {head.school_year}, Stand: {printDate()}
            </p>
            {conversations.length === 0 ? (
                <p>Noch keine Gespräche geplant.</p>
            ) : (
                <table className="w-full border-collapse">
                    <thead>
                        {/* die Kopfzeile wiederholt sich auf jeder Seite */}
                        {names ? (
                            <tr>
                                <th
                                    colSpan={columns.length}
                                    className={PRINT_CELL}
                                >
                                    {CONFIDENTIAL}
                                </th>
                            </tr>
                        ) : null}
                        <tr>
                            {columns.map((column) => (
                                <th
                                    key={column}
                                    scope="col"
                                    className={PRINT_CELL}
                                >
                                    {column}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {conversations.map((c) => (
                            <tr key={c.key}>
                                <td
                                    className={`${PRINT_CELL} whitespace-nowrap`}
                                >
                                    {printDay(c.date)}
                                </td>
                                <td
                                    className={`${PRINT_CELL} whitespace-nowrap`}
                                >
                                    {timeRange(c)}
                                </td>
                                <td
                                    className={`${PRINT_CELL} whitespace-nowrap`}
                                >
                                    {c.duration} Min.
                                </td>
                                {names ? (
                                    <td className={PRINT_CELL}>{c.name}</td>
                                ) : null}
                                {places ? (
                                    <td className={PRINT_CELL}>
                                        {c.place ?? ''}
                                    </td>
                                ) : null}
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
        </div>,
        document.body,
    );
}
