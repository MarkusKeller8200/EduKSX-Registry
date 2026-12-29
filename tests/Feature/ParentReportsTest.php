<?php

namespace Tests\Feature;

use App\Http\Controllers\Eltern\DetailsController;
use App\Mail\ParentAddressNoticeMail;
use App\Models\EmailDispatch;
use App\Models\ParentAccess;
use App\Models\ParentReportItem;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormPdf;
use App\Transition\Form\ReviewState;
use App\Transition\Parents\Access\EmailConfirmations;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\ChildAddress;
use App\Transition\Parents\Reports\ParentReports;
use App\Transition\Process\NotEnteringService;
use App\Transition\Reminders;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Personalien bestätigen oder Korrektur melden (#225, Paket E2, Auflagen 737, 738, 741, 742): Allowlist der Props,
 * Meldungen nur als Meldung (Personalien unverändert bis zur Übernahme, nicht im PDF), Wert verschlüsselt und beim
 * Entscheid geleert, zweite Person, neue Adresse unbestätigt, Rechte, KLP nur Stand, Löschen. Nur erfundene Daten.
 */
final class ParentReportsTest extends TestCase
{
    use ParentAccessFixtures, RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->student->forceFill(['street_address' => 'Musterweg 1', 'postal_code' => '9999', 'locality' => 'Testdorf', 'phone' => '+41 44 000 00 00'])->save();
        $this->createGuardians();
        // Mutter wohnt beim Kind (gleiche Adresse, andere Schreibweise); Vater ohne Adresse in der Gemeindeliste
        $this->mother->forceFill(['details' => ['street_address' => 'Musterweg  1', 'postal_code' => '9999']])->save();
    }

    private function access(?TransitionGuardian $guardian = null): ParentAccess
    {
        return ParentAccess::query()->where('transition_guardian_id', ($guardian ?? $this->mother)->id)->firstOrFail();
    }

    /** @return list<string> */
    private function openIds(): array
    {
        return array_values(ParentReportItem::query()->where('status', 'open')->pluck('id')->all());
    }

    /** @return array<string, mixed> Props der Seite «Angaben», nur erlaubte */
    private function details(): array
    {
        return $this->assertParentProps($this->get('/eltern/angaben')->assertOk(), DetailsController::PROPS);
    }

    /** @param array<string, mixed> $props */
    private function detail(array $props, string $field, string $target = 'student'): ?string
    {
        return collect($props['areas'])->flatMap(fn (array $a): array => $a['rows'])->where('target', $target)->where('field', $field)->sole()['value'];
    }

    public function test_angaben_nur_allowlist_ohne_ahv_und_ohne_andere_person(): void
    {
        $this->signInParent();
        $response = $this->get('/eltern/angaben')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('eltern/angaben')
            ->where('other_person', ['recorded' => true, 'name' => null, 'email' => null])
            ->where('can_report_second', false));
        $props = $this->assertParentProps($response, DetailsController::PROPS);
        $this->assertSame('Bärtschi', $this->detail($props, 'family_name'));
        $this->assertSame('Musterweg 1', $this->detail($props, 'street_address'));
        $this->assertSame('erika.elternteil@eltern.example', $this->detail($props, 'email', 'guardian'));
        $json = (string) json_encode($props, JSON_UNESCAPED_UNICODE);
        $ahv = (string) $this->student->refresh()->social_security_number;
        $this->assertNotSame('', $ahv);
        foreach ([$ahv, 'Vaterteil', 'Emil', 'emil.vaterteil', '+41 79 000 00 02', 'Léa', 'Fremdklasse', 'division', $this->student->id, $this->class->id, $this->father->id] as $value) {
            $this->assertStringNotContainsString($value, $json, $value);
        }
    }

    public function test_adresse_des_kindes_nur_bei_gleicher_adresse(): void
    {
        $this->signInParent();
        $props = $this->details();
        $this->assertSame(['9999', 'Testdorf'], [$this->detail($props, 'postal_code'), $this->detail($props, 'locality')]);
        $this->post('/eltern/angaben/korrektur', ['target' => 'student', 'values' => ['street_address' => 'Musterweg 2']])->assertSessionHasNoErrors();

        $this->student->forceFill(['phone' => '099 111 22 33'])->save();
        $this->assertSame('099 111 22 33', $this->detail($this->details(), 'phone'));

        // Adresse der Mutter weicht ab: nichts von Adresse und Telefon des Kindes, keine Korrektur (Auflagen 751, 1247)
        $this->mother->forceFill(['details' => ['street_address' => 'Anderweg 7', 'postal_code' => '9999']])->save();
        $props = $this->details();
        $this->assertSame(['contact', 'hidden', []], [$props['areas'][1]['key'], $props['areas'][1]['status'], $props['areas'][1]['rows']]);
        $this->assertSame('Bärtschi', $this->detail($props, 'family_name'));
        $json = (string) json_encode($props, JSON_UNESCAPED_UNICODE);
        foreach (['Musterweg', 'Testdorf', '099 111 22 33'] as $value) {
            $this->assertStringNotContainsString($value, $json, $value);
        }
        foreach (['street_address', 'postal_code', 'locality', 'phone'] as $field) {
            $this->post('/eltern/angaben/korrektur', ['target' => 'student', 'values' => [$field => 'x']])->assertNotFound();
        }
        $this->post('/eltern/angaben/korrektur', ['target' => 'student', 'values' => ['given_name' => 'Zoe']])->assertSessionHasNoErrors();

        // Schreibweisen: «Str.» und «Strasse», ß, PLZ als Zahl gelten als gleich; andere PLZ nicht
        $guardian = (new TransitionGuardian)->forceFill(['details' => ['street_address' => 'Bahnhofstr. 5', 'postal_code' => 9999]]);
        $child = (new TransitionStudent)->forceFill(['street_address' => 'Bahnhofstraße 5', 'postal_code' => '9999']);
        $this->assertTrue(ChildAddress::visibleTo($guardian, $child));
        $child->forceFill(['postal_code' => '9998']);
        $this->assertFalse(ChildAddress::visibleTo($guardian, $child));

        // ohne Adresse in der Gemeindeliste: ebenfalls verborgen
        $this->mother->forceFill(['details' => null])->save();
        $this->assertSame('hidden', $this->details()['areas'][1]['status']);
    }

    public function test_schalter_aus_und_ohne_sitzung(): void
    {
        $this->get('/eltern/angaben')->assertRedirect('/eltern/abgemeldet');
        $this->post('/eltern/angaben/korrektur', ['target' => 'student', 'values' => ['given_name' => 'Zoe']])->assertRedirect('/eltern/abgemeldet');
        config(['registry.parents.enabled' => false]);
        $this->get('/eltern/angaben')->assertNotFound();
        $this->post('/eltern/angaben/bestaetigen')->assertNotFound();
        $this->signIn('secretariat');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/elternmeldungen')->assertNotFound();
        $this->get('/verwaltung/einschulung/elternmeldungen')->assertNotFound();
        $this->get('/verwaltung/einschulungen')->assertInertia(fn (AssertableInertia $page) => $page->where('auth.can', fn ($can): bool => $can['parent_reports.write'] === false));
    }

    public function test_angaben_stimmen_nur_zeitpunkt_klp_sieht_bestaetigt(): void
    {
        $this->signInParent();
        $before = $this->student->refresh()->getAttributes();
        $this->post('/eltern/angaben/bestaetigen')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull($this->access()->personal_data_confirmed_at);
        $this->assertSame(0, ParentReportItem::query()->count());
        $this->assertSame($before['family_name'], $this->student->refresh()->getAttributes()['family_name']);

        $this->flushSession();
        $this->signInTeacher();
        $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.reports.open', false)
            ->where('students.0.reports.confirmed_on', now()->setTimezone('Europe/Zurich')->toDateString()));
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('parent_reports.confirmed_on', now()->setTimezone('Europe/Zurich')->toDateString()));
    }

    public function test_korrektur_bleibt_meldung_bis_uebernahme_und_nicht_im_pdf(): void
    {
        $this->signInParent();
        $this->post('/eltern/angaben/korrektur', ['target' => 'student', 'values' => ['family_name' => 'Bärtschi-Muster']])->assertSessionHasNoErrors();
        $this->post('/eltern/angaben/korrektur', ['target' => 'guardian', 'values' => ['mobile_phone' => '+41 79 000 00 09']])->assertSessionHasNoErrors();
        // ein zweites Mal ersetzt die offene Meldung desselben Feldes
        $this->post('/eltern/angaben/korrektur', ['target' => 'student', 'values' => ['family_name' => 'Bärtschi-Neu']])->assertSessionHasNoErrors();
        $this->assertSame(2, ParentReportItem::query()->where('status', 'open')->count());

        // Personalien unverändert, Wert nur verschlüsselt gespeichert
        $this->assertSame('Bärtschi', $this->student->refresh()->family_name);
        $this->assertSame('+41 79 000 00 01', $this->mother->refresh()->mobile_phone);
        $this->assertStringNotContainsString('Bärtschi-Neu', (string) DB::table('parent_report_items')->where('field', 'family_name')->value('new_value'));
        // Ungeprüftes geht nicht ins Formular-PDF (und damit nicht zu Escola, das das unterschriebene PDF ablegt)
        $values = app(FormPdf::class)->formValues($this->student->refresh(), true);
        $this->assertSame('Bärtschi', $values['family_name']);
        $this->assertStringNotContainsString('Bärtschi-Neu', (string) json_encode(app(FormPdf::class)->documentValues($this->student, DocumentCodes::FORM), JSON_UNESCAPED_UNICODE));

        // Eltern sehen ihre offene Meldung
        $props = $this->details();
        $this->assertSame(['submitted', 'submitted'], [$props['areas'][0]['status'], $props['areas'][3]['status']]);
        $this->assertStringContainsString('Bärtschi-Neu', (string) json_encode($props, JSON_UNESCAPED_UNICODE));

        // KLP sieht nur «Korrektur offen», keinen Inhalt
        $this->flushSession();
        $this->signInTeacher();
        $klp = $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.reports.open', true));
        $this->assertStringNotContainsString('Bärtschi-Neu', (string) json_encode($klp->viewData('page')['props'], JSON_UNESCAPED_UNICODE));
        $kind = $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page->where('parent_reports.open', true));
        $this->assertStringNotContainsString('Bärtschi-Neu', (string) json_encode($kind->viewData('page')['props'], JSON_UNESCAPED_UNICODE));

        // Sekretariat: Seite zeigt bisherigen und gemeldeten Wert; übernehmen bzw. verwerfen leert den Wert
        $this->flushSession();
        $this->signIn('secretariat');
        $this->get('/verwaltung/einschulung/elternmeldungen')->assertRedirect('/verwaltung/einschulungen/'.$this->round->id.'/elternmeldungen');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/elternmeldungen')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/runden/elternmeldungen')
            ->has('messages', 2)
            ->has('decided', 0)
            ->where('messages', fn ($messages): bool => collect($messages)->contains(fn (array $m): bool => $m['label'] === 'Name'
                && $m['changes'][0]['current'] === 'Bärtschi' && $m['changes'][0]['reported'] === 'Bärtschi-Neu'))
            ->where('navCounts.elternmeldungen', 2));
        $name = ParentReportItem::query()->where('field', 'family_name')->sole();
        $phone = ParentReportItem::query()->where('field', 'mobile_phone')->sole();
        // geprüftes Formular (#691, Auflage 1905): verworfen bleibt es geprüft, übernommen ist es erneut zu prüfen
        $form = TransitionForm::query()->firstOrNew(['transition_student_id' => $this->student->id]);
        $form->forceFill(['submitted_at' => now(), 'reviewed_at' => now()])->save();
        $this->post('/verwaltung/elternmeldungen/'.$phone->id.'/verwerfen')->assertSessionHasNoErrors();
        $this->assertSame(ReviewState::Reviewed, ReviewState::of($form->refresh()));
        $this->post('/verwaltung/elternmeldungen/'.$name->id.'/uebernehmen')->assertSessionHasNoErrors();
        $this->assertSame(ReviewState::Changed, ReviewState::of($form->refresh()));
        $this->assertSame('Bärtschi-Neu', $this->student->refresh()->family_name);
        $this->assertSame('+41 79 000 00 01', $this->mother->refresh()->mobile_phone);
        foreach ([$name, $phone] as $item) {
            $row = DB::table('parent_report_items')->where('id', $item->id)->first();
            $this->assertNull($row->new_value);
            $this->assertNotNull($row->decided_at);
        }
        $this->assertSame('accepted', $name->refresh()->status);
        $this->assertSame('rejected', $phone->refresh()->status);
        // nochmals entscheiden geht nicht
        $this->post('/verwaltung/elternmeldungen/'.$name->id.'/verwerfen')->assertSessionHasErrors('report');
        // Protokoll ohne Werte
        $log = (string) DB::table('security_events')->where('action', 'like', 'parent_report.%')->pluck('details')->implode(' ');
        $this->assertStringNotContainsString('Bärtschi-Neu', $log);
        $this->assertStringNotContainsString('+41 79 000 00 09', $log);
    }

    public function test_feld_allowlist_und_pruefung(): void
    {
        $this->signInParent();
        // nie K5, Abteilung, interne Felder oder Ziel «zweite Person» über die Korrektur; die AHV-Nummer nicht, wenn sie erfasst ist
        foreach (['social_security_number', 'division', 'special_attention', 'allergies', 'title', 'external_ref', 'custody'] as $field) {
            $this->post('/eltern/angaben/korrektur', ['target' => 'student', 'values' => [$field => 'x']])->assertNotFound();
        }
        $this->post('/eltern/angaben/korrektur', ['target' => 'second_guardian', 'values' => ['last_name' => 'x']])->assertSessionHasErrors('target');
        $this->post('/eltern/angaben/korrektur', ['target' => 'guardian', 'values' => ['email' => 'keine-adresse']])->assertSessionHasErrors('values.email');
        $this->post('/eltern/angaben/korrektur', ['target' => 'student', 'values' => ['born_on' => '2099-01-01']])->assertSessionHasErrors('values.born_on');
        $this->assertSame(0, ParentReportItem::query()->count());
    }

    public function test_zweite_person_melden_und_uebernehmen(): void
    {
        $this->father->delete();
        $this->signInParent();
        $this->get('/eltern/angaben')->assertInertia(fn (AssertableInertia $page) => $page->where('other_person.recorded', false)->where('can_report_second', true));
        $this->post('/eltern/angaben/zweite-person', ['first_name' => 'Ohne'])->assertSessionHasErrors('last_name');
        $this->post('/eltern/angaben/zweite-person', ['last_name' => 'Zweitperson', 'first_name' => 'Zora', 'authority' => 'parental', 'relationship_type' => 'father', 'email' => 'zora.zweit@eltern.example', 'mobile_phone' => ''])->assertSessionHasNoErrors();
        $this->assertSame(5, ParentReportItem::query()->where('target', 'second_guardian')->count());
        // nur einmal, solange offen
        $this->post('/eltern/angaben/zweite-person', ['last_name' => 'Nochmals', 'authority' => 'parental'])->assertSessionHasErrors('second');
        $this->assertSame(1, TransitionGuardian::query()->where('transition_student_id', $this->student->id)->count());

        $this->flushSession();
        $user = $this->signIn('secretariat');
        $email = ParentReportItem::query()->where('target', 'second_guardian')->where('field', 'email')->sole();
        $this->post('/verwaltung/elternmeldungen/'.$email->id.'/uebernehmen')->assertSessionHasErrors('report');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/elternmeldungen/uebernehmen', ['items' => $this->openIds(), 'checked' => true])->assertSessionHasNoErrors();
        $second = TransitionGuardian::query()->where('transition_student_id', $this->student->id)->where('position', 2)->sole();
        $this->assertSame('Zweitperson', $second->last_name);
        $this->assertSame('Zora', $second->first_name);
        $this->assertSame('father', $second->relationship_type->value);
        $this->assertSame('zora.zweit@eltern.example', $second->email);
        $this->assertSame(0, ParentReportItem::query()->where('status', 'open')->count());
        $this->assertSame($user->id, ParentReportItem::query()->first()?->decided_by_id);
        // die neue Person hat keinen bestätigten Zugang (Double-Opt-in nötig)
        $this->assertNull(ParentAccessService::find($second));
    }

    public function test_uebernommene_neue_mail_ist_unbestaetigt(): void
    {
        $this->signInParent();
        $this->assertTrue(ParentAccessService::confirmed($this->access(), $this->mother));
        $this->post('/eltern/angaben/korrektur', ['target' => 'guardian', 'values' => ['email' => 'erika.neu@eltern.example']])->assertSessionHasNoErrors();
        $this->assertTrue(ParentAccessService::confirmed($this->access(), $this->mother->refresh()));
        app(ParentReports::class)->accept(ParentReportItem::query()->sole(), null);
        $this->assertSame('erika.neu@eltern.example', $this->mother->refresh()->email);
        $this->assertFalse(ParentAccessService::confirmed($this->access(), $this->mother));
        // Sitzung endet, weil der Zugang ohne bestätigte Adresse nicht mehr nutzbar ist
        $this->get('/eltern/angaben')->assertRedirect('/eltern/abgemeldet');
    }

    public function test_neue_mail_meldet_der_klassenlehrperson_am_morgen_ohne_angaben(): void
    {
        $this->inviteTeacher();
        $reminders = app(Reminders::class);
        $this->signInParent();
        $this->post('/eltern/angaben/korrektur', ['target' => 'guardian', 'values' => ['email' => 'erika.neu@eltern.example']])->assertSessionHasNoErrors();
        // gemeldet, aber noch nicht übernommen
        $this->assertSame(0, $reminders->sendParentAddressesDue($this->round));
        app(ParentReports::class)->accept(ParentReportItem::query()->sole(), null);
        $this->travel(1)->days();
        $this->assertSame(1, $reminders->sendParentAddressesDue($this->round));
        Mail::assertSent(ParentAddressNoticeMail::class, function (ParentAddressNoticeMail $mail): bool {
            foreach (['Bärtschi', 'Zoë', 'Erika', 'erika.neu', '6a', '#t='] as $text) {
                $this->assertStringNotContainsString($text, $mail->envelope()->subject.$mail->render());
            }

            return $mail->hasTo($this->teacher->email);
        });
        $this->assertSame('parent_new_address', EmailDispatch::query()->latest('created_at')->orderByDesc('id')->where('recipient_email', $this->teacher->email)->where('message_type', '<>', 'access_link')->value('message_type'));
        // einmal je Stand
        $this->travel(1)->days();
        $this->assertSame(0, $reminders->sendParentAddressesDue($this->round));
    }

    public function test_kein_hinweis_ohne_offene_bestaetigung(): void
    {
        $this->inviteTeacher();
        $reminders = app(Reminders::class);
        $this->signInParent();
        $this->post('/eltern/angaben/korrektur', ['target' => 'guardian', 'values' => ['email' => 'erika.neu@eltern.example']])->assertSessionHasNoErrors();
        app(ParentReports::class)->accept(ParentReportItem::query()->sole(), null);
        $access = $this->access();
        $hash = $access->email_hash;
        // inzwischen bestätigt
        $access->forceFill(['email_hash' => ParentAccessService::emailHash('erika.neu@eltern.example')])->save();
        $this->assertSame(0, $reminders->sendParentAddressesDue($this->round));
        $access->forceFill(['email_hash' => $hash])->save();
        // Bestätigung für diese Adresse schon angefordert
        $this->travel(2)->minutes();
        app(EmailConfirmations::class)->request($this->mother->refresh());
        $this->assertSame(0, $reminders->sendParentAddressesDue($this->round));
        $this->access()->forceFill(['email_hash' => $hash])->save();
        // «kein Zugang» und widerrufen
        foreach (['no_access_at', 'revoked_at'] as $field) {
            $this->access()->forceFill([$field => now()])->save();
            $this->assertSame(0, $reminders->sendParentAddressesDue($this->round), $field);
            $this->access()->forceFill([$field => null])->save();
        }
        // «keine Zustellung»
        $this->mother->refresh()->forceFill(['no_delivery_at' => now()])->save();
        $this->assertSame(0, $reminders->sendParentAddressesDue($this->round));
        $this->mother->forceFill(['no_delivery_at' => null])->save();
        config(['registry.parents.enabled' => false]);
        $this->assertSame(0, $reminders->sendParentAddressesDue($this->round));
        config(['registry.parents.enabled' => true]);
        Mail::assertNotSent(ParentAddressNoticeMail::class);
        // Gegenprobe: ohne diese Gründe geht der Hinweis hinaus
        $this->assertSame(1, $reminders->sendParentAddressesDue($this->round));
    }

    public function test_rechte_nur_sekretariat_und_admin(): void
    {
        $this->signInParent();
        $this->post('/eltern/angaben/korrektur', ['target' => 'student', 'values' => ['given_name' => 'Zoe']]);
        $item = ParentReportItem::query()->sole();
        $this->flushSession();
        $this->signIn('editor');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/elternmeldungen')->assertForbidden();
        $this->post('/verwaltung/elternmeldungen/'.$item->id.'/uebernehmen')->assertForbidden();
        $this->flushSession();
        $this->signIn('school_head');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/elternmeldungen')->assertForbidden();
        $this->flushSession();
        $this->signIn('admin');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/elternmeldungen')->assertOk();
        $this->assertSame('Zoë', $this->student->refresh()->given_name);
    }

    public function test_loeschen_nicht_eintretend_abschluss_und_frist(): void
    {
        $this->signInParent();
        $this->post('/eltern/angaben/korrektur', ['target' => 'student', 'values' => ['given_name' => 'Zoe']]);
        $this->post('/eltern/angaben/korrektur', ['target' => 'student', 'values' => ['phone' => '+41 44 000 00 09']]);
        // Frist: 30 Tage nach dem Entscheid
        app(ParentReports::class)->reject(ParentReportItem::query()->where('field', 'phone')->sole(), null);
        $this->travel(29)->days();
        $this->artisan('registry:elternmeldungen-aufraeumen')->assertSuccessful();
        $this->assertSame(2, ParentReportItem::query()->count());
        $this->travel(2)->days();
        $this->artisan('registry:elternmeldungen-aufraeumen')->assertSuccessful();
        $this->assertSame(1, ParentReportItem::query()->count(), 'offene Meldung bleibt');

        $result = app(NotEnteringService::class)->mark($this->student);
        $this->assertSame(1, $result['parent_reports']);
        $this->assertSame(0, ParentReportItem::query()->count());
    }

    public function test_abschluss_der_einschulung_loescht_meldungen(): void
    {
        ['token' => $token, 'code' => $code] = $this->prepareAccess();
        $this->loginParent($token, $code);
        $this->post('/eltern/angaben/korrektur', ['target' => 'student', 'values' => ['given_name' => 'Zoe']]);
        $this->flushSession();
        $this->signIn('admin');
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/abschliessen', ['confirm' => true, 'lock_version' => $this->round->refresh()->lock_version])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, ParentReportItem::query()->count());
    }

    public function test_offene_meldung_hoechstens_einmal_je_person_und_feld(): void
    {
        $this->signInParent();
        $this->post('/eltern/angaben/korrektur', ['target' => 'student', 'values' => ['given_name' => 'Zoe']])->assertSessionHasNoErrors();
        $this->post('/eltern/angaben/korrektur', ['target' => 'student', 'values' => ['given_name' => 'Zora']])->assertSessionHasNoErrors();
        $this->assertSame(1, ParentReportItem::query()->where('status', 'open')->count());
        // Teil-UNIQUE (DB2): eine zweite offene Zeile derselben Person für dasselbe Feld scheitert
        $item = ParentReportItem::query()->sole();
        $this->expectException(UniqueConstraintViolationException::class);
        $copy = $item->replicate();
        $copy->forceFill(['new_value' => 'Zia', 'status' => 'open'])->save();
    }

    public function test_zweite_person_gleichzeitig_gemeldet_gilt_die_erste(): void
    {
        $this->father->delete();
        $this->signInParent();
        $mother = $this->access();
        // Wettlauf nachstellen: gleich nach der ersten Prüfung meldet «die andere Person» ebenfalls eine zweite Person
        $done = false;
        DB::listen(function (QueryExecuted $query) use (&$done, $mother): void {
            if (! $done && str_contains($query->sql, 'parent_report_items') && str_contains($query->sql, 'exists')) {
                $done = true;
                $item = new ParentReportItem;
                $item->forceFill(['transition_round_id' => $this->round->id, 'transition_student_id' => $this->student->id, 'parent_access_id' => $mother->id, 'target' => 'second_guardian', 'field' => 'last_name', 'new_value' => 'Andere', 'status' => 'open'])->save();
            }
        });
        $this->post('/eltern/angaben/zweite-person', ['last_name' => 'Zweitperson', 'authority' => 'parental'])->assertSessionHasErrors('second');
        $this->assertSame(['Andere'], ParentReportItem::query()->where('target', 'second_guardian')->get()->map(fn (ParentReportItem $i) => $i->new_value)->all());
        // Teil-UNIQUE je Kind und Feld (DB2)
        $this->expectException(UniqueConstraintViolationException::class);
        $item = new ParentReportItem;
        $item->forceFill(['transition_round_id' => $this->round->id, 'transition_student_id' => $this->student->id, 'parent_access_id' => null, 'target' => 'second_guardian', 'field' => 'last_name', 'new_value' => 'Dritte', 'status' => 'open'])->save();
    }

    public function test_alle_uebernehmen_scheitert_ganz_ohne_protokoll(): void
    {
        $this->father->delete();
        $this->signInParent();
        $this->post('/eltern/angaben/korrektur', ['target' => 'student', 'values' => ['given_name' => 'Zoe']])->assertSessionHasNoErrors();
        // Meldung der zweiten Person ohne Namen: Übernehmen scheitert
        $item = new ParentReportItem;
        $item->forceFill(['transition_round_id' => $this->round->id, 'transition_student_id' => $this->student->id, 'parent_access_id' => $this->access()->id, 'target' => 'second_guardian', 'field' => 'email', 'new_value' => 'zweit@eltern.example', 'status' => 'open'])->save();
        $this->flushSession();
        $this->signIn('secretariat');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/elternmeldungen/uebernehmen', ['items' => $this->openIds(), 'checked' => true])->assertSessionHasErrors('report');
        $this->assertSame(2, ParentReportItem::query()->where('status', 'open')->count());
        $this->assertNotSame('Zoe', $this->student->refresh()->given_name);
        // Protokoll erst nach dem Commit (R10): nichts übernommen, nichts protokolliert
        $this->assertFalse(DB::table('security_events')->where('action', 'parent_report.accepted')->exists());
    }

    public function test_zweite_person_ist_eine_meldung_und_wird_als_ganzes_entschieden(): void
    {
        $this->father->delete();
        $this->signInParent();
        $report = ['last_name' => 'Zweitperson', 'first_name' => 'Zora', 'authority' => 'parental', 'relationship_type' => 'father', 'email' => 'zora.zweit@eltern.example', 'mobile_phone' => ''];
        $this->post('/eltern/angaben/zweite-person', $report)->assertSessionHasNoErrors();
        $this->flushSession();
        $this->signIn('secretariat');
        $page = '/verwaltung/einschulungen/'.$this->round->id.'/elternmeldungen';
        $url = '/verwaltung/kinder/'.$this->student->id.'/elternmeldungen/zweite-person';
        $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p
            ->has('messages', 1)
            ->where('messages.0.label', 'Zweite erziehungsberechtigte Person')
            ->where('messages.0.url', $url)
            ->where('messages.0.blocked', null)
            ->has('messages.0.changes', 5)
            ->where('messages.0.changes.0.reported', 'Zweitperson')
            ->where('navCounts.elternmeldungen', 1));

        // ablehnen: nichts erfasst, Werte geleert, ein Eintrag unter «Entschieden»
        $this->post($url.'/verwerfen', ['items' => $this->openIds()])->assertSessionHasNoErrors();
        $this->assertSame(1, TransitionGuardian::query()->where('transition_student_id', $this->student->id)->count());
        $this->assertSame(5, ParentReportItem::query()->where('status', 'rejected')->whereNull('new_value')->count());
        $this->assertSame(5, DB::table('security_events')->where('action', 'parent_report.rejected')->count());
        $this->post($url.'/uebernehmen', ['items' => [$this->student->id], 'checked' => true])->assertSessionHasErrors('report');
        $response = $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p
            ->has('messages', 0)->has('decided', 1)
            ->where('decided.0.decision', 'rejected')->where('decided.0.waiting', false)
            ->where('navCounts.elternmeldungen', 0));
        $json = (string) json_encode($response->viewData('page')['props'], JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Zweitperson', $json);
        $this->assertStringNotContainsString('decided_by', $json);

        // erneut melden und übernehmen
        ParentReportItem::query()->delete();
        $access = $this->access();
        foreach (array_filter($report) as $field => $value) {
            (new ParentReportItem)->forceFill(['transition_round_id' => $this->round->id, 'transition_student_id' => $this->student->id, 'parent_access_id' => $access->id, 'target' => 'second_guardian', 'field' => $field, 'new_value' => $value, 'status' => 'open'])->save();
        }
        $this->post($url.'/uebernehmen', ['items' => $this->openIds(), 'checked' => true])->assertSessionHasNoErrors();
        $second = TransitionGuardian::query()->where('transition_student_id', $this->student->id)->where('position', 2)->sole();
        $this->assertSame(['Zweitperson', 'Zora', 'zora.zweit@eltern.example'], [$second->last_name, $second->first_name, $second->email]);
        $this->assertSame(0, ParentReportItem::query()->where('status', 'open')->count());
    }

    public function test_zweite_person_nur_mit_angezeigtem_stand_und_freiem_platz(): void
    {
        $this->father->delete();
        $this->signInParent();
        $this->post('/eltern/angaben/zweite-person', ['last_name' => 'Zweitperson', 'first_name' => 'Zora', 'authority' => 'parental'])->assertSessionHasNoErrors();
        $this->flushSession();
        $this->signIn('secretariat');
        $url = '/verwaltung/kinder/'.$this->student->id.'/elternmeldungen/zweite-person';
        $ids = $this->openIds();
        // ohne Angabe, unvollständig oder nur ein Feld: nichts entschieden (Auflage 1783)
        $this->post($url.'/uebernehmen', [])->assertSessionHasErrors('items');
        $this->post($url.'/uebernehmen', ['items' => [$ids[0]], 'checked' => true])->assertSessionHasErrors('report');
        $this->post($url.'/verwerfen', ['items' => [$ids[0]]])->assertSessionHasErrors('report');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/elternmeldungen/uebernehmen', ['items' => [$ids[0]], 'checked' => true])->assertSessionHasErrors('report');
        $this->post('/verwaltung/elternmeldungen/'.$ids[0].'/verwerfen')->assertSessionHasErrors('report');
        $this->assertSame(3, ParentReportItem::query()->where('status', 'open')->count());

        // inzwischen zwei Personen erfasst: gesperrt mit Grund, Übernehmen scheitert ganz und ohne Protokoll
        $other = TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 2, 'last_name' => 'Andere']);
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/elternmeldungen')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('messages.0.blocked', fn (?string $reason): bool => str_contains((string) $reason, 'zwei erziehungsberechtigte Personen')));
        $this->post($url.'/uebernehmen', ['items' => $ids, 'checked' => true])->assertSessionHasErrors('report');
        $this->assertSame(3, ParentReportItem::query()->where('status', 'open')->count());
        $this->assertFalse(DB::table('security_events')->where('action', 'parent_report.accepted')->exists());

        $other->delete();
        $this->post($url.'/uebernehmen', ['items' => $ids, 'checked' => true])->assertSessionHasNoErrors();
        $this->assertSame(3, DB::table('security_events')->where('action', 'parent_report.accepted')->count());

        config(['registry.parents.enabled' => false]);
        $this->post($url.'/uebernehmen', ['items' => $ids, 'checked' => true])->assertNotFound();
    }

    public function test_entschiedene_nach_der_frist_nicht_sichtbar(): void
    {
        $this->signInParent();
        $this->post('/eltern/angaben/korrektur', ['target' => 'student', 'values' => ['given_name' => 'Zoe']])->assertSessionHasNoErrors();
        app(ParentReports::class)->reject(ParentReportItem::query()->sole(), null);
        $this->flushSession();
        $this->travel(31)->days();
        $this->signIn('secretariat');
        $this->assertSame(1, ParentReportItem::query()->count());
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/elternmeldungen')->assertInertia(fn (AssertableInertia $p) => $p->has('decided', 0));
    }

    public function test_zweite_person_einer_anderen_schule_nicht_gefunden(): void
    {
        config(['registry.parents.enabled' => true, 'registry.tenants' => ['schule-b.example' => '01937a00-0000-7000-8000-0000000000bb']]);
        Organization::run('01937a00-0000-7000-8000-0000000000bb', fn () => $this->signIn('secretariat'));
        foreach (['uebernehmen', 'verwerfen'] as $action) {
            $this->post('http://schule-b.example/verwaltung/kinder/'.$this->student->id.'/elternmeldungen/zweite-person/'.$action, ['items' => [$this->student->id]])->assertNotFound();
        }
        Organization::set(null);
    }

    public function test_entschiedene_ohne_wert_mit_stand_der_neuen_adresse(): void
    {
        $this->signInParent();
        $this->post('/eltern/angaben/korrektur', ['target' => 'guardian', 'values' => ['email' => 'erika.neu@eltern.example']])->assertSessionHasNoErrors();
        $this->flushSession();
        $this->signIn('secretariat');
        $page = '/verwaltung/einschulungen/'.$this->round->id.'/elternmeldungen';
        $item = ParentReportItem::query()->sole();
        $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p
            ->where('messages.0.kind', 'email')->where('messages.0.person', 'Erika Elternteil')->where('messages.0.relation', 'Mutter'));
        $this->post('/verwaltung/elternmeldungen/'.$item->id.'/uebernehmen')->assertSessionHasNoErrors();
        $response = $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p
            ->where('decided.0.label', 'E-Mail-Adresse')->where('decided.0.decision', 'accepted')->where('decided.0.waiting', true));
        $this->assertStringNotContainsString('erika.neu@', (string) json_encode($response->viewData('page')['props']));
        $this->travel(2)->minutes();
        $this->confirmAddress($this->mother->refresh());
        $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->where('decided.0.waiting', false));
    }

    public function test_anzahl_im_menue_nur_mit_recht_und_zusammengehoerende_adresse(): void
    {
        $this->signInParent();
        $this->post('/eltern/angaben/korrektur', ['target' => 'student', 'values' => ['street_address' => 'Musterweg 2']])->assertSessionHasNoErrors();
        $this->post('/eltern/angaben/korrektur', ['target' => 'student', 'values' => ['locality' => 'Musterhausen']])->assertSessionHasNoErrors();
        $this->get('/eltern/angaben')->assertInertia(fn (AssertableInertia $p) => $p->missing('navCounts')->missing('secondaryHouses'));
        $this->flushSession();
        $this->signIn('editor');
        $this->get('/verwaltung/einschulungen')->assertInertia(fn (AssertableInertia $p) => $p->missing('navCounts.elternmeldungen'));
        $this->post('/verwaltung/kinder/'.$this->student->id.'/elternmeldungen/zweite-person/uebernehmen')->assertForbidden();
        $this->post('/verwaltung/kinder/'.$this->student->id.'/elternmeldungen/zweite-person/verwerfen')->assertForbidden();
        $this->flushSession();
        $this->signIn('secretariat');
        config(['registry.parents.enabled' => false]);
        $this->get('/verwaltung/einschulungen')->assertInertia(fn (AssertableInertia $p) => $p->missing('navCounts.elternmeldungen'));
        config(['registry.parents.enabled' => true]);
        $this->get('/verwaltung/einschulungen')->assertInertia(fn (AssertableInertia $p) => $p->where('navCounts.elternmeldungen', 2));
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/elternmeldungen')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('messages.0.related', ['Ort'])->where('messages.1.related', ['Strasse und Nummer']));
    }

    public function test_migration_hin_und_zurueck(): void
    {
        /** @var Migration $migration */
        $migration = require base_path('database/migrations/2026_12_16_030300_create_parent_report_items.php');
        $this->signInParent();
        $this->post('/eltern/angaben/korrektur', ['target' => 'student', 'values' => ['given_name' => 'Zoe']]);
        try {
            $migration->down();
            $this->fail('Rückbau trotz Meldungen');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }
        ParentReportItem::query()->delete();
        /** @var Migration $unique */
        $unique = require base_path('database/migrations/2026_12_16_030700_add_open_unique_to_parent_report_items.php');
        $unique->down();
        $migration->down();
        $migration->up();
        $unique->up();
        $this->assertSame(0, ParentReportItem::query()->count());
    }
}
