import { router, usePage } from '@inertiajs/react';
import { Alert, Button, Checkbox, Field, Input, RadioGroup } from '@eduksx/ui';
import { ButtonRow, useStil } from '@eduksx/ui/experimental';
import { Download, Eye, Lock, TriangleAlert } from '@eduksx/ui/lucide';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { StickyActions } from '@/components/sticky-actions';
import { SubjectAccessHandovers } from '@/components/subject-access-handovers';
import type { SubjectAccessHandover } from '@/components/subject-access-handovers';
import { SubjectAccessPart } from '@/components/subject-access-part';
import { SubjectAccessPreview } from '@/components/subject-access-preview';
import type { SubjectAccessContent } from '@/components/subject-access-preview';
import { postJson } from '@/lib/post-json';
import { ensureStepUp } from '@/lib/step-up';
import { isGuardian, missingSteps, openAtStart } from '@/lib/subject-access';
import type { PartNumber } from '@/lib/subject-access';
import { submitWhenConfirmed } from '@/lib/submit-when-confirmed';

type FieldName =
    | 'subject'
    | 'requester'
    | 'format'
    | 'reference'
    | 'confirmed'
    | 'authority_confirmed'
    | 'free_text'
    | 'copies'
    | 'copies_confirmed';

type Option = { value: string; label: string };

/** Kategorien mit Anzahl, ohne Werte (#1022) */
export type SubjectAccessOverview = {
    key: string;
    title: string;
    status: 'data' | 'empty' | 'omitted' | 'protected';
    count: number | null;
}[];

/** Angaben des Servers, für beide Seiten gleich */
export type SubjectAccessProps = {
    /** Kategorien, die ohne eigenes Leserecht nicht in die Datei kommen (Auflage 952) */
    omitted: string[];
    not_included: string[];
    handling: string;
    handovers: SubjectAccessHandover[];
    today: string;
    csrf_token: string;
    /** Eingaben nach einem Prüffehler (#262) */
    old?: Partial<Record<FieldName, string>>;
};

export type SubjectAccessCopies = {
    special_omitted: boolean;
    /** alter Scan mit möglicher AHV-Nummer fehlt (#446) */
    old_form_omitted: boolean;
    max_mb: number;
    notice: string;
};

const FORM = 'auskunft-datei';

const PREVIEW_FAILED =
    'Die Vorschau lässt sich nicht öffnen. Bitte versuchen Sie es nochmals.';

function stateOf({
    status,
    count,
}: SubjectAccessOverview[number]): string | null {
    if (status === 'protected') {
        return 'geschützt, erst in der Vorschau';
    }
    if (count === null) {
        return null;
    }

    return count === 0
        ? 'keine Angaben'
        : `${count} ${count === 1 ? 'Eintrag' : 'Einträge'}`;
}

/**
 * Auskunft nach § 20 IDG in vier Bereichen (#1021), für ein Kind und für eine Person der Schullaufbahn. Vorschau (#1022) und
 * Download sind erst frei, wenn alle Pflichtangaben stehen; der Server prüft selbst. Der Download ist ein natives
 * POST-Formular: Die Datei steht direkt in der Antwort, nie auf dem Server. Der Hinweis zur Übergabe bleibt am unteren Rand.
 */
export function SubjectAccessForm({
    url,
    firstTitle,
    subjects,
    preselected,
    requesters,
    overviews,
    copies,
    texts,
    firstNote,
    warning,
    omitted,
    not_included,
    handling,
    handovers,
    today,
    csrf_token,
    old = {},
}: SubjectAccessProps & {
    /** Adresse der Seite; Vorschau und Übergabe liegen darunter */
    url: string;
    firstTitle: string;
    /** «Auskunft über»; ohne Angabe nur die eine Person */
    subjects?: Option[];
    /** Vorwahl aus der Adresse (`?person=guardian_1`); Unbekanntes zählt nicht */
    preselected?: string | null;
    requesters: Option[];
    /** Übersicht je Wert von `subjects`, sonst unter `learner` */
    overviews: Record<string, SubjectAccessOverview>;
    copies?: SubjectAccessCopies;
    texts: { authority: string; freeTextHint: string; content: string };
    /** Hinweis im ersten Bereich */
    firstNote: ReactNode;
    /** z. B. Schutzvermerk */
    warning?: ReactNode;
}) {
    const errors = (usePage().props.errors ?? {}) as Partial<
        Record<FieldName, string>
    >;
    const classic = useStil() === 'klassisch';
    const [subject, setSubject] = useState(
        old.subject ??
            subjects?.find((s) => s.value === preselected)?.value ??
            subjects?.[0].value ??
            'learner',
    );
    const [requester, setRequester] = useState(old.requester ?? null);
    const [format, setFormat] = useState(old.format ?? 'pdf');
    const [reference, setReference] = useState(old.reference ?? '');
    const [confirmed, setConfirmed] = useState(old.confirmed === '1');
    const [authority, setAuthority] = useState(old.authority_confirmed === '1');
    const [freeText, setFreeText] = useState(old.free_text === '1');
    const [withCopies, setWithCopies] = useState(old.copies === '1');
    const [copiesConfirmed, setCopiesConfirmed] = useState(
        old.copies_confirmed === '1',
    );
    const [open, setOpen] = useState<PartNumber[]>(() =>
        openAtStart(Object.keys(errors)),
    );
    const [preview, setPreview] = useState<SubjectAccessContent | null>(null);
    const [loading, setLoading] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const form = useRef<HTMLFormElement>(null);
    const errorSummary = useRef<HTMLDivElement>(null);
    const errorList = Object.values(errors).filter(Boolean);
    const hasErrors = errorList.length > 0;

    // Nach einem Prüffehler den Fokus auf die Fehlerliste setzen (#262, WCAG 3.3.1)
    useEffect(() => {
        if (hasErrors) {
            errorSummary.current?.focus();
        }
    }, [hasErrors]);

    const guardian = isGuardian(subject);
    const missing = missingSteps({
        subject,
        requester,
        reference,
        confirmed,
        authority,
        copies: copies !== undefined && withCopies,
        copiesConfirmed,
    });
    const ready = missing.length === 0;
    const done = (part: PartNumber) =>
        missing.every((step) => step.part !== part);
    const overview = overviews[subject] ?? [];
    // Bei einer erziehungsberechtigten Person zählen nur die Kategorien ihrer eigenen Auskunft
    const separate = guardian
        ? overview.filter((c) => c.status === 'omitted').map((c) => c.title)
        : omitted;
    const label = (options: Option[] | undefined, value: string | null) =>
        options?.find((o) => o.value === value)?.label;
    const isZip = !guardian && copies !== undefined && withCopies;

    const part = (number: PartNumber) => ({
        number,
        open: open.includes(number),
        onToggle: () =>
            setOpen((parts) =>
                parts.includes(number)
                    ? parts.filter((p) => p !== number)
                    : [...parts, number],
            ),
    });
    const next = (number: 1 | 2 | 3) =>
        classic ? null : (
            <div>
                <Button
                    variant="outline"
                    onClick={() => {
                        const to = (number + 1) as PartNumber;
                        setOpen((parts) => [
                            ...parts.filter((p) => p !== number && p !== to),
                            to,
                        ]);
                        document
                            .getElementById(`auskunft-bereich-${to}`)
                            ?.focus();
                    }}
                >
                    Weiter
                </Button>
            </div>
        );

    const openPreview = async () => {
        if (form.current === null) {
            return;
        }
        setLoading(true);
        setProblem(null);
        try {
            const stepUp = await ensureStepUp();
            if (stepUp === 'cancelled') {
                return;
            }
            // Der Kopf der Anfrage trägt das aktuelle Token; jenes im Formular kann nach dem zweiten Faktor veraltet sein
            const input = new FormData(form.current);
            input.delete('_token');
            const result = await postJson<
                SubjectAccessContent & { errors?: Record<string, string[]> }
            >(`${url}/vorschau`, input);
            if (result.ok && result.data !== null) {
                setPreview(result.data);
            } else {
                setProblem(
                    result.status === 429
                        ? 'Zu viele Versuche. Bitte in einer Minute nochmals.'
                        : (Object.values(result.data?.errors ?? {})[0]?.[0] ??
                              PREVIEW_FAILED),
                );
            }
        } catch {
            setProblem(PREVIEW_FAILED);
        } finally {
            setLoading(false);
        }
    };

    return (
        <>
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
                ref={form}
                id={FORM}
                method="post"
                action={url}
                onSubmit={(event) =>
                    submitWhenConfirmed(event, () => {
                        // Die neue Auskunft erscheint unten mit offener Übergabe; ein ZIP mit Kopien braucht länger
                        for (const seconds of [3, 8, 20, 45]) {
                            window.setTimeout(
                                () => router.reload({ only: ['handovers'] }),
                                seconds * 1000,
                            );
                        }
                    })
                }
                className={
                    classic ? 'flex flex-col gap-6' : 'flex flex-col gap-4'
                }
            >
                <input type="hidden" name="_token" value={csrf_token} />
                <SubjectAccessPart
                    {...part(1)}
                    title={firstTitle}
                    done={done(1)}
                    summary={
                        <>
                            {subjects ? (
                                <span>
                                    Auskunft über: {label(subjects, subject)}
                                </span>
                            ) : null}
                            {guardian ? null : (
                                <span>
                                    Gesuch gestellt von:{' '}
                                    {label(requesters, requester) ??
                                        'noch nicht gewählt'}
                                </span>
                            )}
                        </>
                    }
                >
                    <div
                        className={
                            classic
                                ? 'flex flex-col gap-4'
                                : 'grid gap-6 lg:grid-cols-2'
                        }
                    >
                        {subjects ? (
                            <RadioGroup
                                legend="Auskunft über"
                                name="subject"
                                required
                                value={subject}
                                onChange={setSubject}
                                error={errors.subject}
                                options={subjects}
                            />
                        ) : null}
                        {guardian ? null : (
                            <RadioGroup
                                legend="Gesuch gestellt von"
                                name="requester"
                                required
                                value={requester}
                                onChange={setRequester}
                                error={errors.requester}
                                options={requesters}
                                className={
                                    subjects && !classic
                                        ? 'lg:border-l lg:border-border lg:pl-6'
                                        : undefined
                                }
                            />
                        )}
                    </div>
                    {warning}
                    <Alert variant="info">{firstNote}</Alert>
                    {next(1)}
                </SubjectAccessPart>

                <SubjectAccessPart
                    {...part(2)}
                    title="Gesuch und Prüfung"
                    description="Die Geschäftsnummer des schriftlichen Gesuchs steht in der Datei, im Dateinamen und im Protokoll."
                    done={done(2)}
                    summary={
                        done(2) ? (
                            <span>Geschäftsnummer {reference.trim()}</span>
                        ) : (
                            <span>
                                Geschäftsnummer, schriftliches Gesuch, Identität
                                und Berechtigung prüfen.
                            </span>
                        )
                    }
                >
                    <Field
                        label="Geschäftsnummer"
                        required
                        error={errors.reference}
                        hint="Mindestens eine Ziffer, keine Namen. Erlaubt sind Buchstaben, Ziffern, Leerzeichen, Punkt, Schrägstrich und Bindestrich; 3 bis 50 Zeichen."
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
                    {guardian ? null : (
                        <Checkbox
                            name="authority_confirmed"
                            value="1"
                            label={texts.authority}
                            checked={authority}
                            error={errors.authority_confirmed}
                            onChange={(e) => setAuthority(e.target.checked)}
                        />
                    )}
                    {next(2)}
                </SubjectAccessPart>

                <SubjectAccessPart
                    {...part(3)}
                    title="Inhalt der Auskunft"
                    description={texts.content}
                    done={done(3) ? undefined : false}
                    summary={
                        <>
                            <span>
                                {freeText && !guardian ? 'Mit' : 'Ohne'}{' '}
                                Freitexte im Klartext
                                {copies === undefined || guardian
                                    ? null
                                    : `, ${withCopies ? 'mit' : 'ohne'} Kopien`}
                            </span>
                            {separate.length > 0 ? (
                                <span className="inline-flex items-center gap-1.5">
                                    <Lock
                                        aria-hidden
                                        className="size-4 shrink-0"
                                    />
                                    {separate.length === 1
                                        ? '1 Kategorie'
                                        : `${separate.length} Kategorien`}{' '}
                                    separat zusammenstellen
                                </span>
                            ) : null}
                        </>
                    }
                >
                    {guardian ? null : (
                        <Checkbox
                            name="free_text"
                            value="1"
                            label="Freitexte im Klartext ausgeben: Ich habe sie geprüft, sie enthalten keine Angaben über Dritte."
                            hint={texts.freeTextHint}
                            checked={freeText}
                            onChange={(e) => setFreeText(e.target.checked)}
                        />
                    )}
                    {copies === undefined || guardian ? null : (
                        <Checkbox
                            name="copies"
                            value="1"
                            label="Kopien der Scans und signierten PDF beilegen"
                            hint={`Die Datei wird dann ein ZIP mit der Auskunft und dem Ordner «Kopien». Nur auf ausdrücklichen Wunsch der gesuchstellenden Person; zusammen höchstens ${copies.max_mb} MB.`}
                            checked={withCopies}
                            error={errors.copies}
                            onChange={(e) => setWithCopies(e.target.checked)}
                        />
                    )}
                    {isZip ? (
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
                    {separate.length > 0 ? (
                        <Alert
                            variant="warning"
                            title={`Leserecht fehlt: ${separate.length === 1 ? '1 Kategorie' : `${separate.length} Kategorien`} nicht in dieser Datei`}
                        >
                            <p>
                                Eine berechtigte Person stellt diese Angaben
                                separat zusammen:
                            </p>
                            <ul className="list-disc pl-5">
                                {separate.map((title) => (
                                    <li key={title}>{title}</li>
                                ))}
                            </ul>
                        </Alert>
                    ) : null}
                    <div className="flex flex-col gap-2 text-sm">
                        <h3 className="text-base font-semibold">
                            In dieser Datei
                        </h3>
                        <ul className="grid gap-x-8 lg:grid-cols-2">
                            {overview
                                .filter((c) => c.status !== 'omitted')
                                .map((c) => (
                                    <li
                                        key={c.key}
                                        className="flex items-baseline justify-between gap-4 border-b border-border py-1.5"
                                    >
                                        <span className="min-w-0 wrap-anywhere">
                                            {c.title}
                                        </span>
                                        <span className="shrink-0 text-right text-muted-foreground max-sm:max-w-32">
                                            {stateOf(c)}
                                        </span>
                                    </li>
                                ))}
                        </ul>
                    </div>
                    <div className="text-sm">
                        <h3 className="text-base font-semibold">
                            Nie enthalten
                        </h3>
                        <ul className="list-disc pl-5 text-muted-foreground">
                            {not_included.map((line) => (
                                <li key={line}>{line}</li>
                            ))}
                        </ul>
                    </div>
                    {next(3)}
                </SubjectAccessPart>

                <SubjectAccessPart
                    {...part(4)}
                    title="Datei herunterladen"
                    description={
                        copies === undefined
                            ? 'PDF zum Ausdrucken, JSON für die maschinelle Weitergabe.'
                            : 'PDF zum Ausdrucken, JSON für die maschinelle Weitergabe. Mit Kopien als ZIP (Auskunft im gewählten Format und Ordner «Kopien»).'
                    }
                    summary={
                        <span>
                            {format === 'json' ? 'JSON' : 'PDF'}
                            {isZip ? ', mit Kopien als ZIP' : null}
                        </span>
                    }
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
                </SubjectAccessPart>
            </form>
            <SubjectAccessHandovers
                url={`${url}/uebergabe`}
                entries={handovers}
                today={today}
            />
            {/* Handy im Querformat: Die Leiste rollt mit, sonst bliebe kein Platz für das Formular (WCAG 1.4.10) */}
            <StickyActions className="flex flex-col gap-3 rounded-xl border border-warning bg-warning-soft p-3 text-foreground shadow-card sm:p-4 [@media(max-height:30rem)]:static">
                {problem !== null ? (
                    <Alert variant="destructive" announce>
                        {problem}
                    </Alert>
                ) : null}
                <div className="flex flex-wrap items-center gap-x-6 gap-y-3">
                    <div className="flex min-w-0 flex-1 basis-80 items-start gap-3 text-sm">
                        <TriangleAlert
                            aria-hidden
                            className="size-6 shrink-0 text-value-orange-foreground"
                        />
                        <div>
                            <p>
                                Nur der gesuchstellenden Person persönlich oder
                                eingeschrieben übergeben. Nicht per E-Mail
                                senden. Datei nach der Übergabe löschen.
                            </p>
                            <p
                                id="auskunft-fehlt"
                                aria-live="polite"
                                className="font-semibold"
                            >
                                {ready ? (
                                    'Alle Angaben sind vollständig.'
                                ) : (
                                    <>
                                        <span className="sm:hidden">
                                            Es fehlt noch: {missing[0].text}
                                            {missing.length > 1
                                                ? ` und ${missing.length - 1} weitere`
                                                : null}
                                        </span>
                                        <span className="max-sm:hidden">
                                            Es fehlt noch:{' '}
                                            {missing
                                                .map((step) => step.text)
                                                .join(', ')}
                                        </span>
                                    </>
                                )}
                            </p>
                        </div>
                    </div>
                    <ButtonRow stack={false} className="max-sm:w-full">
                        <Button
                            variant="outline"
                            icon={<Eye />}
                            disabled={!ready}
                            loading={loading}
                            aria-describedby="auskunft-fehlt"
                            onClick={() => void openPreview()}
                        >
                            Vorschau
                        </Button>
                        <Button
                            type="submit"
                            form={FORM}
                            icon={ready ? <Download /> : <Lock />}
                            disabled={!ready}
                            aria-describedby="auskunft-fehlt"
                        >
                            Datei herunterladen
                        </Button>
                    </ButtonRow>
                </div>
            </StickyActions>
            {preview !== null ? (
                <SubjectAccessPreview
                    content={preview}
                    onClose={() => setPreview(null)}
                />
            ) : null}
        </>
    );
}
