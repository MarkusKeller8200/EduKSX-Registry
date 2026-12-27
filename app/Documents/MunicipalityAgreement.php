<?php

namespace App\Documents;

use App\Access\AccountAdministration;
use App\Mail\AgreementMail;
use App\Mail\Templates\MailTemplates;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Support\RegistrySettings;
use App\Transition\Access\TeacherEmailDomains;
use App\Transition\RoundStatus;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Vereinbarung mit einer Primarschulgemeinde (#585, Auflagen 257, 1620–1624): PDF aus der Vorlage mit den Funktionsangaben
 * der Gemeinde und der Sekundarschule. Es entsteht jedes Mal neu und wird nicht gespeichert; keine Daten von Kindern,
 * keine Namen von Personen.
 */
final class MunicipalityAgreement
{
    public function __construct(private readonly DocumentPdf $pdf = new DocumentPdf, private readonly DocumentDocx $docx = new DocumentDocx) {}

    /** @return array<string, string> */
    public static function values(SendingMunicipality $municipality): array
    {
        return MailTemplates::schoolValues() + [
            'gemeinde' => $municipality->name,
            'gemeinde_empfaenger' => trim((string) $municipality->postal_name) !== '' ? (string) $municipality->postal_name : $municipality->name,
            'gemeinde_strasse' => (string) $municipality->postal_street,
            'gemeinde_plz_ort' => (string) $municipality->postal_locality,
            'gemeinde_email' => (string) $municipality->contact_email,
            'gemeinde_telefon' => (string) $municipality->contact_phone,
            'dritte' => RegistrySettings::processors(),
            'schuljahr' => self::schoolYear(),
            'datum' => now('Europe/Zurich')->format('d.m.Y'),
        ];
    }

    /** Schuljahr der neusten nicht abgeschlossenen Einschulung (eine Vereinbarung je Übertritt); ohne Einschulung leer. */
    private static function schoolYear(): string
    {
        $year = TransitionRound::query()->where('status', '!=', RoundStatus::Closed->value)->max('school_year_start');

        return is_numeric($year) ? $year.'/'.substr((string) ((int) $year + 1), -2) : '';
    }

    /**
     * Was vor dem Versand fehlt: leere Angaben und offene Punkte der Vorlage.
     *
     * @return array{missing: list<string>, missing_keys: list<string>, open: list<string>} missing_keys: Platzhalter zu missing, gleiche Reihenfolge
     */
    public static function problems(SendingMunicipality $municipality): array
    {
        $text = DocumentTemplates::text(DocumentTemplateCatalog::AGREEMENT);
        $missing = DocumentTemplates::missing($text, self::values($municipality));

        return [
            'missing' => array_map(fn (string $name): string => DocumentTemplateCatalog::describe($name)[0], $missing),
            'missing_keys' => $missing,
            'open' => DocumentTemplates::openPoints($text),
        ];
    }

    /** Weshalb sich die Vereinbarung nicht versenden lässt; null = versenden möglich. */
    public static function blocked(SendingMunicipality $municipality): ?string
    {
        $email = trim((string) $municipality->contact_email);
        $problems = self::problems($municipality);

        return match (true) {
            $municipality->archived_at !== null => 'Die Schulgemeinde ist archiviert.',
            $email === '' => 'Die Funktions-E-Mail der Schulgemeinde fehlt.',
            in_array(TeacherEmailDomains::domain($email), AccountAdministration::FREEMAIL_DOMAINS, true) => 'Die Funktions-E-Mail ist eine private Adresse. Bitte eine Adresse der Schule bzw. Schulgemeinde erfassen.',
            $problems['open'] !== [] => 'Die Vorlage enthält noch offene Punkte.',
            $problems['missing'] !== [] => 'Es fehlen noch Angaben.',
            default => null,
        };
    }

    /** PDF (Versand und Herunterladen) oder Word zum Weiterbearbeiten (#579). */
    public function bytes(SendingMunicipality $municipality, string $format = 'pdf'): string
    {
        $problems = self::problems($municipality);

        return $this->render(self::values($municipality), $problems['missing'] !== [] || $problems['open'] !== [], $format);
    }

    /** Vorschau der gespeicherten Vorlage mit erfundenen Angaben beider Parteien und ohne Logo, immer als Entwurf. */
    public function example(): string
    {
        return $this->render(DocumentTemplates::exampleValues(DocumentTemplateCatalog::AGREEMENT), true, example: true);
    }

    public static function filename(SendingMunicipality $municipality, string $format = 'pdf'): string
    {
        return (DocumentTemplateCatalog::get(DocumentTemplateCatalog::AGREEMENT)['file'] ?? 'Vereinbarung').'-'.(Str::slug($municipality->name, '-', 'de') ?: 'Schulgemeinde').'.'.$format;
    }

    /** An die Funktions-E-Mail senden; der Aufrufer prüft `blocked` und protokolliert. */
    public function send(SendingMunicipality $municipality): void
    {
        Mail::to((string) $municipality->contact_email)->send(new AgreementMail($municipality->name, $this->bytes($municipality), self::filename($municipality)));
        // Zeitpunkt ohne neue lock_version: ein offenes Formular der Gemeinde bleibt speicherbar; Nachweis im Sicherheitsprotokoll
        try {
            SendingMunicipality::query()->whereKey($municipality->id)->toBase()->update(['agreement_sent_at' => now()]);
        } catch (QueryException $e) {
            // Die Mail ist draussen: nicht als Fehler melden, sonst wird sie doppelt gesendet
            report($e);
        }
    }

    /** @param  array<string, string>  $values */
    private function render(array $values, bool $draft, string $format = 'pdf', bool $example = false): string
    {
        $label = DocumentTemplateCatalog::get(DocumentTemplateCatalog::AGREEMENT)['label'] ?? '';

        $blocks = DocumentTemplates::blocks(DocumentTemplates::text(DocumentTemplateCatalog::AGREEMENT), $values);
        $meta = [
            'title' => $label.' – '.$values['gemeinde'],
            'sender' => $values['schule'],
            'footer' => $label.' '.$values['gemeinde'].', '.$values['datum'],
            'draft' => $draft,
            'parties' => [['name' => $values['schule']], ['name' => $values['gemeinde']]],
            'logo' => $example ? null : DocumentLogo::current(),
            'paper' => Letterhead::current($example ? $values : null),
        ];

        return $format === 'docx' ? $this->docx->render($blocks, $meta) : $this->pdf->render($blocks, $meta);
    }
}
