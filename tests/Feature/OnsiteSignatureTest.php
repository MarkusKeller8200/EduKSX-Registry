<?php

namespace Tests\Feature;

use App\Models\DocumentCode;
use App\Models\OnsiteSignature;
use App\Models\PlacementDecision;
use App\Models\SignatureRequest;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Signature\FakeSignatureService;
use App\Signature\OnsiteSignatures;
use App\Signature\SignatureImage;
use App\Signature\SignatureService;
use App\Signature\SignatureWorkflow;
use App\Transition\Form\FormPdf;
use App\Transition\Form\TransitionFormService;
use App\Transition\ReadLog;
use App\Transition\ReopenReason;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use InvalidArgumentException;
use RuntimeException;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Unterschrift vor Ort (#201, Paket Z4 aus #189, Entscheid U44, Auflagen 606–613): Speichern und Prüfen des Bildes,
 * Rechte (eigene Klasse, Rückseite nur mit frischem Code), Verschlüsselung, Löschen, PDF, Stand und Protokoll.
 * Nur erfundene Daten und künstliche Striche als Unterschrift.
 */
final class OnsiteSignatureTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const MIGRATION = 'database/migrations/2026_12_13_040100_create_onsite_signatures.php';

    private FakeSignatureService $fake;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        // Formular der Sekundarschule mit Rückseite; Formulare V8: FormsV8Test
        $this->useLegacyForms();
        // Rückseite wie bisher: Zusatzformular erforderlich (Z7, #202)
        $this->requireSpecialNeeds($this->student);
        $this->fake = new FakeSignatureService;
        $this->app->instance(SignatureService::class, $this->fake);
        URL::forceRootUrl('https://registry.example');
        URL::forceScheme('https');
    }

    /** Abgeschlossenes Formular mit zwei Erziehungsberechtigten (Formular der Sekundarschule und Rückseite). */
    private function submitted(): TransitionStudent
    {
        TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1, 'relationship_type' => 'mother', 'last_name' => 'Elternteil', 'first_name' => 'Erika', 'email' => 'erika.elternteil@eltern.example']);
        TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 2, 'relationship_type' => 'father', 'last_name' => 'Elternteil', 'first_name' => 'Emil', 'email' => 'emil.elternteil@eltern.example']);
        TransitionForm::factory()->create([
            'transition_student_id' => $this->student->id,
            'special_needs_completed_at' => now(),
        ])->forceFill(['submitted_at' => now()])->save();
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1, 'parent_consent' => 'agreed']);

        return TransitionStudent::query()->findOrFail($this->student->id);
    }

    /**
     * RGBA-PNG wie aus dem Canvas: schwarzer Strich auf transparentem Grund, mit einem Metadaten-Block.
     */
    private static function canvasPng(int $width = 640, int $height = 280, string $meta = 'MERKWERT-METADATEN'): string
    {
        $raw = '';
        for ($y = 0; $y < $height; $y++) {
            $raw .= "\0";
            for ($x = 0; $x < $width; $x++) {
                $ink = abs($y - (int) ($height / 2 + 40 * sin($x / 30))) <= 2 && $x > 40 && $x < $width - 40;
                $raw .= $ink ? "\x10\x10\x10\xFF" : "\0\0\0\0";
            }
        }
        $chunk = fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data) & 0xFFFFFFFF);

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 6, 0, 0, 0))
            .$chunk('tEXt', 'Comment'."\0".$meta).$chunk('IDAT', (string) gzcompress($raw)).$chunk('IEND', '');
    }

    private static function dataUrl(string $png): string
    {
        return 'data:image/png;base64,'.base64_encode($png);
    }

    /** @param  array<string, mixed>  $extra */
    private function sign(string $document, string $role, array $extra = []): TestResponse
    {
        return $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift-vor-ort', $extra + [
            'document' => $document, 'role' => $role, 'method' => 'image', 'image' => self::dataUrl(self::canvasPng()),
        ]);
    }

    private static function images(string $pdf): int
    {
        return preg_match_all('#/Subtype\s*/Image#', $pdf);
    }

    /** Formular mit ZE2: ZE1 «nicht einverstanden» und ZE2 aus dem Zweitgespräch (#217). */
    private function submittedWithSecondTalk(): TransitionStudent
    {
        $this->submitted();
        PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 1)->sole()
            ->forceFill(['parent_consent' => 'disagreed'])->save();
        PlacementDecision::factory()->create([
            'transition_student_id' => $this->student->id, 'stage' => 2, 'parent_consent' => 'agreed',
            'secondary_teacher_name' => 'Erfundene Sek-Lehrperson', 'school_head_name' => 'Erfundene Schulleitung',
        ]);

        return TransitionStudent::query()->findOrFail($this->student->id);
    }

    public function test_zweitgespraech_schulleitung_und_sek_lp_unterschreiben_vor_ort(): void
    {
        $student = $this->submittedWithSecondTalk();
        $pdf = app(FormPdf::class);
        $imagesBefore = self::images($pdf->formBytes($student));
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;

        // Namen aus dem ZE2 (Auflage 687), Information für SL und Sek-LP (Auflage 688)
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('onsite.documents.0.document', 'formular')
            ->has('onsite.documents.0.signers', 5)
            ->where('onsite.documents.0.signers.3.role', 'secondary_teacher')
            ->where('onsite.documents.0.signers.3.name', 'Erfundene Sek-Lehrperson')
            ->where('onsite.documents.0.signers.4.role', 'school_head')
            ->where('onsite.documents.0.signers.4.name', 'Erfundene Schulleitung')
            ->where('onsite.second_talk_info', OnsiteSignatures::SECOND_TALK_INFO));

        // nie auf der Rückseite (Auflage 685)
        $this->sign('rueckseite', 'school_head')->assertNotFound();
        $this->sign('rueckseite', 'secondary_teacher')->assertNotFound();

        // je Person ein anderes Bild (gleiche Bilder legt das PDF nur einmal ab)
        $image = fn (int $i): array => ['image' => self::dataUrl(self::canvasPng(640 - 40 * $i, 280 - 20 * $i))];
        foreach (['guardian_1', 'guardian_2', 'teacher', 'secondary_teacher'] as $i => $role) {
            $this->sign('formular', $role, $image($i))->assertSessionHasNoErrors();
        }
        // erst mit allen fünf Personen vollständig
        $this->assertNull(OnsiteSignatures::completedAt(TransitionStudent::query()->findOrFail($this->student->id), 'formular'));
        $this->sign('formular', 'school_head', $image(4))->assertSessionHasNoErrors();
        $student = TransitionStudent::query()->findOrFail($this->student->id);
        $this->assertNotNull(OnsiteSignatures::completedAt($student, 'formular'));

        // alle fünf Bilder im PDF
        $this->assertSame($imagesBefore + 5, self::images($pdf->formBytes($student)));
        // Protokoll ohne Namen
        $events = DB::table('security_events')->where('action', 'signatures.onsite_signed')->pluck('details')->implode(' ');
        $this->assertStringNotContainsString('Erfundene', $events);
    }

    public function test_ohne_zweitgespraech_keine_unterschrift_von_sl_und_sek_lp(): void
    {
        $this->submitted();
        $this->signInTeacher();
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('onsite.documents.0.signers', 3));
        $this->sign('formular', 'secondary_teacher')->assertNotFound();
        $this->sign('formular', 'school_head')->assertNotFound();
        $this->assertSame(0, OnsiteSignature::query()->count());
    }

    public function test_bild_wird_geprueft_und_ohne_metadaten_neu_kodiert(): void
    {
        $result = SignatureImage::normalize(self::canvasPng());
        $png = $result['png'];
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $png);
        $this->assertStringNotContainsString('MERKWERT-METADATEN', $png);
        $this->assertStringNotContainsString('tEXt', $png);
        // Graustufen (Farbtyp 0), 8 Bit, ohne Interlacing; auf die Striche zugeschnitten
        $this->assertSame(0, ord($png[25]));
        $this->assertSame(8, ord($png[24]));
        $this->assertLessThan(640, $result['width']);
        $this->assertLessThan(280, $result['height']);
        // nochmals normalisieren ergibt dasselbe Bild
        $this->assertSame($png, SignatureImage::normalize($png)['png']);

        foreach ([
            'kein PNG' => "GIF89a\x01\x00\x01\x00",
            'zu gross' => str_repeat('x', SignatureImage::MAX_BYTES + 1),
            'leer' => SignatureImage::encodeGray(200, 80, str_repeat("\xFF", 200 * 80)),
            'zu klein' => SignatureImage::encodeGray(20, 20, str_repeat("\x00", 400)),
            'beschädigt' => substr(self::canvasPng(), 0, 200),
        ] as $case => $bytes) {
            try {
                SignatureImage::normalize($bytes);
                $this->fail('angenommen: '.$case);
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_unterschreiben_verschluesselt_und_dokument_gilt_als_vor_ort_unterschrieben(): void
    {
        $this->submitted();
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;

        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('onsite.available', true)
            ->where('onsite.documents.0.document', 'formular')
            ->where('onsite.documents.1.document', 'rueckseite')
            ->has('onsite.documents.0.signers', 3)
            ->where('onsite.documents.0.signers.0.role', 'guardian_1')
            ->where('onsite.documents.0.signers.0.name', 'Erika Elternteil')
            ->where('onsite.documents.0.signers.2.role', 'teacher')
            ->where('onsite.documents.0.signers.2.signed', false));

        $this->sign('formular', 'guardian_1')->assertSessionHasNoErrors();
        $this->sign('formular', 'teacher', ['method' => 'typed', 'image' => null, 'typed_name' => ' Merkwert  Getippt '])->assertSessionHasNoErrors();

        $row = OnsiteSignature::query()->where('signer_role', 'guardian_1')->sole();
        $raw = (string) DB::table('onsite_signatures')->where('id', $row->id)->value('image');
        // Rohwert in der Datenbank ist nicht das Bild (verschlüsselt, Auflage 607)
        $this->assertStringNotContainsString(base64_encode((string) $row->imageBytes()), $raw);
        $envelope = json_decode((string) base64_decode($raw, true), true);
        $this->assertIsArray($envelope);
        $this->assertArrayHasKey('iv', $envelope);
        $this->assertArrayHasKey('mac', $envelope);
        $this->assertStringNotContainsString("\x89PNG", (string) base64_decode((string) $envelope['value'], true));
        $typed = OnsiteSignature::query()->where('signer_role', 'teacher')->sole();
        $this->assertSame('Merkwert Getippt', $typed->typedName());
        $this->assertStringNotContainsString('Merkwert', (string) DB::table('onsite_signatures')->where('id', $typed->id)->value('typed_name'));
        // nie in Ausgaben des Modells
        $this->assertArrayNotHasKey('image', $row->toArray());

        // noch nicht vollständig: Stand ohne Datum, Checkliste ohne Unterschrift
        $student = TransitionStudent::query()->findOrFail($this->student->id);
        $this->assertNull(OnsiteSignatures::completedAt($student, 'formular'));

        $this->sign('formular', 'guardian_2')->assertSessionHasNoErrors();
        $student = TransitionStudent::query()->findOrFail($this->student->id);
        $this->assertNotNull(OnsiteSignatures::completedAt($student, 'formular'));
        $this->assertSame(now()->toDateString(), SignatureWorkflow::summary($student)['form']['onsite_signed_on']);

        // danach gesperrt: kein Ersetzen mehr
        $this->sign('formular', 'guardian_1', ['lock_version' => 1])->assertSessionHasErrors('onsite');

        // Seite der KLP zeigt Bild bzw. Namen; Deepsign bleibt bis zur Klärung der Rechtswirkung versendbar (Auflage 610)
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->whereNot('onsite.documents.0.completed_at', null)
            ->where('onsite.documents.0.signers.2.typed_name', 'Merkwert Getippt')
            ->where('onsite.documents.0.signers.0.image', fn (string $image): bool => str_starts_with($image, 'data:image/png;base64,'))
            ->where('signature.documents.0.problems', []));

        // Checkliste der Klasse: Unterschrift erledigt (Rückseite zählt nicht, Auflage 248)
        $this->get('/uebertritt/uebersicht')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.checklist.signature', true));

        // Verwaltung: nur das Datum, kein Bild und kein Name
        $this->signIn('admin');
        $response = $this->get('/verwaltung/kinder/'.$this->student->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('signatures.form.onsite_signed_on', now()->toDateString()));
        $response->assertDontSee('data:image/png', false);
        $response->assertDontSee('Merkwert Getippt');

        // Protokoll und Historie ohne Bild und Namen
        $events = DB::table('security_events')->where('action', 'signatures.onsite_signed')->pluck('details');
        $this->assertCount(3, $events);
        $history = DB::table('data_changes')->where('subject_type', 'onsite_signatures')->pluck('changes')->implode("\n");
        foreach ([...$events->all(), $history] as $text) {
            $this->assertStringNotContainsString('Merkwert', (string) $text);
            $this->assertStringNotContainsString($raw, (string) $text);
            $this->assertStringNotContainsString('iVBOR', (string) $text);
        }
    }

    public function test_pdf_enthaelt_das_bild_und_der_code_bleibt_gleich(): void
    {
        $student = $this->submitted();
        $pdf = app(FormPdf::class);
        $before = $pdf->formBytes($student);
        $imagesBefore = self::images($before);
        $code = DocumentCode::query()->where('document', 'formular')->sole()->code;

        $this->signInTeacher();
        $this->sign('formular', 'guardian_1')->assertSessionHasNoErrors();
        $this->sign('formular', 'teacher', ['method' => 'typed', 'image' => null, 'typed_name' => 'Klara Lehrperson'])->assertSessionHasNoErrors();

        // ein Bild (Erziehungsberechtigte), der eingetippte Name als Text
        $after = $pdf->formBytes(TransitionStudent::query()->findOrFail($this->student->id));
        $this->assertSame($imagesBefore + 1, self::images($after));
        // Stand des Dokumentcodes ohne Unterschriften: kein neuer Code
        $this->assertSame(1, DocumentCode::query()->where('document', 'formular')->count());
        $this->assertSame($code, DocumentCode::query()->where('document', 'formular')->sole()->code);
        // PDF für Deepsign ohne Unterschriften vor Ort
        $this->assertSame($imagesBefore, self::images($pdf->formBytes(TransitionStudent::query()->findOrFail($this->student->id), true, false)));

        // Verwaltung: mit read_personal im PDF, ohne read_personal nicht (wie die Personalien, Auflage 607)
        $this->signIn('school_head');
        $this->assertSame($imagesBefore + 1, self::images((string) $this->get('/verwaltung/kinder/'.$this->student->id.'/formular.pdf')->assertOk()->getContent()));
        $roles = (array) config('eduksx.access.roles.school_head');
        config(['eduksx.access.roles.school_head' => array_values(array_diff($roles, ['transition_students.read_personal']))]);
        $this->signIn('school_head');
        $this->assertSame($imagesBefore, self::images((string) $this->get('/verwaltung/kinder/'.$this->student->id.'/formular.pdf')->assertOk()->getContent()));

        // KLP: nach Ablauf der Frist keine Unterschriften vor Ort mehr im PDF
        $this->signInTeacher();
        $this->assertSame($imagesBefore + 1, self::images((string) $this->get('/uebertritt/kinder/'.$this->student->id.'/formular.pdf')->assertOk()->getContent()));
        $this->round->forceFill(['submission_due_on' => now()->subDays(2)->toDateString()])->save();
        $this->assertSame($imagesBefore, self::images((string) $this->get('/uebertritt/kinder/'.$this->student->id.'/formular.pdf')->assertOk()->getContent()));
    }

    public function test_browser_historie_der_klp_seiten_verschluesselt_und_beim_abmelden_geleert(): void
    {
        // Auflage 648: Inertia-History für /uebertritt/* verschlüsselt, beim Abmelden geleert
        $page = fn (TestResponse $response): array => (array) json_decode((string) json_encode($response->assertOk()->viewData('page')), true);
        // Verwaltung seit #492 ebenso; die Anmeldeseite leert immer
        $this->signIn('admin');
        $this->assertTrue($page($this->get('/verwaltung/kinder/'.$this->student->id))['encryptHistory'] ?? false);
        $this->assertStringContainsString('no-store', (string) $this->get('/verwaltung/kinder/'.$this->student->id)->headers->get('Cache-Control'));
        $this->post('/abmelden')->assertRedirect('/anmelden');
        $this->assertTrue($page($this->get('/anmelden'))['clearHistory'] ?? false);
        $this->signInTeacher();
        $this->assertTrue($page($this->get('/uebertritt/uebersicht'))['encryptHistory'] ?? false);
        $this->assertArrayNotHasKey('clearHistory', $page($this->get('/uebertritt/uebersicht')));
        $this->post('/uebertritt/abmelden')->assertRedirect('/uebertritt');
        $start = $page($this->get('/uebertritt'));
        $this->assertTrue($start['encryptHistory'] ?? false);
        $this->assertTrue($start['clearHistory'] ?? false);
    }

    public function test_ungueltige_eingaben(): void
    {
        $this->submitted();
        $this->signInTeacher();
        $this->sign('formular', 'guardian_1', ['image' => 'data:image/gif;base64,R0lGODlh'])->assertSessionHasErrors('image');
        $this->sign('formular', 'guardian_1', ['image' => self::dataUrl(str_repeat('x', SignatureImage::MAX_BYTES + 10))])->assertSessionHasErrors('image');
        $this->sign('formular', 'guardian_1', ['image' => self::dataUrl("\x89PNG\r\n\x1a\nkaputt")])->assertSessionHasErrors('image');
        $this->sign('formular', 'guardian_1', ['method' => 'typed', 'image' => null, 'typed_name' => ''])->assertSessionHasErrors('typed_name');
        $this->sign('formular', 'unbekannt')->assertSessionHasErrors('role');
        // ZE2 ist kein Dokument dieses Kindes (Einigung im ZE1)
        $this->sign('ze2', 'guardian_1')->assertNotFound();
        $this->assertSame(0, OnsiteSignature::query()->count());
        // Bild nie als «old input» in der Sitzung (Auflage 612)
        $this->sign('formular', 'guardian_1', ['image' => self::dataUrl("\x89PNG\r\n\x1a\nkaputt")])->assertSessionMissing('_old_input.image');
    }

    public function test_nur_eigene_klasse_nach_abschluss_und_rueckseite_nur_mit_frischem_code(): void
    {
        $this->signInTeacher();
        // vor dem Abschluss nicht
        $this->sign('formular', 'teacher')->assertSessionHasErrors('onsite');
        $this->submitted();

        // fremde Klasse: 404
        $this->post('/uebertritt/kinder/'.$this->foreignStudent->id.'/unterschrift-vor-ort', [
            'document' => 'formular', 'role' => 'teacher', 'method' => 'typed', 'typed_name' => 'Klara Lehrperson',
        ])->assertNotFound();

        // Rückseite nach 20 Minuten ohne neuen Code nicht
        $this->travel(20)->minutes();
        $this->sign('rueckseite', 'guardian_1')->assertSessionHasErrors('onsite');
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('onsite.documents.1.code_needed', true));
        $this->get('/uebertritt/kinder/'.$this->student->id.'/unterschrift-vor-ort/code')->assertRedirect('/uebertritt/code');
        $this->sign('formular', 'teacher')->assertSessionHasNoErrors();
        $this->assertSame(1, OnsiteSignature::query()->count());

        // nach dem Abschluss mit frischem Code (Step-up) geht es; verschlüsselt mit dem K4-Schlüssel
        $this->post('/uebertritt/code', ['code' => $this->requestCode()])->assertRedirect();
        $this->sign('rueckseite', 'guardian_1')->assertSessionHasNoErrors();
        $row = OnsiteSignature::query()->where('document', 'rueckseite')->sole();
        $this->assertNotNull($row->imageBytes());
        $raw = (string) DB::table('onsite_signatures')->where('id', $row->id)->value('image');
        $this->expectException(DecryptException::class);
        app('encrypter')->decryptString($raw);
    }

    public function test_ergaenzt_deepsign_ohne_rueckzug_und_ohne_sperre(): void
    {
        // bis zur Klärung der Rechtswirkung (Auflage 610) ersetzt die Unterschrift vor Ort Deepsign nicht
        $this->submitted();
        $this->signInTeacher();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasNoErrors();
        $this->assertSame('sent', SignatureRequest::query()->where('document_kind', 'form')->sole()->status);

        foreach (['guardian_1', 'guardian_2', 'teacher'] as $role) {
            $this->sign('formular', $role)->assertSessionHasNoErrors();
        }
        // laufender Auftrag bleibt, nichts zurückgezogen
        $this->assertSame('sent', SignatureRequest::query()->where('document_kind', 'form')->sole()->status);
        $this->assertSame(0, DB::table('security_events')->where('action', 'signatures.withdrawn')->count());

        // vollständig vor Ort unterschrieben: Deepsign bleibt versendbar, Checkliste zählt «vor Ort»
        $student = TransitionStudent::query()->findOrFail($this->student->id);
        $this->assertNotNull(OnsiteSignatures::completedAt($student, 'formular'));
        $plan = app(SignatureWorkflow::class)->plan($student, $this->teacher);
        $this->assertSame([], $plan['form']['problems']);
        $this->get('/uebertritt/uebersicht')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.checklist.signature', true));

        // ein zweiter Versand nur noch auf ausdrücklichen Wunsch (#858)
        SignatureRequest::query()->where('document_kind', 'form')->update(['status' => 'withdrawn', 'withdrawn_at' => now()]);
        $url = '/uebertritt/kinder/'.$this->student->id;
        $before = SignatureRequest::query()->where('document_kind', 'form')->count();
        $this->from($url)->post($url.'/unterschrift');
        $this->assertSame($before, SignatureRequest::query()->where('document_kind', 'form')->count());
        $this->post($url.'/unterschrift', ['vor_ort' => true])->assertSessionHasNoErrors();
        $this->assertSame($before + 1, SignatureRequest::query()->where('document_kind', 'form')->count());
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('signature.documents.0.onsite_signed_on', now()->toDateString()));

        // schon mit Deepsign unterschrieben: vor Ort nicht mehr möglich
        SignatureRequest::query()->where('document_kind', 'special_needs')->update(['status' => 'completed', 'completed_at' => now()]);
        $this->post('/uebertritt/code', ['code' => $this->requestCode()])->assertRedirect();
        $this->sign('rueckseite', 'guardian_1')->assertSessionHasErrors(['onsite' => OnsiteSignatures::ALREADY_SIGNED]);
    }

    public function test_bild_und_name_nur_solange_unterschreiben_moeglich(): void
    {
        $this->submitted();
        $this->signInTeacher();
        $this->sign('formular', 'guardian_1')->assertSessionHasNoErrors();
        $this->sign('formular', 'teacher', ['method' => 'typed', 'image' => null, 'typed_name' => 'Merkwert Getippt'])->assertSessionHasNoErrors();
        $this->post('/uebertritt/code', ['code' => $this->requestCode()])->assertRedirect();
        $this->sign('rueckseite', 'guardian_1')->assertSessionHasNoErrors();

        $url = '/uebertritt/kinder/'.$this->student->id;
        $reads = fn (): int => DB::table('security_events')->where('action', ReadLog::ACTION_SPECIAL_NEEDS)->count();
        $start = $reads();
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->whereNot('onsite.documents.1.signers.0.image', null));
        $withContent = $reads() - $start;

        // nach der Frist: nur Stand und Datum, kein Bild, kein Name, kein Leseprotokoll der Rückseite (Auflage 607)
        $this->round->forceFill(['submission_due_on' => now()->subDays(2)->toDateString()])->save();
        $start = $reads();
        $response = $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('onsite.available', false)
            ->where('onsite.documents.0.signers.0.signed', true)
            ->whereNot('onsite.documents.0.signers.0.signed_at', null)
            ->where('onsite.documents.0.signers.0.image', null)
            ->where('onsite.documents.0.signers.2.typed_name', null)
            ->where('onsite.documents.1.signers.0.signed', true)
            ->where('onsite.documents.1.signers.0.image', null));
        $response->assertDontSee('data:image/png', false);
        $response->assertDontSee('Merkwert Getippt');
        $this->assertSame($withContent - 1, $reads() - $start);
    }

    public function test_geloescht_beim_wiederoeffnen_und_bei_nicht_eintretend(): void
    {
        $student = $this->submitted();
        $this->signInTeacher();
        $this->sign('formular', 'guardian_1')->assertSessionHasNoErrors();
        $this->sign('rueckseite', 'teacher')->assertSessionHasNoErrors();
        $this->assertSame(2, OnsiteSignature::query()->count());

        app(TransitionFormService::class)->reopen($student->refresh(), ReopenReason::cases()[0]);
        $this->assertSame(0, OnsiteSignature::query()->count());

        TransitionForm::query()->where('transition_student_id', $student->id)->update(['submitted_at' => now()]);
        $this->sign('formular', 'guardian_1')->assertSessionHasNoErrors();
        $this->signIn('admin');
        $this->post('/verwaltung/kinder/'.$student->id.'/nicht-eintretend', ['confirm' => true])->assertSessionHasNoErrors();
        $this->assertSame(0, OnsiteSignature::query()->count());
        $details = json_decode((string) DB::table('security_events')->where('action', 'student.not_entering')->value('details'), true);
        $this->assertIsArray($details);
        $this->assertSame(1, $details['onsite_signatures']);
    }

    public function test_geloescht_mit_kind_und_rueckbau_nur_ohne_unterschriften(): void
    {
        $student = $this->submitted();
        $row = new OnsiteSignature(['transition_student_id' => $student->id, 'document' => 'formular', 'signer_role' => 'teacher']);
        $row->setTypedName('Klara Lehrperson');
        $row->signed_at = now();
        $row->save();
        TransitionStudent::query()->whereKey($student->id)->delete();
        $this->assertSame(0, DB::table('onsite_signatures')->count());

        /** @var Migration $migration */
        $migration = require base_path(self::MIGRATION);
        $other = TransitionStudent::query()->where('given_name', 'Léa')->firstOrFail();
        $row = new OnsiteSignature(['transition_student_id' => $other->id, 'document' => 'ze1', 'signer_role' => 'guardian_1']);
        $row->setTypedName('Erika Elternteil');
        $row->signed_at = now();
        $row->save();
        try {
            $migration->down();
            $this->fail('Rückbau trotz bestehender Unterschriften');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }
        OnsiteSignature::query()->delete();
        $migration->down();
        $this->assertFalse(Schema::hasTable('onsite_signatures'));
        $migration->up();
        $this->assertTrue(Schema::hasTable('onsite_signatures'));
    }
}
