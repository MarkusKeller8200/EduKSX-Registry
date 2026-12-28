// EDX-UI:ansicht
import {
    IconButton,
    resolveViewAlign,
    TOGGLE_GROUP_CLASSES,
    VIEW_ALIGN_LABELS,
    VIEW_ALIGNS,
} from '@eduksx/ui';
import {
    AlignHorizontalJustifyCenter,
    AlignStartVertical,
    Sparkles,
} from '@eduksx/ui/lucide';
import { usePageAlign, usePageAlignInHeader } from '@/hooks/use-page-align';

const ICONS = {
    auto: Sparkles,
    center: AlignHorizontalJustifyCenter,
    start: AlignStartVertical,
};

/**
 * Ausrichtung in der Kopfzeile neben der Breite: wie `ViewAlignToggle` aus `@eduksx/ui`, aber mit der Vorgabe der Schule
 * (#785). Erscheint, wenn die Schule es vorgibt oder die Person es einschaltet, erst ab
 * 1024 px: Darunter fehlt der Platz, und die Seite füllt das Fenster ohnehin.
 */
export default function PageAlignToggle({
    sideNav,
}: {
    /** Layout mit Seitenleiste: «Automatisch» heisst dort links */
    sideNav: boolean;
}) {
    const [align, setAlign] = usePageAlign();
    const [shown] = usePageAlignInHeader();
    if (!shown) {
        return null;
    }
    const auto =
        resolveViewAlign('auto', sideNav) === 'start' ? 'links' : 'zentriert';

    return (
        <div className="hidden lg:block">
            <div
                data-edx="ansicht"
                role="group"
                aria-label="Ausrichtung"
                data-slot="toggle-group"
                className={TOGGLE_GROUP_CLASSES}
            >
                {VIEW_ALIGNS.map((key) => {
                    const Icon = ICONS[key];

                    return (
                        <IconButton
                            key={key}
                            label={
                                key === 'auto'
                                    ? `${VIEW_ALIGN_LABELS.auto} (${auto})`
                                    : VIEW_ALIGN_LABELS[key]
                            }
                            icon={<Icon />}
                            pressed={key === align}
                            size="icon-xs"
                            variant={key === align ? 'default' : 'ghost'}
                            tooltipSide="bottom"
                            onClick={() => setAlign(key)}
                        />
                    );
                })}
            </div>
        </div>
    );
}
