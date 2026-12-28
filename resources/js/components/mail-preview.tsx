import { Alert, Button, Spinner } from '@eduksx/ui';
import { Eye, EyeOff } from '@eduksx/ui/lucide';
import { useEffect, useId, useState } from 'react';
import TemplateBlocks from '@/components/template-preview';
import type { Block } from '@/components/template-preview';
import { useParentText } from '@/lib/parent-language';
import { postJson } from '@/lib/post-json';

export type PreviewedMail = {
    /** Schlüssel der Mail-Vorlage */
    template: string;
    variant?: string;
    /** an wen die Mail geht, wenn mehrere Fassungen zur Wahl stehen */
    label?: string;
    /** Angaben, die auf der Seite stehen; der Rest bleibt ein Beispiel */
    values?: Record<string, string | null | undefined>;
    /** eigener Betreff und Text statt der Vorlage (Einladungen) */
    subject?: string;
    body?: string;
};

/** Mail an die Eltern in den Fassungen mit und ohne Brief (#745), beschriftet, wenn beide vorkommen */
export const letterVariants = (
    template: string,
    withLetter: boolean,
    withoutLetter: boolean,
): PreviewedMail[] => [
    ...(withLetter
        ? [
              {
                  template,
                  label: withoutLetter ? 'Eltern mit Code im Brief' : undefined,
              },
          ]
        : []),
    ...(withoutLetter
        ? [
              {
                  template,
                  variant: 'ohne_brief',
                  label: withLetter ? 'Eltern ohne Brief' : undefined,
              },
          ]
        : []),
];

type Preview = {
    subject: string;
    blocks: Block[];
    municipality_signature: boolean;
};

/**
 * Knopf «Vorschau» für jede E-Mail vor dem Versand (#837). Der Text klappt an Ort und Stelle auf, damit er auch in einem Fenster mit
 * Rückfrage Platz hat. Der Server liest dafür nichts und verschickt nichts.
 */
export function MailPreview({
    mails,
    disabled = false,
}: {
    mails: PreviewedMail[];
    disabled?: boolean;
}) {
    const { t } = useParentText();
    const [open, setOpen] = useState(false);
    const id = useId();
    const shown = open && !disabled;

    return (
        <div className="flex flex-col items-start gap-3">
            <Button
                variant="outline"
                disabled={disabled}
                aria-expanded={shown}
                aria-controls={shown ? id : undefined}
                onClick={() => setOpen(!open)}
            >
                {shown ? <EyeOff aria-hidden /> : <Eye aria-hidden />}
                {shown ? t('Vorschau schliessen') : t('Vorschau')}
            </Button>
            {shown ? (
                <div id={id} className="flex w-full min-w-0 flex-col gap-4">
                    {mails.map((mail) => (
                        <PreviewText
                            key={`${mail.template}-${mail.variant ?? ''}-${mail.label ?? ''}`}
                            mail={mail}
                        />
                    ))}
                    <p className="text-sm text-muted-foreground">
                        {t(
                            'Persönliche Links, Codes und Angaben, die hier fehlen, sind Beispiele. Registry setzt sie beim Versand ein.',
                        )}
                    </p>
                </div>
            ) : null}
        </div>
    );
}

function PreviewText({ mail }: { mail: PreviewedMail }) {
    const { t } = useParentText();
    const [preview, setPreview] = useState<Preview | null>();
    const area = window.location.pathname.startsWith('/uebertritt')
        ? '/uebertritt'
        : window.location.pathname.startsWith('/eltern')
          ? '/eltern'
          : '';
    const url = `${area}/vorschau/mail/${mail.template}${mail.variant ? `/${mail.variant}` : ''}`;
    const payload = JSON.stringify({
        values: mail.values ?? {},
        subject: mail.subject ?? '',
        body: mail.body ?? '',
    });

    useEffect(() => {
        let current = true;
        // kurz warten: Ein Text im Fenster kann sich gerade noch ändern
        const timer = window.setTimeout(() => {
            void postJson<Preview>(
                url,
                JSON.parse(payload) as Record<string, unknown>,
            )
                .then((result) => (result.ok ? result.data : null))
                .catch(() => null)
                .then((data) => {
                    if (current) {
                        setPreview(data);
                    }
                });
        }, 150);

        return () => {
            current = false;
            window.clearTimeout(timer);
        };
    }, [url, payload]);

    return (
        <section
            aria-label={`${t('Vorschau der E-Mail')}${mail.label ? `: ${mail.label}` : ''}`}
            className="flex flex-col gap-3 rounded-lg border border-border bg-muted/40 p-4"
        >
            {mail.label ? (
                <p className="text-sm text-muted-foreground">{mail.label}</p>
            ) : null}
            {preview === undefined ? (
                <Spinner label={t('Vorschau wird geladen')} />
            ) : preview === null ? (
                <Alert variant="destructive">
                    {t(
                        'Die Vorschau ist zurzeit nicht erreichbar. Bitte später erneut öffnen.',
                    )}
                </Alert>
            ) : (
                <div lang="de-CH" className="contents">
                    <p className="font-semibold wrap-anywhere">
                        <span className="sr-only">Betreff: </span>
                        {preview.subject}
                    </p>
                    <TemplateBlocks blocks={preview.blocks} />
                    {preview.municipality_signature ? (
                        <p className="text-sm text-muted-foreground">
                            Hat die Schulgemeinde eine eigene Signatur, steht
                            beim Versand diese.
                        </p>
                    ) : null}
                </div>
            )}
        </section>
    );
}
