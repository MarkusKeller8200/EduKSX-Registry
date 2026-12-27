import { Head, useForm } from '@inertiajs/react';
import { Field, Input, Textarea, buttonClasses } from '@eduksx/ui';
import { useState } from 'react';
import MailPlaceholders, {
    insertAt,
    renderExample,
    textarea,
} from '@/components/mail-placeholders';
import type { Placeholder } from '@/components/mail-placeholders';
import { StepUpAlert } from '@/components/mail-step-up';
import MailTabs from '@/components/mail-tabs';
import { PageBand, PageSection } from '@/components/page-layout';
import { SaveButton } from '@/components/save-button';
import { TextLink } from '@/components/text-link';
import AdministrationLayout from '@/layouts/administration-layout';
import { afterSave } from '@/lib/after-save';

type Side = 'left' | 'right' | 'top' | 'bottom';

type Margin = {
    side: Side;
    label: string;
    value: number;
    default: number;
    min: number;
    max: number;
};

const FIELDS = {
    sender: { id: 'briefpapier-absender', label: 'Absenderzeile' },
    footer: { id: 'briefpapier-fusszeile', label: 'Fusszeile' },
} as const;

/** Administration › Mail - Kommunikation › Dokumente › Briefpapier (#641): gilt für alle Dokumente in Word und PDF. */
export default function Letterhead({
    texts,
    margins,
    max,
    placeholders,
    logo_url,
    step_up_fresh,
    step_up_url,
}: {
    texts: { sender: string; footer: string };
    margins: Margin[];
    max: { sender: number; footer: number; lines: number };
    placeholders: Placeholder[];
    logo_url: string;
    step_up_fresh: boolean;
    step_up_url: string;
}) {
    const value = (side: Side) =>
        String(margins.find((m) => m.side === side)?.value ?? '');
    const form = useForm({
        ...texts,
        left: value('left'),
        right: value('right'),
        top: value('top'),
        bottom: value('bottom'),
    });
    const [target, setTarget] = useState<'sender' | 'footer'>('sender');

    return (
        <AdministrationLayout>
            <Head title="Briefpapier" />
            <PageBand
                title="Briefpapier"
                back={{ href: '/admin/mail/dokumente', label: 'Dokumente' }}
                actions={
                    <>
                        <a
                            href="/admin/mail/dokumente/briefpapier/muster.pdf"
                            target="_blank"
                            rel="noreferrer"
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Gespeichertes Muster als PDF
                            <span className="sr-only">
                                {' '}
                                (öffnet in einem neuen Tab)
                            </span>
                        </a>
                        <SaveButton
                            form="briefpapier"
                            changed={form.isDirty}
                            loading={form.processing}
                            disabled={!step_up_fresh}
                        />
                    </>
                }
            >
                Gilt für alle Vorlagen in Word und PDF. Das Logo steht in den{' '}
                <TextLink href={logo_url}>Einstellungen</TextLink>.
            </PageBand>
            <MailTabs />
            {step_up_fresh ? null : <StepUpAlert url={step_up_url} />}
            <form
                id="briefpapier"
                noValidate
                className="contents"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put('/admin/mail/dokumente/briefpapier', {
                        preserveScroll: true,
                        onSuccess: afterSave(form),
                    });
                }}
            >
                <PageSection
                    number={1}
                    title="Absender und Fusszeile"
                    description="Nur Angaben der Schule, keine Namen von Personen. Teile mit «·» trennen; fehlt eine Angabe, fällt ihr Teil weg."
                    panel={false}
                >
                    <div className="grid min-w-0 items-start gap-4 lg:grid-cols-[minmax(0,1fr)_18rem]">
                        <div className="flex min-w-0 flex-col gap-4 rounded-lg border border-border bg-card p-4 sm:p-5">
                            {(['sender', 'footer'] as const).map((name) => (
                                <div key={name} className="flex flex-col gap-1">
                                    <Field
                                        label={FIELDS[name].label}
                                        id={FIELDS[name].id}
                                        hint={
                                            name === 'sender'
                                                ? 'Klein unter dem Logo, auf jeder Seite. Leer: keine.'
                                                : `Über der Seitenzahl, höchstens ${max.lines} Zeilen. Leer: keine.`
                                        }
                                        error={form.errors[name]}
                                    >
                                        <Textarea
                                            rows={name === 'sender' ? 1 : 2}
                                            value={form.data[name]}
                                            maxLength={max[name]}
                                            disabled={!step_up_fresh}
                                            onFocus={() => setTarget(name)}
                                            onChange={(e) =>
                                                form.setData(
                                                    name,
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    {form.data[name].trim() !== '' ? (
                                        <p className="text-sm whitespace-pre-line text-muted-foreground">
                                            Beispiel:{' '}
                                            {renderExample(
                                                form.data[name],
                                                placeholders,
                                                false,
                                            )}
                                        </p>
                                    ) : null}
                                </div>
                            ))}
                        </div>
                        <MailPlaceholders
                            placeholders={placeholders}
                            target={FIELDS[target].label}
                            disabled={!step_up_fresh}
                            onInsert={(name) =>
                                insertAt(
                                    textarea(FIELDS[target].id),
                                    form.data[target],
                                    `{${name}}`,
                                    (v) => form.setData(target, v),
                                )
                            }
                        />
                    </div>
                </PageSection>
                <PageSection number={2} title="Ränder">
                    {margins.map((margin) => (
                        <Field
                            key={margin.side}
                            label={`${margin.label} (mm)`}
                            hint={`${margin.min} bis ${margin.max}, Vorgabe ${margin.default}`}
                            error={form.errors[margin.side]}
                        >
                            <Input
                                type="number"
                                inputMode="numeric"
                                min={margin.min}
                                max={margin.max}
                                value={form.data[margin.side]}
                                disabled={!step_up_fresh}
                                onChange={(e) =>
                                    form.setData(margin.side, e.target.value)
                                }
                            />
                        </Field>
                    ))}
                </PageSection>
            </form>
        </AdministrationLayout>
    );
}
