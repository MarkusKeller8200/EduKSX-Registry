import { useForm } from '@inertiajs/react';
import { Alert, Button, Checkbox } from '@eduksx/ui';
import { CircleCheck, Info, TriangleAlert } from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { TextLink } from '@/components/text-link';
import { kindern } from '@/lib/kinder';
import type { CockpitPage } from '@/types/cockpit';

type CheckState = 'done' | 'open' | 'info';

const ICONS = {
    done: <CircleCheck className="text-value-emerald-foreground" />,
    open: <TriangleAlert className="text-value-orange-foreground" />,
    info: <Info className="text-value-sky-foreground" />,
};

const STATE_TEXT = { done: 'Erledigt: ', open: 'Offen: ', info: 'Hinweis: ' };

function Check({
    state,
    title,
    children,
}: {
    state: CheckState;
    title: string;
    children: ReactNode;
}) {
    return (
        <li className="flex gap-3 py-3">
            <span aria-hidden className="mt-0.5 [&_svg]:size-5">
                {ICONS[state]}
            </span>
            <div className="flex min-w-0 flex-col gap-1">
                <strong>
                    <span className="sr-only">{STATE_TEXT[state]}</span>
                    {title}
                </strong>
                <div className="text-sm">{children}</div>
            </div>
        </li>
    );
}

/** Klassenabschluss (#673): Kontrollen und Hinweise, dann ausdrücklich bestätigen. Nur offene Formulare sperren. */
export function ClassClosing({
    class: klass,
    students,
}: Pick<CockpitPage, 'class' | 'students'>) {
    const form = useForm({ confirmed: false });
    const open = students.filter((s) => s.checklist?.submitted === false);
    const withoutSsn = students.filter((s) => s.ssn_missing);
    const errors = form.errors as Record<string, string | undefined>;

    if (klass.submitted) {
        return (
            <Alert variant="success">
                Die Erfassung der Klasse ist abgeschlossen.
            </Alert>
        );
    }
    const reason =
        students.length === 0
            ? 'Abschliessen können Sie die Klasse, sobald die Kinder erfasst sind.'
            : open.length > 0
              ? `Bei ${kindern(open.length)} ist das Formular noch offen.`
              : null;

    return (
        <div className="flex flex-col gap-4">
            <ul className="flex flex-col divide-y divide-border">
                {students.length > 0 ? (
                    <>
                        <Check
                            state={open.length === 0 ? 'done' : 'open'}
                            title="Alle Formulare abschliessen"
                        >
                            {open.length === 0 ? (
                                'Kein Formular ist mehr offen.'
                            ) : (
                                <>
                                    Offen bei {kindern(open.length)}.{' '}
                                    <a
                                        href="#filter=abschluss"
                                        className="font-semibold text-link underline underline-offset-4"
                                    >
                                        Offene Kinder zeigen
                                    </a>
                                </>
                            )}
                        </Check>
                        {klass.number_tracked ? (
                            <Check
                                state={
                                    withoutSsn.length === 0 ? 'done' : 'open'
                                }
                                title="Fehlende AHV-Nummern ergänzen"
                            >
                                {withoutSsn.length === 0 ? (
                                    'Alle AHV-Nummern sind erfasst.'
                                ) : (
                                    <>
                                        Nach dem Abschluss oder nach Ablauf der
                                        Frist ergänzt sie die Schulverwaltung.
                                        Es fehlen:
                                        <ul className="flex flex-wrap gap-x-4">
                                            {withoutSsn.map((s) => (
                                                <li key={s.id}>
                                                    {s.ssn_editable ? (
                                                        <TextLink
                                                            href={`/uebertritt/kinder/${s.id}#schritt=daten`}
                                                        >
                                                            {s.name}
                                                        </TextLink>
                                                    ) : (
                                                        s.name
                                                    )}
                                                </li>
                                            ))}
                                        </ul>
                                    </>
                                )}
                            </Check>
                        ) : null}
                        <Check
                            state={
                                klass.consent_open.length === 0
                                    ? 'done'
                                    : 'open'
                            }
                            title="Antworten der Eltern zu weiteren Angaben"
                        >
                            {klass.consent_open.length === 0 ? (
                                'Für alle Kinder liegt eine Antwort vor.'
                            ) : (
                                <>
                                    Ohne Ja oder Nein werden Bemerkungen,
                                    Aktennotiz und Fördermassnahmen in der Nacht
                                    nach dem Abschluss gelöscht, sofern etwas
                                    erfasst ist. Es fehlen:
                                    <ul className="flex flex-wrap gap-x-4">
                                        {klass.consent_open.map((s) => (
                                            <li key={s.id}>
                                                <TextLink
                                                    href={`/uebertritt/kinder/${s.id}#schritt=abschluss`}
                                                >
                                                    {s.name}
                                                </TextLink>
                                            </li>
                                        ))}
                                    </ul>
                                </>
                            )}
                        </Check>
                        <Check
                            state={klass.unsigned === 0 ? 'done' : 'open'}
                            title="Unterschriften liegen vor"
                        >
                            {klass.unsigned === 0 ? (
                                'Alle Formulare sind digital, vor Ort oder auf Papier unterschrieben.'
                            ) : (
                                <>
                                    Bei {kindern(klass.unsigned)} fehlt noch
                                    eine Unterschrift. Fehlt sie auf Papier,
                                    drucken Sie das Formular vor dem Abschluss
                                    beim Kind unter «Abschluss».{' '}
                                    <TextLink
                                        href="/uebertritt/unterschriften"
                                        className="min-h-0"
                                    >
                                        Stand der Unterschriften
                                    </TextLink>
                                </>
                            )}
                        </Check>
                    </>
                ) : (
                    <>
                        <Check
                            state="info"
                            title="Fehlende AHV-Nummern ergänzen"
                        >
                            Nach dem Abschluss ergänzt sie nur noch die
                            Schulverwaltung.
                        </Check>
                        <Check state="info" title="Unterschriften liegen vor">
                            Drucken Sie Formulare, die auf Papier unterschrieben
                            werden, vor dem Abschluss.
                        </Check>
                    </>
                )}
                <Check state="info" title="Nationalität wird ausgeblendet">
                    Nach dem Abschluss zeigen Seite und PDF die Nationalität der
                    Kinder nicht mehr.
                </Check>
            </ul>
            <form
                className="flex flex-col items-start gap-3 border-t border-border pt-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post('/uebertritt/klasse/abschliessen', {
                        preserveScroll: true,
                    });
                }}
            >
                {errors.class ? (
                    <Alert variant="destructive" announce>
                        {errors.class}
                    </Alert>
                ) : null}
                <Checkbox
                    label="Ich habe die Hinweise geprüft und möchte die Klasse abschliessen."
                    checked={form.data.confirmed}
                    disabled={reason !== null}
                    error={errors.confirmed}
                    onChange={(e) =>
                        form.setData('confirmed', e.target.checked)
                    }
                />
                <Button
                    type="submit"
                    disabled={
                        reason !== null ||
                        !form.data.confirmed ||
                        form.processing
                    }
                >
                    Klasse abschliessen
                </Button>
                {reason ? <p className="text-sm">{reason}</p> : null}
            </form>
        </div>
    );
}
