import { usePage } from '@inertiajs/react';
import { Alert } from '@eduksx/ui';
import { TextLink } from '@/components/text-link';
import { formatDate } from '@/types/shared';
import type { SharedProps } from '@/types/shared';

/**
 * Sperre vor echten Daten (#1070, AD123): sagt auf jeder Seite, dass Angaben zu Lernenden und Eltern noch gesperrt sind. Wurde eben etwas
 * abgelehnt, steht der Grund auch auf Seiten, die den Fehler nicht selbst zeigen.
 */
export function RealDataNotice({
    guest = false,
    parents,
}: {
    guest?: boolean;
    /** übersetzter Text für Eltern statt der Meldung an die Verwaltung */
    parents?: string;
}) {
    const { component, props } = usePage<SharedProps>();
    const refused = props.errors?.real_data;
    const state = guest ? undefined : props.realData;
    if (refused && parents) {
        return (
            <Alert variant="destructive" announce>
                {parents}
            </Alert>
        );
    }
    if (refused) {
        return (
            <Alert variant="destructive" announce>
                {refused}{' '}
                {state?.link ? (
                    <TextLink href="/admin/vorgaben">Vorgaben öffnen</TextLink>
                ) : null}
            </Alert>
        );
    }
    // Die Seite «Vorgaben» erklärt den Stand selbst
    if (!state || component === 'admin/vorgaben') {
        return null;
    }

    return (
        <Alert variant="warning" title="Nur Vorbereitung">
            <p>
                Angaben zu Lernenden und Eltern sind gesperrt, auch in
                Bemerkungen und Dateien, bis die Vorgaben erfüllt sind.{' '}
                {state.contract_signed
                    ? null
                    : state.staff_blocked
                      ? 'Weitere Konten und Mitarbeitende lassen sich erst mit unterschriebenem Betriebsvertrag erfassen.'
                      : `Gemeinden, Konten und Mitarbeitende lassen sich bis ${formatDate(state.ends_on)} erfassen.`}{' '}
                {state.link ? (
                    <TextLink href="/admin/vorgaben">Vorgaben öffnen</TextLink>
                ) : null}
            </p>
        </Alert>
    );
}
