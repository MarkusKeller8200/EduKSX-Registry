import { router, usePage } from '@inertiajs/react';
import { Alert, Badge, Checkbox, Field, Input, Textarea, cn } from '@eduksx/ui';
import { Mail, Pencil, Users } from '@eduksx/ui/lucide';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { IconCard } from '@/components/icon-card';
import { PageSection, SectionNote } from '@/components/page-layout';
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';
import type { ParentInfo } from '@/types/parent-info';

/** Eingabe des Einladungstexts; liegt auf der Seite, damit ein Entwurf den Wechsel des Registers übersteht. */
export function useInvitationText(info: ParentInfo) {
    const [subject, setSubject] = useState(info.subject);
    const [intro, setIntro] = useState(info.intro);
    const [busy, setBusy] = useState(false);
    const options = {
        preserveScroll: true,
        // Entwurf und Register behalten
        preserveState: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
    };

    return {
        subject,
        intro,
        setSubject,
        setIntro,
        busy,
        changed: hasChanges(
            { subject, intro },
            { subject: info.subject, intro: info.intro },
        ),
        save: () =>
            router.put(
                '/uebertritt/eltern/text',
                { lock_version: info.lock_version, subject, intro },
                options,
            ),
        release: (released: boolean) =>
            router.put(
                '/uebertritt/eltern/freigabe',
                { lock_version: info.lock_version, released },
                options,
            ),
    };
}

type Draft = ReturnType<typeof useInvitationText>;
type Parts = { info: ParentInfo; draft: Draft };

/**
 * Text der Einladung (Entscheid F4, Auflagen 1120–1122): Betreff und Einleitung frei formuliert, der feste Rahmen kommt
 * immer von der Registry. Dazu die Freigabe der provisorischen Zuteilung (F1, Auflage 1110).
 */
export function InvitationText({
    info,
    draft,
    classic,
}: Parts & { classic: boolean }) {
    if (classic) {
        return (
            <PageSection
                number={2}
                title="Text der Einladung"
                columns={1}
                description={<Explanation />}
            >
                <TextForm info={info} draft={draft} />
                <figure className="rounded-md border border-border bg-muted/40 p-4">
                    <figcaption className="mb-2 font-medium">
                        E-Mail-Vorschau
                    </figcaption>
                    <MailPreview info={info} draft={draft} />
                </figure>
                <div className="flex flex-col gap-2 border-t border-border pt-4">
                    <h3 className="font-medium">Provisorische Zuteilung</h3>
                    <Provisional info={info} draft={draft} />
                </div>
            </PageSection>
        );
    }

    return (
        <div className="flex flex-col gap-5">
            <div className="grid items-start gap-5 lg:grid-cols-2">
                <IconCard icon={Pencil} title="Text bearbeiten">
                    <TextForm info={info} draft={draft} />
                    <div className="flex flex-col gap-2 text-sm text-muted-foreground">
                        <Explanation />
                    </div>
                </IconCard>
                <IconCard icon={Mail} title="E-Mail-Vorschau">
                    <div className="rounded-lg border border-border bg-background p-4 text-foreground sm:p-6">
                        <MailPreview info={info} draft={draft} />
                    </div>
                </IconCard>
            </div>
            <IconCard icon={Users} tone="sky" title="Provisorische Zuteilung">
                <Provisional info={info} draft={draft} />
            </IconCard>
        </div>
    );
}

function Explanation() {
    return (
        <p>
            Termin, Link, Gültigkeit und den Hinweis auf den Code fügt die
            Registry immer an. Leere Felder übernehmen den Text der Schule.
        </p>
    );
}

function TextForm({ info, draft }: Parts) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;

    return (
        <form
            className="flex flex-col gap-4"
            onSubmit={(e) => {
                e.preventDefault();
                draft.save();
            }}
        >
            {errors.lock_version ? (
                <Alert variant="destructive" announce>
                    {errors.lock_version}
                </Alert>
            ) : null}
            <Field
                label="Betreff"
                hint={`${draft.subject.length} von höchstens ${info.max_subject} Zeichen`}
                error={errors.subject}
            >
                <Input
                    value={draft.subject}
                    maxLength={info.max_subject}
                    placeholder={info.preview.subject}
                    onChange={(e) => draft.setSubject(e.target.value)}
                />
            </Field>
            <Field
                label="Einleitung"
                hint={`${draft.intro.length} von höchstens ${info.max_intro} Zeichen`}
                error={errors.intro}
            >
                <Textarea
                    rows={6}
                    value={draft.intro}
                    maxLength={info.max_intro}
                    placeholder={info.preview.intro}
                    onChange={(e) => draft.setIntro(e.target.value)}
                />
            </Field>
            <Alert variant="warning">
                Keine Kindernamen, Noten oder Gesundheitsangaben. Der Text geht
                an alle Eltern der Klasse, je Person einzeln.
            </Alert>
            <div className="flex flex-wrap items-center gap-2">
                <SaveButton
                    changed={draft.changed}
                    type="submit"
                    loading={draft.busy}
                >
                    Text speichern
                </SaveButton>
                {draft.changed ? (
                    <Badge variant="warning">nicht gespeichert</Badge>
                ) : null}
            </div>
        </form>
    );
}

/** Mail, wie sie versendet wird; Betreff und Einleitung folgen der Eingabe. */
function MailPreview({ info, draft }: Parts) {
    const { preview } = info;
    const intro = draft.intro.trim() || preview.intro;
    const blocks = preview.blocks.map((block, index) => (
        <div
            key={index}
            className={cn(
                'wrap-anywhere whitespace-pre-line',
                block.type === 'item' && 'ml-5 list-item list-disc',
            )}
        >
            {block.runs.map((run, i) => {
                const text: ReactNode = run.link ? (
                    <span className="text-link underline">{run.text}</span>
                ) : run.intro ? (
                    intro
                ) : (
                    run.text
                );

                return run.bold ? (
                    <strong key={i}>{text}</strong>
                ) : (
                    <span key={i}>{text}</span>
                );
            })}
        </div>
    ));

    return (
        <div className="flex flex-col gap-3">
            <p className="font-title text-xl font-bold wrap-anywhere">
                <span className="sr-only">Betreff: </span>
                {draft.subject.trim() || preview.subject}
            </p>
            {blocks}
            <p className="border-t border-border pt-3 text-sm text-muted-foreground">
                Beispiel für eine Person ohne Termin. Ist ein Gespräch geplant,
                stehen dort Datum und Zeit.
            </p>
        </div>
    );
}

function Provisional({ info, draft }: Parts) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;

    if (!info.provisional_allowed) {
        return (
            <p className="text-sm text-muted-foreground">
                Die Schule hat diese Funktion in den Haupteinstellungen nicht
                eingeschaltet. Die Eltern sehen die provisorische Zuteilung
                nicht.
            </p>
        );
    }

    return (
        <div className="flex flex-col gap-2">
            <Checkbox
                label="Eltern sehen die provisorische Zuteilung im Elternzugang"
                checked={info.provisional_released}
                disabled={draft.busy}
                onChange={(e) => draft.release(e.target.checked)}
            />
            <p className="text-sm text-muted-foreground">
                Gezeigt werden nur Abteilung und Stufen aus «Zuteilung», bis Sie
                den Zuteilungsentscheid 1 erfassen. Sie können die Freigabe
                jederzeit zurücknehmen.
            </p>
            <SectionNote>
                Die provisorische Zuteilung steht nie in der E-Mail, nur im
                Elternzugang und mit dem Vermerk «provisorisch».
            </SectionNote>
            {errors.released ? (
                <p role="alert" className="text-sm text-destructive">
                    {errors.released}
                </p>
            ) : null}
        </div>
    );
}
