import bridgeAutumn from '@/../images/bruecke-herbst.svg';
import bridgeSpring from '@/../images/bruecke-fruehling.svg';
import bridgeSummer from '@/../images/bruecke-sommer.svg';
import bridgeWinter from '@/../images/bruecke-winter.svg';
import autumn from '@/../images/sekundarschule-herbst.svg';
import spring from '@/../images/sekundarschule-fruehling.svg';
import summer from '@/../images/sekundarschule-sommer.svg';
import winter from '@/../images/sekundarschule-winter.svg';

const SCHOOL = [winter, spring, summer, autumn];
const BRIDGE = [bridgeWinter, bridgeSpring, bridgeSummer, bridgeAutumn];

/** Monate: Frühling März bis Mai, Sommer Juni bis August, Herbst September bis November, Winter Dezember bis Februar */
const seasonOf = (today: string) =>
    Math.floor((Number(today.slice(5, 7)) % 12) / 3);

/** Bild der Sekundarschule zur Jahreszeit (#619). `today` als JJJJ-MM-TT. */
export function seasonImage(today: string): string {
    return SCHOOL[seasonOf(today)];
}

/** Brücke zwischen Primar- und Sekundarschulhaus mit zwei Kindern auf dem Weg (#644), Bild für den Übertritt. */
export function bridgeImage(today: string): string {
    return BRIDGE[seasonOf(today)];
}
