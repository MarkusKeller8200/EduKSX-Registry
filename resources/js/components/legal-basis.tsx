import {
    Alert,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';

/**
 * Rechtliche Grundlagen des Übertritts (#152). Links auf die geltende Fassung in der Zürcher Gesetzessammlung
 * (ZH-Lex, geprüft 08.12.2026: VSG Nachtrag 126, VSV Nachtrag 134). ZH-Lex hat keine Sprungmarken je Paragraf;
 * jeder Paragraf öffnet deshalb den Erlass. Bei einem neuen Nachtrag die Adressen hier nachführen.
 */
export const VSG_URL =
    'https://www.zh.ch/de/politik-staat/gesetze-beschluesse/gesetzessammlung/zhlex-ls/erlass-412_100-2005_02_07-2006_08_21-126.html';
export const VSV_URL =
    'https://www.zh.ch/de/politik-staat/gesetze-beschluesse/gesetzessammlung/zhlex-ls/erlass-412_101-2006_06_28-2006_08_21-134.html';
/** IDG Nachtrag 125, IDV Nachtrag 108 (geprüft 08.12.2026) */
export const IDG_URL =
    'https://www.zh.ch/de/politik-staat/gesetze-beschluesse/gesetzessammlung/zhlex-ls/erlass-170_4-2007_02_12-2008_10_01-125.html';
export const IDV_URL =
    'https://www.zh.ch/de/politik-staat/gesetze-beschluesse/gesetzessammlung/zhlex-ls/erlass-170_41-2008_05_28-2008_10_01-108.html';

export const LEGAL_PARAGRAPHS: {
    paragraph: string;
    law: 'VSG' | 'VSV';
    content: string;
}[] = [
    { paragraph: '§ 7', law: 'VSG', content: 'Organisation der Sekundarstufe' },
    {
        paragraph: '§ 31',
        law: 'VSG',
        content: 'Beurteilung der Schülerinnen und Schüler',
    },
    {
        paragraph: '§ 32',
        law: 'VSG',
        content:
            'Promotion und Übertritte: Schullaufbahnentscheide und Zuständigkeiten',
    },
    {
        paragraph: '§ 6',
        law: 'VSV',
        content: 'Sekundarstufe: Abteilungen und Anforderungsstufen',
    },
    {
        paragraph: '§ 33',
        law: 'VSV',
        content: 'Schullaufbahnentscheide auf Grundlage der Gesamtbeurteilung',
    },
    {
        paragraph: '§ 34',
        law: 'VSV',
        content: 'Zeitpunkt und Verfahren, Frist Ende April',
    },
    {
        paragraph: '§ 37',
        law: 'VSV',
        content: 'Wiederholen einer Klasse, provisorische Beförderung',
    },
    {
        paragraph: '§ 39',
        law: 'VSV',
        content: 'Übertritt an die Sekundarstufe',
    },
    {
        paragraph: '§ 40',
        law: 'VSV',
        content: 'Wechsel innerhalb der Sekundarstufe',
    },
];

const LAW_NAMES = {
    VSG: 'Volksschulgesetz',
    VSV: 'Volksschulverordnung',
} as const;

/** Zusätzliche Zeilen für die Schulverwaltung (Datenschutz, lokale Grundlagen). */
const ADMIN_ROWS: { label: string; href: string | null; content: string }[] = [
    {
        label: 'IDG',
        href: IDG_URL,
        content: 'Information und Datenschutz (Gesetz)',
    },
    {
        label: 'IDV',
        href: IDV_URL,
        content: 'Information und Datenschutz (Verordnung)',
    },
    {
        label: 'Lokale Organisationsgrundlagen',
        href: null,
        content: 'Zuständigkeiten und Kompetenzen',
    },
];

export default function LegalBasis({
    withAdministration = false,
}: {
    /** Zeilen IDG, IDV und lokale Grundlagen (Seite der Schulverwaltung) */
    withAdministration?: boolean;
}) {
    return (
        <div className="flex flex-col gap-4">
            <Table scrollLabel="Rechtliche Grundlagen">
                <TableHeader>
                    <TableRow>
                        <TableHead scope="col">Rechtsgrundlage</TableHead>
                        <TableHead scope="col">Regelungsinhalt</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {LEGAL_PARAGRAPHS.map((row) => (
                        <TableRow key={`${row.paragraph}-${row.law}`}>
                            <TableCell className="whitespace-nowrap">
                                <a
                                    href={row.law === 'VSG' ? VSG_URL : VSV_URL}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="text-link underline underline-offset-2"
                                >
                                    {row.paragraph} {row.law}
                                    <span className="sr-only">
                                        {' '}
                                        ({LAW_NAMES[row.law]} des Kantons
                                        Zürich, öffnet in neuem Fenster)
                                    </span>
                                </a>
                            </TableCell>
                            <TableCell>{row.content}</TableCell>
                        </TableRow>
                    ))}
                    {withAdministration
                        ? ADMIN_ROWS.map((row) => (
                              <TableRow key={row.label}>
                                  <TableCell>
                                      {row.href !== null ? (
                                          <a
                                              href={row.href}
                                              target="_blank"
                                              rel="noopener noreferrer"
                                              className="text-link underline underline-offset-2"
                                          >
                                              {row.label}
                                              <span className="sr-only">
                                                  {' '}
                                                  (Kanton Zürich, öffnet in
                                                  neuem Fenster)
                                              </span>
                                          </a>
                                      ) : (
                                          row.label
                                      )}
                                  </TableCell>
                                  <TableCell>{row.content}</TableCell>
                              </TableRow>
                          ))
                        : null}
                </TableBody>
            </Table>
            <Alert
                variant="info"
                title="Gesetzlich besonders relevant ist der 30. April."
            >
                Bis zu diesem Zeitpunkt müssen die ordentlichen
                Schullaufbahnentscheide getroffen beziehungsweise die strittigen
                Fälle an die zuständige Schulpflege überwiesen sein (§ 34 Abs. 2
                VSV).
            </Alert>
            <p className="text-sm text-muted-foreground">
                VSG = Volksschulgesetz (LS 412.100), VSV = Volksschulverordnung
                (LS 412.101), jeweils in der geltenden Fassung der Zürcher
                Gesetzessammlung.
            </p>
        </div>
    );
}
