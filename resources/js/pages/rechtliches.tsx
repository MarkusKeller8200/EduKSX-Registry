import { usePage } from '@inertiajs/react';
import { cn } from '@eduksx/ui';
import SchoolAddress, { type SchoolContact } from '@/components/school-address';
import { FOCUS_RING } from '@/lib/focus';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';
import type { SharedProps } from '@/types/shared';

type Props = {
    /** Schule, die diese Instanz betreibt: Kontakt und Anschrift aus den Einstellungen (#314), keine Person */
    school: SchoolContact;
    /** Lizenztext und Liste der Fremdkomponenten im Repository */
    licenseUrl: string;
    thirdPartyUrl: string;
};

const link = cn('underline underline-offset-4', FOCUS_RING);

/**
 * Rechtliches (#98, Pflichtlink der Fusszeile, GUIDELINE §4.1): Impressum, Nutzungsbedingungen und Lizenz. Entwickler
 * im Klartext «Markus Keller» (EduKSX-UI docs/KONZEPT-MARKE.md §3.3). Öffentlich, ohne Personendaten der Nutzenden.
 */
export default function Rechtliches({
    school,
    licenseUrl,
    thirdPartyUrl,
}: Props) {
    const { footer } = usePage<SharedProps>().props;

    return (
        <InfoLayout
            title="Rechtliches"
            lead="Impressum, Nutzungsbedingungen und Lizenz der EduKSX-Registry."
        >
            <InfoSection id="impressum" title="Impressum">
                <dl className="flex flex-col gap-3">
                    <div>
                        <dt className="font-medium">
                            Betrieb und Verantwortung für die Inhalte
                        </dt>
                        <dd>
                            <SchoolAddress school={school} />
                        </dd>
                    </div>
                    <div>
                        <dt className="font-medium">Entwicklung</dt>
                        <dd>
                            Markus Keller,{' '}
                            <a
                                href="https://markussx.ch/eduksx"
                                className={link}
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                markussx.ch/eduksx
                                <span className="sr-only">
                                    {' '}
                                    (öffnet in neuem Tab)
                                </span>
                            </a>
                        </dd>
                    </div>
                </dl>
            </InfoSection>

            <InfoSection id="nutzungsbedingungen" title="Nutzungsbedingungen">
                <ul className="list-disc space-y-2 pl-6">
                    <li>
                        Die Registry dient ausschliesslich dienstlichen Zwecken:
                        dem Übertritt von der Primarschule in die Sekundarschule
                        und der Schullaufbahn der Lernenden.
                    </li>
                    <li>
                        Zugänge sind persönlich. Passwort, zweiter Faktor,
                        persönliche Links und Codes dürfen nicht weitergegeben
                        werden. Vermuten Sie einen Missbrauch, melden Sie das
                        sofort der Schulverwaltung.
                    </li>
                    <li>
                        Erfassen Sie nur Angaben, die für den Übertritt bzw. die
                        Schullaufbahn nötig sind. Für die Bearbeitung von
                        Personendaten gilt das Gesetz über die Information und
                        den Datenschutz des Kantons Zürich (IDG).
                    </li>
                    <li>
                        Herunterladen, Ausdrucken oder Weitergeben von
                        Formularen ist nur im Rahmen der dienstlichen Aufgabe
                        erlaubt.
                    </li>
                    <li>
                        Die Registry befindet sich im Beta-Betrieb. Funktionen
                        und Verfügbarkeit können sich ändern; massgebend für
                        Entscheide bleiben die unterschriebenen Dokumente.
                    </li>
                    <li>Bei Missbrauch kann die Schule Zugänge sperren.</li>
                </ul>
            </InfoSection>

            <InfoSection id="datenschutz" title="Datenschutz">
                <p>
                    Verantwortlich für die Bearbeitung von Personendaten ist die
                    Schule, die diese Instanz betreibt (siehe Impressum). Fragen
                    zum Datenschutz und Gesuche um Auskunft richten Sie an diese
                    Adresse.
                </p>
                {footer.privacyHref ? (
                    <p>
                        <a href={footer.privacyHref} className={link}>
                            Angaben zum Datenschutz
                        </a>
                    </p>
                ) : null}
            </InfoSection>

            <InfoSection id="lizenz" title="Lizenz">
                <p>
                    Copyright © Markus Keller. Die EduKSX-Registry ist freie
                    Software unter der GNU Affero General Public License,
                    Version 3 oder später (AGPL-3.0-or-later). Sie dürfen sie
                    nach den Bedingungen dieser Lizenz weitergeben und
                    verändern. Sie wird ohne jede Gewährleistung bereitgestellt;
                    Einzelheiten stehen im Lizenztext.
                </p>
                <ul className="list-disc space-y-2 pl-6">
                    {footer.sourceUrl ? (
                        <li>
                            <a
                                href={footer.sourceUrl}
                                className={link}
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                Quellcode der laufenden Version {footer.version}
                                <span className="sr-only">
                                    {' '}
                                    (öffnet in neuem Tab)
                                </span>
                            </a>
                        </li>
                    ) : null}
                    <li>
                        <a
                            href={licenseUrl}
                            className={link}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            Lizenztext (AGPL-3.0-or-later)
                            <span className="sr-only">
                                {' '}
                                (öffnet in neuem Tab)
                            </span>
                        </a>
                    </li>
                    <li>
                        <a
                            href={thirdPartyUrl}
                            className={link}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            Verwendete Fremdkomponenten und ihre Lizenzen
                            <span className="sr-only">
                                {' '}
                                (öffnet in neuem Tab)
                            </span>
                        </a>
                    </li>
                </ul>
            </InfoSection>
        </InfoLayout>
    );
}
