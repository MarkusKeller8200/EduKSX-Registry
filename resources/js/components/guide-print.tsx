import { DropdownMenu, buttonClasses } from '@eduksx/ui';
import { Printer } from '@eduksx/ui/lucide';
import { useEffect, useState } from 'react';
import { createPortal, flushSync } from 'react-dom';
import { GuideChapterBody } from '@/components/guide-blocks';
import type { SchoolContact } from '@/components/school-address';
import { GUIDE_CHAPTERS } from '@/lib/guide-content';
import type { GuideChapter } from '@/lib/guide-content';
import type { ScheduleEntry } from '@/lib/schedule-format';

/**
 * Knopf «Drucken» und Druckblatt (#685): ein Kapitel oder der ganze Leitfaden. Ctrl+P druckt, was auf der Seite steht:
 * das offene Kapitel oder ohne `chapter` («Klassisch») alle; dort nennt das Menü jedes Kapitel. Das Blatt hängt
 * direkt an `body`, damit `app.css` alles andere ausblenden kann (wie `schedule-print.tsx`). Haken werden nicht gedruckt.
 */
export function GuidePrint({
    chapter,
    round,
    ...content
}: {
    chapter?: GuideChapter;
    round: string;
    school: SchoolContact;
    guideUrl: string | null;
    schedule: ScheduleEntry[];
}) {
    /** aus dem Menü gewählt; null = was auf der Seite steht */
    const [chosen, setChosen] = useState<GuideChapter[] | null>(null);
    const shown = chosen ?? (chapter ? [chapter] : GUIDE_CHAPTERS);

    useEffect(() => {
        const reset = () => setChosen(null);
        window.addEventListener('afterprint', reset);

        return () => window.removeEventListener('afterprint', reset);
    }, []);

    const print = (chapters: GuideChapter[]) => {
        flushSync(() => setChosen(chapters));
        window.print();
    };

    return (
        <>
            <DropdownMenu
                label="Leitfaden drucken"
                align="end"
                triggerClassName={buttonClasses({ variant: 'outline' })}
                trigger={
                    <>
                        <Printer className="size-4" aria-hidden />
                        Drucken
                    </>
                }
                items={[
                    {
                        id: 'alles',
                        label: 'Ganzer Leitfaden',
                        onSelect: () => print(GUIDE_CHAPTERS),
                    },
                    ...(chapter ? [chapter] : GUIDE_CHAPTERS).map((c) => ({
                        id: c.id,
                        label: `Kapitel «${c.nav}»`,
                        onSelect: () => print([c]),
                    })),
                ]}
            />
            {createPortal(
                <div
                    data-print="only"
                    data-print-sheet
                    className="text-[10pt] leading-snug"
                >
                    <p>{content.school.name}</p>
                    <h1 className="mb-4 text-[16pt] font-semibold">
                        Leitfaden zum Übertritt, {round}
                    </h1>
                    {shown.map((c) => (
                        <section key={c.id} className="mb-6">
                            <h2 className="mb-2 text-[13pt] font-semibold">
                                {c.title}
                            </h2>
                            <GuideChapterBody chapter={c} {...content} />
                        </section>
                    ))}
                </div>,
                document.body,
            )}
        </>
    );
}
