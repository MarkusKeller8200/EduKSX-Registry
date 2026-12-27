import { GuideChapterBody } from '@/components/guide-blocks';
import type { SchoolContact } from '@/components/school-address';
import { InfoSection } from '@/layouts/info-layout';
import { GUIDE_CHAPTERS } from '@/lib/guide-content';
import type { GuideBlock } from '@/lib/guide-content';

export type { SchoolContact };

/** Zusammenzüge nur für die Klassenlehrperson; dieselben Angaben stehen für die Verwaltung unter `/info/schritte` und im Text */
const TEACHER_ONLY: GuideBlock['type'][] = ['decisions', 'paragraphs'];

/** Leitfaden für die Verwaltung (#152): alle Kapitel untereinander, nur zum Lesen. */
export default function TeacherGuide({
    school,
    guideUrl = null,
}: {
    school: SchoolContact;
    /** Leitfaden der Schule (#218, U54): nur https, sonst null */
    guideUrl?: string | null;
}) {
    return GUIDE_CHAPTERS.map((chapter) => (
        <InfoSection key={chapter.id} id={chapter.id} title={chapter.title}>
            <GuideChapterBody
                chapter={{
                    ...chapter,
                    blocks: chapter.blocks.filter(
                        ({ type }) => !TEACHER_ONLY.includes(type),
                    ),
                }}
                school={school}
                guideUrl={guideUrl}
            />
        </InfoSection>
    ));
}
