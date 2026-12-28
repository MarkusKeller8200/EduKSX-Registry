import type { ReactNode } from 'react';
import { cn } from '@eduksx/ui';
import LegalBasis from '@/components/legal-basis';
import { ParentDatesList } from '@/components/parent-dates-list';
import SchoolAddress, { type SchoolContact } from '@/components/school-address';
import TransitionFlow from '@/components/transition-flow';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';
import { FOCUS_RING } from '@/lib/focus';
import type { ParentDate } from '@/types/planning-round';

const bullets = 'list-disc space-y-1 pl-6';

const link = cn('underline underline-offset-2', FOCUS_RING);

/** Schritte des Übertritts aus Sicht der Eltern; Text von Markus (Chat 08.12.2026), möglichst wörtlich übernommen. */
const STEPS: { title: string; period: string; body: ReactNode }[] = [
    {
        title: 'Information der Eltern',
        period: 'August bis Januar',
        body: (
            <>
                <p>Die Schule informiert Sie über die Sekundarschule.</p>
                <p>Sie erfahren:</p>
                <ul className={bullets}>
                    <li>Wie die Sekundarschule aufgebaut ist.</li>
                    <li>Welche Abteilungen es gibt.</li>
                    <li>Wie Ihr Kind einer Abteilung zugeteilt wird.</li>
                    <li>
                        Welche Möglichkeiten Ihr Kind nach der Sekundarschule
                        hat.
                    </li>
                    <li>Wie der Übertritt abläuft.</li>
                </ul>
                <p>
                    Sie können Fragen stellen und sich über die nächsten
                    Schritte informieren.
                </p>
            </>
        ),
    },
    {
        title: 'Standortgespräch',
        period: 'Mitte Februar',
        body: (
            <>
                <p>
                    Die Klassenlehrperson bespricht mit Ihnen die Entwicklung
                    Ihres Kindes.
                </p>
                <p>
                    Gemeinsam sprechen Sie über die Stärken Ihres Kindes und
                    darüber, wo es noch Unterstützung benötigt.
                </p>
                <p>
                    Sie besprechen auch, welche Abteilung der Sekundarschule für
                    Ihr Kind geeignet sein könnte.
                </p>
            </>
        ),
    },
    {
        title: 'Erstes Übertrittsgespräch',
        period: 'Bis Ende März',
        body: (
            <>
                <p>
                    Die Klassenlehrperson gibt Ihnen eine schriftliche
                    Übertrittsempfehlung für Ihr Kind. Sie ist noch kein
                    Entscheid.
                </p>
                <p>
                    Sie besprechen diese Übertrittsempfehlung gemeinsam mit der
                    Lehrperson und Ihrem Kind.
                </p>
                <p>
                    Wenn alle Beteiligten einverstanden sind, wird die Zuteilung
                    im Zuteilungsentscheid 1 festgehalten. Sie erhalten eine
                    schriftliche Mitteilung.
                </p>
                <p>
                    Wenn Sie nicht einverstanden sind, findet ein weiteres
                    Gespräch statt.
                </p>
            </>
        ),
    },
    {
        title: 'Zweites Übertrittsgespräch',
        period: 'Nur bei Uneinigkeit, Termin nach Vereinbarung',
        body: (
            <>
                <p>
                    Wenn beim ersten Gespräch keine gemeinsame Lösung gefunden
                    wurde, findet ein zweites Gespräch statt.
                </p>
                <p>
                    An diesem Gespräch nehmen zusätzlich die Schulleitung der
                    Primarschule und eine Lehrperson der Sekundarschule teil.
                    Die Klassenlehrperson lädt Sie ein und leitet das Gespräch.
                    Die Lehrperson der Sekundarschule erzählt aus dem Alltag der
                    Sekundarschule und zeigt die Wege auf, die allen Abteilungen
                    offenstehen.
                </p>
                <p>
                    Zur Sprache kommen die Gesamtbeurteilung Ihres Kindes und
                    die Zeugnisnoten, keine Durchschnitte der Klasse oder von
                    Prüfungen.
                </p>
                <p>
                    Das Ziel ist es, gemeinsam eine passende Lösung für Ihr Kind
                    zu finden.
                </p>
                <p>
                    Wenn Sie sich einigen, wird die Zuteilung im
                    Zuteilungsentscheid 2 schriftlich festgehalten. Alle
                    Beteiligten unterschreiben. Können Sie nicht sofort
                    unterschreiben, ist das auch später auf Papier möglich.
                </p>
                <p>
                    Wenn weiterhin keine Einigung möglich ist, werden die
                    Unterlagen bis Ende April an die zuständige Schulpflege der
                    Sekundarschule weitergeleitet.
                </p>
            </>
        ),
    },
    {
        title: 'Entscheid der Schulpflege',
        period: 'Mai oder Juni – nur bei Uneinigkeit',
        body: (
            <>
                <p>
                    Wenn auch beim zweiten Gespräch keine gemeinsame Lösung
                    gefunden wurde, entscheidet die Schulpflege.
                </p>
                <p>
                    Bevor die Schulpflege entscheidet, dürfen Sie Ihre Meinung
                    und Ihre Gründe mitteilen.
                </p>
                <p>Sie erhalten den Entscheid schriftlich.</p>
                <p>
                    Wenn Sie mit dem Entscheid nicht einverstanden sind, können
                    Sie einen Rekurs einreichen. Das bedeutet, dass Sie den
                    Entscheid von einer anderen zuständigen Stelle überprüfen
                    lassen können.
                </p>
            </>
        ),
    },
    {
        title: 'Vorbereitung auf die Sekundarschule',
        period: 'Mai bis Juli',
        body: (
            <>
                <p>
                    Die Sekundarschule bereitet den Eintritt Ihres Kindes vor.
                </p>
                <p>Dazu gehören zum Beispiel:</p>
                <ul className={bullets}>
                    <li>Die Einteilung in ein Schulhaus.</li>
                    <li>Die Einteilung in eine Klasse.</li>
                    <li>Die Vorbereitung des Stundenplans.</li>
                    <li>Die Vorbereitung der Schulmaterialien.</li>
                    <li>Informationen zum ersten Schultag.</li>
                    <li>Möglichkeiten zum Kennenlernen der neuen Schule.</li>
                </ul>
                <p>
                    Die Sekundarschule informiert Sie über die weiteren
                    Schritte.
                </p>
            </>
        ),
    },
    {
        title: 'Eintritt in die Sekundarschule',
        period: 'August',
        body: (
            <>
                <p>
                    Nach den Sommerferien beginnt Ihr Kind mit der 1.
                    Sekundarklasse.
                </p>
                <p>
                    Ihr Kind lernt seine neuen Lehrpersonen, seine Klasse und
                    das Schulhaus kennen.
                </p>
                <p>Wir begleiten Ihr Kind beim Start in die neue Schule.</p>
            </>
        ),
    },
];

type SignatureSection = {
    title: string;
    paragraphs: string[];
    items: string[];
};

/** Texte aus App\Transition\Parents\Info\SignatureInfo (#330), dieselben wie im PDF */
type SignatureInfo = {
    title: string;
    lead: string;
    sections: SignatureSection[];
    contact: string;
};

/**
 * Info-Seite für Eltern (#152): öffentlich, ohne Personendaten, ohne Orts- und Schulnamen im Code. Text von Markus, dazu
 * Ablaufdiagramm und rechtliche Grundlagen; Kontakt der Schule aus den Einstellungen (#314).
 */
export default function InfoEltern({
    school,
    signature,
    signaturePdf,
    dates,
}: {
    school: SchoolContact;
    signature: SignatureInfo;
    signaturePdf: string;
    /** je Einschulung mit freigegebenen Terminen (#724) */
    dates: { school_year: string; dates: ParentDate[] }[];
}) {
    return (
        <InfoLayout
            title="Von der Primarschule in die Sekundarschule"
            lead="Ein neuer Lebensabschnitt beginnt"
        >
            <InfoSection id="einleitung" title="Informationen für Eltern">
                <p>
                    Nach der 6. Primarklasse wechseln die Kinder in die
                    Sekundarschule. Dieser Wechsel wird auch Übertritt genannt.
                </p>
                <p>
                    Der Übertritt ist ein wichtiger Schritt im Leben Ihres
                    Kindes. Die Primarschule und die Sekundarschule begleiten
                    Sie und Ihr Kind auf diesem Weg.
                </p>
                <p>
                    Auf dieser Seite erfahren Sie, wie der Übertritt abläuft,
                    welche Entscheidungen getroffen werden und was Sie als
                    Eltern wissen müssen.
                </p>
            </InfoSection>

            <InfoSection
                id="aufbau"
                title="Wie ist die Sekundarschule aufgebaut?"
            >
                <p>
                    Die Sekundarschule dauert drei Jahre. Sie bereitet Ihr Kind
                    auf eine Berufslehre oder eine weiterführende Schule vor.
                </p>
                <p>Es gibt unterschiedliche Abteilungen:</p>
                <ul className={bullets}>
                    <li>Sek A: höhere schulische Anforderungen.</li>
                    <li>Sek B: mittlere schulische Anforderungen.</li>
                    <li>Sek C: grundlegende schulische Anforderungen.</li>
                </ul>
                <p>
                    In der Sekundarschule soll Ihr Kind entsprechend seinen
                    Fähigkeiten lernen und sich weiterentwickeln können.
                </p>
                <p>
                    Jede Abteilung bietet Ihrem Kind Möglichkeiten für seine
                    berufliche und schulische Zukunft.
                </p>
            </InfoSection>

            <InfoSection
                id="entscheid"
                title="Wie wird entschieden, welche Abteilung mein Kind besucht?"
            >
                <p>
                    Die Klassenlehrperson der Primarschule beurteilt Ihr Kind.
                    Dabei berücksichtigt sie verschiedene Punkte:
                </p>
                <ul className={bullets}>
                    <li>Welche schulischen Leistungen zeigt Ihr Kind?</li>
                    <li>Wie lernt Ihr Kind?</li>
                    <li>Wie selbstständig arbeitet Ihr Kind?</li>
                    <li>Wie entwickelt sich Ihr Kind?</li>
                    <li>Wie verhält sich Ihr Kind in der Schule?</li>
                    <li>Wie geht Ihr Kind mit schwierigen Aufgaben um?</li>
                </ul>
                <p>Diese Beurteilung nennt man Gesamtbeurteilung.</p>
                <p>
                    Nicht nur die Schulnoten sind wichtig. Auch die Fähigkeiten
                    und die Entwicklung Ihres Kindes werden berücksichtigt.
                </p>
                <p>
                    Für den Übertritt in die Sekundarschule muss Ihr Kind keine
                    Aufnahmeprüfung machen.
                </p>
                <TransitionFlow />
            </InfoSection>

            <InfoSection id="ablauf" title="So läuft der Übertritt ab">
                <ol className="flex flex-col gap-6">
                    {STEPS.map((step, index) => (
                        <li
                            key={step.title}
                            className="flex flex-col gap-2 border-l-2 border-border pl-4"
                        >
                            <h3 className="font-semibold">
                                Schritt {index + 1} – {step.title}
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                {step.period}
                            </p>
                            <div className="flex flex-col gap-2">
                                {step.body}
                            </div>
                        </li>
                    ))}
                </ol>
            </InfoSection>

            {dates.length > 0 ? (
                <InfoSection id="termine" title="Termine">
                    {dates.map((round) => (
                        <div
                            key={round.school_year}
                            className="flex flex-col gap-2"
                        >
                            <h3 className="font-semibold">
                                Eintritt in die Sekundarschule im{' '}
                                {round.school_year}
                            </h3>
                            <ParentDatesList dates={round.dates} />
                        </div>
                    ))}
                    <p>
                        Den Termin für das Gespräch zu Ihrem Kind erhalten Sie
                        von der Klassenlehrperson.
                    </p>
                </InfoSection>
            ) : null}

            <InfoSection id="eltern" title="Was müssen Sie als Eltern tun?">
                <p>Sie können Ihr Kind während des Übertritts unterstützen.</p>
                <ul className={bullets}>
                    <li>Nehmen Sie an den Informationsveranstaltungen teil.</li>
                    <li>Besuchen Sie die Gespräche mit der Lehrperson.</li>
                    <li>Sprechen Sie mit Ihrem Kind über den Schulwechsel.</li>
                    <li>Hören Sie Ihrem Kind zu.</li>
                    <li>Stellen Sie Fragen, wenn etwas unklar ist.</li>
                    <li>
                        Informieren Sie die Schule über wichtige Veränderungen.
                    </li>
                    <li>
                        Lesen Sie die Mitteilungen der Primarschule und der
                        Sekundarschule.
                    </li>
                    <li>Beachten Sie die angegebenen Termine und Fristen.</li>
                </ul>
            </InfoSection>

            <InfoSection id="unterschrift" title="Unterschrift">
                <p>{signature.lead}</p>
                {signature.sections.map((section) => (
                    <div key={section.title} className="flex flex-col gap-2">
                        <h3 className="font-semibold">{section.title}</h3>
                        {section.paragraphs.map((paragraph) => (
                            <p key={paragraph}>{paragraph}</p>
                        ))}
                        {section.items.length > 0 && (
                            <ul className={bullets}>
                                {section.items.map((item) => (
                                    <li key={item}>{item}</li>
                                ))}
                            </ul>
                        )}
                    </div>
                ))}
                <p>{signature.contact}</p>
                <SchoolAddress school={school} />
                <p>
                    <a
                        href={signaturePdf}
                        className={link}
                        target="_blank"
                        rel="noopener"
                    >
                        Kurzinformation zur Unterschrift (PDF, zum Drucken)
                    </a>
                </p>
            </InfoSection>

            <InfoSection id="recht" title="Rechtliche Grundlagen">
                <LegalBasis />
            </InfoSection>

            <InfoSection id="fragen" title="Fragen">
                <p>
                    Wenden Sie sich zuerst an die Klassenlehrperson Ihres
                    Kindes. Bei Fragen zum Ablauf hilft Ihnen die Sekundarschule
                    weiter:
                </p>
                <SchoolAddress school={school} />
            </InfoSection>
        </InfoLayout>
    );
}
