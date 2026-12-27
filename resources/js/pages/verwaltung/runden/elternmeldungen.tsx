import { Head, usePage } from '@inertiajs/react';
import { Alert, AlertDialog, todayIso } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { useState } from 'react';
import { PageTabs, usePageTab } from '@/components/page-tabs';
import {
    DecidedMessages,
    ParentMessagesInbox,
} from '@/components/parent-messages-inbox';
import { ParentMessagesTables } from '@/components/parent-messages-tables';
import { PictureHero } from '@/components/picture-hero';
import { RoundPicker } from '@/components/round-picker';
import { RuleDetails, RuleNote } from '@/components/rule-notes';
import { useParentMessages } from '@/hooks/use-parent-messages';
import AdminLayout from '@/layouts/admin-layout';
import { siblingsOf } from '@/lib/parent-message';
import { feedbackImage } from '@/lib/season-image';
import type { DecidedMessage, ParentMessage } from '@/types/parent-reports';

const RULES_TITLE = 'Entscheid und Löschung';

/**
 * Rückmeldungen der Eltern zu den Personalien (#225, Paket E2, Entscheid F3; Posteingang #658): Meldung wählen, bisherigen
 * und gemeldeten Wert vergleichen, übernehmen oder ablehnen; danach folgt die nächste. Stil «Klassisch» mit Tabellen je Kind.
 * Recht parent_reports.write (Sekretariat, Administration). Beim Entscheid wird der gemeldete Wert gelöscht.
 */
export default function ParentReports({
    round,
    rounds,
    messages,
    decided,
    retention_days: retentionDays,
}: {
    round: { id: string; name: string };
    rounds: { id: string; school_year: string }[];
    messages: ParentMessage[];
    decided: DecidedMessage[];
    retention_days: number;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const classic = useStil() === 'klassisch';
    const [tab, setTab] = usePageTab(['offen', 'entschieden']);
    const [all, setAll] = useState<ParentMessage | null>(null);
    const inbox = useParentMessages(messages);
    const count = all ? siblingsOf(messages, all).siblings.length : 0;
    const rules = [
        'Erst mit «Übernehmen» ändern sich die Personalien.',
        `Beim Entscheid wird der gemeldete Wert gelöscht. Entschiedene Rückmeldungen verschwinden nach ${retentionDays} Tagen.`,
    ];

    return (
        <AdminLayout>
            <Head title={`Rückmeldungen der Eltern – ${round.name}`} />
            <PictureHero
                eyebrow={round.name}
                title="Rückmeldungen der Eltern"
                image={feedbackImage(todayIso())}
                back={{
                    href: `/verwaltung/einschulungen/${round.id}`,
                    label: 'Vorbereitung und Planung',
                }}
                tools={
                    <RoundPicker
                        rounds={rounds}
                        current={round.id}
                        href={(id) =>
                            `/verwaltung/einschulungen/${id}/elternmeldungen`
                        }
                    />
                }
                size="low"
            />
            {errors.report ? (
                <Alert variant="destructive" announce>
                    {errors.report}
                </Alert>
            ) : null}
            {classic ? (
                <ParentMessagesTables
                    inbox={{ ...inbox, acceptAll: setAll }}
                    decided={decided}
                    rules={rules}
                />
            ) : (
                <>
                    <PageTabs
                        label="Rückmeldungen der Eltern"
                        value={tab}
                        onChange={setTab}
                        tabs={[
                            {
                                id: 'offen',
                                title: 'Offen',
                                count: messages.length,
                                content: (
                                    <ParentMessagesInbox
                                        {...inbox}
                                        acceptAll={setAll}
                                    />
                                ),
                            },
                            {
                                id: 'entschieden',
                                title: 'Entschieden',
                                count: decided.length,
                                content: (
                                    <DecidedMessages
                                        title={round.name}
                                        messages={decided}
                                    />
                                ),
                            },
                        ]}
                    />
                    {messages.length === 0 ? (
                        <RuleNote title={RULES_TITLE} rules={rules} />
                    ) : (
                        <RuleDetails title={RULES_TITLE} rules={rules} />
                    )}
                </>
            )}
            <AlertDialog
                open={all !== null}
                onOpenChange={(open) => (open ? null : setAll(null))}
                title="Alle Meldungen übernehmen?"
                description={`Die Personalien werden mit allen ${count} Meldungen zu ${all?.student ?? ''} geändert.`}
                confirmLabel="Alle übernehmen"
                onConfirm={() => {
                    if (all) {
                        inbox.acceptAll(all);
                    }
                    setAll(null);
                }}
            />
        </AdminLayout>
    );
}
