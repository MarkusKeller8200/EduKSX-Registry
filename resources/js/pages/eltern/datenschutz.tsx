import { Head, Link } from '@inertiajs/react';
import { cn } from '@eduksx/ui';
import {
    ArrowLeftRight,
    ArrowRight,
    Eye,
    FileText,
    Globe,
    Laptop,
    LockKeyhole,
    Mail,
    Phone,
    Scale,
    Target,
    Users,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { useEffect } from 'react';
import type { ReactNode } from 'react';
import ExternalLink from '@/components/external-link';
import { PortalIcon, PortalNote } from '@/components/parent-portal';
import {
    TopicAccordion,
    TopicList,
    TopicView,
} from '@/components/privacy-topics';
import type { PrivacyTopic } from '@/components/privacy-topics';
import { websiteHref, type SchoolContact } from '@/components/school-address';
import { useSmallScreen, useTopicHash } from '@/hooks/use-topic-hash';
import ParentLayout from '@/layouts/parent-layout';
import { mailHref, phoneHref } from '@/lib/contact-href';
import { FOCUS_RING } from '@/lib/focus';
import { useParentText } from '@/lib/parent-language';
import { plainDate } from '@/lib/parent-portal';

const list = 'list-disc space-y-2 pl-6 marker:text-primary-mark';

/** Themen in der Reihenfolge der Seite, zugleich die Sprungmarken (`/eltern/datenschutz#rechte`) */
const TOPICS = [
    'verantwortlich',
    'zweck',
    'angaben',
    'zugriff',
    'weitergabe',
    'browser',
    'rechte',
] as const;
type TopicId = (typeof TOPICS)[number];

/** Thema, das auf dem Handy gerade offen ist: erhält nach dem Zurück wieder den Fokus. Inertia baut die Seite dabei neu auf, darum hier. */
let lastTopic: TopicId | null = null;

/** Kontakt mit Symbol, mindestens 44 Pixel hoch; ohne `href` nur der Text */
function IconLink({
    href,
    icon: Icon,
    external = false,
    children,
}: {
    href: string | null;
    icon: LucideIcon;
    external?: boolean;
    children: ReactNode;
}) {
    if (href === null) {
        return <p className="wrap-anywhere">{children}</p>;
    }

    return (
        <a
            href={href}
            {...(external
                ? { target: '_blank', rel: 'noopener noreferrer' }
                : {})}
            className={cn(
                'inline-flex min-h-11 w-fit items-center gap-2 font-medium text-primary-mark underline underline-offset-4',
                FOCUS_RING,
            )}
        >
            <Icon className="size-5 shrink-0" aria-hidden />
            <span className="min-w-0 wrap-anywhere">{children}</span>
        </a>
    );
}

/**
 * Datenschutz in Kürze (#891, #924) in den Sprachen des Elternzugangs, ohne Anmeldung und ohne Personendaten. Verbindlich
 * und vollständig ist `/datenschutz` auf Deutsch. Ändert sich dort etwas, diese Seite im selben Pull Request nachführen.
 * Die Themen klappen auf; auf dem Handy öffnet jedes als eigene Ansicht. Die Seite informiert nur: Einwilligungen stehen nie hier.
 */
export default function ParentPrivacy({
    school,
    contact,
    schoolUrl,
    notice,
}: {
    school: SchoolContact;
    /** Funktionsadresse, sonst E-Mail der Schule; leer = nicht erfasst */
    contact: string;
    /** Eigener Datenschutzhinweis der Schule, falls erfasst */
    schoolUrl: string | null;
    /** Stand der ausführlichen Fassung */
    notice: { version: string; updated: string };
}) {
    const { t, locale } = useParentText();
    const topic = useTopicHash(TOPICS);
    const small = useSmallScreen();
    const opened = small ? topic : null;
    useEffect(() => {
        if (opened === null) {
            return;
        }
        lastTopic = opened;

        // nur für die Liste, die gleich danach erscheint, nicht für einen späteren Besuch
        return () => {
            window.setTimeout(() => {
                if (lastTopic === opened) {
                    lastTopic = null;
                }
            }, 500);
        };
    }, [opened]);
    const newTab = t('(öffnet in neuem Tab)');

    const noSensitiveMail = (
        <PortalNote icon={LockKeyhole} caution>
            <p>
                {t(
                    'Senden Sie keine AHV-Nummern und keine Angaben zur Gesundheit per E-Mail.',
                )}
            </p>
        </PortalNote>
    );

    const fullVersion = (
        <Link
            href="/datenschutz"
            className={cn(
                'inline-flex min-h-11 w-fit items-center gap-2 font-semibold text-primary-mark underline underline-offset-4',
                FOCUS_RING,
            )}
        >
            {t('Ausführliche Datenschutzhinweise auf Deutsch')}
            <ArrowRight className="size-5 shrink-0" aria-hidden />
        </Link>
    );

    const topics: PrivacyTopic<TopicId>[] = [
        {
            id: 'verantwortlich',
            icon: Users,
            color: 'sky',
            title: t('Wer ist verantwortlich?'),
            content:
                school.name !== '' ? (
                    <>
                        <div>
                            <p>{t('Verantwortlich ist diese Schule:')}</p>
                            <address className="not-italic">
                                <strong className="text-lg">
                                    {school.name}
                                </strong>
                                <br />
                                {[school.office, school.street, school.locality]
                                    .filter((line) => line !== '')
                                    .join(' · ')}
                            </address>
                        </div>
                        <div className="flex flex-col gap-x-8 sm:flex-row sm:flex-wrap">
                            {school.phone !== '' ? (
                                <IconLink
                                    href={phoneHref(school.phone)}
                                    icon={Phone}
                                >
                                    {school.phone}
                                </IconLink>
                            ) : null}
                            {school.email !== '' ? (
                                <IconLink
                                    href={mailHref(school.email)}
                                    icon={Mail}
                                >
                                    {school.email}
                                </IconLink>
                            ) : null}
                            {school.website !== '' ? (
                                <IconLink
                                    href={websiteHref(school.website)}
                                    icon={Globe}
                                    external
                                >
                                    {school.website}
                                    <span className="sr-only"> {newTab}</span>
                                </IconLink>
                            ) : null}
                        </div>
                        {school.email !== '' ? noSensitiveMail : null}
                    </>
                ) : (
                    <p>
                        {t('Die Schule hat ihren Kontakt noch nicht erfasst.')}
                    </p>
                ),
        },
        {
            id: 'zweck',
            icon: Target,
            color: 'violet',
            title: t('Wozu braucht die Schule die Angaben?'),
            content: (
                <>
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
                </>
            ),
        },
        {
            id: 'angaben',
            icon: FileText,
            color: 'teal',
            title: t('Welche Angaben sind es?'),
            content: (
                <>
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
                    <p>{fullVersion}</p>
                </>
            ),
        },
        {
            id: 'zugriff',
            icon: Eye,
            color: 'sky',
            title: t('Wer sieht die Angaben?'),
            content: (
                <>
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
                </>
            ),
        },
        {
            id: 'weitergabe',
            icon: ArrowLeftRight,
            color: 'amber',
            title: t('Wer erhält Angaben von der Schule?'),
            content: (
                <>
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
                    <p>
                        {t(
                            'Weitere Angaben der bisherigen Schule erhält die Sekundarschule nur mit Ihrem Ja, zum Beispiel Bemerkungen, Fördermassnahmen und Angaben zur Gesundheit. Sie können Ihr Ja jederzeit zurücknehmen.',
                        )}
                    </p>
                </>
            ),
        },
        {
            id: 'browser',
            icon: Laptop,
            color: 'sky',
            title: t('Was passiert in Ihrem Browser?'),
            content: (
                <>
                    <p>
                        {t(
                            'Diese Seiten setzen nur Cookies, die für die Anmeldung und die Sicherheit nötig sind. Sprache und Ansicht merkt sich Ihr Gerät. Der Server hält Zeit, IP-Adresse und Browser fest, damit der Betrieb sicher ist.',
                        )}
                    </p>
                </>
            ),
        },
        {
            id: 'rechte',
            icon: Scale,
            color: 'violet',
            title: t('Ihre Rechte'),
            content: (
                <>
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
                        <div>
                            <p>{t('Schreiben Sie dafür an:')}</p>
                            <IconLink href={mailHref(contact)} icon={Mail}>
                                {contact}
                            </IconLink>
                        </div>
                    ) : (
                        <p>{t('Wenden Sie sich dafür an die Schule.')}</p>
                    )}
                    {noSensitiveMail}
                    <div className="flex flex-col gap-2 border-t border-border pt-4">
                        <h3 className="font-title text-lg font-bold">
                            {t('Unabhängige Beratung')}
                        </h3>
                        <p>
                            {t(
                                'Unabhängig berät Sie die Datenschutzbeauftragte des Kantons Zürich:',
                            )}{' '}
                            <ExternalLink
                                href="https://www.datenschutz.ch"
                                newTabHint={newTab}
                            >
                                datenschutz.ch
                            </ExternalLink>
                        </p>
                        <p className="text-muted-foreground">
                            {t(
                                'Es gilt das Gesetz über die Information und den Datenschutz (IDG) des Kantons Zürich.',
                            )}
                        </p>
                    </div>
                </>
            ),
        },
    ];
    const title = t('Datenschutz in Kürze');
    const view = small ? topics.find(({ id }) => id === topic) : undefined;

    if (view) {
        return (
            <ParentLayout>
                <Head title={`${view.title} – ${title}`} />
                <TopicView topic={view} back={title} />
            </ParentLayout>
        );
    }

    return (
        <ParentLayout
            hero={{
                title,
                subtitle: t(
                    'Wie die Schule Ihre Daten und die Ihres Kindes verwendet.',
                ),
                page: 'parent_privacy',
            }}
        >
            <Head title={title} />
            {small ? (
                <TopicList topics={topics} from={lastTopic} />
            ) : (
                <TopicAccordion topics={topics} target={topic} />
            )}
            <section
                aria-labelledby="ausfuehrlich-titel"
                className="flex items-start gap-4 rounded-xl border border-primary-mark bg-card p-4 text-card-foreground shadow-card sm:px-6"
            >
                <PortalIcon icon={FileText} color="sky" small />
                <div className="flex min-w-0 flex-1 flex-col gap-1">
                    <h2
                        id="ausfuehrlich-titel"
                        className="font-title text-lg font-bold"
                    >
                        {t('Ausführliche Fassung')}
                    </h2>
                    {fullVersion}
                    <p className="text-sm text-muted-foreground">
                        {t(
                            'Version {0}, aktualisiert am {1}',
                            notice.version,
                            plainDate(notice.updated, locale),
                        )}
                    </p>
                    {schoolUrl !== null ? (
                        <p className="pt-2">
                            <ExternalLink href={schoolUrl} newTabHint={newTab}>
                                {t('Eigener Datenschutzhinweis der Schule')}
                            </ExternalLink>
                        </p>
                    ) : null}
                </div>
            </section>
            <PortalNote>
                <p>
                    {t(
                        'Diese Seite informiert nur, Sie müssen hier nichts bestätigen. Die Einwilligung für Foto-, Film- und Tonaufnahmen ist davon getrennt. Erziehungsberechtigte finden sie nach der Anmeldung unter «{0}».',
                        t('Angaben'),
                    )}
                </p>
            </PortalNote>
        </ParentLayout>
    );
}
