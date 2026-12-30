<?php

namespace Tests\Feature;

use App\Access\HouseSight;
use App\Approvals\SchoolApprovals;
use App\Auth\TwoFactor;
use App\Documents\DocumentTemplateCatalog;
use App\Documents\DocumentTemplates;
use App\Models\ParentAccess;
use App\Models\ParentReportItem;
use App\Models\PlacementDecision;
use App\Models\SecondaryClass;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondarySchoolHouseHead;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Transition\ClassAssignment\ClassLetters;
use App\Transition\GuardianAuthority;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ApprovesTexts;
use Tests\Concerns\ClassAssignmentFixtures;
use Tests\TestCase;

/**
 * Briefe «Klassenzuteilung» an die Eltern (#739, Auflagen 2039–2043): nur nach dem Abschluss der Einteilung und vor jenem der
 * Einschulung, je Adresse ein Brief, nie an Personen mit Vermerk, nie zu offenen Verfahren. Nur erfundene Daten.
 */
final class ClassLettersTest extends TestCase
{
    use ApprovesTexts, ClassAssignmentFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createClassAssignmentRound();
        config(['registry.parents.enabled' => true]);
        TransitionGuardian::query()->delete();
        foreach ($this->kids as $given => $kid) {
            $kid->forceFill(['street_address' => 'Kinderweg 9', 'postal_code' => '8001', 'locality' => 'Kindhausen'])->save();
            $this->guardian($kid, 1, 'Erika'.$given);
            $this->place($kid, $this->class1a);
        }
        $this->class1a->forceFill(['teacher_name' => 'Robin Beispiel'])->save();
        $this->round->forceFill(['placement_completed_at' => now()])->save();
    }

    /** @param  array<string, string>|null  $details  null = gleiche Adresse wie das Kind */
    private function guardian(TransitionStudent $kid, int $position, string $name, ?array $details = null): TransitionGuardian
    {
        $guardian = TransitionGuardian::factory()->create(['transition_student_id' => $kid->id, 'position' => $position]);
        $guardian->forceFill(['first_name' => $name, 'last_name' => 'Muster', 'details' => $details ?? ['street_address' => 'Kinderweg 9', 'postal_code' => '8001', 'locality' => 'Kindhausen']])->save();

        return $guardian;
    }

    private function place(TransitionStudent $kid, SecondaryClass $class): void
    {
        $assignment = new SecondaryClassAssignment;
        $assignment->forceFill([
            'organization_id' => $kid->organization_id, 'transition_round_id' => $this->round->id, 'transition_student_id' => $kid->id,
            'secondary_school_house_id' => $class->secondary_school_house_id, 'secondary_class_id' => $class->id,
            'division_at_assignment' => $kid->placementDecisions()->where('stage', 1)->firstOrFail()->division, 'assigned_at' => now(),
        ])->save();
    }

    /** @return array{state: string, letters: list<array{names: list<string>, address: string}>} */
    private function entry(string $given): array
    {
        foreach (ClassLetters::classes($this->round->refresh(), HouseSight::everyone(), null) as $class) {
            foreach ($class['entries'] as $entry) {
                if ($entry['student']->id === $this->kids[$given]->id) {
                    return ['state' => $entry['state'], 'letters' => $entry['letters']];
                }
            }
        }
        $this->fail('Kind fehlt in der Liste');
    }

    /** @return array<string, mixed> */
    private function selected(string $class): array
    {
        $selected = [];
        $this->get($this->assignmentUrl('/briefe').'?klasse='.$class)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$selected): void {
            $page->component('verwaltung/runden/klassenbriefe');
            $selected = $page->toArray()['props']['selected'];
        });

        return $selected;
    }

    /** @param  array<string, mixed>  $extra */
    private function load(string $class, array $extra = []): TestResponse
    {
        return $this->postJson($this->assignmentUrl('/briefe'), $extra + ['klasse' => $class, 'stand' => $this->selected($class)['version']]);
    }

    public function test_vorschau_mit_beispielangaben_ohne_leseprotokoll(): void
    {
        $this->signIn('admin');
        $reads = DB::table('security_events')->count();
        $this->get($this->assignmentUrl('/briefe/vorschau.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame($reads, DB::table('security_events')->count());
    }

    private static function pages(string $pdf): int
    {
        return (int) preg_match_all('#/Type\s*/Page\b(?!s)#', $pdf);
    }

    /** Steht der Text im PDF? TCPDF schreibt Glyphen-Nummern, die Zuordnung steht in der `.ctg.z` der Schrift. */
    private static function contains(string $pdf, string $needle, bool $bold = false): bool
    {
        static $maps = [];
        $font = $bold ? 'dejavusansb' : 'dejavusans';
        $maps[$font] ??= (string) gzuncompress((string) file_get_contents(resource_path('fonts/pdf/'.$font.'.ctg.z')));
        $glyphs = '';
        foreach (mb_str_split($needle) as $char) {
            $glyphs .= substr($maps[$font], 2 * mb_ord($char), 2);
        }
        $text = '';
        preg_match_all('/\/Length (\d+)[^>]*>>\s*stream\r?\n/', $pdf, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as $i => [$header, $offset]) {
            $text .= (string) @gzuncompress(substr($pdf, $offset + strlen($header), (int) $matches[1][$i][0]));
        }

        return str_contains($text, str_replace(['\\', '(', ')', "\r"], ['\\\\', '\\(', '\\)', '\\r'], $glyphs));
    }

    public function test_gemeinsamer_brief_an_einer_adresse_und_eigener_bei_getrennten_haushalten(): void
    {
        $this->guardian($this->kids['Anna'], 2, 'Hans');
        $this->guardian($this->kids['Ben'], 2, 'Karl', ['street_address' => 'Fernweg 3', 'postal_code' => '9000', 'locality' => 'Fernhausen']);

        $this->assertSame(['state' => ClassLetters::READY, 'letters' => [
            ['names' => ['ErikaAnna Muster', 'Hans Muster'], 'address' => "Kinderweg 9\n8001 Kindhausen"],
        ]], $this->entry('Anna'));
        $this->assertSame(['state' => ClassLetters::READY, 'letters' => [
            ['names' => ['ErikaBen Muster'], 'address' => "Kinderweg 9\n8001 Kindhausen"],
            ['names' => ['Karl Muster'], 'address' => "Fernweg 3\n9000 Fernhausen"],
        ]], $this->entry('Ben'));
    }

    public function test_vermerk_an_der_gemeinsamen_adresse_haelt_den_brief_zurueck(): void
    {
        $second = $this->guardian($this->kids['Anna'], 2, 'Hans');
        $second->forceFill(['no_delivery_at' => now()])->save();
        $this->assertSame(['state' => ClassLetters::CLARIFY, 'letters' => []], $this->entry('Anna'));

        // widerrufener Zugang und «kein Elternzugang» zählen gleich
        foreach (['Ben' => 'revoked_at', 'Cleo' => 'no_access_at'] as $given => $column) {
            $guardian = $this->kids[$given]->guardians()->firstOrFail();
            (new ParentAccess)->forceFill([
                'organization_id' => $guardian->organization_id, 'transition_student_id' => $this->kids[$given]->id,
                'transition_guardian_id' => $guardian->id, $column => now(),
            ])->save();
            $this->assertSame(['state' => ClassLetters::CLARIFY, 'letters' => []], $this->entry($given));
        }

        // wohnt die gesperrte Person anderswo, erhält der Haushalt des Kindes seinen Brief
        $apart = $this->guardian($this->kids['Dario'], 2, 'Karl', ['street_address' => 'Fernweg 3', 'postal_code' => '9000', 'locality' => 'Fernhausen']);
        $apart->forceFill(['no_delivery_at' => now()])->save();
        $entry = $this->entry('Dario');
        $this->assertSame([ClassLetters::PARTLY, 1], [$entry['state'], count($entry['letters'])]);

        // unvollständige Adresse: nie die Adresse des Kindes für eine Person, die anderswo wohnt
        $this->guardian($this->kids['Elin'], 2, 'Karl', ['street_address' => 'Fernweg 3']);
        $entry = $this->entry('Elin');
        $this->assertSame([ClassLetters::PARTLY, [['names' => ['ErikaElin Muster'], 'address' => "Kinderweg 9\n8001 Kindhausen"]]], [$entry['state'], $entry['letters']]);

        TransitionGuardian::query()->where('transition_student_id', $this->kids['Fynn']->id)->delete();
        $this->assertSame(ClassLetters::CLARIFY, $this->entry('Fynn')['state']);

        // geschützte Kontaktangaben (#884): kein Brief mit Klasse und Schulhaus an eine andere Adresse
        $this->kids['Anna']->guardians()->where('position', 2)->delete();
        $this->guardian($this->kids['Anna'], 2, 'Karl', ['street_address' => 'Fernweg 3', 'postal_code' => '9000', 'locality' => 'Fernhausen']);
        $this->assertSame([ClassLetters::READY, 2], [$this->entry('Anna')['state'], count($this->entry('Anna')['letters'])]);
        $this->kids['Anna']->forceFill(['contact_protected_at' => now()])->save();
        $this->assertSame([ClassLetters::PARTLY, 1], [$this->entry('Anna')['state'], count($this->entry('Anna')['letters'])]);
    }

    public function test_vermerk_gilt_auch_bei_unklarer_oder_aehnlicher_adresse(): void
    {
        $held = fn (string $given, array $details) => $this->guardian($this->kids[$given], 2, 'Karl', $details)->forceFill(['no_delivery_at' => now()])->save();
        $held('Anna', ['street_address' => 'Kinderweg 9', 'locality' => 'Kindhausen']);                                      // PLZ fehlt
        $held('Ben', []);                                                                                                   // Adresse fehlt
        $held('Cleo', ['street_address' => 'Kinderweg 9, 2. Stock', 'postal_code' => '8001', 'locality' => 'Kindhausen']);   // gleicher Briefkasten
        $held('Elin', ['street_address' => 'Kinderweg 9', 'postal_code' => 'CH-8001', 'locality' => 'Kindhausen']);
        $held('Fynn', ['street_address' => '2. Stock, Kinderweg 9', 'postal_code' => '8001', 'locality' => 'Kindhausen']);
        foreach (['Anna', 'Ben', 'Cleo', 'Elin', 'Fynn'] as $given) {
            $this->assertSame(['state' => ClassLetters::CLARIFY, 'letters' => []], $this->entry($given), $given);
        }

        // niemand wohnt an der Adresse des Kindes: Welche stimmt, klärt die Schule
        $this->kids['Dario']->guardians()->firstOrFail()->forceFill(['details' => ['street_address' => 'Fernweg 3', 'postal_code' => '9000', 'locality' => 'Fernhausen']])->save();
        $this->assertSame(['state' => ClassLetters::CLARIFY, 'letters' => []], $this->entry('Dario'));
    }

    public function test_ohne_adresse_der_eltern_ein_brief_an_die_adresse_des_kindes(): void
    {
        $empty = fn (string $given, array $details = []) => $this->kids[$given]->guardians()->firstOrFail()->forceFill(['details' => $details])->save();
        foreach (['Anna', 'Ben', 'Cleo', 'Dario', 'Elin', 'Fynn'] as $given) {
            $empty($given);
            $this->guardian($this->kids[$given], 2, 'Hans', []);
        }
        $this->assertSame(['state' => ClassLetters::READY_CHILD, 'letters' => [
            ['names' => ['An die Erziehungsberechtigten von '.trim($this->kids['Anna']->given_name.' '.$this->kids['Anna']->family_name)], 'address' => "Kinderweg 9\n8001 Kindhausen"],
        ]], $this->entry('Anna'));

        // Vermerk bei einer Person, Schutz der Kontaktangaben oder «c/o»: kein Brief, und der Grund bleibt neutral
        $this->kids['Ben']->guardians()->where('position', 2)->firstOrFail()->forceFill(['no_delivery_at' => now()])->save();
        $this->kids['Cleo']->forceFill(['contact_protected_at' => now()])->save();
        foreach (['Ben', 'Cleo'] as $given) {
            $this->assertSame(['state' => ClassLetters::CLARIFY, 'letters' => []], $this->entry($given), $given);
        }

        // angefangene Adresse: Die Schule ergänzt sie, statt die Adresse des Kindes zu nehmen
        $empty('Dario', ['locality' => 'Fernhausen']);
        $this->assertSame(['state' => ClassLetters::NO_GUARDIAN_ADDRESS, 'letters' => []], $this->entry('Dario'));

        $this->kids['Elin']->forceFill(['street_address' => null])->save();
        $this->assertSame(['state' => ClassLetters::NO_CHILD_ADDRESS, 'letters' => []], $this->entry('Elin'));
        // mit Vermerk auch dann nur «Zustellung klären»
        $this->kids['Fynn']->forceFill(['street_address' => null])->save();
        $this->kids['Fynn']->guardians()->where('position', 2)->firstOrFail()->forceFill(['no_delivery_at' => now(), 'details' => ['street_address' => 'Fernweg 3', 'postal_code' => '9000', 'locality' => 'Fernhausen']])->save();
        $this->assertSame(['state' => ClassLetters::CLARIFY, 'letters' => []], $this->entry('Fynn'));
    }

    public function test_veraltete_adresse_und_co_werden_geklaert(): void
    {
        // Eltern melden eine neue Adresse: solange offen und nach der Übernahme, die nur das Kind ändert
        $report = (new ParentReportItem)->forceFill([
            'organization_id' => $this->kids['Anna']->organization_id, 'transition_round_id' => $this->round->id, 'transition_student_id' => $this->kids['Anna']->id,
            'target' => 'student', 'field' => 'street_address', 'new_value' => 'Neuweg 2', 'status' => ParentReportItem::OPEN,
        ]);
        $report->save();
        $this->assertSame(ClassLetters::REPORTED, $this->entry('Anna')['state']);
        // mit Vermerk bleibt der Grund neutral
        $guardian = $this->kids['Anna']->guardians()->firstOrFail();
        $guardian->forceFill(['no_delivery_at' => now()])->save();
        $this->assertSame(ClassLetters::CLARIFY, $this->entry('Anna')['state']);
        $guardian->forceFill(['no_delivery_at' => null])->save();
        $report->forceFill(['status' => ParentReportItem::ACCEPTED, 'new_value' => null, 'decided_at' => now()])->save();
        $this->kids['Anna']->forceFill(['street_address' => 'Neuweg 2'])->save();
        $this->assertSame(['state' => ClassLetters::CLARIFY, 'letters' => []], $this->entry('Anna'));

        $this->kids['Ben']->guardians()->firstOrFail()->forceFill(['details' => ['street_address' => 'Kinderweg 9', 'postal_code' => '8001', 'locality' => 'Kindhausen', 'care_of' => 'Familie Beispiel']])->save();
        $this->assertSame(['state' => ClassLetters::CLARIFY, 'letters' => []], $this->entry('Ben'));
    }

    public function test_kein_brief_bei_offenem_verfahren_geaenderter_abteilung_oder_ohne_klasse(): void
    {
        PlacementDecision::query()->where('transition_student_id', $this->kids['Anna']->id)->firstOrFail()->forceFill(['parent_consent' => 'disagreed'])->save();
        PlacementDecision::query()->where('transition_student_id', $this->kids['Ben']->id)->firstOrFail()->forceFill(['division' => 'C'])->save();
        SecondaryClassAssignment::query()->where('transition_student_id', $this->kids['Cleo']->id)->firstOrFail()->forceFill(['secondary_class_id' => null])->save();
        // Entscheid der Schulpflege eröffnet, Rekursfrist läuft noch: massgebend, aber nicht abschliessend
        PlacementDecision::factory()->create([
            'transition_student_id' => $this->kids['Dario']->id, 'stage' => 3, 'status' => 'submitted', 'division' => 'B',
            'referred_on' => now()->subDays(20)->toDateString(), 'decided_on' => now()->subDays(3)->toDateString(), 'notified_on' => now()->subDays(2)->toDateString(),
        ]);
        PlacementDecision::query()->where('transition_student_id', $this->kids['Dario']->id)->where('stage', 1)->firstOrFail()->forceFill(['parent_consent' => 'disagreed'])->save();

        foreach (['Anna' => ClassLetters::PROCEEDING, 'Ben' => ClassLetters::CHANGED, 'Cleo' => ClassLetters::UNASSIGNED, 'Dario' => ClassLetters::PROCEEDING] as $given => $state) {
            $this->assertSame(['state' => $state, 'letters' => []], $this->entry($given), $given);
        }
        $this->signIn('admin');
        $this->assertSame(2, $this->selected(ClassLetters::ALL)['letters']);
    }

    public function test_pdf_nennt_klasse_und_lehrperson_aber_nie_die_abteilung(): void
    {
        $this->signIn('admin');
        $response = $this->load($this->class1a->id)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame('attachment; filename="briefe-uebertritt.pdf"', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $pdf = (string) $response->getContent();
        $this->assertSame(6, self::pages($pdf));
        foreach (['ErikaAnna', 'Kinderweg', 'Robin', 'Ahorn', '1a', 'Seite 1 von 1'] as $text) {
            $this->assertTrue(self::contains($pdf, $text), $text);
        }
        foreach (['Abteilung', 'Seite 2', '[fehlt'] as $text) {
            $this->assertFalse(self::contains($pdf, $text), $text);
        }
        $this->assertTrue(self::contains($pdf, 'ENTWURF', true));

        // fehlende Angaben der Schule nennt die Seite, bevor jemand druckt
        app(Settings::class)->set([DocumentTemplates::key(DocumentTemplateCatalog::CLASS_ASSIGNMENT) => '{eltern_name} {sek_klasse} {ort}', 'school.locality' => ''], null);
        $this->get($this->assignmentUrl('/briefe'))->assertInertia(fn (AssertableInertia $page) => $page->where('open_points', 0)->where('approved', false)->has('gaps', 1));

        // ohne erfasste Lehrperson fällt die Zeile weg; mit bestätigtem Wortlaut kein Entwurf
        $this->class1a->forceFill(['teacher_name' => null])->save();
        app(Settings::class)->set([
            DocumentTemplates::key(DocumentTemplateCatalog::CLASS_ASSIGNMENT) => "{eltern_name}\n{eltern_adresse}\n\n| Klasse | {sek_klasse} |\n| Lehrperson | {sek_klassenlehrperson} |",
        ], null);
        $this->assertSame(['1a'], $this->selected($this->class1a->id)['without_teacher']);
        $pdf = (string) $this->load($this->class1a->id)->assertOk()->getContent();
        $this->assertTrue(self::contains($pdf, 'Klasse'));
        $this->assertTrue(self::contains($pdf, 'ENTWURF', true));
        // ohne Bestätigung des Wortlauts bleibt es ein Entwurf (#780)
        $this->approve(SchoolApprovals::CLASS_LETTER);
        $pdf = (string) $this->load($this->class1a->id)->assertOk()->getContent();
        foreach ([['Lehrperson', false], ['ENTWURF', true]] as [$text, $bold]) {
            $this->assertFalse(self::contains($pdf, $text, $bold), $text);
        }
    }

    public function test_nur_nach_dem_abschluss_der_einteilung_und_vor_jenem_der_einschulung(): void
    {
        $this->signIn('admin');
        $version = $this->selected($this->class1a->id)['version'];
        $cases = [
            [['placement_completed_at' => null], ClassLetters::NOT_COMPLETED],
            [['placement_completed_at' => now(), 'reopened_at' => now()], ClassLetters::ENDED],
            [['reopened_at' => null, 'status' => 'closed', 'closed_at' => now()], ClassLetters::ENDED],
            [['status' => 'open', 'closed_at' => null, 'restored_at' => now()], null],
        ];
        foreach ($cases as [$state, $message]) {
            $this->round->forceFill($state)->save();
            $this->get($this->assignmentUrl('/briefe').'?klasse='.$this->class1a->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->where('refusal', $message ?? ClassLetters::refusal($this->round))->where('classes', [])->where('selected', null));
            $this->postJson($this->assignmentUrl('/briefe'), ['klasse' => $this->class1a->id, 'stand' => $version])->assertStatus(409);
            $this->get($this->assignmentUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('can_letters', false));
        }
        $this->assertSame(0, DB::table('security_events')->where('action', 'class_letters.exported')->count());
    }

    public function test_alter_stand_und_fremde_klasse(): void
    {
        $this->signIn('admin');
        $version = $this->selected($this->class1a->id)['version'];
        $this->kids['Anna']->guardians()->firstOrFail()->forceFill(['no_delivery_at' => now()])->save();
        $this->postJson($this->assignmentUrl('/briefe'), ['klasse' => $this->class1a->id, 'stand' => $version])->assertStatus(409);
        $this->postJson($this->assignmentUrl('/briefe'), ['klasse' => SecondaryClass::factory()->create(['secondary_school_house_id' => $this->houseA->id])->id, 'stand' => $version])->assertNotFound();
        $this->get($this->assignmentUrl('/briefe').'?klasse=gibt-es-nicht')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('selected', null));
    }

    public function test_ohne_elternzugang_bestaetigt_die_schule_die_zustellung(): void
    {
        config(['registry.parents.enabled' => false]);
        $this->signIn('admin');
        $this->load($this->class1a->id)->assertUnprocessable()->assertJsonValidationErrors(['geprueft' => 'Bitte zuerst bestätigen']);
        $this->load($this->class1a->id, ['geprueft' => true])->assertOk();
    }

    public function test_leseprotokoll_und_nachweis_ohne_namen(): void
    {
        $this->signIn('admin');
        $this->get($this->assignmentUrl('/briefe'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('selected', null)->where('classes.0.letters', 6)->where('open_points', 0)->where('approved', false)->where('confirm', false));
        $reads = fn (string $context): int => DB::table('security_events')->whereIn('action', ['placement_decisions.read', 'class_assignments.read'])->where('details->context', $context)->count();
        $this->assertSame(0, $reads('list'));
        $this->load($this->class1a->id)->assertOk();
        $this->assertSame([2, 2], [$reads('list'), $reads('pdf')]);
        $event = DB::table('security_events')->where('action', 'class_letters.exported')->sole();
        $details = json_decode((string) $event->details, true);
        $this->assertSame([6, $this->class1a->id], [$details['count'], $details['class_id']]);
        foreach (['Muster', 'Kinderweg', '"1a"'] as $text) {
            $this->assertStringNotContainsString($text, (string) $event->details);
        }
    }

    public function test_rechte(): void
    {
        foreach (['reader', 'editor', 'secretariat', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->get($this->assignmentUrl('/briefe'))->assertForbidden();
            $this->postJson($this->assignmentUrl('/briefe'))->assertForbidden();
        }
        // auch über enthaltene Rollen nicht mehr
        config(['eduksx.access.roles' => array_map(fn (array $rights): array => array_values(array_diff($rights, ['transition_students.read_personal'])), (array) config('eduksx.access.roles'))]);
        $this->signIn('admin');
        $this->get($this->assignmentUrl('/briefe'))->assertForbidden();
        $this->get($this->assignmentUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('can_letters', false));
    }

    public function test_download_braucht_den_frischen_zweiten_faktor(): void
    {
        $this->signIn('admin');
        $version = $this->selected($this->class1a->id)['version'];
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subMinutes(11)->getTimestamp()]);
        $this->assertNotSame(200, $this->postJson($this->assignmentUrl('/briefe'), ['klasse' => $this->class1a->id, 'stand' => $version])->getStatusCode());
        $this->assertSame(0, DB::table('security_events')->where('action', 'class_letters.exported')->count());
    }

    public function test_vorlage_ist_kein_brief_der_einschulung(): void
    {
        $this->assertFalse(DocumentTemplateCatalog::isLetter(DocumentTemplateCatalog::CLASS_ASSIGNMENT));
        $this->signIn('admin');
        $this->get('/verwaltung/briefe/'.DocumentTemplateCatalog::CLASS_ASSIGNMENT)->assertNotFound();
        $this->get('/verwaltung/briefe')->assertInertia(fn (AssertableInertia $page) => $page->where('class_letter.open', 0)->where('class_letter.approved', false)->has('letters', 3));
    }

    /** Vermerk bei einer Person ohne Berechtigung (#938): Sie erhält keinen Brief, ihre Adresse bleibt trotzdem gesperrt. */
    public function test_vermerk_einer_nicht_berechtigten_person_sperrt_die_adresse(): void
    {
        $second = $this->guardian($this->kids['Anna'], 2, 'Hans');
        $second->forceFill(['authority' => GuardianAuthority::None])->save();
        $this->assertSame([['ErikaAnna Muster']], array_column($this->entry('Anna')['letters'], 'names'));
        $second->forceFill(['no_delivery_at' => now()])->save();
        $this->assertSame(['state' => ClassLetters::CLARIFY, 'letters' => []], $this->entry('Anna'));

        // wohnt sie anderswo, erhält der Haushalt des Kindes seinen Brief
        $apart = $this->guardian($this->kids['Ben'], 2, 'Karl', ['street_address' => 'Fernweg 3', 'postal_code' => '9000', 'locality' => 'Fernhausen']);
        $apart->forceFill(['authority' => GuardianAuthority::None, 'no_delivery_at' => now()])->save();
        $this->assertSame([['ErikaBen Muster']], array_column($this->entry('Ben')['letters'], 'names'));
    }

    /** #1012, Auflage 2523: Bei geschützten Kontaktangaben druckt die Administration den Brief */
    public function test_geschuetzte_kontaktangaben_ohne_brief_fuer_die_schulleitung(): void
    {
        $kid = $this->kids['Anna'];
        $kid->forceFill(['contact_protected_at' => now()])->save();
        $row = fn (): array => array_values(array_filter($this->selected(ClassLetters::ALL)['children'], fn (array $c): bool => $c['id'] === $kid->id))[0];
        $head = $this->withoutVite()->signIn('school_head');
        (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $this->class1a->secondary_school_house_id, 'user_id' => $head->id])->save();
        $this->assertSame([ClassLetters::PROTECTED, 0], [$row()['state'], $row()['letters']]);
        $letters = $this->selected(ClassLetters::ALL)['letters'];
        $this->load(ClassLetters::ALL)->assertOk();

        $this->signIn('admin');
        $this->assertSame([ClassLetters::READY, 1], [$row()['state'], $row()['letters']]);
        $this->assertSame($letters + 1, $this->selected(ClassLetters::ALL)['letters']);
    }
}
