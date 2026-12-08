import { Tile, TileGrid } from '@eduksx/ui';
import InfoLayout from '@/layouts/info-layout';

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
        </InfoLayout>
    );
}
