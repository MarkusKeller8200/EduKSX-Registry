import { Head, Link } from '@inertiajs/react';
import { cn } from '@eduksx/ui';
import ExternalLink from '@/components/external-link';
import { PageBand, PageSection } from '@/components/page-layout';
import SchoolAddress, { type SchoolContact } from '@/components/school-address';
import ParentLayout from '@/layouts/parent-layout';
import { FOCUS_RING } from '@/lib/focus';
import { useParentText } from '@/lib/parent-language';

const link = cn('underline underline-offset-4', FOCUS_RING);
const list = 'list-disc space-y-2 pl-6';

/**
 * Datenschutz in Kürze (#891) in den Sprachen des Elternzugangs, ohne Anmeldung und ohne Personendaten. Verbindlich
 * und vollständig ist `/datenschutz` auf Deutsch. Ändert sich dort etwas, diese Seite im selben Pull Request nachführen.
 */
export default function ParentPrivacy({
    school,
    contact,
    schoolUrl,
}: {
    school: SchoolContact;
    /** Funktionsadresse, sonst E-Mail der Schule; leer = nicht erfasst */
    contact: string;
    /** Eigener Datenschutzhinweis der Schule, falls erfasst */
    schoolUrl: string | null;
}) {
    const { t } = useParentText();

    return (
        <ParentLayout>
            <Head title={t('Datenschutz in Kürze')} />
            <PageBand title={t('Datenschutz in Kürze')}>
                <p>
                    {t(
                        'Was die Schule mit den Angaben zu Ihrem Kind und zu Ihnen macht und welche Rechte Sie haben.',
                    )}
                </p>
            </PageBand>
            <PageSection
                number={1}
                title={t('Wer ist verantwortlich?')}
                columns={1}
            >
                {school.name !== '' ? (
                    <>
                        <p>{t('Verantwortlich ist diese Schule:')}</p>
                        <SchoolAddress school={school} />
                    </>
                ) : (
                    <p>
                        {t('Die Schule hat ihren Kontakt noch nicht erfasst.')}
                    </p>
                )}
            </PageSection>
            <PageSection
                number={2}
                title={t('Wozu braucht die Schule die Angaben?')}
                columns={1}
            >
                <p>
                    {t(
                        'Die Schule plant damit den Übertritt in die Sekundarschule: Zuteilung, Gespräche und Klassen. Danach kann sie die Schullaufbahn führen.',
                    )}
                </p>
                <p>
                    {t(
                        'Werbung gibt es nicht. Die Schule verkauft keine Daten. Das Programm entscheidet nie allein, immer prüft eine Person.',
                    )}
                </p>
            </PageSection>
            <PageSection
                number={3}
                title={t('Welche Angaben sind es?')}
                columns={1}
            >
                <ul className={list}>
                    <li>
                        {t(
                            'Zum Kind: zum Beispiel Name, Geburtsdatum, Geschlecht, Adresse, Staatsangehörigkeit, Sprachen und Klasse. Wenn nötig auch die AHV-Nummer, sonderpädagogische Massnahmen und besondere Angaben, zum Beispiel zu Gesundheit oder Konfession.',
                        )}
                    </li>
                    <li>
                        {t(
                            'Zu Ihnen: Name, Adresse, Telefon, E-Mail-Adresse und was Sie der Schule hier melden.',
                        )}
                    </li>
                    <li>
                        {t(
                            'Zum Übertritt: Gespräche, Formulare, Unterschriften und Entscheide.',
                        )}
                    </li>
                </ul>
                <p>
                    {t(
                        'Die Angaben kommen von der Primarschule, von der Klassenlehrperson und von den Eltern. Die Schule löscht sie nach festen Fristen. Die Fristen stehen in der ausführlichen Fassung.',
                    )}
                </p>
                <p>
                    {t(
                        'In Sicherungen können gelöschte Angaben noch kurze Zeit vorhanden sein.',
                    )}
                </p>
            </PageSection>
            <PageSection
                number={4}
                title={t('Wer sieht die Angaben?')}
                columns={1}
            >
                <ul className={list}>
                    <li>
                        {t(
                            'Die Klassenlehrperson sieht nur die Kinder ihrer Klasse, die Verwaltung der Primarschule nur die Kinder ihrer Schulgemeinde.',
                        )}
                    </li>
                    <li>
                        {t(
                            'In der Sekundarschule bestimmt die Aufgabe, wer was sieht. Die AHV-Nummer und sonderpädagogische Angaben sehen nur wenige Personen.',
                        )}
                    </li>
                    <li>
                        {t(
                            'Eltern sehen nur Angaben zum eigenen Kind. Im Elternzugang sieht die andere erziehungsberechtigte Person Ihren Namen und Ihre E-Mail-Adresse nur, wenn Sie beide an der gleichen Adresse wohnen oder wenn Sie es erlauben. Auf Formularen, die beide unterschreiben, können beide Namen stehen.',
                        )}
                    </li>
                    <li>
                        {t(
                            'Ein Protokoll hält fest, wer wichtige Angaben geöffnet oder geändert hat.',
                        )}
                    </li>
                </ul>
            </PageSection>
            <PageSection
                number={5}
                title={t('Wer erhält Angaben von der Schule?')}
                columns={1}
            >
                <p>
                    {t(
                        'Die Schule gibt Angaben nur weiter, wenn es für ihre Aufgabe nötig ist:',
                    )}
                </p>
                <ul className={list}>
                    <li>
                        {t(
                            'an die Schulverwaltung und das elektronische Dossier der Lernenden',
                        )}
                    </li>
                    <li>
                        {t(
                            'an den Dienst für digitale Unterschriften (Deepsign), wenn die Schule ihn nutzt',
                        )}
                    </li>
                    <li>
                        {t(
                            'an die Schulpflege (Schulbehörde), wenn Eltern und Schule sich nicht einigen',
                        )}
                    </li>
                    <li>{t('an die Bildungsstatistik des Kantons')}</li>
                    <li>
                        {t(
                            'an Firmen, die den Server, den E-Mail-Versand und die Verbindung zu diesen Diensten betreiben',
                        )}
                    </li>
                </ul>
            </PageSection>
            <PageSection
                number={6}
                title={t('Was passiert in Ihrem Browser?')}
                columns={1}
            >
                <p>
                    {t(
                        'Diese Seiten setzen nur Cookies, die für die Anmeldung und die Sicherheit nötig sind. Sprache und Ansicht merkt sich Ihr Gerät. Der Server hält Zeit, IP-Adresse und Browser fest, damit der Betrieb sicher ist.',
                    )}
                </p>
            </PageSection>
            <PageSection number={7} title={t('Ihre Rechte')} columns={1}>
                <p>{t('Sie können bei der Schule verlangen:')}</p>
                <ul className={list}>
                    <li>
                        {t(
                            'Auskunft, welche Daten sie über Sie oder Ihr Kind hat',
                        )}
                    </li>
                    <li>{t('dass falsche Daten berichtigt werden')}</li>
                    <li>
                        {t(
                            'dass Daten gelöscht werden, die nicht mehr nötig sind',
                        )}
                    </li>
                    <li>
                        {t('dass sie unrechtmässige Bearbeitungen beendet')}
                    </li>
                </ul>
                {contact !== '' ? (
                    <p>
                        {t('Schreiben Sie dafür an:')}{' '}
                        <a href={`mailto:${contact}`} className={link}>
                            {contact}
                        </a>
                    </p>
                ) : (
                    <p>{t('Wenden Sie sich dafür an die Schule.')}</p>
                )}
                <p>
                    {t(
                        'Senden Sie keine AHV-Nummern und keine Angaben zur Gesundheit per E-Mail.',
                    )}
                </p>
                <p>
                    {t(
                        'Unabhängig berät Sie die Datenschutzbeauftragte des Kantons Zürich:',
                    )}{' '}
                    <ExternalLink href="https://www.datenschutz.ch">
                        datenschutz.ch
                    </ExternalLink>
                </p>
                <p>
                    {t(
                        'Es gilt das Gesetz über die Information und den Datenschutz (IDG) des Kantons Zürich.',
                    )}
                </p>
            </PageSection>
            <PageSection
                number={8}
                title={t('Ausführliche Fassung')}
                columns={1}
            >
                <p>
                    <Link href="/datenschutz" className={link}>
                        {t('Ausführliche Datenschutzhinweise auf Deutsch')}
                    </Link>
                </p>
                {schoolUrl !== null ? (
                    <p>
                        <ExternalLink href={schoolUrl}>
                            {t('Eigener Datenschutzhinweis der Schule')}
                        </ExternalLink>
                    </p>
                ) : null}
            </PageSection>
        </ParentLayout>
    );
}
