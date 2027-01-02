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
        | **Erziehungsberechtigte Person** | {person} |
        | **Neue Schule** | {schule} |

        ## Was die neue Schule immer erhält
        Name, Geburtsdatum, Geschlecht, Adresse und Kontakt, Notfallkontakt, Klasse, Zuteilungsentscheid, Nationalität, Erstsprache und AHV-Nummer. Diese Angaben braucht sie für den Schulbetrieb. Dafür ist keine Einwilligung nötig.

        ## Was sie nur mit Ihrem Ja erhält
        - Bemerkungen zum Kind, zu den Gesprächen und die Aktennotiz zum Zweitgespräch
        - Fördermassnahmen, Nachteilsausgleich und integrierte Sonderschulung
        - Gesundheit, Medikamente, Allergien, Ernährung und Religion
        - bisherige Schulen, Eintrittsdaten, Lehrplan, Umgangssprache, Herkunftsland, Heimatort, Zuzugsdatum und Titel

        Die neue Schule braucht diese Angaben, um Ihr Kind von Anfang an passend zu fördern und zu betreuen. Es sehen sie nur die Personen, die das Kind unterrichten, betreuen oder seine Akte führen.

        Sind Sie mit der Zuteilung nicht einverstanden, kann die Klassenlehrperson der neuen Schule für das Zweitgespräch eine Nachricht schreiben. Diese liest die neue Schule auch ohne Ihr Ja, weil sie nur der Zuteilung dient. Sie wird danach gelöscht, bei einem Nein sofort.

        Dieses Blatt ist für alle Kinder gleich. Es sagt nicht, ob zu Ihrem Kind etwas erfasst ist. Bevor Sie antworten, zeigt Ihnen die Klassenlehrperson, was sie erfasst hat. Auskunft über die Angaben der Gemeinde und die Beilage «Fördermassnahmen» erhalten Sie auf Wunsch hier: {kontakt}

        ## Ihre Antwort (bitte eines ankreuzen)
        ☐ **Ja**, die neue Schule darf die weiteren Angaben erhalten.

        ☐ **Nein**, die neue Schule erhält die weiteren Angaben nicht.

        - Die Antwort ist freiwillig. Ein Nein hat keinen Einfluss auf die Zuteilung.
        - Es genügt das Ja einer Person mit elterlicher Sorge, solange keine andere Nein sagt. Ein Nein geht immer vor. Eine Unterschrift ohne Kreuz gilt als keine Antwort.
        - Bei einem Nein und ohne Antwort bis zum Abschluss der Klasse werden die weiteren Angaben gelöscht. Läuft ein Rekurs, sind sie bis zu dessen Ende für alle gesperrt und werden danach gelöscht.
        - Sie können Ihr Ja jederzeit widerrufen. Dann löscht die neue Schule die weiteren Angaben, auch Kopien und Scans: {kontakt}
        - Bitte besprechen Sie das Blatt auch mit Ihrem Kind.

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
            'logo' => DocumentLogo::current(),
            'paper' => Letterhead::current(),
        ]);
    }
}
