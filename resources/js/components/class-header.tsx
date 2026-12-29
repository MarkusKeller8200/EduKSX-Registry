import { Badge } from '@eduksx/ui';
import { Lock } from '@eduksx/ui/lucide';
import { PictureHero } from '@/components/picture-hero';
import type { TitlePageKey } from '@/lib/title-pictures';
import type { CockpitClass } from '@/types/cockpit';

/** Kopf der Seiten zur eigenen Klasse (#673); ohne `title` steht «Meine Klasse» im Titel. */
export function ClassHeader({
    class: klass,
    page,
    title = `Meine Klasse ${klass.name}`,
}: {
    class: CockpitClass;
    page: TitlePageKey;
    title?: string;
}) {
    return (
        <PictureHero
            eyebrow={klass.school}
            title={title}
            page={page}
            badges={
                <>
                    <Badge variant="outline">{klass.round}</Badge>
                    <Badge variant="outline" className="gap-1.5">
                        <Lock className="size-3.5" aria-hidden />
                        Nur Klasse {klass.name}
                    </Badge>
                </>
            }
        />
    );
}
