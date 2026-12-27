import { Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    Button,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';
import type { SharedProps } from '@/types/shared';

type Mail = {
    id: string;
    at: string;
    to: string[];
    subject: string;
    attachments: number;
};

type Signature = {
    id: string;
    kind: string;
    status: string;
    sent_at: string | null;
};

type Props = {
    mails: Mail[];
    signatures: Signature[];
    samples: string[];
};

const dateTime = (iso: string | null) =>
    iso
        ? new Date(iso).toLocaleString('de-CH', {
              dateStyle: 'short',
              timeStyle: 'short',
          })
        : '–';

/**
 * Demo-Postfach (#162, Entscheid 5): alle Mails, die Registry in der Demo «versendet» hätte, neueste zuerst. Dazu die
 * offenen Aufträge der digitalen Unterschrift (Deepsign simuliert) und die Beispieldateien für den Import.
 */
export default function DemoPostfach({ mails, signatures, samples }: Props) {
    const { flash } = usePage<SharedProps>().props;

    return (
        <InfoLayout
            title="Demo-Postfach"
            lead="Hier erscheinen alle Mails, die Registry verschickt hätte. Nichts davon hat den Server verlassen."
        >
            {flash.status ? (
                <Alert variant="info" announce>
                    {flash.status}
                </Alert>
            ) : null}
            <Table scrollLabel="Mails">
                <TableCaption>Mails ({mails.length})</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Zeit</TableHead>
                        <TableHead>An</TableHead>
                        <TableHead>Betreff</TableHead>
                        <TableHead numeric>Anhänge</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {mails.length === 0 ? (
                        <TableEmpty colSpan={4}>
                            Noch keine Mail. Laden Sie zum Beispiel eine
                            Klassenlehrperson ein.
                        </TableEmpty>
                    ) : (
                        mails.map((mail) => (
                            <TableRow key={mail.id}>
                                <TableCell>{dateTime(mail.at)}</TableCell>
                                <TableCell>{mail.to.join(', ')}</TableCell>
                                <TableCell>
                                    <Link
                                        href={`/demo/postfach/${mail.id}`}
                                        className="underline underline-offset-2"
                                    >
                                        {mail.subject || '(ohne Betreff)'}
                                    </Link>
                                </TableCell>
                                <TableCell numeric>
                                    {mail.attachments}
                                </TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>

            <InfoSection
                id="unterschriften"
                title="Digitale Unterschrift (simuliert)"
            >
                <p>
                    In der Demo erhält niemand eine Einladung von Deepsign. Hier
                    unterschreiben Sie stellvertretend für alle Personen eines
                    Auftrags.
                </p>
                {signatures.length === 0 ? (
                    <p className="text-muted-foreground">
                        Kein offener Auftrag.
                    </p>
                ) : (
                    <ul className="flex flex-col gap-2">
                        {signatures.map((s) => (
                            <li
                                key={s.id}
                                className="flex flex-wrap items-center gap-3"
                            >
                                <span>
                                    {s.kind} – {s.status}, versendet{' '}
                                    {dateTime(s.sent_at)}
                                </span>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        router.post(
                                            `/demo/unterschrift/${s.id}`,
                                        )
                                    }
                                >
                                    Unterschreiben (simuliert)
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </InfoSection>

            <InfoSection id="escola" title="Escola (simuliert)">
                <p>
                    Die Übertragung ins Schulverwaltungsprogramm ist simuliert:
                    Anmelden mit beliebigem Benutzernamen und Passwort, danach
                    Code <span className="font-mono">123456</span>.
                </p>
            </InfoSection>

            {samples.length > 0 ? (
                <InfoSection id="beispieldateien" title="Beispieldateien">
                    <p>
                        Erfundene Schülerlisten für den Import unter Übertritt ›
                        Klassenlisten importieren.
                    </p>
                    <ul className="list-disc space-y-1 pl-5">
                        {samples.map((file) => (
                            <li key={file}>
                                <a
                                    href={`/demo/beispieldateien/${file}`}
                                    className="underline underline-offset-2"
                                    download
                                >
                                    {file}
                                </a>
                            </li>
                        ))}
                    </ul>
                </InfoSection>
            ) : null}
        </InfoLayout>
    );
}
