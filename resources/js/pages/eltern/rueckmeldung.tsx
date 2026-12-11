import { Head, useForm } from '@inertiajs/react';
import { Badge, Button, RadioGroup } from '@eduksx/ui';
import { PageBand, PageSection, SectionNote } from '@/components/page-layout';
import ParentLayout from '@/layouts/parent-layout';
import type { ParentSessionTime } from '@/layouts/parent-layout';

type Answer = 'agreed' | 'discuss';

type Props = {
    response: Answer | null;
    editable: boolean;
    session: ParentSessionTime;
};

const LABELS: Record<Answer, string> = {
    agreed: 'Ich bin mit der besprochenen Zuteilung einverstanden.',
    discuss: 'Ich möchte die Zuteilung im Gespräch noch besprechen.',
};

/**
 * Vorinformation im Elternzugang (#228, Paket E5, Auflage 743): Rückmeldung vor dem Gespräch, ohne Rechtswirkung und ohne
 * Abteilung (O12). Nur die eigene Antwort; änderbar bis zum Gespräch, danach nur lesen.
 */
export default function ParentResponse({ response, editable, session }: Props) {
    const form = useForm<{ response: string }>({ response: response ?? '' });

    return (
        <ParentLayout signedIn session={session}>
            <Head title="Rückmeldung – Zugang Übertritt" />
            <PageBand
                title="Rückmeldung vor dem Gespräch"
                badges={
                    response ? (
                        <Badge variant="success">Rückmeldung gegeben</Badge>
                    ) : (
                        <Badge variant="outline">Noch keine Rückmeldung</Badge>
                    )
                }
            >
                Die Klassenlehrperson hat mit Ihrem Kind und mit Ihnen über die
                voraussichtliche Zuteilung gesprochen. Teilen Sie ihr mit, ob
                Sie einverstanden sind.
            </PageBand>
            <PageSection
                number={1}
                title="Ihre Rückmeldung"
                columns={1}
                description={
                    <SectionNote>
                        Dies ist eine Vorinformation. Massgebend ist Ihre
                        Unterschrift auf dem Zuteilungsentscheid.
                    </SectionNote>
                }
            >
                {editable ? (
                    <form
                        className="flex flex-col gap-4"
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.put('/eltern/rueckmeldung', {
                                preserveScroll: true,
                            });
                        }}
                    >
                        <RadioGroup
                            legend="Zur voraussichtlichen Zuteilung"
                            name="response"
                            required
                            value={form.data.response || null}
                            onChange={(value) =>
                                form.setData('response', value)
                            }
                            error={form.errors.response}
                            options={(Object.keys(LABELS) as Answer[]).map(
                                (value) => ({ value, label: LABELS[value] }),
                            )}
                        />
                        <p className="text-sm text-muted-foreground">
                            Sie können Ihre Rückmeldung bis zum Gespräch ändern.
                            Die andere erziehungsberechtigte Person sieht Ihre
                            Antwort nicht.
                        </p>
                        <div>
                            <Button
                                type="submit"
                                size="lg"
                                loading={form.processing}
                            >
                                {response
                                    ? 'Rückmeldung ändern'
                                    : 'Rückmeldung senden'}
                            </Button>
                        </div>
                    </form>
                ) : (
                    <>
                        {response ? (
                            <p className="text-lg font-medium">
                                {LABELS[response]}
                            </p>
                        ) : null}
                        <p>
                            Das Gespräch hat stattgefunden. Eine Rückmeldung ist
                            nicht mehr nötig und lässt sich nicht mehr ändern.
                        </p>
                    </>
                )}
            </PageSection>
        </ParentLayout>
    );
}
