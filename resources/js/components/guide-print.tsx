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
 * Knopf «Drucken» und Druckblatt (#685): das offene Kapitel, auch mit Ctrl+P, oder der ganze Leitfaden. Das Blatt hängt
 * direkt an `body`, damit `app.css` alles andere ausblenden kann (wie `schedule-print.tsx`). Haken werden nicht gedruckt.
 */
export function GuidePrint({
    chapter,
    round,
    ...content
}: {
    chapter: GuideChapter;
    round: string;
    school: SchoolContact;
    guideUrl: string | null;
    schedule: ScheduleEntry[];
}) {
    const [all, setAll] = useState(false);

    useEffect(() => {
        const reset = () => setAll(false);
        window.addEventListener('afterprint', reset);

        return () => window.removeEventListener('afterprint', reset);
    }, []);

    const print = (whole: boolean) => {
        flushSync(() => setAll(whole));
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
                        id: 'kapitel',
                        label: `Kapitel «${chapter.nav}»`,
                        onSelect: () => print(false),
                    },
                    {
                        id: 'alles',
                        label: 'Ganzer Leitfaden',
                        onSelect: () => print(true),
                    },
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
                    {(all ? GUIDE_CHAPTERS : [chapter]).map((c) => (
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
