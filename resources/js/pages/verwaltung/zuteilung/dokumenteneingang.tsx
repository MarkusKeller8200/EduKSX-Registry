import { Head } from '@inertiajs/react';
import { useStil } from '@eduksx/ui/experimental';
import { QrCode, ScanLine } from '@eduksx/ui/lucide';
import { INTAKE_STATE } from '@/components/intake-badge';
import { PageTabs, usePageTab } from '@/components/page-tabs';
import { PaperIntake } from '@/components/paper-intake';
import { PictureHero } from '@/components/picture-hero';
import { RuleDetails } from '@/components/rule-notes';
import { ScanIntake } from '@/components/scan-intake';
import { usePaperCode } from '@/hooks/use-paper-code';
import { useScanStack } from '@/hooks/use-scan-stack';
import AdminLayout from '@/layouts/admin-layout';
import type { PaperResult, Stack, StackLimits } from '@/types/document-intake';

const PRIVACY = [
    'Die Codes werden im Browser gelesen. An die Registry gehen nur die Codes und die Seiten der Blätter, die Sie verarbeiten.',
    'Abgelegte Scans sind verschlüsselt. Sie werden nach der Löschfrist automatisch gelöscht. Wird das Formular wieder geöffnet, bleibt der Scan bis zur gleichen Frist als «Ersetzt»; ein Scan der Beilage «Fördermassnahmen» wird sofort gelöscht.',
    'Kann auf einem Formular die AHV-Nummer stehen, wird nur das Papier bestätigt und kein Scan gespeichert.',
    'Löschen Sie die Scandatei auf Computer, Laufwerk und Scanner, sobald der Stapel erledigt ist.',
];

const STATES = Object.values(INTAKE_STATE).map(
    ({ label, meaning }) => `${label}: ${meaning}`,
);

/**
 * Dokumenteneingang (#707, U93): unterschriebene Blätter einzeln über den Dokumentcode oder als Stapel-Scan zuordnen. Beide
 * Register gehören zu einer Seite, damit ein geladener Stapel beim Wechsel erhalten bleibt.
 */
export default function DocumentIntake({
    result,
    stack,
    limits,
}: {
    result: PaperResult | null;
    stack: Stack;
    limits: StackLimits;
}) {
    const classic = useStil() === 'klassisch';
    const [tab, setTab] = usePageTab(['papier', 'scan']);
    const paper = usePaperCode(result);
    const scan = useScanStack(stack, limits);

    return (
        <AdminLayout>
            <Head title="Dokumenteneingang" />
            <PictureHero
                title="Dokumenteneingang"
                page="document_intake"
                back={{ href: '/verwaltung/zuteilung', label: 'Zuteilung' }}
                badges={<p>Unterschriebene Formulare zuordnen</p>}
            />
            <PageTabs
                label="Dokumenteneingang"
                value={tab}
                onChange={setTab}
                tabs={[
                    {
                        id: 'papier',
                        title: 'Papier zuordnen',
                        icon: <QrCode className="size-4" />,
                        content:
                            tab === 'papier' ? (
                                <PaperIntake
                                    paper={paper}
                                    classic={classic}
                                    onScan={() => setTab('scan')}
                                />
                            ) : null,
                    },
                    {
                        id: 'scan',
                        title: 'Scan einlesen',
                        icon: <ScanLine className="size-4" />,
                        attention:
                            scan.exceptions.length > 0 && 'Blätter zu klären',
                        content: (
                            <ScanIntake
                                stack={scan}
                                limits={limits}
                                classic={classic}
                            />
                        ),
                    },
                ]}
            />
            <RuleDetails title="Datenschutz und Löschung" rules={PRIVACY} />
            <RuleDetails title="Was die Status bedeuten" rules={STATES} />
        </AdminLayout>
    );
}
