import { Head } from '@inertiajs/react';
import {
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import MailTabs from '@/components/mail-tabs';
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import AdministrationLayout from '@/layouts/administration-layout';

type Mail = {
    /** Empfänger und Art null, Zeit nur als Tag ohne Fachrecht (#322) */
    recipient: string | null;
    at: string | null;
    type: string | null;
    status: string;
    mailer: string;
};

function formatTime(value: string | null): string {
    if (!value) {
        return '–';
    }

    // nur der Tag (JJJJ-MM-TT)
    if (value.length === 10) {
        return value.split('-').reverse().join('.');
    }

    return new Date(value).toLocaleString('de-CH', {
        timeZone: 'Europe/Zurich',
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

/**
 * Administration › Mail - Kommunikation › Mail-Protokoll (#315, vorher System; KONZEPT-ADMIN AD11, Auflage 187): nur
 * dienstlicher Empfänger, Zeit, Art, Status und Versandweg; kein Inhalt, kein Betreff, keine Fehlertexte. Recht
 * `system.read`.
 */
export default function MailProtocolPage({ mails }: { mails: Mail[] }) {
    return (
        <AdministrationLayout>
            <Head title="Administration – Mail-Protokoll" />
            <PageBand title="Mail - Kommunikation">
                Versandte Mails ohne Inhalt.
            </PageBand>
            <MailTabs />
            <PageSection
                id="mailprotokoll"
                number={1}
                title="Mail-Protokoll"
                panel={false}
            >
                <TablePanel>
                    <Table scrollLabel="Mail-Protokoll">
                        <TableCaption>
                            Letzte 50 E-Mails der aktuellen Einschulung an
                            Klassenlehrpersonen (ohne Inhalt)
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Zeit</TableHead>
                                <TableHead>Empfänger</TableHead>
                                <TableHead>Art</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead>Versandweg</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {mails.length === 0 ? (
                                <TableEmpty colSpan={5}>
                                    Noch keine E-Mails versandt.
                                </TableEmpty>
                            ) : (
                                mails.map((mail, index) => (
                                    <TableRow key={`${mail.at}-${index}`}>
                                        <TableCell>
                                            {formatTime(mail.at)}
                                        </TableCell>
                                        <TableCell>
                                            {mail.recipient ?? 'ausgeblendet'}
                                        </TableCell>
                                        <TableCell>
                                            {mail.type ?? 'ausgeblendet'}
                                        </TableCell>
                                        <TableCell>{mail.status}</TableCell>
                                        <TableCell>{mail.mailer}</TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </TablePanel>
            </PageSection>
        </AdministrationLayout>
    );
}
