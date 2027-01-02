import { useForm } from '@inertiajs/react';
import { Alert, Button, Checkbox, RadioGroup, formatDate } from '@eduksx/ui';
import { useEffect, useRef, useState } from 'react';
import { ConsentBadge } from '@/components/dossier-guardians';

export type HandoverAnswer = 'yes' | 'no' | 'open';

export type Handover = {
    state: HandoverAnswer;
    /** ein Nein einer inzwischen gelöschten Person gilt noch */
    earlier_refusal: boolean;
    persons: {
        position: number;
        name: string;
        answer: HandoverAnswer;
        answered_on: string | null;
        printable: boolean;
    }[];
};

/**
 * Einwilligung zu weiteren Angaben beim Übertritt (#1081): Blatt drucken und die Antwort je Person ab dem unterschriebenen Blatt erfassen,
 * für die Klassenlehrperson und das Sekretariat.
 */
export function HandoverConsent({
    base,
    handover,
    editable,
    onSaved,
}: {
    /** Adresse des Kindes, z. B. «/uebertritt/kinder/…» */
    base: string;
    handover: Handover;
    editable: boolean;
    onSaved?: (page: { props: object }) => void;
}) {
    if (handover.persons.length === 0) {
        return (
            <p className="text-sm">
                Bitte zuerst eine erziehungsberechtigte Person erfassen.
            </p>
        );
    }

    return (
        <div className="flex flex-col gap-3">
            {handover.earlier_refusal ? (
                <Alert variant="info">
                    Ein früheres Nein gilt weiter. Es fällt weg, sobald alle
                    erfassten Personen mit elterlicher Sorge neu mit Ja
                    geantwortet haben.
                </Alert>
            ) : null}
            <ul className="divide-y divide-border rounded-lg border border-border">
                {handover.persons.map((person) => (
                    <li
                        key={person.position}
                        className="flex flex-col gap-3 px-4 py-3 text-sm"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <span className="font-medium">{person.name}</span>
                            <span className="flex flex-wrap items-center gap-2">
                                {person.answered_on ? (
                                    <span>
                                        {formatDate(person.answered_on)}
                                    </span>
                                ) : null}
                                <ConsentBadge value={person.answer} />
                            </span>
                        </div>
                        {editable ? (
                            <PersonAnswer
                                base={base}
                                person={person}
                                onSaved={onSaved}
                            />
                        ) : null}
                    </li>
                ))}
            </ul>
        </div>
    );
}

function PersonAnswer({
    base,
    person,
    onSaved,
}: {
    base: string;
    person: Handover['persons'][number];
    onSaved?: (page: { props: object }) => void;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({ consent: '', signed: false });
    // Öffnen und Schliessen ersetzt den Knopf mit dem Fokus: Er geht auf die erste Auswahl und zurück auf «Antwort erfassen»
    const root = useRef<HTMLDivElement>(null);
    const moved = useRef(false);
    useEffect(() => {
        if (moved.current) {
            root.current
                ?.querySelector<HTMLElement>(open ? 'input' : 'button')
                ?.focus();
        }
        moved.current = true;
    }, [open]);
    const close = () => {
        form.reset();
        form.clearErrors();
        setOpen(false);
    };

    if (!open) {
        return (
            <div
                ref={root}
                className="flex flex-wrap items-center gap-x-4 gap-y-2"
            >
                {person.printable ? (
                    <a
                        href={`${base}/einwilligung.pdf?person=${person.position}`}
                        target="_blank"
                        rel="noreferrer"
                        className="underline underline-offset-4"
                        aria-label={`Blatt «Einwilligung» für ${person.name} (PDF, neues Fenster)`}
                    >
                        Blatt «Einwilligung»
                    </a>
                ) : null}
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => setOpen(true)}
                    aria-label={`Antwort von ${person.name} erfassen`}
                >
                    Antwort erfassen
                </Button>
            </div>
        );
    }
    const refused = form.data.consent === '0';

    return (
        <div
            ref={root}
            role="group"
            aria-label={`Antwort von ${person.name}`}
            className="flex flex-col gap-3"
        >
            <RadioGroup
                legend="Was hat die Person angekreuzt?"
                name={`handover-${person.position}`}
                required
                value={form.data.consent}
                onChange={(value) => form.setData('consent', value)}
                error={form.errors.consent}
                options={[
                    { value: '1', label: 'Ja' },
                    { value: '0', label: 'Nein' },
                ]}
            />
            {form.data.consent === '1' ? (
                <Checkbox
                    label="Das Blatt liegt unterschrieben und mit einem Kreuz bei Ja vor"
                    checked={form.data.signed}
                    onChange={(e) => form.setData('signed', e.target.checked)}
                    error={form.errors.signed}
                />
            ) : null}
            {refused ? (
                <Alert variant="warning">
                    Die weiteren Angaben zu diesem Kind werden gelöscht und
                    lassen sich nicht wiederherstellen. Läuft ein Rekurs, werden
                    sie zuerst gesperrt und danach gelöscht.
                </Alert>
            ) : null}
            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant={refused ? 'destructive' : 'default'}
                    size="sm"
                    loading={form.processing}
                    disabled={form.data.consent === ''}
                    onClick={() =>
                        form.put(
                            `${base}/eltern/${person.position}/einwilligung`,
                            {
                                preserveScroll: true,
                                onSuccess: (page) => {
                                    onSaved?.(page);
                                    close();
                                },
                            },
                        )
                    }
                >
                    {refused ? 'Nein speichern' : 'Speichern'}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={close}
                >
                    Abbrechen
                </Button>
            </div>
        </div>
    );
}
