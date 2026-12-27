import { GuideChapterBody } from '@/components/guide-blocks';
import type { SchoolContact } from '@/components/school-address';
import { InfoSection } from '@/layouts/info-layout';
import { GUIDE_CHAPTERS } from '@/lib/guide-content';

export type { SchoolContact };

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
                chapter={chapter}
                school={school}
                guideUrl={guideUrl}
            />
        </InfoSection>
    ));
}
