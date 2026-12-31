<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Models\CareerEvent;
use App\Models\CareerMeasure;
use App\Models\Learner;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Outbox\Outbox;
use App\Transition\SubjectAccess\SubjectAccessReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Auskunft nach § 20 IDG für Personen nur aus der Schullaufbahn (#267, Entscheid U64, Auflagen 1012–1019). Nur
 * erfundene Daten.
 */
final class LearnerSubjectAccessTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const OTHER_ORGANIZATION = '01937a00-0000-7000-8000-0000000000b2';

    private const NOTE = 'ERFUNDENE-LAUFBAHNBEMERKUNG';

    private const MEASURE_TEXT = 'ERFUNDENE-MASSNAHMENBESCHREIBUNG';

    private const PLATFORM_ID = '4711e0de-0000-4000-8000-00000000e4d1';

    private Learner $learner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->learner = CareerEvent::factory()->create(['division' => 'B', 'note' => self::NOTE])->learner;
        $this->learner->forceFill(['family_name' => 'Laufbahnkind', 'given_name' => 'Erfunda', 'platform_id' => self::PLATFORM_ID])->save();
    }

    public function test_ohne_zusatzrolle_kein_zugang_und_kein_abschnitt(): void
    {
        $this->signIn('admin');
        $this->get($this->url())->assertForbidden();
        $this->post($this->url(), $this->valid())->assertForbidden();
        $this->get('/verwaltung/schullaufbahn/'.$this->learner->id)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('subject_access', false));
    }

    public function test_zusatzrolle_zeigt_abschnitt_und_seite(): void
    {
        $this->signInWithSubjectAccess('reader');
        $this->get('/verwaltung/schullaufbahn/'.$this->learner->id)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('subject_access', true));
        $this->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/schullaufbahn/auskunft')
            ->where('transition_student_id', null)
            ->where('part_notice', SubjectAccessReport::LEARNER_PART_NOTICE)
            ->has('requesters', 2)
            ->where('omitted', fn ($titles): bool => collect($titles)->contains('Sonderpädagogische Massnahmen der Schullaufbahn')));
        // Seite ohne Protokoll
        $this->assertFalse(DB::table('security_events')->whereIn('action', ['career_events.read', 'career_measures.read', 'subject_access.exported'])->exists());
    }

    public function test_ohne_frischen_zweiten_faktor_zur_bestaetigung(): void
    {
        $user = User::factory()->role('school_head')->subjectAccess()->withTwoFactor()->create();
        $this->actingAs($user);
        $this->get($this->url())->assertRedirect();
        $this->assertTrue($this->post($this->url(), $this->valid())->isRedirect());
        $this->assertFalse(DB::table('security_events')->where('action', 'subject_access.exported')->exists());
    }

    public function test_throttle_nach_zehn_anfragen(): void
    {
        $this->signInWithSubjectAccess('school_head');
        for ($i = 0; $i < 10; $i++) {
            $this->post($this->url(), ['requester' => 'learner'])->assertSessionHasErrors('reference');
        }
        $this->post($this->url(), $this->valid())->assertStatus(429);
        $this->assertFalse(DB::table('security_events')->where('action', 'subject_access.exported')->exists());
    }

    public function test_fremder_mandant_404(): void
    {
        $this->signInWithSubjectAccess('school_head');
        config(['registry.organization_id' => self::OTHER_ORGANIZATION]);
        $this->get($this->url())->assertNotFound();
        $this->post($this->url(), $this->valid())->assertNotFound();
        $this->assertFalse(DB::table('security_events')->where('action', 'subject_access.exported')->exists());
    }

    public function test_pflichtangaben_inklusive_vertretung(): void
    {
        $this->signInWithSubjectAccess('school_head');
        $this->post($this->url(), ['format' => 'json'])
            ->assertSessionHasErrors(['requester', 'reference', 'confirmed', 'authority_confirmed']);
        $this->post($this->url(), $this->valid(['requester' => 'guardian_1']))->assertSessionHasErrors('requester');
        $this->post($this->url(), $this->valid(['requester' => 'representative', 'authority_confirmed' => '']))->assertSessionHasErrors('authority_confirmed');
        $this->post($this->url(), $this->valid(['reference' => 'Anna Muster']))->assertSessionHasErrors('reference');
        $this->assertFalse(DB::table('security_events')->where('action', 'subject_access.exported')->exists());

        // Eingaben bleiben nach einem Fehler erhalten (#262)
        $this->from($this->url())->post($this->url(), $this->valid(['requester' => 'representative', 'reference' => 'Anna Muster']))
            ->assertRedirect($this->url());
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('old.requester', 'representative')->where('old.reference', 'Anna Muster'));

        $response = $this->post($this->url(), $this->valid(['requester' => 'representative']))->assertOk();
        $json = $this->decode($response);
        $this->assertSame(['key' => 'representative', 'label' => 'Gesetzliche Vertretung (in der Registry nicht erfasst)'], $json['requester']);
    }

    public function test_auskunft_fuer_schulleitung_als_json(): void
    {
        CareerMeasure::query()->forceCreate([
            'organization_id' => $this->learner->organization_id, 'learner_id' => $this->learner->id,
            'measure_type' => 'daz', 'detail' => self::MEASURE_TEXT, 'starts_on' => '2027-08-16', 'ends_on' => '2028-07-14',
        ]);
        $this->signInWithSubjectAccess('school_head');
        $response = $this->post($this->url(), $this->valid())->assertOk()
            ->assertHeader('Content-Type', 'application/json; charset=UTF-8')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertStringContainsString('attachment; filename="auskunft-schullaufbahn-DS-2027-4-'.now()->format('Y-m-d').'.json"', $disposition);
        $this->assertStringNotContainsString($this->learner->id, $disposition);

        $json = $this->decode($response);
        $this->assertSame(['type' => 'learner'], $json['subject']);
        $this->assertNull($json['school_year']);
        $categories = collect($json['categories'])->keyBy('key');
        $this->assertSame(['person', 'career', 'career_measures', 'restriction'], $categories->keys()->all());
        foreach ($categories as $category) {
            $this->assertSame($category['key'] === 'restriction' ? 'empty' : 'data', $category['status'], $category['key']);
            $this->assertStringContainsString('(vorläufig)', $category['retention']);
            $this->assertNotSame('', $category['purpose']);
            $this->assertNotSame('', $category['legal_basis']);
        }
        $text = (string) $response->getContent();
        foreach (['Laufbahnkind', 'Erfunda', '12.05.2014', 'Abteilung', '16.08.2027', '14.07.2028'] as $value) {
            $this->assertStringContainsString($value, $text);
        }
        // Teil der Auskunft der Schule (Auflage 1014), ohne Kopien
        $this->assertContains(SubjectAccessReport::LEARNER_PART_NOTICE, $json['notices']);
        $this->assertSame(SubjectAccessReport::LEARNER_NOT_INCLUDED, $json['not_included']);
        $this->assertStringNotContainsString('Kopien', $text);
        // nie platform_id, IDs oder erfassende Person (Auflage 1015)
        $this->assertStringNotContainsString(self::PLATFORM_ID, $text);
        $this->assertStringNotContainsString($this->learner->id, $text);
        $this->assertStringNotContainsString('_reads', $text);
        $this->assertStringNotContainsString('recorded_by', $text);
        // Freitexte verborgen (Auflage 951)
        $this->assertStringNotContainsString(self::NOTE, $text);
        $this->assertStringNotContainsString(self::MEASURE_TEXT, $text);
        $this->assertStringContainsString(SubjectAccessReport::FREE_TEXT_HIDDEN, $text);
        // ohne gespeicherte Meldung an connect: Hinweis auf die Löschfrist, nicht «keine Stellen» (Auflage 1019)
        $this->assertSame([SubjectAccessReport::learnerNoMessagesNotice()], $json['recipients']);

        // Freitexte im Klartext nur mit Bestätigung
        $plain = (string) $this->post($this->url(), $this->valid(['free_text' => '1']))->assertOk()->getContent();
        $this->assertStringContainsString(self::NOTE, $plain);
        $this->assertStringContainsString(self::MEASURE_TEXT, $plain);
    }

    public function test_massnahmen_fehlen_ohne_recht_abteilung_und_bemerkung_ohne_read_sensitive(): void
    {
        CareerMeasure::query()->forceCreate([
            'organization_id' => $this->learner->organization_id, 'learner_id' => $this->learner->id,
            'measure_type' => 'daz', 'starts_on' => '2027-08-16',
        ]);
        // Schulverwaltung (editor): nur career_events.read
        $this->signInWithSubjectAccess('editor');
        $response = $this->post($this->url(), $this->valid(['free_text' => '1']))->assertOk();
        $categories = collect($this->decode($response)['categories'])->keyBy('key');
        $this->assertSame('data', $categories['career']['status']);
        $this->assertSame('omitted', $categories['career_measures']['status']);
        $this->assertSame(SubjectAccessReport::OMITTED_NOTE, $categories['career_measures']['status_label']);
        $text = (string) $response->getContent();
        $this->assertStringNotContainsString(self::NOTE, $text);
        $this->assertStringNotContainsString('"Abteilung"', $text);
        $this->assertStringNotContainsString('Deutsch als Zweitsprache', $text);
        // keine Lese-Protokolle ohne Recht
        $this->assertFalse(DB::table('security_events')->whereIn('action', ['career_events.read', 'career_measures.read'])->exists());
        $this->assertSame(['person', 'career', 'restriction'], $this->exportEvent()['categories']);
        $this->assertSame(['career_measures'], $this->exportEvent()['omitted']);
    }

    public function test_protokolle_mit_learner_id_ohne_namen(): void
    {
        $this->signInWithSubjectAccess('school_head');
        $this->post($this->url(), $this->valid(['requester' => 'representative']))->assertOk();
        $event = DB::table('security_events')->where('action', 'subject_access.exported')->sole();
        $details = (string) $event->details;
        $parsed = $this->exportEvent();
        $this->assertSame('learner', $parsed['subject']);
        $this->assertSame($this->learner->id, $parsed['learner_id']);
        $this->assertArrayNotHasKey('student_id', $parsed);
        $this->assertSame('representative', $parsed['requester']);
        $this->assertSame('DS-2027/4', $parsed['reference']);
        $this->assertSame(['person', 'career', 'career_measures', 'restriction'], $parsed['categories']);
        foreach (['Laufbahnkind', 'Erfunda', self::PLATFORM_ID, self::NOTE] as $value) {
            $this->assertStringNotContainsString($value, $details);
        }
        // Abteilung und Bemerkung ausgegeben: Leseprotokoll der Schullaufbahn
        $career = DB::table('security_events')->where('action', 'career_events.read')->sole();
        $this->assertStringContainsString('subject_access', (string) $career->details);
        $this->assertStringContainsString($this->learner->id, (string) $career->details);
        // Massnahmen: Protokoll auch ohne Einträge
        $measures = DB::table('security_events')->where('action', 'career_measures.read')->sole();
        $this->assertStringContainsString('subject_access', (string) $measures->details);
        $this->assertStringContainsString('"count":0', str_replace(' ', '', (string) $measures->details));
        // keine Protokolle des Übertritts
        $this->assertFalse(DB::table('security_events')->whereIn('action', ['placement_decisions.read', 'special_needs.read'])->exists());
    }

    public function test_verknuepfte_uebertrittsdaten_nur_als_hinweis(): void
    {
        $this->createClassWithStudents();
        $this->student->forceFill(['learner_id' => $this->learner->id, 'street_address' => 'Erfundenweg 7'])->save();
        $this->signInWithSubjectAccess('school_head');
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('transition_student_id', $this->student->id)
            ->where('transition_notice.title', SubjectAccessReport::LEARNER_TRANSITION_TITLE)
            ->where('transition_notice.text', SubjectAccessReport::LEARNER_TRANSITION_TEXT));
        $response = $this->post($this->url(), $this->valid())->assertOk();
        $json = $this->decode($response);
        $this->assertContains(SubjectAccessReport::LEARNER_TRANSITION_NOTICE, $json['notices']);
        $text = (string) $response->getContent();
        $this->assertStringNotContainsString('Erfundenweg 7', $text);
        $this->assertStringNotContainsString($this->student->id, $text);
        $this->assertStringNotContainsString((string) $this->student->family_name, $text);
        // Hinweis ohne Verknüpfung fehlt
        $this->student->forceFill(['learner_id' => null])->save();
        $this->assertNotContains(SubjectAccessReport::LEARNER_TRANSITION_NOTICE, $this->decode($this->post($this->url(), $this->valid())->assertOk())['notices']);
        $this->assertInstanceOf(TransitionStudent::class, $this->student);
    }

    public function test_connect_als_empfaenger_nur_mit_meldungen(): void
    {
        DB::transaction(fn () => Outbox::learner('registry.learner.updated', $this->learner));
        $this->signInWithSubjectAccess('school_head');
        $json = $this->decode($this->post($this->url(), $this->valid())->assertOk());
        $this->assertSame(['connect (Plattform der Schule): Meldungen zur Schullaufbahn, nur Kennungen ohne Namen.'], $json['recipients']);
    }

    public function test_ohne_gespeicherte_meldung_hinweis_auf_loeschfrist(): void
    {
        // zugestellte Meldung, nach Ablauf der Frist gelöscht
        DB::transaction(fn () => Outbox::learner('registry.learner.updated', $this->learner));
        DB::table('outbox_events')->update(['delivered_at' => now()->subDays(31)]);
        $this->artisan('registry:ereignisse-aufraeumen')->assertSuccessful();
        $this->assertSame(0, DB::table('outbox_events')->count());

        $this->signInWithSubjectAccess('school_head');
        $json = $this->decode($this->post($this->url(), $this->valid())->assertOk());
        $this->assertSame(['Keine Meldungen an connect gespeichert. Frühere Meldungen werden nach 30 Tagen gelöscht und sind hier nicht mehr ersichtlich.'], $json['recipients']);
        $this->assertStringNotContainsString('Keine Stellen ausserhalb der Registry', json_encode($json, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        // Frist aus der Konfiguration
        config(['outbox.retention_delivered_days' => 45]);
        $this->assertStringContainsString('nach 45 Tagen gelöscht', SubjectAccessReport::learnerNoMessagesNotice());
    }

    public function test_pdf_ohne_temporaere_datei(): void
    {
        $this->signInWithSubjectAccess('school_head');
        $before = $this->tempFiles();
        $response = $this->post($this->url(), $this->valid(['format' => 'pdf']))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
        $this->assertStringEndsWith('.pdf"', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame([], array_values(array_diff($this->tempFiles(), $before)), 'PDF darf keine temporären Dateien anlegen (Auflage 953)');
    }

    public function test_uebersicht_vorschau_und_uebergabe(): void
    {
        $this->signInWithSubjectAccess('school_head');
        $overview = collect($this->get($this->url())->assertOk()->inertiaProps('overview'))->keyBy('key');
        $this->assertSame(1, $overview['person']['count']);
        $this->assertSame('protected', $overview['career_measures']['status']);
        $this->assertNull($overview['career_measures']['count']);
        $this->assertFalse(DB::table('security_events')->whereIn('action', ['career_events.read', 'career_measures.read'])->exists());

        $preview = $this->postJson($this->url().'/vorschau', $this->valid())->assertOk();
        $this->assertTrue(DB::table('security_events')->where('action', 'career_measures.read')->exists());
        $previewed = DB::table('security_events')->where('action', 'subject_access.previewed')->sole();
        $this->assertStringContainsString($this->learner->id, (string) $previewed->details);
        $this->assertStringNotContainsString('Laufbahnkind', (string) $previewed->details);
        $file = $this->decode($this->post($this->url(), $this->valid())->assertOk());
        $this->assertSame($file['categories'], $preview->json('categories'));
        $this->assertCount($overview['career']['count'], $file['categories'][1]['entries']);

        $entry = $this->get($this->url())->inertiaProps('handovers.0');
        $this->assertSame('Lernende Person', $entry['subject']);
        $this->post($this->url().'/uebergabe', ['export' => $entry['id'], 'handed_over_on' => $entry['created_on'], 'method' => 'registered_mail'])
            ->assertSessionHasNoErrors();
        $this->assertSame('eingeschrieben gesendet', $this->get($this->url())->inertiaProps('handovers.0.method'));
    }

    public function test_vorschau_und_uebergabe_nur_mit_zusatzrolle_und_zweitem_faktor(): void
    {
        $this->signIn('school_head');
        $this->postJson($this->url().'/vorschau', $this->valid())->assertForbidden();
        $this->postJson($this->url().'/uebergabe', [])->assertForbidden();
        $this->signInWithSubjectAccess('school_head');
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subDay()->getTimestamp()]);
        $this->postJson($this->url().'/vorschau', $this->valid())->assertStatus(423);
        $this->postJson($this->url().'/uebergabe', [])->assertStatus(423);
    }

    /** @return array<string, mixed> */
    private function exportEvent(): array
    {
        $event = DB::table('security_events')->where('action', 'subject_access.exported')->orderByDesc('id')->first();
        $this->assertNotNull($event);
        $details = json_decode((string) $event->details, true);
        $this->assertIsArray($details);

        return $details;
    }

    private function signInWithSubjectAccess(string $role): User
    {
        $user = User::factory()->role($role)->subjectAccess()->withTwoFactor()->create();
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);

        return $user;
    }

    private function url(): string
    {
        return '/verwaltung/schullaufbahn/'.$this->learner->id.'/auskunft';
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function valid(array $overrides = []): array
    {
        return $overrides + [
            'requester' => 'learner',
            'format' => 'json',
            'reference' => 'DS-2027/4',
            'confirmed' => '1',
            'authority_confirmed' => '1',
        ];
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return array<string, mixed>
     */
    private function decode(TestResponse $response): array
    {
        $json = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($json);

        return $json;
    }

    /**
     * Dateien im Temp-Verzeichnis (wie SubjectAccessTest::tempFiles, ohne Demo-Vorlagen anderer Tests).
     *
     * @return list<string>
     */
    private function tempFiles(): array
    {
        $files = [];
        $dirs = array_unique(array_map(fn (string $dir): string => rtrim($dir, '/'), [sys_get_temp_dir(), defined('K_PATH_CACHE') ? (string) constant('K_PATH_CACHE') : sys_get_temp_dir()]));
        foreach ($dirs as $dir) {
            foreach (glob($dir.'/*') ?: [] as $file) {
                // runc-process…: Prüfung des Datenbank-Containers auf dem CI-Runner, nicht aus der Anwendung
                if (! str_starts_with(basename($file), 'registry-demo-') && ! str_starts_with(basename($file), 'runc-process')) {
                    $files[$file] = true;
                }
            }
        }
        ksort($files);

        return array_keys($files);
    }
}
