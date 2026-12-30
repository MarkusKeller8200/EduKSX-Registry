<?php

namespace Tests\Feature;

use App\Http\Controllers\Eltern\DetailsController;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudentDetail;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormsV8;
use App\Transition\Form\FormView;
use App\Transition\Parents\ImageConsent;
use App\Transition\StudentView;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Bildverwendung im Elternzugang (#878, U125, Auflage 2235). Nur erfundene Daten. */
final class ParentImageConsentTest extends TestCase
{
    use ParentAccessFixtures, RefreshDatabase, TransitionFixtures;

    private const URL = '/eltern/angaben/bildverwendung';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->createGuardians();
        TransitionStudentDetail::query()->where('transition_student_id', $this->student->id)->delete();
        (new TransitionStudentDetail)->forceFill(['transition_student_id' => $this->student->id, 'personal' => ['image_use' => 'erlaubt']])->save();
    }

    /** @return array<string, mixed> */
    private function images(): array
    {
        return $this->assertParentProps($this->get('/eltern/angaben')->assertOk(), DetailsController::PROPS)['images'];
    }

    /** @return array{string, string, int} */
    private function outcome(): array
    {
        $summary = ImageConsent::summary($this->student->refresh()->load('guardians'));

        return [$summary['recording'], $summary['sharing'], $summary['answered']];
    }

    private function set(TransitionGuardian $guardian, ?bool $recording, ?bool $sharing): void
    {
        $guardian->forceFill(['image_recording' => $recording, 'image_sharing' => $sharing, 'image_answered_at' => $recording === null ? null : now()])->save();
    }

    public function test_ohne_vorauswahl_antworten_und_widerrufen(): void
    {
        $this->signInParent();
        $this->assertSame(['recorded' => 'erlaubt', 'recording' => null, 'sharing' => null, 'answered_on' => null], $this->images());
        $this->assertSame(['open', 'open', 0], $this->outcome());

        $this->put(self::URL, ['recording' => '1'])->assertSessionHasErrors(['sharing' => 'Bitte Ja oder Nein wählen.']);
        $this->assertSame(['open', 'open', 0], $this->outcome());

        $version = $this->mother->refresh()->lock_version;
        $this->put(self::URL, ['recording' => '1', 'sharing' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['yes', 'yes', 1], $this->outcome());
        $this->assertSame($version, $this->mother->refresh()->lock_version, 'verwehrt niemandem das Speichern der Personalien');
        $images = $this->images();
        $this->assertSame([null, true, true], [$images['recorded'], $images['recording'], $images['sharing']]);

        // Widerruf gilt sofort
        $this->put(self::URL, ['recording' => '0', 'sharing' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['no', 'no', 1], $this->outcome());

        $log = (string) DB::table('security_events')->where('action', 'guardian.image_consent')->get()->toJson();
        $this->assertSame(2, DB::table('security_events')->where('action', 'guardian.image_consent')->count());
        $this->assertStringNotContainsString('recording', $log);
    }

    public function test_nein_geht_vor_und_die_andere_antwort_bleibt_verborgen(): void
    {
        $this->set($this->father, false, false);
        $this->signInParent();
        $this->assertNull($this->images()['recording']);
        $this->assertSame('erlaubt', $this->images()['recorded'], 'verrät nicht, dass die andere Person geantwortet hat');
        $this->put(self::URL, ['recording' => '1', 'sharing' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['no', 'no', 2], $this->outcome());
        $this->assertSame('Aufnahmen: Nein; in der Klasse: Nein (2 von 2 Antworten)', ImageConsent::text($this->student));
        $this->assertTrue($this->images()['recording']);
    }

    public function test_neue_person_nein_bleibt_ja_faellt_weg(): void
    {
        $this->set($this->mother, true, false);
        $this->mother->refresh()->update(['email' => 'neu@example.org']);
        $this->assertTrue($this->mother->refresh()->image_recording);
        $this->mother->update(['last_name' => 'Anders']);
        $this->mother->refresh();
        $this->assertSame([null, false], [$this->mother->image_recording, $this->mother->image_sharing]);
        $this->assertNull($this->mother->image_answered_at);
        $this->assertSame(['no', 0], [ImageConsent::summary($this->student->refresh())['sharing'], ImageConsent::summary($this->student)['answered']]);
        $this->signInParent();
        $this->assertNull($this->images()['sharing'], 'nicht als eigene Antwort der neuen Person');
    }

    public function test_blatt_je_person_nur_mit_den_eigenen_antworten_und_ja_ohne_sorgerecht_zaehlt_nicht(): void
    {
        $this->set($this->mother, true, true);
        $this->set($this->father, false, false);
        $this->assertSame('Aufnahmen: Ja; in der Klasse: Ja', ImageConsent::own($this->mother->refresh()));
        $sheet = new \ReflectionMethod(FormsV8::class, 'forGuardian');
        $this->assertSame('Aufnahmen: Ja; in der Klasse: Ja', $sheet->invoke(null, $this->student->refresh(), ['image_use' => 'erlaubt'], 1)['image_use']);
        $this->set($this->father, null, null);
        $this->mother->forceFill(['details' => ['custody' => 'no']])->save();
        $this->assertSame(['open', 'open', 1], $this->outcome());
    }

    public function test_verwaltung_sieht_nur_das_ergebnis(): void
    {
        $this->set($this->mother, true, false);
        $view = StudentView::forUser($this->signIn('secretariat'), $this->student->refresh());
        $this->assertSame(['recording' => 'yes', 'sharing' => 'no', 'answered' => 1, 'persons' => 2, 'recorded' => null], $view['personal']['image_consent']);
        $this->assertStringNotContainsString('image_recording', (string) json_encode($view));
    }

    /** Widerruf, der beim Sekretariat eingeht (#886) */
    public function test_sekretariat_erfasst_einen_widerruf_nie_ein_ja(): void
    {
        $this->set($this->mother, true, true);
        $url = '/verwaltung/kinder/'.$this->student->id.'/eltern/'.$this->mother->position.'/bildverwendung';
        $this->signIn('reader');
        $this->put($url, ['scope' => 'all'])->assertForbidden();
        $this->signIn('editor');
        $this->put($url, ['scope' => 'ja'])->assertSessionHasErrors('scope');
        $this->put($url, ['scope' => 'sharing'])->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame(['yes', 'no', 1], $this->outcome());
        $this->put($url, ['scope' => 'all'])->assertSessionHasNoErrors();
        $this->put($url, ['scope' => 'all'])->assertSessionHasNoErrors();
        $this->assertSame(['no', 'no', 1], $this->outcome());
        $events = DB::table('security_events')->where('action', 'guardian.image_withdrawn')->pluck('details');
        $this->assertCount(2, $events, 'unverändert ergibt keinen Eintrag');
        $this->assertStringNotContainsString('sharing', $events->implode(' '));

        // Nein der früheren Person: Der Widerruf der neuen wird trotzdem festgehalten
        $this->mother->refresh()->forceFill(['image_answered_at' => null])->save();
        $this->put($url, ['scope' => 'all'])->assertSessionHasNoErrors();
        $this->assertNotNull($this->mother->refresh()->image_answered_at);
        $this->assertSame(3, DB::table('security_events')->where('action', 'guardian.image_withdrawn')->count());

        // nur die Weitergabe, ohne Antwort zu Aufnahmen: Die Frage zu den Aufnahmen bleibt offen, das Nein ist sichtbar
        $this->set($this->mother, null, null);
        $this->put($url, ['scope' => 'sharing'])->assertSessionHasNoErrors();
        $this->assertSame(['open', 'no', 1], $this->outcome());
        $this->assertSame('Aufnahmen: nicht beantwortet; in der Klasse: Nein', ImageConsent::own($this->mother->refresh()));
        $this->round->forceFill(['status' => 'closed'])->save();
        $this->put($url, ['scope' => 'all'])->assertSessionHasErrors();
        $this->assertSame(['open', 'no', 1], $this->outcome());
    }

    public function test_ohne_anmeldung_kein_zugriff(): void
    {
        $this->put(self::URL, ['recording' => '1', 'sharing' => '1']);
        $this->assertSame(['open', 'open', 0], $this->outcome());
    }

    public function test_migration_hin_und_zurueck(): void
    {
        $migration = require database_path('migrations/2026_12_28_101400_add_image_consent_to_transition_guardians.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('transition_guardians', 'image_recording'));
        $migration->up();
        $this->assertTrue(Schema::hasColumns('transition_guardians', ['image_recording', 'image_sharing', 'image_answered_at']));
    }

    /** Internes Blatt «Personaldaten» (#944): Das Ergebnis der Eltern ersetzt die Angabe der Gemeinde, wenn die Ausgabe sie enthält. */
    public function test_internes_blatt_mit_dem_ergebnis_der_eltern(): void
    {
        $sheet = fn (array $values): array => FormsV8::limit($this->student->refresh()->load('guardians'), DocumentCodes::PERSONAL_DATA, $values, new FormView(office: true));
        $this->assertSame('erlaubt', $sheet(['image_use' => 'erlaubt'])['image_use']);
        $this->set($this->mother, false, false);
        $this->assertSame('Aufnahmen: Nein; in der Klasse: Nein (1 von 2 Antworten)', $sheet(['image_use' => 'erlaubt'])['image_use']);
        $this->assertArrayNotHasKey('image_use', $sheet(['family_name' => 'Muster']));
    }

    /** Widerruf der Weitergabe mit veraltetem Stand (#946): Das neue Nein zu den Aufnahmen bleibt. */
    public function test_widerruf_schreibt_keine_alte_antwort_zurueck(): void
    {
        $this->set($this->mother, true, true);
        $stale = TransitionGuardian::query()->findOrFail($this->mother->id);
        $this->set($this->mother, false, false);
        $this->assertTrue($stale->image_recording);
        ImageConsent::withdraw($stale, false);
        $this->assertSame([false, false], [$this->mother->refresh()->image_recording, $this->mother->image_sharing]);
        $this->assertFalse($stale->image_recording);
    }
}
