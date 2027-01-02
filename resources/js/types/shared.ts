import type { ShownPicture } from '@/components/title-picture';
import type { HouseColor } from '@/lib/house-colors';
import type { TitlePageKey } from '@/lib/title-pictures';
import type { AppFooterProps } from '@eduksx/ui';

/** Gemeinsame Angaben aller Seiten (App\Http\Middleware\HandleInertiaRequests). */
export type SharedProps = {
    name: string;
    auth: {
        user: { name: string };
        can: Record<string, boolean>;
        /** Seite «Anmeldung mit EduKSX-Ident» im Personenmenü (#430) */
        ident?: boolean;
    } | null;
    flash: { status: string | null };
    /** Fusszeile (#93): Angaben für `AppFooter` aus `@eduksx/ui`, ohne Personendaten. */
    footer: Omit<AppFooterProps, 'widthClassName' | 'className'>;
    /** Erscheinungsbild der Schule (#251, #785): Vorgaben und wählbare Themes (Schlüssel wie in @eduksx/ui) */
    appearance?: {
        stil: string;
        moduleSymbols: string;
        theme: string;
        themes: string[];
        density: string;
        align: string;
        alignInHeader: boolean;
        reduceMotion: boolean;
        reduceTransparency: boolean;
    };
    /** Ausgetauschte Titelbilder (#932): nur Seiten, die von der Vorgabe abweichen */
    titlePictures?: Partial<Record<TitlePageKey, ShownPicture>>;
    /** Seitenleiste (#165): Name der Schule aus den Einstellungen, kurzer Commit, Bezeichnung der Rolle. */
    shell: {
        organization: string;
        build: string | null;
        roleLabel: string;
    } | null;
    /** Änderung am E-Mail-Versand (#322): nur für die zweite Stelle, sonst null */
    mailNotice?: string | null;
    /** Versandkonto bei Microsoft abgemeldet (#1071): nur für die Administration */
    mailSignIn?: { title: string; text: string; url: string } | null;
    /** Schulleitung ohne Schulhaus (#439); fehlt ohne Anmeldung */
    withoutHouse?: boolean;
    /** Sperre vor echten Daten (#1070); fehlt, sobald die Vorgaben erfüllt sind */
    realData?: {
        ends_on: string;
        contract_signed: boolean;
        staff_blocked: boolean;
        /** darf die Seite «Vorgaben» öffnen */
        link: boolean;
    } | null;
    /** Anzahl im Menü je Eintrag (#658); fehlt ohne das Recht der Seite */
    navCounts?: Record<string, number>;
    /** Testmodus (KONZEPT-ADMIN AD23, nur dev); null ausser für festgelegte Tester:innen. */
    testMode?: {
        tester: string;
        persona: {
            id: string;
            name: string;
            role: string;
            /** Schulhaus bzw. Schulgemeinde der Testperson */
            scope: string | null;
        } | null;
        /** nach Umfang der Einsicht geordnet (#804) */
        personas: {
            id: string;
            name: string;
            role: string;
            active: boolean;
            label: string;
            more: boolean;
            needs: 'house' | 'municipality' | null;
        }[];
        houses: { id: string; label: string }[];
        municipalities: { id: string; label: string }[];
        classes: { id: string; label: string }[];
        transition: boolean;
        /** Elternzugang eingeschaltet: Sicht der Eltern wählbar */
        parents: boolean;
        /** Sicht der Eltern offen */
        parent: boolean;
        /** Demo-Modus (#162): Banner heisst «Demo», ohne «Zurück zu mir» */
        demo?: boolean;
    } | null;
    /** Ruhende Bereiche (#344, App\Support\Features): Stand der Schalter, nur angemeldet */
    features?: Record<string, boolean> | null;
    /** Schulhäuser der Sek mit Farbe (#709): nur mit dem Recht der Verwaltung Sek, sonst fehlt die Angabe */
    secondaryHouses?: {
        id: string;
        name: string;
        color: HouseColor;
        active: boolean;
    }[];
    /** Klassenlehrperson nach dem Code (#673): eigener Name und eigenes Schulhaus für die Seitenleiste */
    teacher?: {
        name: string;
        school: string;
        /** Konto über EduKSX-Ident statt Link (#510) */
        account: boolean;
        /** Klassen dieses Kontos; leer mit einem Link */
        classes: { id: string; name: string; current: boolean }[];
    } | null;
    /** Elternzugang eingeschaltet (#224): nur im Zugang der KLP, sonst fehlt die Angabe (Menüpunkte «Terminfenster», «Elterninfo») */
    parentAccess?: boolean;
    /** Benutzerverwaltung: Register «Eltern» vorhanden (#1051) */
    parentRegister?: boolean;
    /** Einteilungsgesuche im Elternzugang erlaubt (#746): im Elternzugang und für «Ansicht der Eltern» (#913), sonst fehlt die Angabe */
    parentWishes?: boolean;
    /** «Ansicht der Eltern» in der Verwaltung (#913): Elternseite mit erfundener Familie */
    parentPreview?: boolean;
    /** Elternzugang ohne Brief: Eingaben gelten erst nach der Bestätigung durch die Schule (#1046) */
    parentLimited?: boolean;
    /** was davon noch auf die Bestätigung wartet, ohne Inhalt */
    parentPending?: { label: string; received_on: string }[];
    /** nur informationsberechtigt: Übersicht und Angaben, nur lesen (#877) */
    parentReadOnly?: boolean;
    /** freigegebene Sprachen des Elternzugangs (#842), nur auf dessen Seiten */
    parentLanguages?: string[];
    /** Eigene Übersetzungen der Schule je Sprache (#968): deutscher Text → eigene Fassung */
    parentTranslations?: Record<string, Record<string, string>>;
    /** Demo-Modus (#162): nur auf der Demo-Instanz */
    demo?: {
        entered: boolean;
        mails: number;
        /** aktueller Bestätigungscode (statt Authenticator-App) */
        code: string | null;
        /** Formular «Ich habe Interesse» offen (#240, nur mit Empfänger in der Server-Umgebung) */
        interest: boolean;
        /** Geführter Rundgang (#271): aktueller Schritt, sonst null */
        tour?: DemoTour | null;
    } | null;
};

/** Geführter Rundgang in der Demo (#271, AD27) */
export type DemoTour = {
    index: number;
    total: number;
    collapsed: boolean;
    step: {
        id: string;
        title: string;
        role: string;
        text: string;
        try: string[];
        examples: { label: string; href: string | null }[];
        /** in der Rolle des Schritts; sonst Hinweis «Seite öffnen» */
        inRole: boolean;
    };
    titles: string[];
};

/** Datum TT.MM.JJJJ aus JJJJ-MM-TT (de-CH, ohne Zeitzonenverschiebung). */
export function formatDate(value: string | null | undefined): string {
    if (!value) {
        return '–';
    }
    const [year, month, day] = value.slice(0, 10).split('-');

    return `${day}.${month}.${year}`;
}
