import { Head, Link } from '@inertiajs/react';
import {
    Badge,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import MailTabs from '@/components/mail-tabs';
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import AdministrationLayout from '@/layouts/administration-layout';
import { FOCUS_RING } from '@/lib/focus';

type DocumentRow = {
    key: string;
    label: string;
    recipients: string;
    usage: string;
    customized: boolean;
    /** Anzahl offener Punkte im Text */
    open: number;
};

/** Administration › Mail - Kommunikation › Dokumente (#585, #579): Vorlagen, aus denen Registry Word und PDF erzeugt. */
export default function DocumentTemplatesIndex({
    documents,
}: {
    documents: DocumentRow[];
}) {
    return (
        <AdministrationLayout>
            <Head title="Administration – Dokumente" />
            <PageBand title="Mail - Kommunikation">
                Vorlagen für Briefe und Dokumente, die Registry als Word und PDF
                erzeugt. Platzhalter wie {'{schule}'} füllt Registry mit den
                gespeicherten Angaben.
            </PageBand>
            <MailTabs />
            <PageSection number={1} title="Dokumentvorlagen" panel={false}>
                <TablePanel>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Dokument</TableHead>
                                <TableHead>Geht an</TableHead>
                                <TableHead>Verwendet unter</TableHead>
                                <TableHead>Stand</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {documents.map((document) => (
                                <TableRow key={document.key}>
                                    <TableCell>
                                        <Link
                                            href={`/admin/mail/dokumente/${document.key}`}
                                            className={`font-medium underline underline-offset-4 ${FOCUS_RING}`}
                                        >
                                            {document.label}
                                        </Link>
                                    </TableCell>
                                    <TableCell>{document.recipients}</TableCell>
                                    <TableCell className="whitespace-normal">
                                        {document.usage}
                                    </TableCell>
                                    <TableCell>
                                        <span className="flex flex-wrap gap-1">
                                            <Badge
                                                variant={
                                                    document.customized
                                                        ? 'info'
                                                        : 'secondary'
                                                }
                                            >
                                                {document.customized
                                                    ? 'angepasst'
                                                    : 'Vorgabe'}
                                            </Badge>
                                            {document.open > 0 ? (
                                                <Badge variant="warning">
                                                    {document.open} offen
                                                </Badge>
                                            ) : null}
                                        </span>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </TablePanel>
            </PageSection>
        </AdministrationLayout>
    );
}
