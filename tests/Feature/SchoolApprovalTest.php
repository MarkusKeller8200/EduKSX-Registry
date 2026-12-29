<?php

namespace Tests\Feature;

use App\Approvals\SchoolApprovals;
use App\Documents\DocumentTemplateCatalog;
use App\Documents\DocumentTemplates;
use App\Models\SchoolApproval;
use App\Signature\DigitalSignature;
use App\Support\RegistrySettings;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ApprovesTexts;
use Tests\TestCase;

/** Bestätigungen der Schule und der Schulpflege (#780, Auflagen 2179–2181). Nur erfundene Daten. */
class SchoolApprovalTest extends TestCase
{
    use ApprovesTexts, RefreshDatabase;

    private const URL = '/admin/einstellungen/bestaetigungen';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** @return array<string, mixed> */
    private function row(string $subject): array
    {
        return collect(SchoolApprovals::overview())->firstWhere('subject', $subject) ?? [];
    }

    /**
     * @param  array<string, mixed>  $change
     * @return array<string, mixed>
     */
    private function data(string $subject, array $change = []): array
    {
        return $change + ['approved_by' => SchoolApprovals::SCHOOL_BOARD, 'approved_on' => now()->toDateString(), 'reference' => 'Geschäft 2027-14', 'statement' => true, 'text_hash' => $this->row($subject)['text_hash']];
    }

    public function test_festhalten_zeigen_und_zurueckziehen(): void
    {
        $admin = $this->signIn('admin');
        $this->get(self::URL)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('admin/einstellungen/bestaetigungen')
            ->has('approvals', 5)->where('approvals.2.state', 'open')->where('approvals.2.approval', null));

        $this->put(self::URL.'/board_letter', $this->data('board_letter'))->assertSessionHasNoErrors()->assertRedirect(self::URL);
        $this->get(self::URL)->assertInertia(fn (AssertableInertia $page) => $page->where('approvals.2.state', 'confirmed')
            ->where('approvals.2.approval.approved_by', 'Schulpflege')->where('approvals.2.approval.reference', 'Geschäft 2027-14')
            ->where('approvals.2.approval.recorded_by', $admin->name));
        $this->assertTrue(SchoolApprovals::templateApproved(DocumentTemplateCatalog::BOARD_DECISION));

        // erneuern: die frühere bleibt als Nachweis, es gilt nur eine
        $this->put(self::URL.'/board_letter', $this->data('board_letter', ['reference' => 'Geschäft 2027-20']))->assertSessionHasNoErrors();
        $this->assertSame(2, SchoolApproval::query()->count());
        $this->assertSame(1, SchoolApproval::query()->whereNull('withdrawn_at')->count());

        $this->delete(self::URL.'/board_letter')->assertSessionHasNoErrors();
        $this->assertFalse(SchoolApprovals::templateApproved(DocumentTemplateCatalog::BOARD_DECISION));
        $this->assertSame(2, SchoolApproval::query()->where('withdrawn_by_id', $admin->id)->count());

        // Protokoll ohne Grundlage (Freitext)
        $this->assertSame(2, DB::table('security_events')->where('action', 'school_approval.recorded')->count());
        $this->assertSame(1, DB::table('security_events')->where('action', 'school_approval.withdrawn')->count());
        $this->assertStringNotContainsString('2027-14', (string) DB::table('security_events')->pluck('details')->implode(' '));
    }

    /** #847, Auflage 2196: einschalten erst nach der Bestätigung durch die Schulpflege, Rückzug schaltet die Wirkung sofort ab. */
    public function test_deepsign_von_hand_nur_mit_bestaetigung(): void
    {
        $this->signIn('admin');
        $on = fn (): TestResponse => $this->put('/admin/einstellungen', ['values' => [RegistrySettings::SIGNATURE_PLACEHOLDERS => true]]);
        $on()->assertSessionHasErrors();
        $this->assertFalse(RegistrySettings::signaturePlaceholdersChosen());

        $url = self::URL.'/signature_upload';
        $this->put($url, $this->data('signature_upload', ['approved_by' => SchoolApprovals::SCHOOL_HEAD]))->assertSessionHasErrors('approved_by');
        $this->put($url, $this->data('signature_upload'))->assertSessionHasNoErrors();
        $this->assertFalse(RegistrySettings::signaturePlaceholders());
        $on()->assertSessionHasNoErrors();
        $this->assertTrue(RegistrySettings::signaturePlaceholders());

        $this->delete($url)->assertSessionHasNoErrors();
        $this->assertFalse(RegistrySettings::signaturePlaceholders());
        $this->assertStringContainsString('wirken aber erst', (string) $this->row('signature_upload')['warning']);
    }

    public function test_aenderung_der_vorlage_verlangt_eine_neue_bestaetigung(): void
    {
        $this->signIn('admin');
        $old = $this->data('class_letter');
        $this->approve(SchoolApprovals::CLASS_LETTER);
        $this->assertTrue(SchoolApprovals::templateApproved(DocumentTemplateCatalog::CLASS_ASSIGNMENT));

        app(Settings::class)->set([DocumentTemplates::key(DocumentTemplateCatalog::CLASS_ASSIGNMENT) => '{eltern_name} neu'], null);
        $this->assertFalse(SchoolApprovals::templateApproved(DocumentTemplateCatalog::CLASS_ASSIGNMENT));
        $this->assertSame('outdated', $this->row('class_letter')['state']);

        // eine Seite mit dem alten Wortlaut bestätigt nicht den neuen
        $this->put(self::URL.'/class_letter', $old)->assertSessionHasErrors(['text_hash' => SchoolApprovals::TEXT_CHANGED]);
        app(Settings::class)->set([DocumentTemplates::key(DocumentTemplateCatalog::CLASS_ASSIGNMENT) => '{eltern_name} [OFFEN: Satz]'], null);
        $this->put(self::URL.'/class_letter', $this->data('class_letter'))->assertSessionHasErrors(['text_hash' => SchoolApprovals::OPEN_POINTS]);
        // andere Vorlagen brauchen keine Bestätigung
        $this->assertTrue(SchoolApprovals::templateApproved('terminplan'));
    }

    public function test_anderer_bezirksrat_verlangt_eine_neue_bestaetigung(): void
    {
        $this->approve(SchoolApprovals::BOARD_LETTER);
        $this->assertNotNull(SchoolApprovals::valid(SchoolApprovals::BOARD_LETTER));
        app(Settings::class)->set([RegistrySettings::DISTRICT_COUNCIL => 'Musterbezirk, Musterplatz 1, 8888 Musterhausen'], null);
        $this->assertNull(SchoolApprovals::valid(SchoolApprovals::BOARD_LETTER));
    }

    public function test_nachweis_schulleitungen_und_verlauf(): void
    {
        $this->signIn('admin');
        $this->put(self::URL.'/primary_heads', $this->data('primary_heads', ['approved_by' => SchoolApprovals::SCHOOL_HEAD]))->assertSessionHasNoErrors();
        $this->delete(self::URL.'/primary_heads')->assertSessionHasNoErrors();
        $this->get(self::URL)->assertInertia(fn (AssertableInertia $page) => $page->where('approvals.4.state', 'open')->has('approvals.4.earlier', 1)
            ->where('approvals.4.earlier.0.reference', 'Geschäft 2027-14'));
    }

    public function test_aendern_nur_mit_frischem_zweitem_faktor(): void
    {
        foreach (['admin.bestaetigungen.store', 'admin.bestaetigungen.destroy'] as $name) {
            $this->assertContains('two-factor.fresh', app('router')->getRoutes()->getByName($name)?->gatherMiddleware() ?? []);
        }
    }

    public function test_digitale_unterschrift_nur_im_bestaetigten_umfang(): void
    {
        $this->signIn('admin');
        $set = fn (string $choice) => $this->put('/admin/einstellungen', ['values' => [RegistrySettings::DIGITAL_SIGNATURE => $choice]]);
        $set(DigitalSignature::DEEPSIGN)->assertSessionHasErrors([RegistrySettings::DIGITAL_SIGNATURE => SchoolApprovals::NOT_COVERED]);
        $set(DigitalSignature::NONE)->assertSessionHasNoErrors();

        $this->put(self::URL.'/digital_signature', $this->data('digital_signature'))->assertSessionHasErrors('scope');
        $this->put(self::URL.'/digital_signature', $this->data('digital_signature', ['scope' => 'deepsign']))->assertSessionHasNoErrors();
        $set(DigitalSignature::BOTH)->assertSessionHasErrors(RegistrySettings::DIGITAL_SIGNATURE);
        $set(DigitalSignature::DEEPSIGN)->assertSessionHasNoErrors();
        $this->assertTrue(DigitalSignature::deepsignSufficient());

        // solange sie gilt, lässt sich die Bestätigung nicht zurückziehen
        $this->delete(self::URL.'/digital_signature')->assertSessionHasErrors(['subject' => SchoolApprovals::IN_USE]);
        $this->put(self::URL.'/digital_signature', $this->data('digital_signature', ['scope' => 'both']))->assertSessionHasNoErrors();
        $set(DigitalSignature::BOTH)->assertSessionHasNoErrors();
        $this->put(self::URL.'/digital_signature', $this->data('digital_signature', ['scope' => 'deepsign']))->assertSessionHasErrors(['scope' => SchoolApprovals::IN_USE]);
        $set(DigitalSignature::NONE)->assertSessionHasNoErrors();
        $this->delete(self::URL.'/digital_signature')->assertSessionHasNoErrors();
    }

    public function test_schon_eingeschaltet_bleibt_und_wird_angezeigt(): void
    {
        $this->signIn('admin');
        app(Settings::class)->set([RegistrySettings::DIGITAL_SIGNATURE => DigitalSignature::DEEPSIGN], null);
        $this->assertNotNull($this->row('digital_signature')['warning']);
        // andere Einstellungen lassen sich weiter speichern, der bisherige Stand bleibt
        $this->put('/admin/einstellungen', ['values' => [RegistrySettings::DIGITAL_SIGNATURE => DigitalSignature::DEEPSIGN]])->assertSessionHasNoErrors();
        $this->approve(SchoolApprovals::DIGITAL_SIGNATURE, DigitalSignature::DEEPSIGN);
        $this->assertNull($this->row('digital_signature')['warning']);
    }

    public function test_eingaben_geprueft(): void
    {
        $this->signIn('admin');
        foreach ([
            'approved_by' => SchoolApprovals::SCHOOL_HEAD,   // diesen Brief bestätigt nur die Schulpflege
            'approved_on' => now()->addDays(2)->toDateString(),
            'reference' => '   ',
            'statement' => false,
            'scope' => 'both',
        ] as $field => $value) {
            $this->put(self::URL.'/board_letter', $this->data('board_letter', [$field => $value]))->assertSessionHasErrors($field);
        }
        $this->put(self::URL.'/unbekannt', $this->data('board_letter'))->assertNotFound();
        $this->assertSame(0, SchoolApproval::query()->count());
    }

    public function test_nur_mit_recht_fuer_einstellungen(): void
    {
        foreach (['editor', 'reader', 'school_head'] as $role) {
            $this->signIn($role);
            $this->get(self::URL)->assertForbidden();
            $this->put(self::URL.'/board_letter', $this->data('board_letter'))->assertForbidden();
            $this->delete(self::URL.'/board_letter')->assertForbidden();
        }
        $this->assertSame(0, SchoolApproval::query()->count());
    }
}
