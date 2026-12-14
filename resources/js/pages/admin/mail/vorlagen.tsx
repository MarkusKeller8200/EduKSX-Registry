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

type TemplateRow = {
    key: string;
    label: string;
    /** an wen die Mail geht, z. B. «Klassenlehrperson» */
    recipients: string;
    /** Anzahl Fassungen (z. B. Rollenantrag: beantragt, bestätigt …); 1 = eine Fassung */
    variants: number;
    customized: boolean;
};

type Group = { key: string; label: string; hint: string; templates: TemplateRow[] };

/**
 * Administration › Mail - Kommunikation › Vorlagen: jede Mail von Registry hat eine bearbeitbare Vorlage (Betreff und
 * Text mit Platzhaltern), gruppiert nach Mailart (#131). Gespeichert werden nur Abweichungen von der Vorgabe.
 */
export default function MailTemplatesIndex({ groups }: { groups: Group[] }) {
    const total = groups.reduce((sum, g) => sum + g.templates.length, 0);
    const customized = groups.reduce(
        (sum, g) => sum + g.templates.filter((t) => t.customized).length,
        0,
    );

    return (
        <AdministrationLayout>
            <Head title="Administration – Mail-Vorlagen" />
            <PageBand
                title="Mail - Kommunikation"
                badges={
                    <>
                        <Badge variant="outline">{total} Vorlagen</Badge>
                        <Badge variant="secondary">
                            {customized} angepasst
                        </Badge>
                    </>
                }
            >
                Betreff und Text jeder Mail mit Platzhaltern. Links, Codes und
                der Hinweis «nicht weiterleiten» setzt Registry immer selbst
                ein.
            </PageBand>
            <MailTabs />
            {groups.map((group, index) => (
                <PageSection
                    key={group.key}
                    number={index + 1}
                    title={group.label}
                    description={<p>{group.hint}</p>}
                    panel={false}
                >
                    <TablePanel>
                        <Table scrollLabel={`Vorlagen ${group.label}`}>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Vorlage</TableHead>
                                    <TableHead>Geht an</TableHead>
                                    <TableHead>Fassungen</TableHead>
                                    <TableHead>Stand</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {group.templates.map((template) => (
                                    <TableRow key={template.key}>
                                        <TableHead scope="row">
                                            <Link
                                                href={`/admin/mail/vorlagen/${template.key}`}
                                                className={`font-medium text-primary underline-offset-4 hover:underline ${FOCUS_RING}`}
                                            >
                                                {template.label}
                                            </Link>
                                        </TableHead>
                                        <TableCell>
                                            {template.recipients}
                                        </TableCell>
                                        <TableCell>
                                            {template.variants}
                                        </TableCell>
                                        <TableCell>
                                            {template.customized ? (
                                                <Badge variant="info">
                                                    angepasst
                                                </Badge>
                                            ) : (
                                                <Badge variant="outline">
                                                    Vorgabe
                                                </Badge>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </TablePanel>
                </PageSection>
            ))}
        </AdministrationLayout>
    );
}
