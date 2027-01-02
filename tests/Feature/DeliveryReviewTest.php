<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Mail\RoleRequestMail;
use App\Models\DeliveredStudent;
use App\Models\DeliveryReviewGrant;
use App\Models\ImportRun;
use App\Models\MunicipalityDelivery;
use App\Models\ParentAccess;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Testing\TestMode;
use App\Transition\Delivery\DeliveredState;
use App\Transition\Delivery\DeliveryFields;
use App\Transition\Delivery\DeliveryReviews;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\Process\NotEnteringService;
use App\Transition\SubjectAccess\SubjectAccessReport;
use EduKSX\Core\Auth\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Geschützte Angaben und Excel-Dateien in den Listen der Primarschulgemeinde (#1031, DB-Standard RS12, Auflagen 2723–2733): je Konto,
 * Lieferung und Gruppe zu zweit freigegeben, je Abruf neu bestätigt. Alle Angaben sind erfunden.
 */
class DeliveryReviewTest extends TestCase
{
    use RefreshDatabase;

    protected const PERSONA_DENIAL = 'Testpersonen';

    protected TransitionRound $round;

    protected SendingMunicipality $municipality;

    protected MunicipalityDelivery $delivery;

    protected TransitionStudent $student;

    protected User $office;

    protected User $admin;

    protected User $second;

    protected string $ahv;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->ahv = StudentsWithoutClassTest::validSocialSecurityNumber();
        $this->round = TransitionRound::factory()->open()->create(['school_year_start' => 2027]);
        $this->municipality = SendingMunicipality::factory()->create(['name' => 'Primarschule Beispielhausen', 'contact_email' => 'schulverwaltung@beispielhausen.example']);
        $school = SendingSchool::factory()->create(['sending_municipality_id' => $this->municipality->id, 'name' => 'Schulhaus Lindenhof']);
        $class = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $school->id, 'name' => '6a']);
        $this->office = $this->officeOf($this->municipality, 'p.meier@beispielhausen.example');
        $this->delivery = $this->deliveryOf($this->municipality, $this->office);
        $this->admin = User::factory()->withTwoFactor()->create(['role' => 'admin']);
        $this->second = User::factory()->withTwoFactor()->create(['role' => 'school_head']);
        $this->student = TransitionStudent::factory()->create(['transition_class_id' => $class->id, 'transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->municipality->id,
            'family_name' => 'Sonnenberg', 'given_name' => 'Lia', 'social_security_number' => null, 'nationality_code' => 'CH']);
        $this->deliver([]);
    }

    /** Ohne Recht, Benutzer zu verwalten. */
    protected function demote(User $user): void
    {
        $user->forceFill(['role' => 'reader'])->save();
    }

    /** @param  array<string, mixed>  $more */
    protected function staff(string $role, array $more = []): User
    {
        return User::factory()->withTwoFactor()->create(['role' => $role] + $more);
    }

    protected function officeOf(SendingMunicipality $municipality, string $email): User
    {
        $office = User::factory()->withTwoFactor()->make(['email' => $email, 'role' => 'primary_office']);
        $office->forceFill(['sending_municipality_id' => $municipality->id, 'last_login_on' => today()])->save();

        return $office;
    }

    protected function deliveryOf(SendingMunicipality $municipality, User $office): MunicipalityDelivery
    {
        $delivery = new MunicipalityDelivery(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $municipality->id]);
        $delivery->forceFill(['due_on' => now()->addDays(10)->toDateString(), 'invited_at' => now(), 'invited_user_id' => $office->id])->save();

        return $delivery;
    }

    /** @param  array<string, string>  $more  wie aus der Datei der Gemeinde */
    protected function deliver(array $more): void
    {
        DeliveryFields::record(fn () => DeliveredState::recording($this->round->id, $this->municipality->id)?->created($this->student, $more + [
            'family_name' => 'Sonnenberg', 'given_name' => 'Lia', 'born_on' => '2015-04-12', 'phone' => '000 000 00 00', 'previous_school_location' => 'Vorjahresort',
            'social_security_number' => $this->ahv, 'isr' => 'yes', 'religion' => 'erfundene Konfession', 'allergies' => 'Erdnüsse', 'remarks' => 'Bemerkung mit Ort', 'external_school' => 'Externe Musterschule',
            'nationality_code' => 'PT', 'place_of_origin' => 'Musterort', 'first_language_code' => 'pt', 'residence_permit' => 'B', 'guardian1_authority' => 'none',
        ]));
    }

    protected function enter(User $user): static
    {
        $user->refresh();
        $this->flushSession()->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);

        return $this;
    }

    /** @param  list<string>  $groups */
    protected function grant(array $groups, ?User $office = null, ?MunicipalityDelivery $delivery = null): DeliveryReviewGrant
    {
        $office ??= $this->office;
        $reviews = app(DeliveryReviews::class);
        $grant = $reviews->request($this->admin, $office, $delivery ?? $this->delivery, $groups, 'GV-12');
        $reviews->approve($this->second, $grant);

        return $grant->refresh();
    }

    /** @param  array<string, mixed>  $body */
    protected function fetch(string $path, array $body = []): TestResponse
    {
        return $this->postJson('/primar/einschulungen/'.$this->round->id.'/listen/'.$path, $body);
    }

    /**
     * Mit neuer Bestätigung.
     *
     * @param  array<string, mixed>  $body
     */
    protected function confirmed(string $path, array $body = [], ?User $user = null): TestResponse
    {
        $user ??= $this->office;
        $question = $this->fetch($path, $body)->assertStatus(423);
        $this->assertStringNotContainsString($this->ahv, (string) $question->getContent());
        $user->refresh()->forceFill(['two_factor_last_step' => null])->save();
        $this->postJson((string) $question->json('url'), ['code' => Totp::code((string) $user->two_factor_secret)])->assertNoContent();

        return $this->fetch($path, $body);
    }

    protected function sheet(TestResponse $response): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'liste-');
        file_put_contents($path, (string) $response->assertOk()->getContent());
        $zip = new \ZipArchive;
        $zip->open($path);
        $xml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($path);

        return $xml;
    }

    public function test_geschuetzte_angaben_liegen_getrennt_und_verschluesselt(): void
    {
        $entry = DeliveredStudent::query()->sole();
        $this->assertArrayNotHasKey('social_security_number', $entry->payload);
        $this->assertSame($this->ahv, $entry->protected_payload['social_security_number'] ?? null);
        $all = (string) json_encode([$entry->payload, $entry->protected_payload]);
        foreach (['residence_permit', 'authority'] as $never) {
            $this->assertStringNotContainsString($never, $all);
        }
        $this->assertStringNotContainsString('Erdnüsse', (string) DB::table('delivered_students')->value('protected_payload'));
        $this->assertArrayNotHasKey('protected_payload', $entry->toArray());

        // der normale Abruf lädt die Spalte nicht
        $this->enter($this->office);
        $seen = [];
        DB::listen(function ($query) use (&$seen): void {
            $seen[] = $query->sql;
        });
        $this->assertStringNotContainsString($this->ahv, (string) $this->fetch('lernende')->assertOk()->getContent());
        $this->assertSame([], array_filter($seen, fn (string $sql): bool => str_contains($sql, 'protected_payload') || str_contains($sql, 'select * from "delivered_students"')));
    }

    public function test_leere_eingabe_laesst_die_ahv_nummer_und_ein_erneuter_import_fuellt_nur_leeres(): void
    {
        $state = fn () => DeliveredState::recording($this->round->id, $this->municipality->id);
        DeliveryFields::record(fn () => $state()?->changed($this->student, ['phone' => '000 111 11 11', 'nationality_code' => null]));
        $secret = DeliveredStudent::query()->sole()->protected_payload ?? [];
        $this->assertSame($this->ahv, $secret['social_security_number']);
        $this->assertArrayNotHasKey('nationality_code', $secret);

        DeliveryFields::record(fn () => $state()?->repeated($this->student, ['family_name' => 'Sonnenberg', 'given_name' => 'Lia', 'born_on' => '2015-04-12', 'religion' => 'andere', 'medication' => 'Inhalator', 'nationality_code' => 'IT']));
        $secret = DeliveredStudent::query()->sole()->protected_payload ?? [];
        $this->assertSame(['erfundene Konfession', 'Inhalator', 'IT'], [$secret['religion'], $secret['medication'], $secret['nationality_code']]);
    }

    public function test_ohne_freigabe_keine_geschuetzten_angaben_und_keine_datei(): void
    {
        $this->enter($this->office);
        foreach (['lernende/geschuetzt' => [], 'lernende/excel' => ['groups' => []], 'personal/excel' => []] as $path => $body) {
            $this->fetch($path, $body)->assertForbidden();
        }
        // offener Antrag zählt nicht
        $grant = app(DeliveryReviews::class)->request($this->admin, $this->office, $this->delivery, ['ahv', 'export'], 'GV-12');
        $this->fetch('lernende/geschuetzt')->assertForbidden();
        $grant->forceFill(['status' => 'approved', 'decided_at' => now()])->save();
        $this->fetch('lernende/geschuetzt')->assertStatus(423);
    }

    public function test_anzeige_nur_freigegebener_gruppen_nach_neuer_bestaetigung(): void
    {
        $this->grant(['ahv', 'origins']);
        $this->enter($this->office);
        $this->get('/primar/gemeinde')->assertInertia(fn (AssertableInertia $p) => $p->where('lists.0.rights', ['ahv', 'origins']));
        $response = $this->confirmed('lernende/geschuetzt')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(['social_security_number', 'nationality', 'place_of_origin', 'origin_country'], array_column($response->json('columns'), 'key'));
        $this->assertSame([$this->ahv, 'Portugal', 'Musterort'], [$response->json('rows.0.social_security_number'), $response->json('rows.0.nationality'), $response->json('rows.0.place_of_origin')]);
        $this->assertStringNotContainsString('Erdnüsse', (string) $response->getContent());
        // jede Bestätigung gilt einmal
        $this->fetch('lernende/geschuetzt')->assertStatus(423);
        // und nur für diesen Zweck
        $this->fetch('lernende/excel', ['groups' => []])->assertForbidden();

        $log = json_decode((string) DB::table('security_events')->where('action', 'delivery_lists.students_read')->orderByDesc('id')->value('details'), true);
        $this->assertSame(['list', ['ahv', 'origins'], [$this->student->id]], [$log['context'], $log['groups'], $log['student_ids']]);
    }

    public function test_bestaetigung_fuer_anderen_zweck_gilt_nicht(): void
    {
        $this->grant(['ahv', 'special', 'export']);
        $this->enter($this->office);
        $question = $this->fetch('lernende/geschuetzt')->assertStatus(423);
        $this->office->refresh()->forceFill(['two_factor_last_step' => null])->save();
        $this->postJson((string) $question->json('url'), ['code' => Totp::code((string) $this->office->two_factor_secret)])->assertNoContent();
        $this->fetch('lernende/excel', ['groups' => ['ahv']])->assertStatus(423);
        $this->fetch('personal/excel')->assertStatus(423);
    }

    public function test_excel_datei_mit_einzeln_gewaehlten_gruppen(): void
    {
        $this->deliver(['allergies' => '=1+1']);
        $this->grant(['ahv', 'special', 'export']);
        $this->enter($this->office);
        $response = $this->confirmed('lernende/excel', ['groups' => []]);
        $this->assertSame('attachment; filename="lernende-sj-27-28.xlsx"', $response->headers->get('Content-Disposition'));
        $this->assertSame('no-store, private', $response->headers->get('Cache-Control'));
        $plain = $this->sheet($response);
        $this->assertStringContainsString('Sonnenberg', $plain);
        $this->assertStringNotContainsString($this->ahv, $plain);

        $special = $this->sheet($this->confirmed('lernende/excel', ['groups' => ['special']]));
        $this->assertStringContainsString('erfundene Konfession', $special);
        $this->assertStringContainsString('>=1+1</t>', $special);
        $this->assertStringNotContainsString('<f>', $special);
        $this->assertStringNotContainsString($this->ahv, $special);
        // nicht freigegebene oder unbekannte Gruppe
        $this->fetch('lernende/excel', ['groups' => ['origins']])->assertForbidden();
        $this->fetch('lernende/excel', ['groups' => ['payload']])->assertUnprocessable();

        $this->assertStringContainsString($this->office->email, $this->sheet($this->confirmed('personal/excel')));
        $contexts = DB::table('security_events')->whereIn('action', ['delivery_lists.students_read', 'delivery_lists.staff_read'])->pluck('details')->map(fn (string $d): string => json_decode($d, true)['context'])->all();
        $this->assertSame(['export', 'export', 'export'], $contexts);
    }

    public function test_schutz_der_kontakte_leert_auch_freitexte_und_schule(): void
    {
        $this->grant(['special']);
        $this->student->forceFill(['contact_protected_at' => now()])->save();
        $this->enter($this->office);
        $this->assertNull($this->fetch('lernende')->json('rows.0.previous_school_location'));
        $row = $this->confirmed('lernende/geschuetzt')->assertOk()->json('rows.0');
        $this->assertSame([null, null, 'Erdnüsse'], [$row['external_school'], $row['remarks'], $row['allergies']]);
        $this->assertStringNotContainsString('contact', (string) DB::table('security_events')->where('action', 'delivery_lists.students_read')->pluck('details')->toJson());

        // «nicht eintretend» löscht den Vermerk: Die Kopie bleibt ohne diese Angaben, der Rest bis zum Abschluss
        app(NotEnteringService::class)->mark($this->student->refresh());
        $secret = DeliveredStudent::query()->sole()->protected_payload ?? [];
        $this->assertSame([$this->ahv, false, false], [$secret['social_security_number'], isset($secret['remarks']), isset($secret['external_school'])]);
        $this->deliverAgain();
        $this->assertArrayNotHasKey('remarks', DeliveredStudent::query()->sole()->protected_payload ?? []);
    }

    protected function deliverAgain(): void
    {
        DeliveryFields::record(fn () => DeliveredState::recording($this->round->id, $this->municipality->id)?->changed($this->student->refresh(), ['remarks' => 'wieder mit Ort']));
    }

    public function test_beantragen_und_zu_zweit_bestaetigen(): void
    {
        config(['registry.accounts.school_head_email' => 'schulleitung@sek.example']);
        $base = '/verwaltung/schulen/'.$this->municipality->id.'/freigaben';
        $this->enter($this->admin)->get($base)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('verwaltung/schulen/freigaben')->has('groups', 5)->where('deliveries.0.accounts.0.blocked', null)->has('grants', 0));
        $data = ['delivery_id' => $this->delivery->id, 'user_id' => $this->office->id, 'groups' => ['ahv'], 'mandate_reference' => 'GV-12', 'identity' => true];
        $this->post($base, ['groups' => [], 'identity' => false, 'mandate_reference' => 'Meier'] + $data)->assertSessionHasErrors(['groups', 'identity', 'mandate_reference']);
        $this->post($base, $data)->assertSessionHasNoErrors();
        $this->post($base, $data)->assertSessionHasErrors('user_id');   // höchstens ein offener Antrag
        $grant = DeliveryReviewGrant::query()->sole();
        Mail::assertQueued(RoleRequestMail::class, fn (RoleRequestMail $m): bool => $m->hasTo($this->office->email) && $m->kind === 'requested');
        Mail::assertQueued(RoleRequestMail::class, fn (RoleRequestMail $m): bool => $m->hasTo('schulleitung@sek.example'));

        // nie die antragstellende Person, nie jemand aus der Gemeinde
        $approve = '/admin/rollenantraege/freigabe/'.$grant->id.'/bestaetigen';
        $this->post($approve)->assertSessionHasErrors('request');
        $this->enter($this->office)->post($approve)->assertForbidden();
        $this->get($base)->assertForbidden();
        $this->second->forceFill(['role_changed_at' => now()->subDay()])->save();
        $this->enter($this->second)->post($approve)->assertSessionHasErrors('request');
        $this->second->forceFill(['role_changed_at' => null])->save();
        $this->enter($this->second)->get('/admin/rollenantraege')->assertInertia(fn (AssertableInertia $p) => $p->where('reviewRequests.0.can_approve', true)->where('reviewRequests.0.municipality', 'Primarschule Beispielhausen'));
        $this->post($approve)->assertSessionHasNoErrors();
        $this->assertSame(['ahv'], DeliveryReviews::rights($this->office->refresh(), $this->delivery->refresh()));
        $this->post($approve)->assertSessionHasErrors('request');

        // eine Person genügt zum Beenden
        $this->enter($this->admin)->delete($base.'/'.$grant->id)->assertSessionHasNoErrors();
        $this->assertSame([], DeliveryReviews::rights($this->office, $this->delivery));
        $steps = DB::table('security_events')->where('action', 'like', 'delivery_reviews.%')->orderBy('id')->get();
        $this->assertSame(['delivery_reviews.requested', 'delivery_reviews.approved', 'delivery_reviews.ended'], $steps->pluck('action')->all());
        $this->assertStringNotContainsString($this->office->name, $steps->toJson());
    }

    public function test_zweiter_faktor_muss_frisch_sein(): void
    {
        $this->enter($this->admin);
        $this->travel(11)->minutes();
        $this->post('/verwaltung/schulen/'.$this->municipality->id.'/freigaben', [])->assertRedirect('/admin/bestaetigen');
        $this->assertSame(0, DeliveryReviewGrant::query()->count());
    }

    public function test_antrag_verfaellt_ablehnen_und_antragstellende_person_gesperrt(): void
    {
        $reviews = app(DeliveryReviews::class);
        $first = $reviews->request($this->admin, $this->office, $this->delivery, ['ahv'], 'GV-12');
        $this->travel(8)->days();
        $this->enter($this->second)->post('/admin/rollenantraege/freigabe/'.$first->id.'/bestaetigen')->assertSessionHasErrors('request');
        $second = $reviews->request($this->admin, $this->office, $this->delivery->refresh(), ['ahv'], 'GV-13');
        $this->assertSame('expired', $first->refresh()->status);
        $reviews->reject($this->second, $second);
        $this->assertSame('rejected', $second->refresh()->status);
        $third = $reviews->request($this->admin, $this->office, $this->delivery, ['ahv'], 'GV-14');
        $this->demote($this->admin);
        $this->enter($this->second)->post('/admin/rollenantraege/freigabe/'.$third->id.'/bestaetigen')->assertSessionHasErrors('request');
        $this->assertSame([], DeliveryReviews::rights($this->office, $this->delivery));
    }

    public function test_kontaktschutz_entfernt_die_angaben_dauerhaft_aus_der_kopie(): void
    {
        $guardian = TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1]);
        $sources = [
            fn () => $this->student->forceFill(['contact_protected_at' => now()])->save(),
            fn () => $guardian->forceFill(['no_delivery_at' => now()])->save(),
            fn () => (new ParentAccess)->forceFill(['transition_student_id' => $this->student->id, 'transition_guardian_id' => $guardian->id, 'no_access_at' => now()])->save(),
        ];
        foreach ($sources as $index => $set) {
            DeliveredStudent::query()->delete();
            $this->deliver([]);
            $this->assertSame('Externe Musterschule', DeliveredStudent::query()->sole()->protected_payload['external_school'] ?? null, (string) $index);
            $set();
            $entry = DeliveredStudent::query()->sole();
            $stored = (string) json_encode([$entry->payload, $entry->protected_payload]);
            foreach (['Externe Musterschule', 'Bemerkung mit Ort', 'Vorjahresort', '000 000 00 00'] as $value) {
                $this->assertStringNotContainsString($value, $stored, $index.' '.$value);
            }
            $this->assertStringContainsString($this->ahv, $stored);
            // Vermerk weg, damit die nächste Quelle allein wirkt
            DB::table('transition_students')->update(['contact_protected_at' => null]);
            DB::table('transition_guardians')->update(['no_delivery_at' => null]);
            $this->student->refresh();
        }
    }

    public function test_testpersonen_entscheiden_nicht_ueber_echte_konten(): void
    {
        config(['registry.test_mode.enabled' => true]);
        $persona = $this->staff('school_head', ['email' => 'leitung@'.TestMode::PERSONA_DOMAIN, 'is_test_persona' => true]);
        $grant = $this->grant(['ahv']);
        $pending = app(DeliveryReviews::class)->request($this->admin, $this->officeOf($this->municipality, 'b.huber@beispielhausen.example'), $this->delivery, ['ahv'], 'GV-15');
        foreach ([fn () => app(DeliveryReviews::class)->end($persona, $grant), fn () => app(DeliveryReviews::class)->reject($persona, $pending)] as $step) {
            try {
                $step();
                $this->fail('Testperson durfte entscheiden');
            } catch (ValidationException $e) {
                $this->assertStringContainsString(static::PERSONA_DENIAL, $e->getMessage());
            }
        }
        $this->assertSame(['approved', 'pending'], [$grant->refresh()->status, $pending->refresh()->status]);
    }

    public function test_freigabe_gilt_nur_fuer_diese_lieferung_und_dieses_konto(): void
    {
        $other = SendingMunicipality::factory()->create(['name' => 'Primarschule Musterdorf', 'contact_email' => 'info@musterdorf.example']);
        $foreign = $this->officeOf($other, 'office@musterdorf.example');
        $foreignDelivery = $this->deliveryOf($other, $foreign);
        $colleague = $this->officeOf($this->municipality, 'b.huber@beispielhausen.example');
        $this->grant(['ahv']);
        $this->assertSame([], DeliveryReviews::rights($colleague, $this->delivery));
        $this->assertSame([], DeliveryReviews::rights($foreign, $this->delivery));
        $this->assertSame([], DeliveryReviews::rights($this->office->refresh(), $foreignDelivery));
        $this->enter($foreign)->fetch('lernende/geschuetzt')->assertForbidden();

        // die Anfrage einer Gemeinde nennt das Konto oder die Lieferung einer anderen
        $this->enter($this->admin)->post('/verwaltung/schulen/'.$this->municipality->id.'/freigaben', ['delivery_id' => $foreignDelivery->id, 'user_id' => $foreign->id, 'groups' => ['ahv'], 'mandate_reference' => 'GV-12', 'identity' => true])
            ->assertSessionHasErrors(['delivery_id', 'user_id']);
        $grant = DeliveryReviewGrant::query()->sole();
        $this->delete('/verwaltung/schulen/'.$other->id.'/freigaben/'.$grant->id)->assertNotFound();
    }

    public function test_jede_aenderung_am_zugang_beendet_die_freigabe_endgueltig(): void
    {
        $changes = [
            fn (User $u) => $u->forceFill(['disabled_at' => now()])->save(),
            fn (User $u) => $u->forceFill(['password' => 'Neues-Passwort-2027!'])->save(),
            fn (User $u) => $u->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save(),
            fn (User $u) => $u->forceFill(['role' => 'primary_office_admin'])->save(),
            fn (User $u) => $u->forceFill(['sending_municipality_id' => SendingMunicipality::factory()->create(['name' => 'Primarschule Musterdorf'])->id])->save(),
            fn (User $u) => $u->forceFill(['email' => 'andere@beispielhausen.example'])->save(),
        ];
        foreach ($changes as $index => $change) {
            $user = $this->officeOf($this->municipality, "konto{$index}@beispielhausen.example");
            $before = $user->getAttributes();
            $grant = $this->grant(['ahv'], $user);
            $this->assertSame(['ahv'], DeliveryReviews::rights($user->refresh(), $this->delivery), (string) $index);
            $change($user);
            $this->assertSame(['ended', 'account'], [$grant->refresh()->status, $grant->end_reason], (string) $index);
            // zurückgestellt: lebt nicht wieder auf
            DB::table('users')->where('id', $user->id)->update(array_intersect_key($before, array_flip(['role', 'sending_municipality_id', 'disabled_at', 'two_factor_secret', 'two_factor_confirmed_at'])) + ['disabled_at' => null]);
            $this->assertSame([], DeliveryReviews::rights($user->refresh(), $this->delivery));
        }
    }

    public function test_abruf_beendet_eine_freigabe_ohne_gueltiges_konto(): void
    {
        $grant = $this->grant(['ahv']);
        DB::table('users')->where('id', $this->office->id)->update(['two_factor_confirmed_at' => null]);   // an den Modellen vorbei
        $this->assertSame([], DeliveryReviews::rights($this->office->refresh(), $this->delivery));
        $this->assertSame('ended', $grant->refresh()->status);
    }

    public function test_freigabe_endet_mit_der_lieferung_und_lebt_beim_oeffnen_nicht_auf(): void
    {
        $grant = $this->grant(['ahv']);
        $open = app(DeliveryReviews::class)->request($this->admin, $this->officeOf($this->municipality, 'b.huber@beispielhausen.example'), $this->delivery, ['ahv'], 'GV-15');
        $this->delivery->forceFill(['delivered_at' => now()])->save();
        TransitionStudent::query()->delete();   // ohne offene BISTA-Lücken
        $this->enter($this->office)->post('/primar/einschulungen/'.$this->round->id.'/abschliessen')->assertSessionHasNoErrors();
        $this->assertSame(['ended', 'expired'], [$grant->refresh()->status, $open->refresh()->status]);
        $this->fetch('lernende/geschuetzt')->assertNotFound();
        $run = ImportRun::factory()->create(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->municipality->id]);
        MunicipalityDeliveries::reopenAfterImport($run, $this->office);
        $this->fetch('lernende/geschuetzt')->assertForbidden();
    }

    public function test_taeglicher_lauf_beendet_und_raeumt_auf(): void
    {
        $grant = $this->grant(['ahv']);
        config(['registry.features.delivery_lists_protected' => false]);
        $this->artisan('registry:lieferungen-abschliessen')->assertSuccessful();
        $this->assertSame(['ended', 'switched_off'], [$grant->refresh()->status, $grant->end_reason]);
        $entry = DeliveredStudent::query()->sole();
        $this->assertNull($entry->protected_payload);
        $this->assertSame('Sonnenberg', $entry->payload['family_name']);

        $this->travel(364)->days();
        $this->artisan('registry:rollenantraege-aufraeumen')->assertSuccessful();
        $this->assertSame(1, DeliveryReviewGrant::query()->count());
        $this->travel(2)->days();
        $this->artisan('registry:rollenantraege-aufraeumen')->assertSuccessful();
        $this->assertSame(0, DeliveryReviewGrant::query()->count());
    }

    public function test_zweiter_schalter_aus_sperrt_alles_und_speichert_nichts(): void
    {
        $this->grant(['ahv', 'export']);
        config(['registry.features.delivery_lists_protected' => false]);
        $this->enter($this->office);
        $this->fetch('lernende')->assertOk();
        foreach (['lernende/geschuetzt', 'lernende/excel', 'personal/excel'] as $path) {
            $this->fetch($path, ['groups' => []])->assertNotFound();
        }
        $this->enter($this->admin)->get('/verwaltung/schulen/'.$this->municipality->id.'/freigaben')->assertNotFound();
        DeliveredStudent::query()->delete();
        $this->deliver([]);
        $this->assertNull(DeliveredStudent::query()->sole()->protected_payload);
        // ohne die Listen wirkt der zweite Schalter nicht
        config(['registry.features.delivery_lists' => false, 'registry.features.delivery_lists_protected' => true]);
        $this->assertSame([], DeliveryReviews::rights($this->office, $this->delivery));
    }

    public function test_auskunft_nennt_geschuetzte_angaben_nach_den_rechten(): void
    {
        $report = fn (User $user): array => collect(SubjectAccessReport::forStudent($user, $this->student->refresh(), SubjectAccessReport::REQUESTER_STUDENT, 'AUS-1', false)['categories'])->keyBy('key')->all();
        $admin = $report($this->admin);
        $this->assertStringNotContainsString($this->ahv, (string) json_encode($admin));
        $this->assertSame('omitted', $admin['ahv']['status']);

        $secretariat = $report($this->staff('secretariat'));
        $this->assertStringContainsString('Gelieferter Stand der Primarschule: AHV-Nummer', (string) json_encode($secretariat['ahv'], JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString($this->ahv, (string) json_encode($secretariat['ahv']));
        $this->assertStringContainsString('Erdnüsse', (string) json_encode($secretariat['special_details'], JSON_UNESCAPED_UNICODE));
    }
}
