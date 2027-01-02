import { Head } from '@inertiajs/react';
import { Alert, Badge, buttonClasses } from '@eduksx/ui';
import { PageBand, PageSection } from '@/components/page-layout';
import { TextLink } from '@/components/text-link';
import AdministrationLayout from '@/layouts/administration-layout';
import { formatDate } from '@/types/shared';

type Step = {
    key: string;
    label: string;
    /** Aussage, welche die Bestätigung festhält; leer bei den Dokumenten */
    text: string;
    href: string;
    state: 'done' | 'started' | 'outdated' | 'open';
    missing: number;
    approval: { approved_by: string; approved_on: string } | null;
};

const STATES = {
    done: { label: 'Erledigt', variant: 'success' },
    started: { label: 'In Arbeit', variant: 'warning' },
    outdated: { label: 'Neu bestätigen', variant: 'warning' },
    open: { label: 'Offen', variant: 'warning' },
} as const;

const DOCUMENTS: Record<string, string> = {
    contract:
        'Vertrag der Schule mit der Firma, welche die Registry betreibt. Die Seite fragt alle Angaben ab und erzeugt das Dokument zum Unterschreiben.',
    check: 'Datenschutz-Folgenabschätzung für die Datenschutzbeauftragte. Die Seite fragt alle Angaben ab und erzeugt das Dokument zum Einreichen.',
};

/**
 * Administration › Vorgaben (#1070): was vor den ersten Angaben zu Lernenden und Eltern erfüllt sein muss, in der Reihenfolge der Arbeit.
 */
export default function Requirements({
    steps,
    applies,
    fulfilled,
    preparation,
}: {
    steps: Step[];
    applies: boolean;
    fulfilled: boolean;
    preparation: {
        ends_on: string;
        days: number;
        contract_signed: boolean;
        over: boolean;
    };
}) {
    const done = steps.filter((step) => step.state === 'done').length;

    return (
        <AdministrationLayout>
            <Head title="Administration – Vorgaben" />
            <PageBand
                title="Vorgaben"
                badges={
                    <Badge variant={fulfilled ? 'success' : 'warning'}>
                        {`${done} von ${steps.length} erledigt`}
                    </Badge>
                }
            >
                Was erfüllt sein muss, bevor die Registry Angaben zu Lernenden
                und Eltern annimmt.
            </PageBand>
            {fulfilled ? (
                <Alert variant="success">
                    Alle Bestätigungen liegen vor. Die Registry nimmt Angaben zu
                    Lernenden und Eltern an.
                </Alert>
            ) : !applies ? (
                <Alert variant="info">
                    Diese Installation ist für erfundene Angaben eingerichtet.
                    Die Sperre gilt hier nicht. Erfassen Sie nie echte Angaben.
                </Alert>
            ) : (
                <Alert
                    variant={preparation.over ? 'destructive' : 'warning'}
                    title={
                        preparation.contract_signed
                            ? 'Angaben zu Lernenden und Eltern sind noch gesperrt'
                            : preparation.over
                              ? 'Die Vorbereitungszeit ist abgelaufen'
                              : `Vorbereitung bis ${formatDate(preparation.ends_on)}`
                    }
                >
                    {preparation.contract_signed
                        ? 'Konten, Gemeinden und Mitarbeitende können Sie weiter erfassen.'
                        : preparation.over
                          ? 'Weitere Konten und Mitarbeitende lassen sich erst erfassen, wenn der Betriebsvertrag unterschrieben ist. Beide Dokumente bleiben offen.'
                          : `Ohne unterschriebenen Vertrag haben Sie ${preparation.days} Tage Zeit, die Registry einzurichten und die Primarschulen mit ihren Mitarbeitenden zu erfassen. Angaben zu Lernenden und Eltern bleiben gesperrt, auch in Bemerkungen und hochgeladenen Dateien.`}
                </Alert>
            )}
            {steps.map((step, index) => (
                <PageSection
                    key={step.key}
                    number={index + 1}
                    title={step.label}
                    columns={1}
                >
                    <div className="flex flex-col items-start gap-3 text-sm">
                        <Badge variant={STATES[step.state].variant}>
                            {STATES[step.state].label}
                        </Badge>
                        <p>{DOCUMENTS[step.key] ?? step.text}</p>
                        {step.key === 'contract_signed' ? (
                            <p className="text-muted-foreground">
                                Unterschreiben Sie auf Papier. Mit DeepSign geht
                                es, sobald die Schule dort einen eigenen Vertrag
                                hat und das unter{' '}
                                <TextLink href="/admin/einstellungen/bestaetigungen#signature_upload">
                                    Bestätigungen
                                </TextLink>{' '}
                                festgehalten ist: PDF laden und mit dem Konto
                                der Schule hochladen.
                            </p>
                        ) : null}
                        {step.missing > 0 && step.state !== 'open' ? (
                            <p className="text-muted-foreground">
                                {step.missing === 1
                                    ? 'Eine Angabe fehlt noch.'
                                    : `${step.missing} Angaben fehlen noch.`}
                            </p>
                        ) : null}
                        {step.state === 'outdated' ? (
                            <p className="text-muted-foreground">
                                {step.key === 'contract_signed'
                                    ? 'Der Vertrag ist zu Ende, oder Parteien oder Unterauftragnehmer haben sich geändert.'
                                    : 'In der Vorabkontrolle oder bei den eingeschalteten Funktionen hat sich etwas geändert.'}
                            </p>
                        ) : null}
                        {step.approval !== null ? (
                            <p className="text-muted-foreground">
                                {`${step.approval.approved_by}, ${formatDate(step.approval.approved_on)}`}
                            </p>
                        ) : null}
                        <a
                            href={step.href}
                            className={buttonClasses({
                                variant: 'outline',
                                className: 'min-w-52',
                            })}
                        >
                            {step.key in DOCUMENTS
                                ? 'Öffnen'
                                : step.state === 'done'
                                  ? 'Ansehen'
                                  : 'Bestätigung festhalten'}
                            <span className="sr-only">: {step.label}</span>
                        </a>
                    </div>
                </PageSection>
            ))}
        </AdministrationLayout>
    );
}
