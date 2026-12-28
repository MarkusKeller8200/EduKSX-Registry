import { Head, usePage } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    Checkbox,
    Field,
    Input,
    RadioGroup,
} from '@eduksx/ui';
import { useEffect, useRef, useState } from 'react';
import { PageBand, PageSection, SectionNote } from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import { submitWhenConfirmed } from '@/lib/submit-when-confirmed';

type Props = {
    student: {
        id: string;
        name: string;
        class: string;
        class_id: string | null;
        not_entering: boolean;
        /** Schutzvermerk am Kind oder bei einer Person (#841) */
        contact_protected: boolean;
    };
    guardians: { position: number; label: string }[];
    /** Kategorien, die ohne eigenes Leserecht nicht in die Datei kommen (Auflage 952) */
    omitted: string[];
    not_included: string[];
    handling: string;
    /** Kopien der Scans und signierten PDF (#259, Auflagen 1005–1011) */
    copies: {
        special_omitted: boolean;
        /** alter Scan mit möglicher AHV-Nummer fehlt (#446) */
        old_form_omitted: boolean;
        max_mb: number;
        notice: string;
    };
    csrf_token: string;
    /** Eingaben nach einem Prüffehler (#262) */
    old?: Partial<
        Record<
            | 'subject'
            | 'requester'
            | 'format'
            | 'reference'
            | 'confirmed'
            | 'authority_confirmed'
            | 'free_text'
            | 'copies'
            | 'copies_confirmed',
            string
        >
    >;
};

type Errors = Partial<
    Record<
        | 'subject'
        | 'requester'
        | 'format'
        | 'reference'
        | 'confirmed'
        | 'authority_confirmed'
        | 'copies'
        | 'copies_confirmed',
        string
    >
>;

/**
 * Auskunft nach § 20 IDG (#23, Entscheide U60–U63, Auflagen 930–955): über das Kind oder eine erziehungsberechtigte
 * Person, als JSON oder PDF; auf Wunsch mit Kopien der Scans und signierten PDF als ZIP (#259). Der Download ist ein natives POST-Formular (Datei direkt in der Antwort, nie auf dem
 * Server); Fehler kommen nach der Weiterleitung als Fehlermeldungen zurück.
 */
export default function SubjectAccess({
    student,
    guardians,
    omitted,
    not_included,
    handling,
    copies,
    csrf_token,
    old = {},
}: Props) {
    const errors = (usePage().props.errors ?? {}) as Errors;
    const [subject, setSubject] = useState(old.subject ?? 'student');
    const [requester, setRequester] = useState<string | null>(
        old.requester ?? null,
    );
    const [format, setFormat] = useState(old.format ?? 'pdf');
    const [reference, setReference] = useState(old.reference ?? '');
    const [confirmed, setConfirmed] = useState(old.confirmed === '1');
    const [authority, setAuthority] = useState(old.authority_confirmed === '1');
    const [freeText, setFreeText] = useState(old.free_text === '1');
    const [withCopies, setWithCopies] = useState(old.copies === '1');
    const [copiesConfirmed, setCopiesConfirmed] = useState(
        old.copies_confirmed === '1',
    );
    const errorSummary = useRef<HTMLDivElement>(null);
    const forStudent = subject === 'student';
    const people = [
        { value: 'student', label: 'Das Kind selbst' },
        ...guardians.map((g) => ({
            value: `guardian_${g.position}`,
            label: g.label,
        })),
    ];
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
            <Head title="Auskunft nach § 20 IDG" />
            <PageBand
                title="Auskunft nach § 20 IDG"
                back={{
                    href: `/verwaltung/kinder/${student.id}`,
                    label: `Zurück zu ${student.name}`,
                }}
                actions={
                    <Button type="submit" form="auskunft-datei">
                        Datei herunterladen
                    </Button>
                }
                badges={
                    <>
                        <Badge variant="outline">Klasse {student.class}</Badge>
                        {student.not_entering ? (
                            <Badge variant="outline">nicht eintretend</Badge>
                        ) : null}
                    </>
                }
            >
                Alle Daten, die die Registry über das Kind oder eine
                erziehungsberechtigte Person führt, als Datei für ein
                Auskunftsgesuch.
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
            <form
                id="auskunft-datei"
                method="post"
                onSubmit={submitWhenConfirmed}
                action={`/verwaltung/kinder/${student.id}/auskunft`}
                className="flex flex-col gap-6"
            >
                <input type="hidden" name="_token" value={csrf_token} />
                <PageSection
                    number={1}
                    title="Gegenstand und gesuchstellende Person"
                    columns={1}
                    description={
                        <>
                            <p>
                                Über wen die Auskunft erteilt wird und wer das
                                Gesuch gestellt hat.
                            </p>
                            <SectionNote>
                                Angaben der anderen erziehungsberechtigten
                                Person erscheinen nur als «erfasst». Die
                                Auskunft über eine erziehungsberechtigte Person
                                enthält keine Daten des Kindes.
                            </SectionNote>
                        </>
                    }
                >
                    <RadioGroup
                        legend="Auskunft über"
                        name="subject"
                        required
                        value={subject}
                        onChange={setSubject}
                        error={errors.subject}
                        options={people.map((p) =>
                            p.value === 'student'
                                ? { value: 'student', label: 'Das Kind' }
                                : p,
                        )}
                    />
                    {student.contact_protected ? (
                        <Alert variant="warning">
                            Für dieses Kind oder eine erziehungsberechtigte
                            Person gilt ein Schutzvermerk. Die Datei enthält
                            auch Adresse und Kontakte. Bitte vor der Abgabe
                            klären, was die gesuchstellende Person erhalten
                            darf.
                        </Alert>
                    ) : null}
                    {forStudent ? (
                        <RadioGroup
                            legend="Gesuch gestellt von"
                            name="requester"
                            required
                            value={requester}
                            onChange={setRequester}
                            error={errors.requester}
                            options={people}
                        />
                    ) : null}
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
                    {forStudent ? (
                        <Checkbox
                            name="authority_confirmed"
                            value="1"
                            label="Die Vertretungsbefugnis (Sorgerecht) bzw. die Urteilsfähigkeit des Kindes ist geprüft."
                            checked={authority}
                            error={errors.authority_confirmed}
                            onChange={(e) => setAuthority(e.target.checked)}
                        />
                    ) : null}
                </PageSection>

                <PageSection
                    number={3}
                    title="Inhalt"
                    columns={1}
                    description="Je Kategorie mit Zweck, Rechtsgrundlage und Löschfrist; leere Kategorien mit «keine Angaben»."
                >
                    {forStudent ? (
                        <Checkbox
                            name="free_text"
                            value="1"
                            label="Freitexte im Klartext ausgeben: Ich habe sie geprüft, sie enthalten keine Angaben über Dritte."
                            hint="Ohne dieses Häkchen steht bei Bemerkungen, Wünschen und Nachrichten nur «Freitext vorhanden – vor Übergabe prüfen»."
                            checked={freeText}
                            onChange={(e) => setFreeText(e.target.checked)}
                        />
                    ) : null}
                    {forStudent ? (
                        <Checkbox
                            name="copies"
                            value="1"
                            label="Kopien der Scans und signierten PDF beilegen"
                            hint={`Die Datei wird dann ein ZIP mit der Auskunft und dem Ordner «Kopien». Nur auf ausdrücklichen Wunsch der gesuchstellenden Person; zusammen höchstens ${copies.max_mb} MB.`}
                            checked={withCopies}
                            error={errors.copies}
                            onChange={(e) => setWithCopies(e.target.checked)}
                        />
                    ) : null}
                    {forStudent && withCopies ? (
                        <>
                            <Alert variant="warning" title="Kopien prüfen">
                                {copies.notice}
                                {copies.special_omitted
                                    ? ' Kopien der Beilage «Fördermassnahmen» sind nicht enthalten – separat durch eine berechtigte Person.'
                                    : null}
                                {copies.old_form_omitted
                                    ? ' Der Scan des Formulars ist nicht enthalten, weil darauf die AHV-Nummer stehen kann – auf Anfrage ab dem Original auf Papier.'
                                    : null}
                            </Alert>
                            <Checkbox
                                name="copies_confirmed"
                                value="1"
                                label="Ich prüfe die Kopien vor der Übergabe auf Angaben Dritter und schwärze sie nötigenfalls."
                                checked={copiesConfirmed}
                                error={errors.copies_confirmed}
                                onChange={(e) =>
                                    setCopiesConfirmed(e.target.checked)
                                }
                            />
                        </>
                    ) : null}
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
                    description="PDF zum Ausdrucken, JSON für die maschinelle Weitergabe. Mit Kopien als ZIP (Auskunft im gewählten Format und Ordner «Kopien»)."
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
