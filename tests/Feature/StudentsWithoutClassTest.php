<?php

namespace Tests\Feature;

use App\Access\HouseSight;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Transition\Bista;
use App\Transition\MunicipalityCounts;
use App\Transition\NameKey;
use Database\Factories\TransitionStudentFactory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Datenmodell Paket I2 (#159 Teil B, Plan database-designer 09.12.2026): Kinder ohne Klasse, Gemeinde an Klasse und
 * Kind, Konsistenz über zusammengesetzte Fremdschlüssel (ohne Trigger), normalisierte Namen und BISTA-Ampel. Nur
 * erfundene Daten.
 */
final class StudentsWithoutClassTest extends TestCase
{
    use RefreshDatabase;

    /** Erfundene, gültige AHV-Nummer: Prüfziffer im Test berechnet (nie eine Nummer aus Beispielen). */
    public static function validSocialSecurityNumber(string $base = '756000000034'): string
    {
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $base[$i] * ($i % 2 === 0 ? 1 : 3);
        }
        $digits = $base.(10 - $sum % 10) % 10;

        return substr($digits, 0, 3).'.'.substr($digits, 3, 4).'.'.substr($digits, 7, 4).'.'.substr($digits, 11, 2);
    }

    public function test_klasse_und_kind_tragen_die_gemeinde(): void
    {
        $student = TransitionStudent::factory()->create();
        $class = $student->transitionClass;
        $this->assertNotNull($class);

        $this->assertSame($class->school->sending_municipality_id, $class->sending_municipality_id);
        $this->assertSame($class->sending_municipality_id, $student->sending_municipality_id);
        $this->assertSame($class->transition_round_id, $student->round->id);
        $this->assertSame($class->sending_municipality_id, $student->municipality->id);
    }

    public function test_kind_ohne_klasse_mit_einschulung_und_gemeinde(): void
    {
        $round = TransitionRound::factory()->create();
        $municipality = SendingMunicipality::factory()->create();
        $student = TransitionStudent::factory()->create([
            'transition_class_id' => null,
            'transition_round_id' => $round->id,
            'sending_municipality_id' => $municipality->id,
        ]);

        $this->assertNull($student->fresh()?->transition_class_id);
        $this->assertSame(TransitionStudent::WITHOUT_CLASS, $student->className());
        $this->assertSame('', $student->schoolName());
        $this->assertSame(1, TransitionStudent::query()->withoutClass()->count());
    }

    public function test_zaehler_je_gemeinde_ueber_die_gemeinde_am_kind(): void
    {
        $student = TransitionStudent::factory()->create();
        $class = $student->transitionClass;
        $this->assertNotNull($class);
        TransitionStudent::factory()->create([
            'transition_class_id' => null, 'transition_round_id' => $class->transition_round_id,
            'sending_municipality_id' => $class->sending_municipality_id,
        ]);

        $counts = MunicipalityCounts::forRound($class->round, HouseSight::everyone());

        $this->assertSame(1, $counts['classes'][$class->sending_municipality_id]);
        $this->assertSame(2, $counts['students'][$class->sending_municipality_id]);
        $this->assertSame(1, $counts['unassigned'][$class->sending_municipality_id]);
    }

    public function test_kind_muss_zur_gemeinde_der_klasse_passen(): void
    {
        $student = TransitionStudent::factory()->create();
        $otherMunicipality = SendingMunicipality::factory()->create();

        // direkt in der Datenbank (am Modell vorbei): Gemeinde passt nicht zur Klasse
        $this->expectException(QueryException::class);
        DB::table('transition_students')->where('id', $student->id)->update(['sending_municipality_id' => $otherMunicipality->id]);
    }

    public function test_kind_muss_zur_einschulung_der_klasse_passen(): void
    {
        $student = TransitionStudent::factory()->create();
        $otherRound = TransitionRound::factory()->create(['school_year_start' => (int) TransitionRound::query()->max('school_year_start') + 1]);

        $this->expectException(QueryException::class);
        DB::table('transition_students')->where('id', $student->id)->update(['transition_round_id' => $otherRound->id]);
    }

    public function test_gemeinde_der_klasse_muss_die_des_schulhauses_sein(): void
    {
        $class = TransitionClass::factory()->create();
        $otherMunicipality = SendingMunicipality::factory()->create();

        $this->expectException(QueryException::class);
        DB::table('transition_classes')->where('id', $class->id)->update(['sending_municipality_id' => $otherMunicipality->id]);
    }

    public function test_klasse_loeschen_setzt_kinder_auf_ohne_klasse(): void
    {
        $student = TransitionStudent::factory()->create();
        $class = $student->transitionClass;
        $this->assertNotNull($class);

        $class->delete();

        $fresh = TransitionStudent::query()->findOrFail($student->id);
        $this->assertNull($fresh->transition_class_id);
        $this->assertSame($class->sending_municipality_id, $fresh->sending_municipality_id);
    }

    public function test_klasse_mit_kindern_laesst_sich_in_der_datenbank_nicht_loeschen(): void
    {
        $student = TransitionStudent::factory()->create();

        $this->expectException(QueryException::class);
        DB::table('transition_classes')->where('id', $student->transition_class_id)->delete();
    }

    public function test_einschulung_loeschen_loescht_klassen_und_kinder(): void
    {
        $student = TransitionStudent::factory()->create();

        DB::table('transition_rounds')->where('id', $student->transition_round_id)->delete();

        $this->assertSame(0, DB::table('transition_students')->count());
        $this->assertSame(0, DB::table('transition_classes')->count());
    }

    public function test_normalisierte_namen_sind_je_gemeinde_bzw_schulhaus_eindeutig(): void
    {
        $school = SendingSchool::factory()->create(['name' => 'Schulhaus Lindenhof']);
        $this->assertSame('schulhauslindenhof', $school->name_key);
        $this->expectException(QueryException::class);
        SendingSchool::factory()->create(['sending_municipality_id' => $school->sending_municipality_id, 'name' => 'schulhaus-lindenhof']);
    }

    public function test_klassennamen_gleich_und_aehnlich(): void
    {
        $this->assertSame(NameKey::normalize('6a'), NameKey::normalize('6 A'));
        $this->assertTrue(NameKey::similarClass('Klasse 6a', '6a'));
        $this->assertTrue(NameKey::similarClass('a6', '6a'));
        $this->assertFalse(NameKey::similarClass('6a', '6b'));
        $this->assertFalse(NameKey::similarClass('6a', '6A'));
        $this->assertTrue(NameKey::similarSchool('Schulhaus Lindenhof', 'Lindenhof'));
        $this->assertTrue(NameKey::similarSchool('Lindenhoff', 'Lindenhof'));
        $this->assertFalse(NameKey::similarSchool('Lindenhof', 'Rosengarten'));
    }

    public function test_bista_maske_bei_jedem_schreiben(): void
    {
        // Fabrik: AHV fehlt, Nationalität und Erstsprache gesetzt, keine Details
        $student = TransitionStudent::factory()->create();
        $this->assertSame(['social_security_number', 'gender', 'isr'], Bista::missing($student->bista_missing_mask));

        // AHV mit falscher Prüfziffer zählt als fehlend
        $student->forceFill(['social_security_number' => TransitionStudentFactory::invalidSocialSecurityNumber()])->save();
        $this->assertSame(['social_security_number', 'gender', 'isr'], Bista::missing($student->bista_missing_mask));

        $student->forceFill(['social_security_number' => self::validSocialSecurityNumber()])->save();
        $this->assertSame(['gender', 'isr'], Bista::missing($student->bista_missing_mask));

        // ISR «nein» zählt als gefüllt (Entscheid 1)
        TransitionStudentDetail::query()->create(['transition_student_id' => $student->id, 'gender' => 'female', 'isr' => 'no']);
        $this->assertSame(0, $student->fresh()?->bista_missing_mask);

        // Spalte im Klartext ohne Werte
        $raw = (array) DB::table('transition_students')->where('id', $student->id)->first();
        $this->assertSame(0, (int) $raw['bista_missing_mask']);
        $this->assertFalse(Str::contains((string) $raw['social_security_number'], '756'));
    }

    /** Migrationen I2 auf Bestand (SQLite): Kollision «6a»/«6A» im selben Schulhaus, danach normales Speichern ohne Fehler. */
    public function test_migrationen_auf_bestand_mit_namenskollision(): void
    {
        $student = TransitionStudent::factory()->create();
        $class = $student->transitionClass;
        $this->assertNotNull($class);
        $twin = TransitionClass::factory()->create([
            'transition_round_id' => $class->transition_round_id, 'sending_school_id' => $class->sending_school_id, 'name' => 'Erfunden 9z',
        ]);
        $first = DB::table('migrations')->where('migration', '2026_12_11_040100_add_name_keys_to_schools_and_classes')->value('id');
        $this->assertNotNull($first);
        $steps = DB::table('migrations')->where('id', '>=', $first)->count();
        $this->artisan('migrate:rollback', ['--step' => $steps, '--force' => true])->assertSuccessful();
        // Altbestand: zwei Klassen, die nur in Gross-/Kleinschreibung abweichen (früher exakter Namensvergleich)
        DB::table('transition_classes')->where('id', $class->id)->update(['name' => 'Erfunden 6a']);
        DB::table('transition_classes')->where('id', $twin->id)->update(['name' => 'Erfunden 6A']);
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();

        $keys = DB::table('transition_classes')->whereIn('id', [$class->id, $twin->id])->orderBy('id')->pluck('name_key')->all();
        $this->assertCount(2, array_unique($keys));
        $this->assertCount(1, array_filter($keys, fn (?string $key): bool => str_contains((string) $key, '#')));
        $this->assertSame($class->sending_municipality_id, DB::table('transition_students')->where('id', $student->id)->value('sending_municipality_id'));
        $this->assertNotSame(0, (int) DB::table('transition_students')->where('id', $student->id)->value('bista_missing_mask'));

        // normales Speichern (z. B. Status) darf den Schlüssel der Kollision nicht neu setzen
        foreach ([$class->id, $twin->id] as $id) {
            $model = TransitionClass::query()->findOrFail($id);
            $model->forceFill(['deadline_extended_until' => now()->addWeek()->toDateString()])->save();
        }
        $this->assertSame($keys, DB::table('transition_classes')->whereIn('id', [$class->id, $twin->id])->orderBy('id')->pluck('name_key')->all());
    }
}
