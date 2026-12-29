import { useForm } from '@inertiajs/react';
import { RadioGroup } from '@eduksx/ui';
import { Camera, CircleCheck, ListChecks } from '@eduksx/ui/lucide';
import type { FormEvent } from 'react';
import { DetailCard } from '@/components/parent-detail-area';
import {
    PORTAL_BUTTON,
    PortalNote,
    PortalStatus,
} from '@/components/parent-portal';
import { SaveButton } from '@/components/save-button';
import { FOCUS_RING } from '@/lib/focus';
import { useParentText } from '@/lib/parent-language';
import { formatDate } from '@/types/shared';

export type ImageAnswers = {
    /** Angabe aus der Gemeindeliste, solange die Person nicht selbst geantwortet hat */
    recorded: string | null;
    recording: boolean | null;
    sharing: boolean | null;
    answered_on: string | null;
};

/** Titel der verlinkten Seiten, die es nur auf Deutsch gibt; geprüft am 29.12.2026 (#878) */
const SOURCES = [
    {
        label: '§§ 8, 9 und 16 IDG',
        href: 'https://www.zh.ch/de/politik-staat/gesetze-beschluesse/gesetzessammlung/zhlex-ls/erlass-170_4-2007_02_12-2008_10_01-125.html',
    },
    {
        label: 'Aufnehmen und Veröffentlichen von Fotos',
        href: 'https://www.datenschutz.ch/lexika/volksschule/einwilligung-fuer-das-aufnehmen-und-veroeffentlichen-von-fotos',
    },
    {
        label: 'Fotografieren in der Schule',
        href: 'https://www.datenschutz.ch/lexika/volksschule/fotografieren-in-der-schule',
    },
];

const choice = (answer: boolean | null) =>
    answer === null ? null : answer ? '1' : '0';

/**
 * Bildverwendung (#878, U125): zwei Fragen ohne Vorauswahl, jederzeit änderbar. Die Person sieht nur ihre eigenen Antworten.
 */
export function ParentImageConsent({
    answers,
    open,
    onToggle,
}: {
    answers: ImageAnswers;
    open: boolean;
    onToggle: () => void;
}) {
    const { t, ts } = useParentText();
    const saved = {
        recording: choice(answers.recording),
        sharing: choice(answers.sharing),
    };
    const form = useForm(saved);
    const { data, errors } = form;
    const answered = answers.recording !== null && answers.sharing !== null;
    const options = [
        { value: '1', label: t('Ja, wir sind einverstanden.') },
        { value: '0', label: t('Nein, wir sind nicht einverstanden.') },
    ];

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put('/eltern/angaben/bildverwendung', { preserveScroll: true });
    };

    return (
        <DetailCard
            title={t('Foto-, Film- und Tonaufnahmen')}
            icon={Camera}
            color="violet"
            status={
                <PortalStatus
                    as="span"
                    icon={answered ? CircleCheck : ListChecks}
                    color={answered ? 'emerald' : 'amber'}
                >
                    {answered ? t('Beantwortet') : t('Noch nicht beantwortet')}
                </PortalStatus>
            }
            open={open}
            onToggle={onToggle}
        >
            <form onSubmit={submit} className="flex flex-col gap-5" noValidate>
                <p>
                    {t(
                        'Bitte entscheiden Sie gemeinsam mit Ihrem Kind über die Erstellung und Verwendung von Aufnahmen im Schulalltag.',
                    )}
                </p>
                {answers.recorded ? (
                    <p>
                        {t(
                            'Bisher erfasst: {0}. Ihre Antworten ersetzen diese Angabe.',
                            answers.recorded,
                        )}
                    </p>
                ) : null}
                <div className="flex flex-col gap-2">
                    <h3 className="font-title text-lg font-bold">
                        {t('1. Erstellung von Aufnahmen')}
                    </h3>
                    <RadioGroup
                        legend={t(
                            'Darf Ihr Kind bei freiwilligen Foto-, Film- und Tonaufnahmen im Rahmen des Schulalltags erkennbar sein?',
                        )}
                        name="recording"
                        required
                        options={options}
                        value={data.recording}
                        onChange={(value) => form.setData('recording', value)}
                        error={ts(errors.recording)}
                    />
                </div>
                <div className="flex flex-col gap-2">
                    <h3 className="font-title text-lg font-bold">
                        {t('2. Weitergabe innerhalb der Klasse')}
                    </h3>
                    <RadioGroup
                        legend={t(
                            'Dürfen Aufnahmen, auf denen Ihr Kind erkennbar ist, den Mitgliedern der Klasse zum persönlichen Gebrauch zur Verfügung gestellt werden?',
                        )}
                        name="sharing"
                        required
                        options={options}
                        value={data.sharing}
                        onChange={(value) => form.setData('sharing', value)}
                        error={ts(errors.sharing)}
                    />
                </div>
                <p className="font-semibold">
                    {t(
                        'Eine Veröffentlichung oder Weitergabe an Dritte ist untersagt.',
                    )}
                </p>
                <PortalNote>
                    <p className="font-semibold">
                        {t('Datenschutz und rechtliche Grundlagen')}
                    </p>
                    <p>
                        {t(
                            'Die Einwilligungen sind freiwillig und können jederzeit für die Zukunft widerrufen werden. Gesetzlich zulässige Aufnahmen für schulische und pädagogische Zwecke bleiben davon unberührt.',
                        )}
                    </p>
                    <p>
                        {t(
                            'Widerrufen können Sie hier, nach dem Abschluss des Übertritts beim Sekretariat. Antworten zwei erziehungsberechtigte Personen verschieden, gilt Nein.',
                        )}
                    </p>
                    <ul className="flex flex-col">
                        {SOURCES.map(({ label, href }) => (
                            <li key={href}>
                                <a
                                    href={href}
                                    target="_blank"
                                    rel="noreferrer"
                                    className={`inline-flex min-h-11 items-center font-medium text-primary-mark underline underline-offset-4 ${FOCUS_RING}`}
                                >
                                    <span>
                                        <span lang="de">{label}</span>
                                        <span className="sr-only">
                                            {' '}
                                            {t('(öffnet ein neues Fenster)')}
                                        </span>
                                    </span>
                                </a>
                            </li>
                        ))}
                    </ul>
                </PortalNote>
                <div className="flex flex-col gap-2">
                    <SaveButton
                        size="lg"
                        className={`${PORTAL_BUTTON} self-start`}
                        changed={
                            data.recording !== saved.recording ||
                            data.sharing !== saved.sharing
                        }
                        loading={form.processing}
                    >
                        {t('Antworten speichern')}
                    </SaveButton>
                    {answers.answered_on ? (
                        <p className="text-sm text-muted-foreground">
                            {t(
                                'Ihre Antworten vom {0}',
                                formatDate(answers.answered_on),
                            )}
                        </p>
                    ) : null}
                </div>
            </form>
        </DetailCard>
    );
}
