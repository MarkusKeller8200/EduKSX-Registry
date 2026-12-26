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
    /** Adresse der Demo selbst; nur Links darauf sind anklickbar (Auflage 823) */
    origin: string;
};

/**
 * Textfassung der Mail mit anklickbaren Links (die Mails gehen als Text und HTML). Anklickbar sind nur Links auf die
 * Demo selbst (#240, Auflage 823), alle anderen bleiben Text.
 */
function Linkified({ text, origin }: { text: string; origin: string }) {
    const parts = text.split(/(https?:\/\/[^\s<>"]+)/g);
    const own = (part: string) =>
        part === origin ||
        part.startsWith(`${origin}/`) ||
        part.startsWith(`${origin}#`);
    return (
        <>
            {parts.map((part, index) =>
                /^https?:\/\//.test(part) && own(part) ? (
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
 * Eine Mail im Demo-Postfach der Spielwiese (#162, #240). Bevorzugt die Textfassung mit anklickbaren Links auf die Demo
 * (z. B. Zugang der Klassenlehrperson, Code bestätigen). Eine reine HTML-Mail steht in einem abgeschotteten Rahmen ohne
 * Skripte und ohne Navigation.
 */
export default function DemoMail({ mail, origin }: Props) {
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
            {mail.text || !mail.html ? (
                <pre className="max-w-prose rounded-md border p-4 text-sm whitespace-pre-wrap">
                    <Linkified text={mail.text ?? ''} origin={origin} />
                </pre>
            ) : (
                <iframe
                    title="Inhalt der Mail"
                    srcDoc={mail.html}
                    sandbox=""
                    className="h-[32rem] w-full rounded-md border bg-white"
                />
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
