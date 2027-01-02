<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Documents\DocumentMarkup;
use App\Documents\DocumentTemplateCatalog;
use App\Documents\DocumentTemplates;
use App\Documents\OperatingContractDocument;
use App\Documents\OperatingContractFields;
use App\Mail\Templates\MailTemplates;
use App\Models\OperatingContract;
use App\Models\OperatingContractPerson;
use App\Models\User;
use App\Transition\SubjectAccess\ContactDisclosure;
use App\Transition\SubjectAccess\PersonDirectory;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Betriebsvertrag: Vorlage, Seite, Dokument, Auskunft und Löschung (#1061, AD122, Auflagen 2660–2665). */
final class OperatingContractTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE = '/admin/betriebsvertrag';

    /**
     * @param  array<string, mixed>  $change
     * @return array<string, mixed>
     */
    private function input(array $change = []): array
    {
        $people = [];
        foreach (OperatingContractPerson::TASKS as $task => [, , $phone]) {
            $people[$task] = ['name' => 'Kim Muster '.$task, 'phone' => $phone ? '044 000 00 01' : ''];
        }

        return array_replace_recursive([
            'details' => array_map(fn (array $field): string => $field['example'], OperatingContractFields::FIELDS),
            'providers' => OperatingContract::SCHOOL, 'ends_on' => '', 'people' => $people, 'lock_version' => -1,
        ], $change);
    }

    private function school(): void
    {
        app(Settings::class)->set(['school.name' => 'Sekundarschule Musterhausen', 'school.street' => 'Musterweg 1', 'school.locality' => '8888 Musterhausen'], null);
    }

    public function test_vorlage_enthaelt_nur_platzhalter(): void
    {
        $key = DocumentTemplateCatalog::CONTRACT;
        $text = DocumentTemplateCatalog::get($key)['body'] ?? '';
        $this->assertSame([], MailTemplates::unknown($text, DocumentTemplateCatalog::placeholders($key)));
        $this->assertNull(DocumentTemplates::problem($key, $text));
        $this->assertSame([], DocumentTemplates::openPoints($text));
        $this->assertDoesNotMatchRegularExpression('/b(ü|ue)lach|@|\b0\d\d \d{3}|ß|infomaniak|cloudflare|github|1password|anthropic|encrypt/iu', $text.json_encode(OperatingContractFields::FIELDS, JSON_UNESCAPED_UNICODE));
        foreach (OperatingContractFields::placeholders() as $name) {
            $this->assertStringContainsString('{'.$name.'}', $text, $name.' wird abgefragt, steht aber nicht im Vertrag');
        }
        $this->assertSame([], DocumentTemplates::missing($text, DocumentTemplates::exampleValues($key)));
        $this->assertSame(1, array_count_values(array_column(DocumentMarkup::parse($text), 'type'))[DocumentMarkup::SIGNATURES]);
        $this->signIn();
        $this->assertStringStartsWith('%PDF', (string) $this->get('/admin/mail/dokumente/'.$key.'/vorschau.pdf')->assertOk()->getContent());
    }

    public function test_nur_administration_und_aendern_nur_mit_frischem_faktor(): void
    {
        $this->get(self::PAGE)->assertRedirect('/anmelden');
        foreach (['secretariat', 'school_head'] as $role) {
            $this->signIn($role);
            $this->get(self::PAGE)->assertForbidden();
            $this->get(self::PAGE.'/vertrag.pdf')->assertForbidden();
            $this->put(self::PAGE, $this->input())->assertForbidden();
        }
        $this->signIn();
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subHours(2)->getTimestamp()]);
        $this->put(self::PAGE, $this->input());
        $this->assertSame(0, OperatingContract::query()->count());
        $this->assertStringContainsString('no-store', (string) $this->get(self::PAGE)->assertOk()->headers->get('Cache-Control'));
    }

    public function test_speichern_verschluesselt_und_dokument_vollstaendig(): void
    {
        $this->school();
        $this->signIn();
        $this->get(self::PAGE)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('admin/vertrag')
            ->where('saved', false)->where('values.kuendigung_monate', '6')->where('problems.missing', fn ($missing): bool => collect($missing)->contains('Firma')));
        $this->assertStringStartsWith('%PDF', (string) $this->get(self::PAGE.'/vertrag.pdf?vorschau=1')->assertOk()->getContent());

        $this->put(self::PAGE, $this->input(['details' => ['haftung_obergrenze' => "100'000", 'pauschale' => '12,50']]))->assertSessionHasNoErrors()->assertRedirect(self::PAGE);
        $contract = OperatingContract::query()->sole();
        $this->assertSame(['100’000', '12.50'], [$contract->details['haftung_obergrenze'] ?? null, $contract->details['pauschale'] ?? null]);
        $this->assertSame(['missing' => [], 'open' => []], OperatingContractDocument::problems());

        $raw = json_encode([DB::table('operating_contracts')->get(), DB::table('operating_contract_people')->get(), DB::table(DataChanges::table())->get(), DB::table('security_events')->get()], JSON_UNESCAPED_UNICODE);
        foreach (['Kim Muster', '044 000', 'Muster Betrieb', '12.50'] as $value) {
            $this->assertStringNotContainsString($value, (string) $raw);
        }
        $this->assertDatabaseHas('security_events', ['action' => 'operating_contract.updated']);

        $word = $this->get(self::PAGE.'/vertrag.docx')->assertOk();
        $this->assertStringStartsWith('PK', (string) $word->getContent());
        $this->assertStringContainsString('Betriebsvertrag-Registry-sekundarschule-musterhausen.docx', (string) $word->headers->get('Content-Disposition'));
        $this->assertDatabaseHas('security_events', ['action' => 'operating_contract.downloaded']);
    }

    public function test_kontakt_ohne_telefon_gilt_als_unvollstaendig_und_auskunft_nennt_die_firma(): void
    {
        $this->school();
        $this->signIn();
        $this->put(self::PAGE, $this->input(['people' => ['company' => ['phone' => '']]]))->assertSessionHasNoErrors();
        $this->assertSame(['Telefon: Kontakt der Firma'], OperatingContractDocument::problems()['missing']);
        $records = ContactDisclosure::find(ContactDisclosure::CONTRACT, OperatingContractPerson::query()->where('task', 'company')->sole()->id) ?? [];
        $this->assertStringContainsString('Muster Betrieb, Einzelfirma', (string) json_encode(ContactDisclosure::of(ContactDisclosure::CONTRACT, $records), JSON_UNESCAPED_UNICODE));
    }

    public function test_auswahl_der_dienstleister_aendert_den_text(): void
    {
        $this->signIn();
        $this->assertStringContainsString('Die Schule schliesst die Verträge', OperatingContractDocument::values()['dienstleister_regelung']);
        $this->put(self::PAGE, $this->input(['providers' => 'company']))->assertSessionHasNoErrors();
        $values = OperatingContractDocument::values();
        $this->assertStringContainsString('ihre Unterauftragnehmer', $values['dienstleister_regelung']);
        $this->assertStringContainsString('in der Pauschale enthalten', $values['kosten_regelung']);
    }

    public function test_eingaben_werden_geprueft_und_nicht_ueberschrieben(): void
    {
        $this->signIn();
        $this->put(self::PAGE, $this->input(['providers' => 'x', 'ends_on' => '31.12.2027', 'details' => ['gesuch_tage' => '0', 'firma' => str_repeat('x', 151)], 'people' => ['company' => ['name' => '']]]))
            ->assertSessionHasErrors(['providers', 'ends_on', 'details.gesuch_tage', 'details.firma', 'people.company.name']);
        $this->put(self::PAGE, $this->input(['details' => ['pauschale' => 'viel']]))->assertSessionHasErrors('details.pauschale');
        $this->assertSame(0, OperatingContract::query()->count());

        $this->put(self::PAGE, $this->input())->assertSessionHasNoErrors();
        $version = OperatingContract::query()->sole()->lock_version;
        // nur eine Person geändert: der Stand steigt trotzdem
        $this->put(self::PAGE, $this->input(['lock_version' => $version, 'people' => ['office_head' => ['name' => 'Robin Muster']]]))->assertSessionHasNoErrors();
        $this->put(self::PAGE, $this->input(['lock_version' => $version]))->assertSessionHasErrors('contract');
        $this->put(self::PAGE, $this->input())->assertSessionHasErrors('contract');
        $this->assertSame('Robin Muster', OperatingContractPerson::query()->where('task', 'office_head')->sole()->name);
    }

    public function test_leerer_name_loescht_und_auskunft_zeigt_die_person(): void
    {
        $this->signIn();
        $this->put(self::PAGE, $this->input(['people' => ['president' => ['name' => 'Robin Muster'], 'office_deputy' => ['name' => 'Robin Muster']]]))->assertSessionHasNoErrors();
        $id = OperatingContractPerson::query()->where('task', 'president')->sole()->id;
        $records = ContactDisclosure::find(ContactDisclosure::CONTRACT, $id) ?? [];
        $this->assertCount(2, $records);
        $entries = json_encode(ContactDisclosure::of(ContactDisclosure::CONTRACT, $records), JSON_UNESCAPED_UNICODE);
        foreach (['Präsidium der Behörde', 'Vertretung der Schule', '044 000 00 01', 'Robin Muster'] as $expected) {
            $this->assertStringContainsString($expected, (string) $entries);
        }
        $this->assertStringNotContainsString('Kim Muster', (string) $entries);
        $this->assertContains(ContactDisclosure::CONTRACT, PersonDirectory::kindsFor(User::query()->firstOrFail()));

        $this->put(self::PAGE, $this->input(['lock_version' => OperatingContract::query()->sole()->lock_version, 'people' => ['president' => ['name' => '']]]))->assertSessionHasNoErrors();
        $this->assertFalse(OperatingContractPerson::query()->whereKey($id)->exists());
    }

    public function test_loeschung_dreissig_tage_nach_vertragsende(): void
    {
        $this->signIn();
        $this->put(self::PAGE, $this->input(['ends_on' => '2027-07-31']))->assertSessionHasNoErrors();
        $this->travelTo('2027-08-30 12:00:00');
        $this->artisan('registry:loeschfristen');
        $this->assertSame(5, OperatingContractPerson::query()->count());
        $this->travelTo('2027-08-31 12:00:00');
        $this->artisan('registry:loeschfristen');
        $this->assertSame(0, OperatingContractPerson::query()->count());
        $contract = OperatingContract::query()->sole();
        $this->assertNull($contract->ends_on);
        $this->assertArrayNotHasKey('firma', $contract->details ?? []);
        $this->assertSame('100’000', $contract->details['haftung_obergrenze'] ?? null);

        $this->travelTo('2027-10-15 12:00:00');
        $this->artisan('registry:loeschfristen');
        $this->assertFalse(DB::table('data_changes')->where('subject_type', 'operating_contract_people')->exists());
    }
}
