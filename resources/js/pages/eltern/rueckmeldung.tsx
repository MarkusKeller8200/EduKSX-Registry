import { Head, useForm } from '@inertiajs/react';
import { Button } from '@eduksx/ui';
import type { ValueColor } from '@eduksx/ui';
import { CircleCheck, Clock, Lock, Pencil, RefreshCw } from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { useEffect, useId, useRef, useState } from 'react';
import {
    PORTAL_BUTTON,
    PortalNote,
    PortalPanel,
    PortalStatus,
} from '@/components/parent-portal';
import { SaveButton } from '@/components/save-button';
import ParentLayout from '@/layouts/parent-layout';
import type { ParentSessionTime } from '@/layouts/parent-layout';
import { afterSave } from '@/lib/after-save';
import type { PortalHeader } from '@/lib/parent-portal';
import { formatDate } from '@/types/shared';
import { msg, useParentText } from '@/lib/parent-language';

type Answer = 'agreed' | 'discuss';

type Props = {
    portal: PortalHeader;
    response: Answer | null;
    /** nach dem ersten Senden geändert */
    changed: boolean;
    sent_on: string | null;
    editable: boolean;
    session: ParentSessionTime;
};

const LABELS: Record<Answer, string> = {
    agreed: msg('Ich bin mit der voraussichtlichen Zuteilung einverstanden.'),
    discuss: msg('Ich möchte die Zuteilung im Gespräch besprechen.'),
};

function statusOf(
    response: Answer | null,
    changed: boolean,
    editable: boolean,
): { icon: LucideIcon; color: ValueColor; label: string } {
    if (!editable) {
        return { icon: Lock, color: 'slate', label: msg('Abgeschlossen') };
    }
    if (response === null) {
        return {
            icon: Clock,
            color: 'amber',
            label: msg('Noch keine Rückmeldung'),
        };
    }

    return changed
        ? { icon: RefreshCw, color: 'sky', label: msg('Rückmeldung geändert') }
        : {
              icon: CircleCheck,
              color: 'emerald',
              label: msg('Rückmeldung gesendet'),
          };
}

/**
 * Vorinformation im Elternzugang (#228, #840, U120, Auflage 743): Rückmeldung vor dem Gespräch, ohne Rechtswirkung und ohne
 * Abteilung (O12). Nur die eigene Antwort; änderbar bis zum Gespräch, danach nur lesen.
 */
export default function ParentResponse({
    portal,
    response,
    changed,
    sent_on: sentOn,
    editable,
    session,
}: Props) {
    const { t, ts } = useParentText();
    const [editing, setEditing] = useState(false);
    const change = useRef<HTMLDivElement>(null);
    const [cancelled, setCancelled] = useState(false);
    const { icon, color, label } = statusOf(response, changed, editable);
    const form = editable && (response === null || editing);

    // «Abbrechen» verschwindet mit dem Formular: Fokus zurück auf «Rückmeldung ändern»
    useEffect(() => {
        if (cancelled) {
            change.current?.querySelector('button')?.focus();
            setCancelled(false);
        }
    }, [cancelled]);

    return (
        <ParentLayout
            signedIn
            session={session}
            hero={{
                title: t('Rückmeldung vor dem Gespräch'),
                subtitle: t(
                    'Übertritt von {0} · {1}',
                    portal.given_name,
                    ts(portal.school_year),
                ),
            }}
        >
            <Head title={t('Rückmeldung – Zugang Übertritt')} />
            <PortalPanel title={t('Ihre Rückmeldung')}>
                <PortalStatus icon={icon} color={color}>
                    {t(label)}
                </PortalStatus>
                {form ? (
                    <ResponseForm
                        name={portal.given_name}
                        response={response}
                        onDone={() => setEditing(false)}
                        onCancel={() => {
                            setEditing(false);
                            setCancelled(true);
                        }}
                    />
                ) : (
                    <>
                        {response ? (
                            <div className="rounded-lg border border-border p-4">
                                <h3 className="font-semibold">
                                    {t('Ihre Antwort')}
                                </h3>
                                <p className="text-lg">{t(LABELS[response])}</p>
                                {sentOn ? (
                                    <p className="text-sm text-muted-foreground">
                                        {t(
                                            'Gesendet am {0}',
                                            formatDate(sentOn),
                                        )}
                                    </p>
                                ) : null}
                            </div>
                        ) : null}
                        {editable ? (
                            <>
                                <p>
                                    {t(
                                        'Sie können Ihre Antwort bis zum Gespräch ändern.',
                                    )}
                                </p>
                                <div ref={change}>
                                    <Button
                                        variant="outline"
                                        size="lg"
                                        className={`${PORTAL_BUTTON} self-start`}
                                        icon={
                                            <Pencil
                                                className="size-5"
                                                aria-hidden
                                            />
                                        }
                                        onClick={() => setEditing(true)}
                                    >
                                        {t('Rückmeldung ändern')}
                                    </Button>
                                </div>
                            </>
                        ) : (
                            <p>
                                {t(
                                    'Eine Rückmeldung ist nicht mehr möglich. Es gilt der Zuteilungsentscheid.',
                                )}
                            </p>
                        )}
                    </>
                )}
            </PortalPanel>
            <PortalNote>
                <p>
                    {t(
                        'Ihre Antwort dient der Vorbereitung auf das Gespräch. Sie ersetzt die Unterschrift auf dem Zuteilungsentscheid nicht.',
                    )}
                </p>
            </PortalNote>
            <PortalNote icon={Lock}>
                <p>
                    {t(
                        'Die andere erziehungsberechtigte Person sieht Ihre Antwort nicht.',
                    )}
                </p>
            </PortalNote>
        </ParentLayout>
    );
}

function ResponseForm({
    name,
    response,
    onDone,
    onCancel,
}: {
    name: string;
    response: Answer | null;
    onDone: () => void;
    onCancel: () => void;
}) {
    const { t, ts } = useParentText();
    const form = useForm<{ response: string }>({ response: response ?? '' });
    const errorId = useId();
    const error = form.errors.response;
    const choice = useRef<HTMLFieldSetElement>(null);

    // «Rückmeldung ändern» verschwindet beim Öffnen: Fokus auf die bisherige Antwort
    useEffect(() => {
        choice.current
            ?.querySelector<HTMLInputElement>('input:checked')
            ?.focus();
    }, []);

    return (
        <form
            className="flex flex-col gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                const saved = afterSave(form);
                form.put('/eltern/rueckmeldung', {
                    preserveScroll: true,
                    onSuccess: (page) => {
                        saved(page);
                        onDone();
                    },
                });
            }}
        >
            <fieldset
                ref={choice}
                className="flex min-w-0 flex-col gap-3"
                aria-describedby={error ? errorId : undefined}
            >
                <legend className="mb-3 text-lg">
                    {t(
                        'Wie stehen Sie zur voraussichtlichen Zuteilung von {0}?',
                        name,
                    )}
                </legend>
                {(Object.keys(LABELS) as Answer[]).map((value) => (
                    <label
                        key={value}
                        className="flex min-h-16 cursor-pointer items-center gap-4 rounded-lg border-2 border-input bg-background p-4 text-lg hover:bg-muted has-checked:border-primary has-checked:bg-accent has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring"
                    >
                        <input
                            type="radio"
                            name="response"
                            value={value}
                            required
                            checked={form.data.response === value}
                            onChange={() => form.setData('response', value)}
                            className="size-6 shrink-0 accent-primary outline-none"
                        />
                        {t(LABELS[value])}
                    </label>
                ))}
            </fieldset>
            {error ? (
                <p id={errorId} role="alert" className="text-destructive">
                    {ts(error)}
                </p>
            ) : null}
            <p>{t('Sie können Ihre Antwort bis zum Gespräch ändern.')}</p>
            <div className="grid gap-3 sm:w-fit sm:auto-cols-fr sm:grid-flow-col">
                <SaveButton
                    changed={form.isDirty}
                    type="submit"
                    size="lg"
                    className={PORTAL_BUTTON}
                    loading={form.processing}
                >
                    {t('Rückmeldung senden')}
                </SaveButton>
                {response ? (
                    <Button
                        variant="outline"
                        size="lg"
                        className={PORTAL_BUTTON}
                        onClick={onCancel}
                    >
                        {t('Abbrechen')}
                    </Button>
                ) : null}
            </div>
        </form>
    );
}
