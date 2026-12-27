import autumn from '@/../images/sekundarschule-herbst.svg';
import spring from '@/../images/sekundarschule-fruehling.svg';
import summer from '@/../images/sekundarschule-sommer.svg';
import winter from '@/../images/sekundarschule-winter.svg';

/**
 * Bild der Sekundarschule zur Jahreszeit (#619), nach Monaten: Frühling März bis Mai, Sommer Juni bis August, Herbst
 * September bis November, Winter Dezember bis Februar. `today` als JJJJ-MM-TT.
 */
export function seasonImage(today: string): string {
    const month = Number(today.slice(5, 7));
    const images = [winter, spring, summer, autumn];

    return images[Math.floor((month % 12) / 3)];
}
