import { Head, Link, router } from '@inertiajs/react';
import {
    AlertDialog,
    Badge,
    Button,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
    buttonClasses,
} from '@eduksx/ui';
import { Plus } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { LetterTemplateSheet } from '@/components/letter-template-sheet';
import type { TemplateLimits } from '@/components/letter-template-sheet';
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
    /** eigene Vorlage der Schule (#640) */
    own: boolean;
    /** Brief einer Einschulung: lässt sich kopieren */
    letter: boolean;
};

/** Administration › Mail - Kommunikation › Dokumente (#585, #579): Vorlagen, aus denen Registry Word und PDF erzeugt;
 *  eigene anlegen, kopieren und löschen (#640). */
export default function DocumentTemplatesIndex({
    documents,
    max,
    create,
}: {
    documents: DocumentRow[];
    max: TemplateLimits;
    /** «Neue Vorlage» gleich öffnen (Link aus «Korrespondenzvorlagen») */
    create: boolean;
}) {
    // null = geschlossen, '' = leere Vorlage, sonst Schlüssel der kopierten
    const [source, setSource] = useState<string | null>(create ? '' : null);
    const [removing, setRemoving] = useState<DocumentRow | null>(null);

    return (
        <AdministrationLayout>
            <Head title="Administration – Dokumente" />
            <PageBand
                title="Mail - Kommunikation"
                actions={
                    <>
                        <Link
                            href="/admin/mail/dokumente/briefpapier"
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Briefpapier
                        </Link>
                        <Button onClick={() => setSource('')}>
                            <Plus className="size-4" aria-hidden />
                            Neue Vorlage
                        </Button>
                    </>
                }
            >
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
                                <TableHead>Aktionen</TableHead>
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
                                                    document.customized ||
                                                    document.own
                                                        ? 'info'
                                                        : 'secondary'
                                                }
                                            >
                                                {document.own
                                                    ? 'eigene'
                                                    : document.customized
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
                                    <TableCell>
                                        <span className="flex flex-wrap gap-2">
                                            {document.letter ? (
                                                <Button
                                                    variant="outline"
                                                    aria-label={`${document.label} kopieren`}
                                                    onClick={() =>
                                                        setSource(document.key)
                                                    }
                                                >
                                                    Kopieren …
                                                </Button>
                                            ) : null}
                                            {document.own ? (
                                                <Button
                                                    variant="outline"
                                                    aria-label={`${document.label} löschen`}
                                                    onClick={() =>
                                                        setRemoving(document)
                                                    }
                                                >
                                                    Löschen …
                                                </Button>
                                            ) : null}
                                        </span>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </TablePanel>
            </PageSection>
            {source !== null ? (
                <LetterTemplateSheet
                    max={max}
                    source={source}
                    sources={documents.filter((document) => document.letter)}
                    onClose={() => setSource(null)}
                />
            ) : null}
            <AlertDialog
                open={removing !== null}
                onOpenChange={(open) => (open ? undefined : setRemoving(null))}
                title={`Vorlage «${removing?.label ?? ''}» löschen?`}
                description="Der Text und alle früheren Fassungen werden gelöscht."
                confirmLabel="Löschen"
                tone="destructive"
                onConfirm={() => {
                    const key = removing?.key;
                    setRemoving(null);
                    router.delete(`/admin/mail/dokumente/${key}`, {
                        preserveScroll: true,
                    });
                }}
            />
        </AdministrationLayout>
    );
}
