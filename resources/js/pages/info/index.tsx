import { Tile, TileGrid } from '@eduksx/ui';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';

/**
 * Begriffe (#328, U72): einheitlich in Oberfläche, Info-Seiten und Mail-Vorlagen. Nicht mehr verwendet:
 * Zuteilungsantrag, Übertrittserklärung, Einteilungsformular. «Einschulung» bleibt der Name der Übertrittsrunde
 * (Entscheid 14.12.2026, #313).
 */
const TERMS: [string, string][] = [
    [
        'Übertrittsempfehlung',
        'Schriftliche Empfehlung der Klassenlehrperson für Abteilung und Anforderungsstufen aufgrund der Gesamtbeurteilung. Sie ist noch kein Entscheid.',
    ],
    [
        'Zuteilungsentscheid 1',
        'Einigung im ersten Übertrittsgespräch: Eltern und Klassenlehrperson halten die Zuteilung fest und unterschreiben.',
    ],
    [
        'Zuteilungsentscheid 2',
        'Einigung im zweiten Übertrittsgespräch (Zweitgespräch, nur bei Uneinigkeit) mit Schulleitung Primar und einer Lehrperson der Sekundarschule.',
    ],
    [
        'Übertrittsformular',
        'Das Formular je Kind mit den Angaben zum Übertritt und den Zuteilungsentscheiden.',
    ],
    [
        'Einschulung',
        'In EduKSX-Registry der Name der Übertrittsrunde eines Schuljahres, zum Beispiel «Einschulung 2027/28».',
    ],
];

/**
 * Übersicht der Info-Seiten (#152): eine Seite je Gruppe. Öffentlich; die Seite der Schulverwaltung Sekundarschule
 * verlangt die Anmeldung. Ohne Orts- und Schulnamen (#120).
 */
export default function InfoIndex() {
    return (
        <InfoLayout
            title="Informationen zum Übertritt"
            lead="Wählen Sie Ihre Gruppe: Jede Seite erklärt den Übertritt von der Primarschule in die Sekundarschule aus Ihrer Sicht."
        >
            <TileGrid label="Informationen nach Gruppe">
                <Tile title="Eltern" href="/info/eltern">
                    Ablauf, Gespräche, Fristen und rechtliche Grundlagen. Ohne
                    Anmeldung.
                </Tile>
                <Tile
                    title="Lehrpersonen Primarschule"
                    href="/info/lehrpersonen"
                >
                    Übertrittsformular, Gespräche und Unterschriften über den
                    persönlichen Link. Ohne Anmeldung.
                </Tile>
                <Tile
                    title="Schulverwaltung Primarschule"
                    href="/info/primarschulverwaltung"
                >
                    Liste der 6. Klassen an die Sekundarschule liefern. Ohne
                    Anmeldung.
                </Tile>
                <Tile
                    title="Schulverwaltung Sekundarschule"
                    href="/info/verwaltung"
                >
                    Einschulung, Formulare, Entscheide und Übertragung. Nur mit
                    Anmeldung.
                </Tile>
                <Tile title="Schritte in EduKSX-Registry" href="/info/schritte">
                    Alle Schritte mit Rollen und Unterschritten auf einen Blick.
                    Ohne Anmeldung.
                </Tile>
            </TileGrid>
            <InfoSection id="begriffe" title="Begriffe">
                <dl className="flex flex-col gap-3">
                    {TERMS.map(([term, text]) => (
                        <div key={term}>
                            <dt className="font-semibold">{term}</dt>
                            <dd>{text}</dd>
                        </div>
                    ))}
                </dl>
            </InfoSection>
        </InfoLayout>
    );
}
