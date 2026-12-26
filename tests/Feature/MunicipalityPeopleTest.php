<?php

namespace Tests\Feature;

use App\Models\AccessLink;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\SendingSchoolHead;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionRound;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Transition\ClassStatus;
use App\Transition\Manual\MunicipalityPeople;
use App\Transition\RoundStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Klassenlehrpersonen und Schulleitungen der Schulgemeinde durch die Sekundarschule (#596, Auflagen 1594–1596). Nur
 * erfundene Daten.
 */
final class MunicipalityPeopleTest extends TestCase
{
    use RefreshDatabase;

    private const PERSON = ['given_name' => 'Testvor', 'family_name' => 'Testnach', 'email' => 't.testnach@schule-a.example'];

    private SendingMunicipality $municipality;

    private TransitionRound $round;

    private SendingSchool $school;

    private TransitionClass $class;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->municipality = SendingMunicipality::factory()->create(['domain' => 'schule-a.example']);
        $this->round = TransitionRound::factory()->create(['status' => RoundStatus::Draft]);
        $this->school = SendingSchool::factory()->create(['sending_municipality_id' => $this->municipality->id]);
        $this->class = $this->klass('6a');
        $this->base = '/verwaltung/schulen/'.$this->municipality->id;
    }

    public function test_ohne_recht_fuer_einladungen_keine_personen(): void
    {
        $head = $this->schoolHead();
        $teacher = $this->teacher();
        $this->signIn('editor');
        Gate::before(fn (User $user, string $ability): ?bool => $ability === 'invitations.write' ? false : null);

        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('people', null)->has('school_classes.rounds', 1))
            ->assertDontSee($head->email)->assertDontSee($teacher->email);
        foreach (['lehrpersonen/'.$teacher->id, 'schulleitungen/'.$head->id] as $path) {
            $this->put($this->base.'/'.$path, [])->assertForbidden();
            $this->delete($this->base.'/'.$path)->assertForbidden();
        }
        foreach (['lehrpersonen', 'schulleitungen'] as $path) {
            $this->post($this->base.'/einschulungen/'.$this->round->id.'/'.$path, [])->assertForbidden();
        }
    }

    public function test_lehrperson_erfassen_aendern_loesen_und_loeschen(): void
    {
        $other = $this->klass('6b');
        $this->signIn('editor');
        $this->post($this->base.'/einschulungen/'.$this->round->id.'/lehrpersonen', self::PERSON + ['phone' => '044 000 00 00', 'note' => 'GEHEIMNOTIZ', 'class_ids' => [$this->class->id]])->assertSessionHasNoErrors();
        $teacher = TransitionTeacher::query()->sole();
        $this->assertSame($this->municipality->id, $teacher->sending_municipality_id);
        $this->assertSame([$this->class->id], $this->classIds($teacher));

        $this->put($this->base.'/lehrpersonen/'.$teacher->id, ['family_name' => 'Testneu'] + self::PERSON + ['class_ids' => [$other->id], 'lock_version' => $teacher->lock_version])->assertSessionHasNoErrors();
        $this->assertSame('Testneu', $teacher->fresh()?->family_name);
        $this->assertSame([$other->id], $this->classIds($teacher));
        // veralteter Stand
        $this->put($this->base.'/lehrpersonen/'.$teacher->id, self::PERSON + ['class_ids' => [], 'lock_version' => $teacher->lock_version])->assertSessionHasErrors('school');

        $this->delete($this->base.'/lehrpersonen/'.$teacher->id)->assertSessionHasErrors('person');
        TransitionClassTeacher::query()->delete();
        $this->delete($this->base.'/lehrpersonen/'.$teacher->id)->assertSessionHasNoErrors();
        $this->assertSame(0, TransitionTeacher::query()->count());

        $log = DB::table('security_events')->where('action', 'like', 'municipality.teacher_%')->pluck('details')->implode(' ');
        foreach (['Testnach', 'Testneu', 'schule-a.example', 'GEHEIMNOTIZ'] as $value) {
            $this->assertStringNotContainsString($value, $log);
        }
        $this->assertStringNotContainsString('GEHEIMNOTIZ', DB::table('data_changes')->pluck('changes')->implode(' '));
    }

    public function test_eingeladene_lehrperson_behaelt_adresse_und_klasse(): void
    {
        $teacher = $this->teacher();
        $link = AccessLink::factory()->create(['transition_class_id' => $this->class->id, 'transition_teacher_id' => $teacher->id]);
        $this->signIn('editor');
        $data = ['class_ids' => [$this->class->id], 'lock_version' => $teacher->lock_version] + self::PERSON;

        $this->put($this->base.'/lehrpersonen/'.$teacher->id, ['email' => 'neu@schule-a.example'] + $data)->assertSessionHasErrors('email');
        $this->put($this->base.'/lehrpersonen/'.$teacher->id, ['class_ids' => [], 'email' => $teacher->email] + $data)->assertSessionHasErrors('class_ids');
        $this->assertSame([$this->class->id], $this->classIds($teacher));

        // widerrufen: lösen ja, löschen nie, sonst ginge der Nachweis des Versands mit
        $link->forceFill(['revoked_at' => now()])->save();
        $this->put($this->base.'/lehrpersonen/'.$teacher->id, ['class_ids' => [], 'email' => $teacher->email] + $data)->assertSessionHasNoErrors();
        $this->delete($this->base.'/lehrpersonen/'.$teacher->id)->assertSessionHasErrors(['person' => MunicipalityPeople::TEACHER_INVITED]);
    }

    public function test_bestehende_adresse_wird_nur_zugeordnet_und_fremde_angaben_bleiben(): void
    {
        $foreign = TransitionTeacher::factory()->create(['transition_round_id' => $this->round->id, 'sending_municipality_id' => SendingMunicipality::factory()->create()->id, 'family_name' => 'Testfremd', 'email' => 'fremd@schule-b.example']);
        $this->signIn('editor');
        $this->put($this->base.'/lehrpersonen/'.$foreign->id, self::PERSON + ['class_ids' => [], 'lock_version' => 0])->assertNotFound();

        $this->post($this->base.'/einschulungen/'.$this->round->id.'/lehrpersonen', ['email' => 'Fremd@schule-b.example', 'class_ids' => [$this->class->id]] + self::PERSON)->assertSessionHasNoErrors();
        $this->assertSame(1, TransitionTeacher::query()->count());
        $this->assertSame([$this->class->id], $this->classIds($foreign));

        $this->put($this->base.'/lehrpersonen/'.$foreign->id, self::PERSON + ['class_ids' => [], 'lock_version' => $foreign->fresh()?->lock_version])->assertSessionHasNoErrors();
        $this->assertSame(['Testfremd', 'fremd@schule-b.example'], [$foreign->fresh()?->family_name, $foreign->fresh()?->email]);
        $this->assertSame([], $this->classIds($foreign));
    }

    public function test_klassen_nur_aus_dieser_schulgemeinde_und_einschulung(): void
    {
        $foreign = TransitionClass::factory()->create(['transition_round_id' => $this->round->id]);
        $otherRound = TransitionClass::factory()->create(['sending_school_id' => $this->school->id, 'transition_round_id' => TransitionRound::factory()->create()->id]);
        $this->signIn('editor');
        foreach ([$foreign, $otherRound] as $class) {
            $this->post($this->base.'/einschulungen/'.$this->round->id.'/lehrpersonen', self::PERSON + ['class_ids' => [$class->id]])->assertSessionHasErrors('class_ids');
        }
        $this->assertSame(0, TransitionTeacher::query()->count());
    }

    public function test_nur_dienstliche_adressen(): void
    {
        $this->signIn('editor');
        foreach (['privat@gmail.com', 'person@andere.example'] as $email) {
            $this->post($this->base.'/einschulungen/'.$this->round->id.'/lehrpersonen', ['email' => $email, 'class_ids' => []] + self::PERSON)->assertSessionHasErrors('email');
            $this->post($this->base.'/einschulungen/'.$this->round->id.'/schulleitungen', ['email' => $email, 'school_id' => $this->school->id] + self::PERSON)->assertSessionHasErrors('email');
        }
        // ohne hinterlegte Domain: weiterhin keine Freemail-Adresse
        $this->municipality->forceFill(['domain' => null, 'contact_email' => null])->save();
        $this->post($this->base.'/einschulungen/'.$this->round->id.'/schulleitungen', ['email' => 'privat@gmail.com', 'school_id' => $this->school->id] + self::PERSON)->assertSessionHasErrors('email');
        $this->assertSame(0, TransitionTeacher::query()->count() + SendingSchoolHead::query()->count());
    }

    public function test_mehrere_schulleitungen_je_schulhaus_ohne_zugang_und_versand(): void
    {
        Mail::fake();
        $this->signIn('secretariat');
        $url = $this->base.'/einschulungen/'.$this->round->id.'/schulleitungen';
        $this->post($url, self::PERSON + ['school_id' => $this->school->id])->assertSessionHasNoErrors();
        $this->post($url, ['email' => 'zwei@schule-a.example', 'school_id' => $this->school->id] + self::PERSON)->assertSessionHasNoErrors();
        $this->post($url, ['email' => 'ZWEI@schule-a.example', 'school_id' => $this->school->id] + self::PERSON)->assertSessionHasErrors('email');
        $this->assertSame(2, SendingSchoolHead::query()->count());
        Mail::assertNothingOutgoing();
        $this->assertSame(0, AccessLink::query()->count());

        $head = SendingSchoolHead::query()->where('email_normalized', 'zwei@schule-a.example')->sole();
        $this->put($this->base.'/schulleitungen/'.$head->id, ['given_name' => 'Testanders', 'school_id' => $this->school->id, 'lock_version' => $head->lock_version] + self::PERSON)->assertSessionHasErrors('email');
        $this->put($this->base.'/schulleitungen/'.$head->id, ['given_name' => 'Testanders', 'email' => $head->email, 'school_id' => $this->school->id, 'lock_version' => $head->lock_version] + self::PERSON)->assertSessionHasNoErrors();
        $this->assertSame('Testanders', $head->fresh()?->given_name);

        $this->get($this->base)->assertInertia(fn (AssertableInertia $page) => $page->has('people.'.$this->round->id.'.heads', 2));
        $this->delete($this->base.'/schulleitungen/'.$head->id)->assertSessionHasNoErrors();
        $log = DB::table('security_events')->where('action', 'like', 'municipality.school_head_%')->pluck('details');
        $this->assertCount(4, $log);
        $this->assertStringNotContainsString('Test', $log->implode(' '));
        $this->assertStringNotContainsString('example', $log->implode(' '));
    }

    public function test_schulhaus_mit_schulleitung_bleibt_und_geht_mit_der_einschulung(): void
    {
        $school = SendingSchool::factory()->create(['sending_municipality_id' => $this->municipality->id]);
        $this->schoolHead($school);
        $this->round->forceFill(['status' => RoundStatus::Closed])->save();
        $this->signIn('editor');

        $this->delete($this->base.'/schulhaeuser/'.$school->id)->assertSessionHasErrors('school');
        $this->round->forceDelete();
        $this->assertSame(0, SendingSchoolHead::query()->count());
        $this->delete($this->base.'/schulhaeuser/'.$school->id)->assertSessionHasNoErrors();
    }

    public function test_abgeschlossene_einschulung_und_fremde_schulgemeinde(): void
    {
        $foreign = $this->schoolHead(SendingSchool::factory()->create());
        $head = $this->schoolHead();
        $teacher = $this->teacher();
        $this->signIn('admin');
        $data = self::PERSON + ['school_id' => $this->school->id, 'class_ids' => [], 'lock_version' => 0];
        $this->put($this->base.'/schulleitungen/'.$foreign->id, $data)->assertNotFound();
        $this->delete($this->base.'/schulleitungen/'.$foreign->id)->assertNotFound();

        $this->round->forceFill(['status' => RoundStatus::Closed])->save();
        foreach (['lehrpersonen/'.$teacher->id, 'schulleitungen/'.$head->id] as $path) {
            $this->put($this->base.'/'.$path, $data)->assertSessionHasErrors('class');
            $this->delete($this->base.'/'.$path)->assertSessionHasErrors('class');
        }
        foreach (['lehrpersonen', 'schulleitungen'] as $path) {
            $this->post($this->base.'/einschulungen/'.$this->round->id.'/'.$path, ['email' => 'neu@schule-a.example'] + $data)->assertSessionHasErrors('class');
        }
        $this->get($this->base)->assertDontSee($head->email)->assertDontSee($teacher->email);
    }

    public function test_importierte_telefonnummer_und_gleichzeitige_zuordnung(): void
    {
        $other = $this->klass('6b');
        $teacher = $this->teacher();
        $teacher->forceFill(['phone' => '044 000 00 00 intern 12'])->save();
        $this->signIn('editor');
        $url = $this->base.'/lehrpersonen/'.$teacher->id;
        $data = ['phone' => $teacher->phone, 'email' => $teacher->email, 'lock_version' => $teacher->lock_version] + self::PERSON;

        $this->put($url, ['phone' => '044 anders'] + $data + ['class_ids' => []])->assertSessionHasErrors('phone');
        $this->put($url, $data + ['class_ids' => [$this->class->id, $other->id]])->assertSessionHasNoErrors();
        // zweite Maske mit altem Stand, auch wenn sich nur die Klassen geändert haben
        $version = (int) $teacher->fresh()?->lock_version;
        $this->put($url, ['lock_version' => $version] + $data + ['class_ids' => [$other->id]])->assertSessionHasNoErrors();
        $this->put($url, ['lock_version' => $version] + $data + ['class_ids' => [$this->class->id]])->assertSessionHasErrors('school');
        $this->assertSame([$other->id], $this->classIds($teacher));
    }

    public function test_abgeschlossene_klasse_und_archivierte_schulgemeinde(): void
    {
        $teacher = $this->teacher();
        $this->class->forceFill(['status' => ClassStatus::Submitted])->save();
        $this->signIn('editor');
        $data = ['email' => $teacher->email, 'lock_version' => $teacher->lock_version] + self::PERSON;
        $this->put($this->base.'/lehrpersonen/'.$teacher->id, $data + ['class_ids' => []])->assertSessionHasErrors('class_ids');
        $this->post($this->base.'/einschulungen/'.$this->round->id.'/lehrpersonen', self::PERSON + ['class_ids' => [$this->class->id]])->assertSessionHasErrors('class_ids');
        $this->assertSame(1, TransitionTeacher::query()->count());

        $this->municipality->forceFill(['archived_at' => now()])->save();
        $this->put($this->base.'/lehrpersonen/'.$teacher->id, $data + ['class_ids' => [$this->class->id]])->assertSessionHasErrors('school');
        $this->post($this->base.'/einschulungen/'.$this->round->id.'/schulleitungen', self::PERSON + ['school_id' => $this->school->id])->assertSessionHasErrors('school');
    }

    /** Auflage 515: ohne Schulgemeinde, aber mit Klasse in einer anderen: Angaben nicht änderbar. */
    public function test_lehrperson_ohne_schulgemeinde_mit_klasse_anderswo_bleibt_fremd(): void
    {
        $teacher = $this->teacher();
        $teacher->forceFill(['sending_municipality_id' => null, 'family_name' => 'Testalt'])->save();
        $elsewhere = TransitionClass::factory()->create(['transition_round_id' => $this->round->id]);
        TransitionClassTeacher::query()->create(['transition_class_id' => $elsewhere->id, 'transition_teacher_id' => $teacher->id]);
        $this->signIn('editor');

        $this->put($this->base.'/lehrpersonen/'.$teacher->id, self::PERSON + ['class_ids' => [], 'lock_version' => $teacher->lock_version])->assertSessionHasNoErrors();
        $this->assertSame('Testalt', $teacher->fresh()?->family_name);
        $this->assertNull($teacher->fresh()->sending_municipality_id);
        $this->assertSame([$elsewhere->id], $this->classIds($teacher));
    }

    private function klass(string $name): TransitionClass
    {
        return TransitionClass::factory()->create(['sending_school_id' => $this->school->id, 'transition_round_id' => $this->round->id, 'name' => $name]);
    }

    private function schoolHead(?SendingSchool $school = null): SendingSchoolHead
    {
        return SendingSchoolHead::query()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => ($school ?? $this->school)->id,
            'given_name' => 'Testleitung', 'family_name' => 'Testperson', 'email' => 'leitung@schule-a.example']);
    }

    private function teacher(): TransitionTeacher
    {
        $teacher = TransitionTeacher::factory()->create(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->municipality->id, 'email' => 'lp@schule-a.example']);
        TransitionClassTeacher::query()->create(['transition_class_id' => $this->class->id, 'transition_teacher_id' => $teacher->id]);

        return $teacher;
    }

    /** @return array<int, mixed> */
    private function classIds(TransitionTeacher $teacher): array
    {
        return TransitionClassTeacher::query()->where('transition_teacher_id', $teacher->id)->pluck('transition_class_id')->all();
    }
}
