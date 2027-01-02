<?php

namespace Tests\Feature;

use App\Http\Controllers\Verwaltung\PaperCodeController;
use App\Models\DocumentCode;
use App\Models\FormTemplate;
use App\Models\PaperScan;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Signature\PaperConfirmation;
use App\Transition\Form\DataConfirmation;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormsV8;
use App\Transition\Form\FormView;
use App\Transition\Form\OverlayPdf;
use App\Transition\Process\NotEnteringService;
use App\Transition\Scan\PaperScans;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use InvalidArgumentException;
use Tests\Concerns\ReadsFormPdf;
use Tests\Concerns\RestrictsStudents;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Unterschrift auf dem Blatt «Personaldaten» mit AHV-Nummer, auf Papier (#1081, AH7, U192, Auflagen 2764–2767). Nur erfundene Daten. */
final class PersonalDataSignatureTest extends TestCase
{
    use ReadsFormPdf, RefreshDatabase, RestrictsStudents, TransitionFixtures;

    private const INTAKE = '/verwaltung/zuteilung/dokumenteneingang';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createClassWithStudents();
        $this->round->forceFill(['form_version' => TransitionRound::FORMS_V8])->save();
        TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1]);
        $this->student->refresh();
    }

    /** @return list<string> Unterzeichnende auf dem Blatt */
    private function signers(FormView $view): array
    {
        $pages = app(FormsV8::class)->pages($this->student->refresh(), DocumentCodes::PERSONAL_DATA, $view);
        $this->assertCount(2, $pages);

        return array_values(array_filter($pages[1][1], fn (string $key): bool => str_starts_with($key, 'confirmation_signer_'), ARRAY_FILTER_USE_KEY));
    }

    private function sheet(): DocumentCode
    {
        app(FormsV8::class)->bytes($this->student->refresh(), DocumentCodes::PERSONAL_DATA, new FormView(office: true, socialSecurityNumber: true));

        return DocumentCode::query()->sole();
    }

    public function test_felder_nur_auf_dem_blatt_mit_nummer_und_ohne_hinweis_auf_eine_sperre(): void
    {
        $this->assertSame([], $this->signers(new FormView(office: true)));
        $this->assertSame(['Klassenlehrperson'], $this->signers(new FormView(office: true, socialSecurityNumber: true)), 'internes Blatt: kein Feld für die Eltern');
        $this->assertSame(['Klassenlehrperson', 'Erziehungsberechtigte Person 2'], $this->signers(new FormView(office: true, guardian: 2, socialSecurityNumber: true)));
        $this->restrictStudent($this->student);
        $this->assertSame(['Klassenlehrperson', 'Erziehungsberechtigte Person 1'], $this->signers(new FormView(office: true, guardian: 1, socialSecurityNumber: true)));
    }

    public function test_eigener_hintergrund_erhaelt_ein_zusatzblatt_ohne_nummer_und_code(): void
    {
        $template = (new FormTemplate)->forceFill(['sha256' => 'x']);
        $this->assertTrue($template->ownBackground());
        $values = ['family_name' => 'Muster', 'given_name' => 'Mia', 'born_on' => '01.02.2014', 'social_security_number' => '756.9217.0769.85'];
        $layouts = FormsV8::layouts(DocumentCodes::PERSONAL_DATA);
        $pages = DataConfirmation::add(array_map(fn (array $layout): array => [$layout, $values, 'ABCDEFGHJKMN'], $layouts), $template, null);
        $this->assertCount(3, $pages);
        $this->assertArrayNotHasKey('confirmation_title', $pages[1][0]['fields']);
        $this->assertArrayNotHasKey('social_security_number', $pages[2][0]['fields']);
        $this->assertNull($pages[2][2] ?? null);
        $bytes = (new OverlayPdf)->renderPages([$pages[2]]);
        $this->assertTrue(self::shows($bytes, 'Muster'));
        $this->assertFalse(self::shows($bytes, '756.9217.0769.85'));
    }

    public function test_belegte_flaeche_oder_verschobener_code_ergibt_ein_zusatzblatt(): void
    {
        $pages = array_map(fn (array $layout): array => [$layout, []], FormsV8::layouts(DocumentCodes::PERSONAL_DATA));
        $this->assertCount(2, DataConfirmation::add($pages, null, 1));
        $field = $pages;
        $field[1][0]['fields']['family_name']['y'] = 240;
        $this->assertCount(3, DataConfirmation::add($field, null, 1));
        $code = $pages;
        $code[1][0]['code']['qr']['y'] = 250;
        $this->assertCount(3, DataConfirmation::add($code, null, 1));
    }

    public function test_papier_zuordnen_haelt_nur_das_datum_fest(): void
    {
        $row = $this->sheet();
        $this->signIn('secretariat');
        $this->post(self::INTAKE.'/papier', ['code' => $row->code.'/1'])->assertSessionHasNoErrors();
        $this->get(self::INTAKE.'?reiter=papier')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('result.state', 'recognized')->where('result.note', PaperCodeController::PERSONAL_DATA));
        $this->post(self::INTAKE.'/papier/bestaetigen', ['confirm' => true, 'check' => session('zuteilung_papier_bestaetigen.check')])->assertSessionHasNoErrors();
        $this->assertNotNull($this->student->refresh()->personal_data_confirmed_at);
        $this->assertNotNull(PaperConfirmation::confirmedOn($this->student, DocumentCodes::PERSONAL_DATA));
        $event = DB::table('security_events')->where('action', 'signatures.paper_confirmed')->sole();
        $this->assertStringNotContainsString((string) $this->student->social_security_number, (string) json_encode($event));
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('personal_data_confirmed_on', now()->toDateString()));

        // korrigierte Angaben: Das neue Blatt lässt sich bestätigen und erneuert das Datum
        $this->assertTrue(PaperConfirmation::confirmed($row->refresh()));
        $this->travel(2)->days();
        $this->student->forceFill(['phone' => '044 000 00 09'])->save();
        app(FormsV8::class)->bytes($this->student->refresh(), DocumentCodes::PERSONAL_DATA, new FormView(office: true, socialSecurityNumber: true));
        $new = DocumentCode::query()->whereKeyNot($row->id)->sole();
        $this->assertFalse(PaperConfirmation::confirmed($new));
        $this->assertSame(PaperConfirmation::DONE, app(PaperConfirmation::class)->confirmDocument($new->student, $this->signIn('secretariat'), DocumentCodes::PERSONAL_DATA, 'code', $new));
        $this->assertSame(now()->toDateString(), $this->student->refresh()->personal_data_confirmed_at?->toDateString());

        app(NotEnteringService::class)->mark($this->student);
        $this->assertNull($this->student->refresh()->personal_data_confirmed_at);
    }

    public function test_scan_bestaetigt_das_papier_und_wird_nie_gespeichert(): void
    {
        $row = $this->sheet();
        $this->signIn('secretariat');
        $this->post(self::INTAKE.'/scan', ['pages' => [['page' => 1, 'code' => $row->code.'/1'], ['page' => 2, 'code' => $row->code.'/2']]]);
        $this->get(self::INTAKE.'?reiter=scan')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('stack.entries.0.stores_scan', false)->etc());
        $this->post(self::INTAKE.'/scan/0/ablegen', ['confirm' => true, 'batch' => session('zuteilung_scan.batch'), 'page_numbers' => [1, 2]], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame('paper_only', session('zuteilung_scan.entries.0.status'));
        $this->assertNotNull($this->student->refresh()->personal_data_confirmed_at);
        $this->assertSame(0, PaperScan::query()->count());

        $this->expectException(InvalidArgumentException::class);
        app(PaperScans::class)->store($this->student, $row, [(string) file_get_contents(base_path('tests/Fixtures/scan/seite-grau.jpg'))], $this->signIn('secretariat'));
    }
}
