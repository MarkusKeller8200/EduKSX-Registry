import { cn, Field, NativeSelect } from '@eduksx/ui';
import { FOCUS_RING } from '@/lib/focus';

export type StepNavItem = {
    id: string;
    label: string;
    /** Feld mit Fehler in diesem Schritt: als Text markiert, nicht nur mit Farbe (WCAG 1.4.1) */
    error?: boolean;
};

/** Text eines Schritts: «2. Gespräch», bei Fehlern «2. Gespräch – Fehler». */
function stepText(item: StepNavItem, index: number): string {
    return `${index + 1}. ${item.label}${item.error ? ' – Fehler' : ''}`;
}

/**
 * Schrittleiste eines Formulars (#193): `nav` mit geordneter Liste, aktueller Schritt mit `aria-current="step"`. Auf
 * schmalen Bildschirmen eine Auswahl statt der Liste. Die Schritte sind Links auf das URL-Fragment, gewechselt wird
 * über `onSelect` (ohne Seitenwechsel, ein Formular-Zustand).
 */
export function StepNav({
    steps,
    current,
    href,
    onSelect,
}: {
    steps: StepNavItem[];
    current: string;
    /** Adresse eines Schritts, z. B. `#schritt=ze1` */
    href: (id: string) => string;
    onSelect: (id: string) => void;
}) {
    return (
        <nav aria-label="Schritte">
            <div className="sm:hidden">
                <Field label="Schritt">
                    <NativeSelect
                        value={current}
                        onChange={(e) => onSelect(e.target.value)}
                    >
                        {steps.map((step, index) => (
                            <option key={step.id} value={step.id}>
                                {stepText(step, index)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            </div>
            <ol className="hidden flex-wrap gap-2 sm:flex">
                {steps.map((step, index) => {
                    const active = step.id === current;

                    return (
                        <li key={step.id}>
                            <a
                                href={href(step.id)}
                                aria-current={active ? 'step' : undefined}
                                onClick={(e) => {
                                    e.preventDefault();
                                    onSelect(step.id);
                                }}
                                className={cn(
                                    'inline-flex min-h-11 items-center border px-3 py-2 text-sm',
                                    active
                                        ? 'border-2 border-foreground font-semibold'
                                        : 'border-border hover:bg-muted',
                                    step.error
                                        ? 'border-destructive text-destructive'
                                        : '',
                                    FOCUS_RING,
                                )}
                            >
                                {stepText(step, index)}
                            </a>
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}
