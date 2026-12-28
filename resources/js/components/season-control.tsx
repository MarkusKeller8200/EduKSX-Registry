import { DropdownMenu, cn } from '@eduksx/ui';
import { Flower2, Leaf, Pause, Play, Snowflake, Sun } from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { useReducedMotion, useSeason } from '@/hooks/use-season';
import { FOCUS_RING } from '@/lib/focus';
import { useParentText } from '@/lib/parent-language';
import { SEASONS, SEASON_LABELS, type Season } from '@/lib/title-pictures';

const ICONS: Record<Season, LucideIcon> = {
    winter: Snowflake,
    fruehling: Flower2,
    sommer: Sun,
    herbst: Leaf,
};

/** Kleines Symbol auf dem Titelbild: Jahreszeit bis zum Neuladen wechseln, Bewegung anhalten (WCAG 2.2.2, #654). */
export function SeasonControl({ className }: { className?: string }) {
    const { current, season, chooseSeason, paused, setPaused } = useSeason();
    const { t } = useParentText();
    const reduced = useReducedMotion();
    const Icon = ICONS[season];
    const name = reduced
        ? t('Jahreszeit im Bild, jetzt {0}', t(SEASON_LABELS[season]))
        : t(
              'Jahreszeit und Bewegung im Bild, jetzt {0}',
              t(SEASON_LABELS[season]),
          );

    return (
        <div className={className}>
            <DropdownMenu
                label={t('Jahreszeit im Bild')}
                align="end"
                trigger={null}
                renderTrigger={(props) => (
                    <button
                        type="button"
                        {...props}
                        aria-label={name}
                        title={name}
                        className={cn(
                            'inline-flex size-8 cursor-pointer items-center justify-center rounded-md border border-border bg-card text-card-foreground hover:bg-muted',
                            FOCUS_RING,
                        )}
                    >
                        <Icon className="size-4" aria-hidden />
                    </button>
                )}
                items={[
                    ...SEASONS.map((s) => {
                        const Symbol = ICONS[s];
                        const note =
                            s === season
                                ? ` (${t('gewählt')})`
                                : s === current
                                  ? ` (${t('aktuell')})`
                                  : '';

                        return {
                            id: s,
                            label: `${t(SEASON_LABELS[s])}${note}`,
                            icon: <Symbol className="size-4" aria-hidden />,
                            onSelect: () => chooseSeason(s),
                        };
                    }),
                    ...(reduced
                        ? []
                        : [
                              {
                                  id: 'bewegung',
                                  label: paused
                                      ? t('Bewegung abspielen')
                                      : t('Bewegung anhalten'),
                                  icon: paused ? (
                                      <Play className="size-4" aria-hidden />
                                  ) : (
                                      <Pause className="size-4" aria-hidden />
                                  ),
                                  separatorBefore: true,
                                  onSelect: () => setPaused(!paused),
                              },
                          ]),
                ]}
            />
        </div>
    );
}
