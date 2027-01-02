<?php

namespace App\Documents;

use App\Mail\Templates\MailTemplates;
use App\Models\OperatingContract;
use App\Models\OperatingContractPerson;
use Illuminate\Support\Str;

/**
 * Betriebsvertrag (#1061, AD122): PDF und Word aus der Dokumentvorlage mit den Angaben der Schule (Einstellungen) und der Seite
 * «Betriebsvertrag». Entsteht jedes Mal neu und wird nicht gespeichert. Fehlt eine Angabe, trägt das Dokument «Entwurf».
 */
final class OperatingContractDocument
{
    /** Text je Auswahl, wer die technischen Dienstleister beauftragt */
    private const RULES = [
        OperatingContract::SCHOOL => [
            'server_regelung' => 'Sie läuft auf Servern der Schule.',
            'dienstleister_regelung' => 'Die Schule schliesst die Verträge mit den technischen Dienstleistern (Server, Sicherung, E-Mail) selbst ab. Diese sind nicht Unterauftragnehmer der Firma. Die Firma stellt der Schule die nötigen Unterlagen zusammen.',
            'kosten_regelung' => 'Die Schule bezahlt die technischen Dienstleister nach Ziffer 8 direkt.',
            'server_ende' => 'Server und Sicherungsspeicher bleiben im Konto der Schule.',
        ],
        OperatingContract::COMPANY => [
            'server_regelung' => 'Sie läuft auf Servern, welche die Firma bereitstellt.',
            'dienstleister_regelung' => 'Die Firma beauftragt die technischen Dienstleister für Server und Sicherung. Diese sind ihre Unterauftragnehmer und stehen in Anhang 2. Dienstleister, welche die Schule selbst beauftragt, sind dort getrennt aufgeführt.',
            'kosten_regelung' => 'Die Firma bezahlt ihre technischen Dienstleister; deren Kosten sind in der Pauschale enthalten.',
            'server_ende' => 'Die Firma löscht die Datenbank und den Sicherungsspeicher der Schule auf ihren Servern.',
        ],
    ];

    public function __construct(private readonly DocumentPdf $pdf = new DocumentPdf, private readonly DocumentDocx $docx = new DocumentDocx) {}

    /** Gespeicherte Angaben oder ein neuer, leerer Datensatz. */
    public static function contract(): OperatingContract
    {
        return OperatingContract::query()->first() ?? new OperatingContract;
    }

    /** @return array<string, OperatingContractPerson> nach Aufgabe */
    public static function people(): array
    {
        return OperatingContractPerson::query()->get()->keyBy('task')->all();
    }

    /**
     * Gespeicherte Angaben, sonst Vorgaben.
     *
     * @return array<string, string>
     */
    public static function details(OperatingContract $contract): array
    {
        $details = [];
        foreach (OperatingContractFields::FIELDS as $key => $field) {
            $details[$key] = (string) ($contract->details[$key] ?? ($contract->exists ? '' : $field['default'] ?? ''));
        }
        if (! $contract->exists) {
            $details['adresse_produktion'] = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
        }

        return $details;
    }

    /** @return array<string, string> */
    public static function values(): array
    {
        $contract = self::contract();
        $people = self::people();
        $contact = fn (string $task): string => implode(', ', array_filter([$people[$task]->name ?? '', $people[$task]->phone ?? '']));

        return MailTemplates::schoolValues() + self::details($contract) + self::RULES[$contract->providers] + [
            'kontakt_schule' => $contact(OperatingContractPerson::OFFICE_HEAD),
            'kontakt_schule_vertretung' => $contact(OperatingContractPerson::OFFICE_DEPUTY),
            'kontakt_firma' => $contact(OperatingContractPerson::COMPANY),
            'kontakt_firma_vertretung' => $contact(OperatingContractPerson::COMPANY_DEPUTY),
            'datum' => now('Europe/Zurich')->format('d.m.Y'),
        ];
    }

    /**
     * Was vor der Unterschrift fehlt: leere Angaben und offene Punkte der Vorlage.
     *
     * @return array{missing: list<string>, open: list<string>}
     */
    public static function problems(): array
    {
        $text = DocumentTemplates::text(DocumentTemplateCatalog::CONTRACT);
        $missing = array_map(fn (string $name): string => DocumentTemplateCatalog::describe($name)[0], DocumentTemplates::missing($text, self::values()));
        // Vorfälle werden zuerst telefonisch gemeldet (Ziffer 9): Ein Name allein genügt nicht
        foreach (self::people() as $person) {
            [$label, , $hasPhone] = OperatingContractPerson::TASKS[$person->task];
            if ($hasPhone && ($person->phone ?? '') === '') {
                $missing[] = 'Telefon: '.$label;
            }
        }

        return [
            'missing' => $missing,
            'open' => DocumentTemplates::openPoints($text),
        ];
    }

    public function bytes(string $format = 'pdf'): string
    {
        $problems = self::problems();
        $people = self::people();

        return $this->render(self::values(), array_map(fn (OperatingContractPerson $person): string => $person->name, $people), $problems['missing'] !== [] || $problems['open'] !== [], $format);
    }

    /** Vorschau der gespeicherten Vorlage mit erfundenen Angaben und ohne Logo, immer als Entwurf. */
    public function example(): string
    {
        return $this->render(DocumentTemplates::exampleValues(DocumentTemplateCatalog::CONTRACT), [], true, example: true);
    }

    /** Prüfwert über Parteien und Unterauftragnehmer: Ändern sie sich, gilt die Bestätigung der Unterschrift nicht mehr (#1070, 2676). */
    public static function partiesHash(): string
    {
        $contract = self::contract();
        $details = self::details($contract);

        return hash('sha256', (string) json_encode([$contract->providers, ...array_map(fn (string $key): string => trim($details[$key] ?? ''), ['traegerschaft', 'firma', 'beauftragte_schule', 'beauftragte_firma'])]));
    }

    public static function ended(): bool
    {
        $end = self::contract()->ends_on;

        return $end !== null && $end->toDateString() < now('Europe/Zurich')->toDateString();
    }

    public static function filename(string $format = 'pdf'): string
    {
        $school = Str::slug(self::values()['schule'], '-', 'de');

        return 'Betriebsvertrag-Registry'.($school !== '' ? '-'.$school : '').'.'.$format;
    }

    /**
     * @param  array<string, string>  $values
     * @param  array<string, string>  $names  Aufgabe => Name
     */
    private function render(array $values, array $names, bool $draft, string $format = 'pdf', bool $example = false): string
    {
        $signer = fn (string $task, string $role): string => isset($names[$task]) ? $names[$task].', '.$role.', Unterschrift' : 'Name, '.$role.', Unterschrift';
        $blocks = DocumentTemplates::blocks(DocumentTemplates::text(DocumentTemplateCatalog::CONTRACT), $values);
        $meta = [
            'title' => 'Betriebsvertrag EduKSX-Registry – '.$values['schule'],
            'sender' => $values['schule'],
            'footer' => 'Betriebsvertrag EduKSX-Registry, '.$values['datum'],
            'draft' => $draft,
            'parties' => [
                ['name' => $values['traegerschaft'] ?: 'Schule', 'signers' => [$signer(OperatingContractPerson::PRESIDENT, 'Präsidium'), $signer(OperatingContractPerson::OFFICE_HEAD, 'Leitung Schulverwaltung')]],
                ['name' => $values['firma'] ?: 'Firma', 'signers' => [$signer(OperatingContractPerson::COMPANY, 'für die Firma')]],
            ],
            'logo' => $example ? null : DocumentLogo::current(),
            'paper' => Letterhead::current($example ? $values : null),
        ];

        return $format === 'docx' ? $this->docx->render($blocks, $meta) : $this->pdf->render($blocks, $meta);
    }
}
