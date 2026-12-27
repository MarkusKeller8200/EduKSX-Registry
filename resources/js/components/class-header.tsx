import { Badge } from '@eduksx/ui';
import { Lock } from '@eduksx/ui/lucide';
import { PictureHero } from '@/components/picture-hero';
import type { CockpitClass } from '@/types/cockpit';

/** Kopf von «Übersicht» und «Unterschriften» der Klassenlehrperson (#673). */
export function ClassHeader({ class: klass }: { class: CockpitClass }) {
    return (
        <PictureHero
            eyebrow={klass.school}
            title={`Meine Klasse ${klass.name}`}
            picture="talk"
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
