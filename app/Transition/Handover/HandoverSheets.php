<?php

namespace App\Transition\Handover;

use App\Documents\DocumentLogo;
use App\Documents\DocumentPdf;
use App\Documents\DocumentTemplates;
use App\Documents\Letterhead;
use App\Models\PlacementDecision;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\RegistrySettings;
use Illuminate\Support\Carbon;

/**
 * Zwei getrennte Blätter zur Einwilligung beim Übertritt (#1081, UT13), nie gespeichert:
 *
 * - «Einwilligung» zum Unterschreiben, je erziehungsberechtigte Person. Der Text ist für alle Kinder gleich und nennt nur die Arten der
 *   Angaben, nie ob etwas erfasst ist.
 * - «Weitere Angaben» mit dem, was die Klassenlehrperson erfasst hat, nur für die Eltern. Es geht nicht an die neue Schule.
 *
 * Ein geänderter Einwilligungstext braucht eine neue Fassung in HandoverConsent::TEXT (HandoverSheetsTest).
 */
final class HandoverSheets
{
    public const CONSENT = <<<'TEXT'
        # Einwilligung: weitere Angaben an die neue Schule

        | **Kind** | {kind} |
        | **Erziehungsberechtigt** | {person} |
        | **Neue Schule** | {schule} |
        | **Kontakt** | {kontakt} |

        ## Was die neue Schule immer erhält
        Name, Geburtsdatum, Geschlecht, Adresse und Kontakt, Notfallkontakt, Klasse, Zuteilungsentscheid, Nationalität, Erstsprache und AHV-Nummer. Dafür ist keine Einwilligung nötig. Für ein Zweitgespräch liest sie auch die Nachricht der Klassenlehrperson dazu; danach wird diese gelöscht.

        ## Was sie nur mit Ihrem Ja erhält
        - Bemerkungen zum Kind, zu den Gesprächen und die Aktennotiz zum Zweitgespräch
        - Fördermassnahmen, Nachteilsausgleich und integrierte Sonderschulung
        - Gesundheit, Medikamente, Allergien, Ernährung und Religion
        - bisherige Schulen, Eintrittsdaten, Lehrplan, Umgangssprache, Herkunftsland, Heimatort, Zuzugsdatum und Titel

        Damit kann sie Ihr Kind von Anfang an passend fördern und betreuen. Es sehen sie nur Personen, die das Kind unterrichten, betreuen oder seine Akte führen.

        Dieses Blatt ist für alle Kinder gleich und sagt nicht, ob etwas erfasst ist. Bevor Sie antworten, zeigt Ihnen die Klassenlehrperson, was sie erfasst hat. Auskunft über die Angaben der Gemeinde und die Beilage «Fördermassnahmen» gibt der Kontakt oben.

        ## Gut zu wissen
        - Die Antwort ist freiwillig und hat keinen Einfluss auf die Zuteilung. Bitte besprechen Sie sie auch mit Ihrem Kind.
        - Es genügt das Ja einer Person mit elterlicher Sorge, solange keine andere Nein sagt. Eine Unterschrift ohne Kreuz gilt als keine Antwort.
        - Bei einem Nein und ohne Antwort bis zum Abschluss der Klasse werden die weiteren Angaben gelöscht. Während eines Rekurses sind sie für alle gesperrt und werden danach gelöscht.
        - Sie können Ihr Ja jederzeit beim Kontakt oben widerrufen. Dann löscht die neue Schule die weiteren Angaben, auch Kopien und Scans.

        ## Ihre Antwort zu {kind} (bitte eines ankreuzen)
        ☐ **Ja**, die neue Schule darf die weiteren Angaben erhalten.

        ☐ **Nein**, die neue Schule erhält die weiteren Angaben nicht.

        {unterschriften}
        TEXT;

    public function __construct(private readonly DocumentPdf $pdf = new DocumentPdf) {}

    public function consent(TransitionStudent $student, TransitionGuardian $guardian): string
    {
        $person = trim($guardian->first_name.' '.$guardian->last_name);

        return $this->render('Einwilligung', self::CONSENT, [
            'kind' => $student->given_name.' '.$student->family_name.($student->className() === '' ? '' : ', Klasse '.$student->className()),
            'person' => $person,
            'schule' => RegistrySettings::school()['name'],
            'kontakt' => RegistrySettings::contact(),
        ], [['name' => $person, 'signers' => ['Unterschrift']]]);
    }

    /** Nur, was die Klassenlehrperson selbst sieht; die Beilage «Fördermassnahmen» ist ein eigenes Blatt. */
    public function content(TransitionStudent $student): string
    {
        $text = "# Weitere Angaben\n\n| **Kind** | {kind} |\n| **Stand** | {stand} |\n\n"
            ."Diese Angaben hat die Klassenlehrperson erfasst. Die neue Schule erhält sie nur, wenn Sie auf dem Blatt «Einwilligung» Ja ankreuzen. Dieses Blatt behalten Sie.\n";
        $values = ['kind' => $student->given_name.' '.$student->family_name, 'stand' => now()->format('d.m.Y')];
        foreach (self::entries($student) as $index => [$label, $value]) {
            $text .= "\n## ".$label."\n{angabe".$index."}\n";
            $values['angabe'.$index] = $value;
        }
        $text .= "\n## Fördermassnahmen\nGibt es dazu Angaben, erhalten Sie die Beilage «Fördermassnahmen» separat.\n\n"
            ."## Angaben der Gemeinde\nDie Gemeinde kann weitere Angaben gemeldet haben, zum Beispiel zu Gesundheit oder Ernährung. Die Klassenlehrperson sieht sie nicht. Auskunft gibt {kontakt}.";

        return $this->render('Weitere Angaben', $text, $values + ['kontakt' => RegistrySettings::contact()], null);
    }

    /** @return list<array{string, string}> Bezeichnung und Wert; Leeres steht als «keine Angabe» da */
    public static function entries(TransitionStudent $student): array
    {
        $decision = fn (int $stage): ?PlacementDecision => $student->placementDecisions->firstWhere('stage', $stage);
        $schooling = $student->details->schooling ?? [];
        $date = fn (string $key): string => isset($schooling[$key]) ? Carbon::parse($schooling[$key])->format('d.m.Y') : '';
        $entries = [
            ['Bemerkungen', (string) $student->form?->remarks],
            ['Bemerkung zum Gespräch', (string) $decision(1)?->conversation_remark],
            ['Bemerkung zum Zweitgespräch', (string) $decision(2)?->conversation_remark],
            ['Aktennotiz zum Zweitgespräch', (string) $decision(2)?->file_note],
            ['Externe Schule', (string) ($schooling['external_school'] ?? '')],
            ['Bisheriger Schulort', (string) ($schooling['previous_school_location'] ?? '')],
            ['Eintritt in die Schule', $date('entry_on')],
            ['Eintritt in den Kindergarten', $date('kindergarten_entry_on')],
        ];

        return array_map(fn (array $entry): array => [$entry[0], trim($entry[1]) === '' ? 'keine Angabe' : trim($entry[1])], $entries);
    }

    /**
     * @param  array<string, string>  $values
     * @param  list<array{name: string, signers: list<string>}>|null  $parties  null: ohne Unterschrift
     */
    private function render(string $title, string $text, array $values, ?array $parties): string
    {
        return $this->pdf->render(DocumentTemplates::blocks($text, $values, $parties !== null), [
            'title' => $title,
            'sender' => RegistrySettings::school()['name'],
            'footer' => $title.($parties === null ? '' : ' · Fassung '.HandoverConsent::TEXT),
            'draft' => false,
            'parties' => $parties ?? [],
            'answer' => $parties !== null,
            'logo' => DocumentLogo::current(),
            'paper' => Letterhead::current(),
        ]);
    }
}
