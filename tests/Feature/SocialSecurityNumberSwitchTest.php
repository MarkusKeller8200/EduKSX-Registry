<?php

namespace Tests\Feature;

use App\Approvals\SchoolApprovals;
use App\Http\Middleware\RealDataLock;
use App\Models\TransitionStudent;
use App\Retention\RestrictionHold;
use App\Support\Organization;
use App\Transition\Bista;
use App\Transition\SocialSecurityNumbers;
use EduKSX\Core\Access\ProcessingRestricted;
use EduKSX\Core\Access\ProcessingRestrictionLifted;
use EduKSX\Core\Access\ProcessingRestrictions;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ApprovesTexts;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Regel zur AHV-Nummer (#1081, Auflagen 2748, 2749, 2754): Mit echten Daten bleibt das Feld aus, bis die Schule ihre Pflichten bestätigt hat; eine
 * gesperrte Nummer sieht ausser dem Sekretariat wie nicht erfasst aus. Nur erfundene Daten.
 */
final class SocialSecurityNumberSwitchTest extends TestCase
{
    use ApprovesTexts, RefreshDatabase, TransitionFixtures;

    private string $number;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->number = (string) $this->student->social_security_number;
    }

    private function production(): void
    {
        $this->app['env'] = 'production';
        $this->withoutMiddleware([RealDataLock::class, PreventRequestForgery::class]);
    }

    private function restrict(TransitionStudent $student): string
    {
        foreach (['2026_12_18_001100_create_processing_restrictions_table', '2026_12_18_004100_create_processing_restriction_watch_table'] as $file) {
            (require base_path('vendor/eduksx/core/database/migrations/processing-restrictions/'.$file.'.php'))->up();
        }
        $id = (string) Str::uuid7();
        DB::table(ProcessingRestrictions::TABLE)->insert(['id' => $id, 'organization_id' => Organization::id(), 'resource' => RestrictionHold::STUDENTS, 'record_id' => $student->id,
            'case_ref' => 'GV-2027-1', 'review_on' => now()->addYear()->toDateString(), 'created_at' => now('UTC')->toDateTimeString(), 'updated_at' => now('UTC')->toDateTimeString()]);
        event(new ProcessingRestricted(Organization::id(), $id, RestrictionHold::STUDENTS, $student->id));

        return $id;
    }

    public function test_ohne_echte_daten_ist_das_feld_an(): void
    {
        $this->assertTrue(SocialSecurityNumbers::enabled());
        $this->assertSame($this->number, SocialSecurityNumbers::output($this->student));
    }

    public function test_mit_echten_daten_erst_nach_der_bestaetigung(): void
    {
        $this->production();
        $this->assertFalse(SocialSecurityNumbers::enabled());
        $this->assertNull(SocialSecurityNumbers::output($this->student));

        $approval = $this->approve(SchoolApprovals::SOCIAL_SECURITY_NUMBER);
        $this->assertTrue(SocialSecurityNumbers::enabled());
        // anderer Wortlaut: gilt nicht mehr; das Gedächtnis hält nur fünf Sekunden
        DB::table('school_approvals')->where('id', $approval->id)->update(['text_hash' => str_repeat('0', 64)]);
        $this->travel(6)->seconds();
        $this->assertFalse(SocialSecurityNumbers::enabled());
    }

    public function test_ausgeschaltet_zeigt_und_speichert_das_sekretariat_keine_nummer(): void
    {
        $this->signIn('secretariat');
        $this->production();
        $page = '/verwaltung/kinder/'.$this->student->id;
        $this->get($page)->assertOk()->assertDontSee($this->number)->assertInertia(fn (AssertableInertia $p) => $p
            ->missing('student.social_security_number')->where('social_security_number.editable', false)->where('social_security_number.deletable', true));
        $this->assertSame(0, DB::table('security_events')->where('action', 'social_security_numbers.read')->count());

        $version = $this->student->refresh()->lock_version;
        $this->put($page.'/ahv-nummer', ['social_security_number' => '756.9217.0769.85', 'version' => $version])->assertNotFound();
        $this->assertSame($this->number, $this->student->refresh()->social_security_number);
        // löschen geht immer
        $this->put($page.'/ahv-nummer', ['social_security_number' => '', 'version' => $version])->assertSessionHasNoErrors();
        $this->assertNull($this->student->refresh()->social_security_number);
        $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->where('social_security_number.deletable', false));

        foreach (['cmi', 'escola'] as $format) {
            $this->get('/verwaltung/einschulungen/'.$this->round->id.'/export/'.$format.'-import-ahv.csv')->assertNotFound();
        }
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/unterschriebene-entscheide')->assertInertia(fn (AssertableInertia $p) => $p->where('import_files', null));
    }

    public function test_ausgeschaltet_erfasst_die_klassenlehrperson_keine_nummer(): void
    {
        $this->signInTeacher();
        $child = TransitionStudent::query()->where('family_name', 'Testerin')->sole();
        $this->production();
        $this->get('/uebertritt/kinder/'.$child->id)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('social_security_number', null));
        $this->put('/uebertritt/kinder/'.$child->id.'/ahv-nummer', ['social_security_number' => '756.9217.0769.85'])->assertNotFound();
        $this->assertNull($child->refresh()->social_security_number);
    }

    public function test_ausgeschaltet_ist_die_nummer_keine_luecke(): void
    {
        $child = TransitionStudent::query()->where('family_name', 'Testerin')->sole();
        $bit = Bista::BITS['social_security_number'];
        DB::table('transition_students')->where('id', $child->id)->update(['bista_missing_mask' => $bit]);
        $child->refresh();
        $query = fn () => SocialSecurityNumbers::incomplete(TransitionStudent::query()->whereKey($child->id))->count();
        $this->assertSame(['social_security_number'], SocialSecurityNumbers::missing($child));
        $this->assertSame(1, $query());
        $this->production();
        $this->assertSame([], SocialSecurityNumbers::missing($child));
        $this->assertSame(0, $query());
    }

    public function test_gesperrte_nummer_sieht_aus_wie_nicht_erfasst(): void
    {
        DB::table('transition_students')->where('id', $this->student->id)->update(['bista_missing_mask' => 0]);
        $this->student->refresh();
        $this->assertSame([], SocialSecurityNumbers::missing($this->student));
        $id = $this->restrict($this->student);
        $this->assertTrue(SocialSecurityNumbers::withheld($this->student));
        $this->assertNull(SocialSecurityNumbers::output($this->student));
        $this->assertSame([], SocialSecurityNumbers::invalid($this->student));
        $this->assertSame(['social_security_number'], SocialSecurityNumbers::missing($this->student));
        $this->assertSame(1, SocialSecurityNumbers::incomplete(TransitionStudent::query()->whereKey($this->student->id))->count());

        $this->signInTeacher();
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('social_security_number.recorded', false));

        DB::table(ProcessingRestrictions::TABLE)->where('id', $id)->delete();
        event(new ProcessingRestrictionLifted(Organization::id(), $id, RestrictionHold::STUDENTS, $this->student->id));
        $this->assertSame($this->number, SocialSecurityNumbers::output($this->student));
    }
}
