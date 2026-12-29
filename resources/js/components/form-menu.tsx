import { cn, NAV_STORAGE_PREFIX, useSidebar } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import type { NavGroup } from '@eduksx/ui';
import { Check, TriangleAlert } from '@eduksx/ui/lucide';
import type { ComponentProps } from 'react';
import { StepNav } from '@/components/step-nav';
import { stepHash, visibleSteps } from '@/lib/form-steps';
import type { FormProgress, StepId } from '@/lib/form-steps';
import { TEACHER_PLACEMENT, TEACHER_STUDENT } from '@/lib/registry-nav';

export type MenuStep = {
    id: StepId;
    label: string;
    done: boolean;
    /** Feld mit Fehler in diesem Schritt */
    error?: boolean;
};

/** Geöffnetes Übertrittsformular für die Seitenleiste (#919). */
export type OpenForm = {
    studentId: string;
    name: string;
    className: string;
    steps: MenuStep[];
    current: StepId;
    /** ohne: die Schritte sind gewöhnliche Links (Beilage «Fördermassnahmen») */
    onSelect?: (id: StepId) => void;
};

const STEP_ID = 'klp-schritt-';

export function menuSteps(
    secondTalk: boolean,
    specialNeeds: boolean,
    progress: FormProgress,
    errors?: ReadonlySet<StepId>,
): MenuStep[] {
    return visibleSteps(secondTalk, specialNeeds).map(({ id, label }) => ({
        id,
        label,
        done: progress[id],
        error: errors?.has(id) ?? false,
    }));
}

/** Nummer des Schritts, erledigt als Haken, mit Fehler als Warnzeichen. Der Stand steht zusätzlich als Text am Eintrag. */
function StepMark({ number, step }: { number: number; step: MenuStep }) {
    return (
        <span
            className={cn(
                'inline-flex size-6 items-center justify-center rounded-full border text-xs font-semibold tabular-nums [&_svg]:size-3.5!',
                step.error
                    ? 'border-destructive text-destructive'
                    : step.done
                      ? 'border-success bg-success/15 text-foreground'
                      : 'border-input bg-background text-foreground',
            )}
        >
            {step.error ? (
                <TriangleAlert aria-hidden />
            ) : step.done ? (
                <Check aria-hidden />
            ) : (
                number
            )}
        </span>
    );
}

/** Seitenleiste mit der geöffneten Person und ihren Schritten unter «Zuteilung». */
export function formMenu(groups: NavGroup[], form: OpenForm) {
    const base = `/uebertritt/kinder/${form.studentId}`;

    return {
        current: STEP_ID + form.current,
        trail: [
            { label: 'Zuteilung', href: '/uebertritt/zuteilung' },
            { label: form.name },
        ],
        onNavigate: (id: string) => {
            const step = form.steps.find((s) => STEP_ID + s.id === id);
            if (step) {
                form.onSelect?.(step.id);
            }
        },
        groups: groups.map((group) =>
            group.id === TEACHER_PLACEMENT
                ? {
                      ...group,
                      items: [
                          ...(group.items ?? []),
                          {
                              id: TEACHER_STUDENT,
                              label: `${form.name} · ${form.className}`,
                              items: form.steps.map((step, index) => ({
                                  id: STEP_ID + step.id,
                                  href: base + stepHash(step.id),
                                  icon: (
                                      <StepMark
                                          number={index + 1}
                                          step={step}
                                      />
                                  ),
                                  // `NavLink.label` ist als Text typisiert, siehe `nav-count.tsx`
                                  label: (
                                      <StepLabel
                                          number={index + 1}
                                          step={step}
                                      />
                                  ) as unknown as string,
                              })),
                          },
                      ],
                  }
                : group,
        ),
    };
}

function StepLabel({ number, step }: { number: number; step: MenuStep }) {
    return (
        <span className="leading-snug whitespace-normal">
            {/* der Haken ersetzt die Zahl: für Bildschirmleser bleibt sie im Text */}
            <span className="sr-only">{number}. </span>
            {step.label}
            {step.error || step.done ? (
                <span className="sr-only">
                    {step.error ? ', Fehler' : ', erledigt'}
                </span>
            ) : null}
        </span>
    );
}

/**
 * Beim Öffnen einer Person klappt ihr Untermenü auf, auch wenn es zuletzt zugeklappt war. Gespeichert werden wie bisher nur die festen
 * Schlüssel der Menüs, nie eine Person (Auflage 2318).
 */
export function openFormMenu(storageKey: string): void {
    try {
        const key = NAV_STORAGE_PREFIX + storageKey;
        const stored = JSON.parse(window.localStorage.getItem(key) ?? '{}') as {
            offen?: Record<string, boolean>;
            einzeln?: boolean;
        };
        const open = { ...stored.offen };
        if (stored.einzeln) {
            for (const id of Object.keys(open)) {
                if (!id.startsWith('sub:')) {
                    open[id] = false;
                }
            }
        }
        // neben «Zuteilung» bleiben die Übersichten sichtbar, solange niemand sie zugeklappt hat
        if (!stored.einzeln) {
            open['klp-uebertritt'] ??= true;
        }
        open[TEACHER_PLACEMENT] = true;
        delete open[`sub:${TEACHER_STUDENT}`];
        window.localStorage.setItem(
            key,
            JSON.stringify({ ...stored, offen: open }),
        );
    } catch {
        // ohne Speicher gilt die Vorgabe: Das Menü der aktuellen Seite ist offen
    }
}

/** Schritte auf der Seite selbst: in «Klassisch» wie bisher, in «Campus» nur, wenn die Seitenleiste zu ist (Handy). */
export function PageStepNav(props: ComponentProps<typeof StepNav>) {
    const sidebar = useSidebar();
    const classic = useStil() === 'klassisch';

    return classic || !sidebar || sidebar.sheet || sidebar.collapsed ? (
        <StepNav {...props} />
    ) : null;
}
