<?php

namespace App\Transition\Form;

use App\Models\DocumentCode as DocumentCodeModel;
use App\Models\TransitionStudent;
use App\Support\HashKey;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Dokumentcodes je Kind, Dokument und Stand (#199, Z5 aus #189, Entscheid D3, Auflagen 614–618).
 *
 * Der Stand ist der Inhalt des Dokuments: ein HMAC über die Einträge (ohne die Angaben der Schule im Kopf und in den
 * Hinweisen, ohne AHV-Nummer und unabhängig von den Rechten der druckenden Person). Gleicher Stand → derselbe Code
 * (erneut drucken ergibt dasselbe Blatt), geänderter Stand → neuer Code. Der Code ist zufällig (DocumentCode), nicht
 * aus dem Stand abgeleitet; er liegt verschlüsselt in document_codes, gesucht wird über seinen HMAC.
 */
final class DocumentCodes
{
    public const FORM = 'formular';

    public const SPECIAL_NEEDS = 'rueckseite';

    public const FIRST_DECISION = 'ze1';

    public const SECOND_DECISION = 'ze2';

    /** Personaldaten (V8, #825): nur zum Prüfen, Unterschrift nur auf Papier (#1081), ohne Ablage */
    public const PERSONAL_DATA = 'personaldaten';

    /** @var array<string, string> Dokument → Bezeichnung für die Oberfläche */
    public const LABELS = [
        self::FORM => 'Übertrittsformular',
        self::SPECIAL_NEEDS => 'Beilage «Fördermassnahmen»',
        self::FIRST_DECISION => 'Zuteilungsentscheid 1',
        self::SECOND_DECISION => 'Zuteilungsentscheid 2',
        self::PERSONAL_DATA => 'Personaldaten',
    ];

    /** Angaben der Schule (Einstellungen), kein Teil des Stands eines Kindes. */
    private const SCHOOL_KEYS = ['special_needs_note', 'placement_requests'];

    /** Einträge, die je nach Recht der druckenden Person fehlen und nicht zum Stand gehören. */
    private const VIEWER_KEYS = ['social_security_number'];

    /**
     * Code (kompakt) für Kind, Dokument und Stand; legt ihn beim ersten Druck an.
     *
     * @param  array<string, string|bool|null>  $values  Einträge des Dokuments (wie für das PDF)
     */
    public function codeFor(TransitionStudent $student, string $document, array $values): string
    {
        return $this->rowFor($student, $document, $values)->code;
    }

    /**
     * Wie codeFor, als Zeile: Sie hält auch fest, mit welcher Fassung des Formulars das Blatt gedruckt ist (#933) und welche
     * Rechtsgrundlagen darauf stehen (#832). $template und $legal gelten nur für einen neuen Code.
     *
     * @param  array<string, string|bool|null>  $values
     */
    public function rowFor(TransitionStudent $student, string $document, array $values, ?string $template = null, ?string $legal = null): DocumentCodeModel
    {
        if (! isset(self::LABELS[$document])) {
            throw new InvalidArgumentException("Dokument {$document} gibt es nicht.");
        }
        $state = self::stateHash($values, $document);
        $existing = $this->existing($student, $document, $state);
        if ($existing !== null) {
            return $existing;
        }
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $code = DocumentCode::generate();
            try {
                // eigene (Teil-)Transaktion: unter PostgreSQL bricht eine Verletzung von UNIQUE sonst eine äussere
                // Transaktion ab (Sicherungspunkt)
                return DB::transaction(fn (): DocumentCodeModel => DocumentCodeModel::query()->create([
                    'transition_student_id' => $student->id,
                    'document' => $document,
                    'state_hash' => $state,
                    'code' => $code,
                    'code_hash' => DocumentCode::hash($code),
                    'form_template_id' => $template,
                    'round_legal_basis_id' => $legal,
                ]));
            } catch (UniqueConstraintViolationException) {
                // gleichzeitig gedruckt (gleicher Stand) oder – äusserst selten – gleicher Code: neu lesen bzw. ziehen
                $existing = $this->existing($student, $document, $state);
                if ($existing !== null) {
                    return $existing;
                }
            }
        }

        throw new RuntimeException('Kein freier Dokumentcode gefunden.');
    }

    /**
     * Stand der Einträge als HMAC (ohne Angaben der Schule und ohne rechteabhängige Einträge). Schlüssel: für die
     * Rückseite der K4-Schlüssel (REGISTRY_SPECIAL_NEEDS_KEY), sonst APP_KEY, je über
     * App\Support\HashKey (#340) – sonst liessen sich die wenigen Kombinationen der K4-Häkchen mit DB und APP_KEY durchrechnen (U14: Rückseite nur mit eigenem Schlüssel).
     *
     * @param  array<string, string|bool|null>  $values
     */
    public static function stateHash(array $values, string $document): string
    {
        $relevant = array_filter(
            $values,
            fn (string $key): bool => ! str_starts_with($key, 'header_') && ! in_array($key, [...self::SCHOOL_KEYS, ...self::VIEWER_KEYS], true),
            ARRAY_FILTER_USE_KEY,
        );
        // leere Einträge zählen wie fehlende (das PDF zeigt beide gleich)
        $relevant = array_filter($relevant, fn (mixed $value): bool => $value !== null && $value !== false && $value !== '');
        ksort($relevant);

        $key = $document === 'rueckseite' ? HashKey::specialNeeds() : HashKey::get();

        return hash_hmac('sha256', 'document-state|'.$document.'|'.json_encode($relevant, JSON_THROW_ON_ERROR), $key);
    }

    /** Code-Zeile zur (tolerant vereinheitlichten) Eingabe oder null. */
    public static function find(string $input): ?DocumentCodeModel
    {
        $code = DocumentCode::normalize($input);
        if ($code === null) {
            return null;
        }

        return DocumentCodeModel::query()->where('code_hash', DocumentCode::hash($code))->first();
    }

    /** Codes eines Kindes löschen («nicht eintretend», U31; mit $document nur dieses Dokument, Z7); Anzahl. */
    public static function forget(TransitionStudent $student, ?string $document = null): int
    {
        return DocumentCodeModel::query()->where('transition_student_id', $student->id)
            ->when($document !== null, fn ($q) => $q->where('document', $document))->delete();
    }

    /**
     * Code für einen neuen Druck. Codes alter Formulare, auf denen die AHV-Nummer stehen kann, zählen nicht: Der neue Druck
     * erhält einen eigenen ohne Vermerk, das alte Blatt bleibt bis zum Wechsel des Stands gültig (#556, Auflage 2159).
     */
    private function existing(TransitionStudent $student, string $document, string $state): ?DocumentCodeModel
    {
        return DocumentCodeModel::query()->where('transition_student_id', $student->id)
            ->where('document', $document)->where('state_hash', $state)->where('may_show_social_security_number', false)->first();
    }

    /**
     * Bestehender Code für diesen Stand, ohne einen anzulegen.
     *
     * @param  array<string, string|bool|null>  $values
     */
    public function lookup(TransitionStudent $student, string $document, array $values): ?DocumentCodeModel
    {
        return $this->existing($student, $document, self::stateHash($values, $document));
    }
}
