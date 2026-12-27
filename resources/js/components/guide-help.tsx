import { Button, IconButton, Sheet, buttonClasses } from '@eduksx/ui';
import { CircleQuestionMark, ExternalLink } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { GuideChapterBody } from '@/components/guide-blocks';
import { guideChapter } from '@/lib/guide-content';
import type { GuideChapterId } from '@/lib/guide-content';

/**
 * Hilfesymbol in einem Formular (#685): öffnet ein Kapitel des Leitfadens in einem seitlichen Fenster. Das Formular bleibt
 * dahinter offen, Eingaben bleiben stehen; der ganze Leitfaden öffnet sich darum in einem neuen Tab.
 */
export function GuideHelp({
    chapter: id,
    label,
}: {
    chapter: GuideChapterId;
    /** Name des Knopfs, z. B. «Beurteilungskriterien anzeigen» */
    label: string;
}) {
    const [open, setOpen] = useState(false);
    const chapter = guideChapter(id);

    return (
        <>
            <IconButton
                type="button"
                variant="ghost"
                label={label}
                icon={<CircleQuestionMark className="text-link" aria-hidden />}
                aria-haspopup="dialog"
                onClick={() => setOpen(true)}
            />
            <Sheet
                open={open}
                onOpenChange={setOpen}
                title={chapter.title}
                description="Aus dem Leitfaden zum Übertritt. Ihre Eingaben im Formular bleiben stehen."
                size="lg"
                footer={
                    <>
                        <a
                            href={`/uebertritt/leitfaden#${chapter.id}`}
                            target="_blank"
                            rel="noopener"
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            <ExternalLink className="size-4" aria-hidden />
                            Ganzer Leitfaden
                            <span className="sr-only">
                                {' '}
                                (öffnet in neuem Tab)
                            </span>
                        </a>
                        <Button type="button" onClick={() => setOpen(false)}>
                            Schliessen
                        </Button>
                    </>
                }
            >
                <GuideChapterBody chapter={chapter} look="rich" />
            </Sheet>
        </>
    );
}
