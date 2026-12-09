import { Link } from '@inertiajs/react';
import { buttonClasses } from '@eduksx/ui';
import InfoLayout from '@/layouts/info-layout';

type Props = {
    mail: {
        id: string;
        at: string;
        from: string[];
        to: string[];
        cc: string[];
        subject: string;
        text: string | null;
        html: string | null;
        attachments: {
            index: number;
            name: string;
            size: number;
            available: boolean;
        }[];
    };
};

/** Text der Mail mit anklickbaren Links (Einladungen sind reine Textmails). */
function Linkified({ text }: { text: string }) {
    const parts = text.split(/(https?:\/\/[^\s<>"]+)/g);
    return (
        <>
            {parts.map((part, index) =>
                /^https?:\/\//.test(part) ? (
                    <a
                        // Reihenfolge der Teile ist fest
                        // eslint-disable-next-line react/no-array-index-key
                        key={index}
                        href={part}
                        className="break-all underline underline-offset-2"
                    >
                        {part}
                    </a>
                ) : (
                    part
                ),
            )}
        </>
    );
}

const size = (bytes: number) =>
    bytes < 1024 ? `${bytes} B` : `${Math.round(bytes / 1024)} KB`;

/**
 * Eine Mail im Demo-Postfach (#162). Die HTML-Fassung steht in einem abgeschotteten Rahmen ohne Skripte; Links darin
 * öffnen sich im selben Fenster (z. B. der Zugang der Klassenlehrperson).
 */
export default function DemoMail({ mail }: Props) {
    return (
        <InfoLayout
            title={mail.subject || '(ohne Betreff)'}
            lead={`Demo-Postfach – ${new Date(mail.at).toLocaleString('de-CH', { dateStyle: 'short', timeStyle: 'short' })}`}
        >
            <dl className="grid max-w-prose grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                <dt className="font-semibold">Von</dt>
                <dd>{mail.from.join(', ') || '–'}</dd>
                <dt className="font-semibold">An</dt>
                <dd>{mail.to.join(', ') || '–'}</dd>
                {mail.cc.length > 0 ? (
                    <>
                        <dt className="font-semibold">Kopie</dt>
                        <dd>{mail.cc.join(', ')}</dd>
                    </>
                ) : null}
            </dl>
            {mail.html ? (
                <iframe
                    title="Inhalt der Mail"
                    srcDoc={`<base target="_top">${mail.html}`}
                    sandbox="allow-top-navigation-by-user-activation allow-popups"
                    className="h-[32rem] w-full rounded-md border bg-white"
                />
            ) : (
                <pre className="max-w-prose rounded-md border p-4 text-sm whitespace-pre-wrap">
                    <Linkified text={mail.text ?? ''} />
                </pre>
            )}
            {mail.attachments.length > 0 ? (
                <section
                    aria-labelledby="anhaenge"
                    className="flex flex-col gap-2"
                >
                    <h2 id="anhaenge" className="text-lg font-semibold">
                        Anhänge
                    </h2>
                    <ul className="list-disc space-y-1 pl-5">
                        {mail.attachments.map((a) => (
                            <li key={a.index}>
                                {a.available ? (
                                    <a
                                        href={`/demo/postfach/${mail.id}/anhang/${a.index}`}
                                        className="underline underline-offset-2"
                                    >
                                        {a.name}
                                    </a>
                                ) : (
                                    a.name
                                )}{' '}
                                ({size(a.size)})
                            </li>
                        ))}
                    </ul>
                </section>
            ) : null}
            <p>
                <Link
                    href="/demo/postfach"
                    className={buttonClasses({ variant: 'outline' })}
                >
                    Zurück zum Postfach
                </Link>
            </p>
        </InfoLayout>
    );
}
