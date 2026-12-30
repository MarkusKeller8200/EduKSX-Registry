import { HelpSheet } from '@eduksx/ui/experimental';
import { GuideChapterBody } from '@/components/guide-blocks';
import { guideChapter } from '@/lib/guide-content';
import type { GuideChapterId } from '@/lib/guide-content';

/** Hilfesymbol in einem Formular (#685): zeigt ein Kapitel des Leitfadens im Seitenpanel, Eingaben bleiben stehen. */
export function GuideHelp({
    chapter: id,
    label,
}: {
    chapter: GuideChapterId;
    /** Name des Knopfs, z. B. «Beurteilungskriterien anzeigen» */
    label: string;
}) {
    const chapter = guideChapter(id);

    return (
        <HelpSheet
            label={label}
            title={chapter.title}
            description="Aus dem Leitfaden zum Übertritt. Ihre Eingaben im Formular bleiben stehen."
            size="lg"
            href={`/uebertritt/leitfaden#${chapter.id}`}
            linkLabel="Ganzer Leitfaden"
        >
            <GuideChapterBody chapter={chapter} look="rich" />
        </HelpSheet>
    );
}
