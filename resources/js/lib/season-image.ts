import parentsAutumn from '@/../images/eltern-herbst.svg';
import parentsSpring from '@/../images/eltern-fruehling.svg';
import parentsSummer from '@/../images/eltern-sommer.svg';
import parentsWinter from '@/../images/eltern-winter.svg';
import autumn from '@/../images/sekundarschule-herbst.svg';
import lettersAutumn from '@/../images/briefe-herbst.svg';
import lettersSpring from '@/../images/briefe-fruehling.svg';
import lettersSummer from '@/../images/briefe-sommer.svg';
import lettersWinter from '@/../images/briefe-winter.svg';
import spring from '@/../images/sekundarschule-fruehling.svg';
import summer from '@/../images/sekundarschule-sommer.svg';
import winter from '@/../images/sekundarschule-winter.svg';

const SCHOOL = [winter, spring, summer, autumn];
const LETTERS = [lettersWinter, lettersSpring, lettersSummer, lettersAutumn];
const PARENTS = [parentsWinter, parentsSpring, parentsSummer, parentsAutumn];

/** Monate: Frühling März bis Mai, Sommer Juni bis August, Herbst September bis November, Winter Dezember bis Februar */
const seasonOf = (today: string) =>
    Math.floor((Number(today.slice(5, 7)) % 12) / 3);

/** Bild der Sekundarschule zur Jahreszeit (#619). `today` als JJJJ-MM-TT. */
export function seasonImage(today: string): string {
    return SCHOOL[seasonOf(today)];
}

/** Dieselbe Landschaft mit Briefkasten und Brief (#638). */
export function lettersImage(today: string): string {
    return LETTERS[seasonOf(today)];
}

/** Dieselbe Landschaft mit einem Elternteil und einem Kind auf dem Weg zur Schule (#635). */
export function parentsImage(today: string): string {
    return PARENTS[seasonOf(today)];
}
