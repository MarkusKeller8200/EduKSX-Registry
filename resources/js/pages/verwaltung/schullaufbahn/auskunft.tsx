import { Head, Link, usePage } from '@inertiajs/react';
import { Alert, Button, Checkbox, Field, Input, RadioGroup } from '@eduksx/ui';
import { useEffect, useRef, useState } from 'react';
import { PageBand, PageSection, SectionNote } from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import { submitWhenConfirmed } from '@/lib/submit-when-confirmed';

type Props = {
    learner: { id: string; name: string };
    /** Verknüpftes Kind im Übertritt: nur Hinweis mit Link, keine Daten (Auflage 1018) */
    transition_student_id: string | null;
    /** Text des Hinweises aus SubjectAccessReport (gleich wie in der Datei) */
    transition_notice: { title: string; text: string };
    requesters: { value: string; label: string }[];
    /** Kategorien, die ohne eigenes Leserecht nicht in die Datei kommen */
    omitted: string[];
    not_included: string[];
    /** Teil der Auskunft der Schule (Auflage 1014) */
    part_notice: string;
    handling: string;
    csrf_token: string;
    /** Eingaben nach einem Prüffehler (#262) */
    old?: Partial<
        Record<
            | 'requester'
            | 'format'
            | 'reference'
            | 'confirmed'
            | 'authority_confirmed'
            | 'free_text',
            string
        >
    >;
};

type Errors = Partial<
    Record<
        | 'requester'
        | 'format'
        | 'reference'
        | 'confirmed'
        | 'authority_confirmed',
        string
    >
>;

/**
 * Auskunft nach § 20 IDG über eine Person nur aus der Schullaufbahn (#267, Entscheid U64, Auflagen 1012–1019):
 * Angaben zur Person, Schullaufbahn und Massnahmen als JSON oder PDF. Natives POST-Formular (Datei direkt in der
 * Antwort, nie auf dem Server); Fehler kommen nach der Weiterleitung zurück, die Eingaben bleiben erhalten.
 */
export default function LearnerSubjectAccess({
    learner,
    transition_student_id,
    transition_notice,
    requesters,
    omitted,
    not_included,
    part_notice,
    handling,
    csrf_token,
    old = {},
}: Props) {
    const errors = (usePage().props.errors ?? {}) as Errors;
    const features = usePage<{
        features?: Record<string, boolean> | null;
    }>().props.features;
    const [requester, setRequester] = useState<string | null>(
        old.requester ?? null,
    );
    const [format, setFormat] = useState(old.format ?? 'pdf');
    const [reference, setReference] = useState(old.reference ?? '');
    const [confirmed, setConfirmed] = useState(old.confirmed === '1');
    const [authority, setAuthority] = useState(old.authority_confirmed === '1');
    const [freeText, setFreeText] = useState(old.free_text === '1');
    const errorSummary = useRef<HTMLDivElement>(null);
    const errorList = Object.values(errors).filter(Boolean);
    const hasErrors = errorList.length > 0;

    // Nach einem Prüffehler den Fokus auf die Fehlerliste setzen (#262, WCAG 3.3.1)
    useEffect(() => {
        if (hasErrors) {
            errorSummary.current?.focus();
        }
    }, [hasErrors]);

    return (
        <AdminLayout>
            <Head title="Auskunft nach § 20 IDG – Schullaufbahn" />
            <PageBand
                title="Auskunft nach § 20 IDG – Schullaufbahn"
                back={
                    features?.career === true
                        ? {
                              href: `/verwaltung/schullaufbahn/${learner.id}`,
                              label: `Zurück zu ${learner.name}`,
                          }
                        : {
                              href: '/verwaltung',
                              label: 'Zurück zur Verwaltung',
                          }
                }
                actions={
                    <Button type="submit" form="auskunft-schullaufbahn">
                        Datei herunterladen
                    </Button>
                }
            >
                Die Daten, die die Registry zur Schullaufbahn dieser Person
                führt, als Datei für ein Auskunftsgesuch.
            </PageBand>
            {hasErrors ? (
                <div
                    ref={errorSummary}
                    tabIndex={-1}
                    className="rounded-md outline-none focus-visible:ring-2 focus-visible:ring-ring"
                >
                    <Alert
                        variant="destructive"
                        title="Die Datei wurde nicht erstellt."
                        announce
                    >
                        <ul className="list-disc pl-5">
                            {errorList.map((message) => (
                                <li key={message}>{message}</li>
                            ))}
                        </ul>
                    </Alert>
                </div>
            ) : null}
            <Alert variant="info" title="Teil der Auskunft der Schule">
                {part_notice}
            </Alert>
            {transition_student_id !== null ? (
                <Alert variant="info" title={transition_notice.title}>
                    <p>{transition_notice.text}</p>
                    <p>
                        <Link
                            href={`/verwaltung/kinder/${transition_student_id}/auskunft`}
                            className="underline underline-offset-2"
                        >
                            Separate Auskunft über das Kind erstellen
                        </Link>
                    </p>
                </Alert>
            ) : null}
            <form
                id="auskunft-schullaufbahn"
                method="post"
                onSubmit={submitWhenConfirmed}
                action={`/verwaltung/schullaufbahn/${learner.id}/auskunft`}
                className="flex flex-col gap-6"
            >
                <input type="hidden" name="_token" value={csrf_token} />
                <PageSection
                    number={1}
                    title="Gesuchstellende Person"
                    columns={1}
                    description={
                        <>
                            <p>Wer das Gesuch gestellt hat.</p>
                            <SectionNote>
                                Die gesetzliche Vertretung ist in der Registry
                                nicht erfasst. Ihr Name wird nicht gespeichert,
                                nur die Geschäftsnummer.
                            </SectionNote>
                        </>
                    }
                >
                    <RadioGroup
                        legend="Gesuch gestellt von"
                        name="requester"
                        required
                        value={requester}
                        onChange={setRequester}
                        error={errors.requester}
                        options={requesters}
                    />
                </PageSection>

                <PageSection
                    number={2}
                    title="Gesuch und Prüfung"
                    columns={1}
                    description="Die Geschäftsnummer des schriftlichen Gesuchs steht in der Datei, im Dateinamen und im Protokoll."
                >
                    <Field
                        label="Geschäftsnummer"
                        required
                        error={errors.reference}
                        hint="Mindestens eine Ziffer, keine Namen. Erlaubt sind Buchstaben, Ziffern, Leerzeichen, Punkt, Schrägstrich und Bindestrich; höchstens 50 Zeichen."
                    >
                        <Input
                            name="reference"
                            value={reference}
                            maxLength={50}
                            autoComplete="off"
                            onChange={(e) => setReference(e.target.value)}
                        />
                    </Field>
                    <Checkbox
                        name="confirmed"
                        value="1"
                        label="Das Gesuch liegt schriftlich vor, die Identität der gesuchstellenden Person ist geprüft."
                        checked={confirmed}
                        error={errors.confirmed}
                        onChange={(e) => setConfirmed(e.target.checked)}
                    />
                    <Checkbox
                        name="authority_confirmed"
                        value="1"
                        label="Die Vertretungsbefugnis bzw. die Urteilsfähigkeit der lernenden Person ist ausserhalb der Registry geprüft (connect, Schulverwaltung oder Nachweis)."
                        checked={authority}
                        error={errors.authority_confirmed}
                        onChange={(e) => setAuthority(e.target.checked)}
                    />
                </PageSection>

                <PageSection
                    number={3}
                    title="Inhalt"
                    columns={1}
                    description="Angaben zur Person, Schullaufbahn und sonderpädagogische Massnahmen, je mit Zweck, Rechtsgrundlage und Löschfrist; leere Kategorien mit «keine Angaben»."
                >
                    <Checkbox
                        name="free_text"
                        value="1"
                        label="Freitexte im Klartext ausgeben: Ich habe sie geprüft, sie enthalten keine Angaben über Dritte."
                        hint="Ohne dieses Häkchen steht bei Bemerkungen und Beschreibungen nur «Freitext vorhanden – vor Übergabe prüfen»."
                        checked={freeText}
                        onChange={(e) => setFreeText(e.target.checked)}
                    />
                    {omitted.length > 0 ? (
                        <Alert variant="info" title="Nicht in dieser Datei">
                            <p>
                                Für diese Angaben fehlt Ihnen das Leserecht.
                                Eine berechtigte Person stellt sie separat
                                zusammen:
                            </p>
                            <ul className="list-disc pl-5">
                                {omitted.map((title) => (
                                    <li key={title}>{title}</li>
                                ))}
                            </ul>
                        </Alert>
                    ) : null}
                    <div className="text-sm">
                        <p className="font-medium">Nie enthalten</p>
                        <ul className="list-disc pl-5 text-muted-foreground">
                            {not_included.map((line) => (
                                <li key={line}>{line}</li>
                            ))}
                        </ul>
                    </div>
                </PageSection>

                <PageSection
                    number={4}
                    title="Datei herunterladen"
                    columns={1}
                    description="PDF zum Ausdrucken, JSON für die maschinelle Weitergabe."
                >
                    <RadioGroup
                        legend="Format"
                        name="format"
                        required
                        orientation="horizontal"
                        value={format}
                        onChange={setFormat}
                        error={errors.format}
                        options={[
                            { value: 'pdf', label: 'PDF' },
                            { value: 'json', label: 'JSON' },
                        ]}
                    />
                    <Alert variant="warning" title="Umgang mit der Datei">
                        {handling}
                    </Alert>
                    <div>
                        <Button type="submit">Datei herunterladen</Button>
                    </div>
                </PageSection>
            </form>
        </AdminLayout>
    );
}
