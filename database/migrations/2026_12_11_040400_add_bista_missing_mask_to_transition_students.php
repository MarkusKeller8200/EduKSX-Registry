<?php

use App\Transition\Bista;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| BISTA-Ampel je Kind (#159 Teil B, Paket I2, Plan database-designer 09.12.2026, Schritt 4, Variante A): Bitmaske der
| fehlenden BISTA-Pflichtfelder (1 AHV, 2 Name, 4 Vorname, 8 Geschlecht, 16 Geburtsdatum, 32 Nationalität,
| 64 Erstsprache, 128 ISR; App\Transition\Bista). 0 = vollständig. Im Klartext, weil sie nur sagt, OB etwas fehlt –
| nie einen Wert; damit lassen sich Ampel, Zähler und Abschlusssperre ohne Entschlüsseln abfragen.
| Berechnet bei jedem Schreiben des Kindes und seiner Details (Modelle), hier einmal für bestehende Kinder. Geschlecht
| und ISR zählen als gefüllt, wenn die Spalte nicht leer ist (der Import speichert nur gültige Werte); die AHV-Nummer
| wird entschlüsselt, weil eine falsche Prüfziffer als fehlend gilt.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_students', function (Blueprint $t): void {
            $t->integer('bista_missing_mask')->default(Bista::ALL);
        }, ['bista_missing_mask' => ['transition_students_bista_mask_check', '"bista_missing_mask" between 0 and 255']]);

        $details = DB::table('transition_student_details')->get(['transition_student_id', 'gender', 'isr'])
            ->keyBy('transition_student_id');
        DB::table('transition_students')->orderBy('id')
            ->select(['id', 'family_name', 'given_name', 'born_on', 'social_security_number', 'nationality_code', 'first_language_code'])
            ->chunk(500, function ($students) use ($details): void {
                foreach ($students as $student) {
                    $detail = $details->get($student->id);
                    $mask = Bista::mask([
                        'social_security_number' => $this->decrypt($student->social_security_number),
                        'family_name' => (string) $student->family_name,
                        'given_name' => (string) $student->given_name,
                        'born_on' => $student->born_on !== null ? 'gesetzt' : null,
                        'nationality_code' => $student->nationality_code !== null ? 'gesetzt' : null,
                        'first_language_code' => $student->first_language_code !== null ? 'gesetzt' : null,
                        'gender' => $detail?->gender !== null ? 'gesetzt' : null,
                        'isr' => $detail?->isr !== null ? 'gesetzt' : null,
                    ]);
                    DB::table('transition_students')->where('id', $student->id)->update(['bista_missing_mask' => $mask]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('transition_students', function (Blueprint $t): void {
            $t->dropColumn('bista_missing_mask');
        });
    }

    /** AHV-Nummer (App-Schlüssel); unlesbar = fehlt. Der Wert verlässt diese Funktion nur Richtung Prüfung. */
    private function decrypt(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        try {
            return Crypt::decryptString($value);
        } catch (Throwable) {
            return null;
        }
    }
};
