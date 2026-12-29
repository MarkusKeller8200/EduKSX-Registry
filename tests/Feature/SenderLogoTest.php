<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Documents\DocumentDocx;
use App\Documents\DocumentLogo;
use App\Documents\DocumentPdf;
use App\Documents\Letterhead;
use App\Documents\LogoHead;
use App\Documents\LogoPlacement;
use App\Documents\LogoPurpose;
use App\Mail\InvitationMail;
use App\Models\ConversationAppointment;
use App\Models\ParentAccess;
use App\Models\PrimaryOfficeProfile;
use App\Models\SchoolLogo;
use App\Models\SendingMunicipality;
use App\Models\SendingMunicipalityLogo;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use App\Transition\Parents\Info\SignatureInfo;
use App\Transition\Parents\Letter\ParentLetterPdf;
use App\Transition\Process\ParentLetter;
use EduKSX\Core\Data\DataChanges;
use Illuminate\Contracts\Mail\Factory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/** Logos für Briefe und Mail-Signatur, je für die Sekundarschule und jede Schulgemeinde (#812). Alle Bilder erzeugt der Test. */
final class SenderLogoTest extends TestCase
{
    use RefreshDatabase;

    private function image(int $width = 120, int $height = 40, int $red = 200): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, $red, 30, 60));
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function file(?string $bytes = null, string $name = 'logo.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $bytes ?? $this->image());
    }

    private function sent(?SendingMunicipality $municipality): Email
    {
        config(['mail.default' => 'array']);
        $mail = (new InvitationMail('Petra Muster', '6a', 'Schulhaus', 'https://registry.example/x', '31.03.2027', '15.06.2027'))->signedBy($municipality);
        // wie aus der Warteschlange
        $message = unserialize(serialize($mail))->to('petra@schule.example')->send(app(Factory::class))?->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $message);

        return $message;
    }

    public function test_sekundarschule_pflegt_zwei_logos_und_den_platz(): void
    {
        $this->signIn('admin');
        $url = '/admin/einstellungen/logo/';
        $this->post($url.'document', ['image' => $this->file(), 'placement' => 'full'])->assertSessionHasNoErrors();
        $this->post($url.'mail', ['image' => $this->file($this->image(50, 50))])->assertSessionHasNoErrors();
        $this->assertSame(2, SchoolLogo::query()->count());
        $this->assertSame(LogoPlacement::Full, SchoolLogo::placement());

        // nur der Platz, dann ein neues Bild: der Platz bleibt
        $this->post($url.'document', ['placement' => 'right'])->assertSessionHasNoErrors();
        $this->post($url.'document', ['image' => $this->file($this->image(80, 20))])->assertSessionHasNoErrors();
        $this->assertSame([LogoPlacement::Right, 80], [SchoolLogo::current()?->placement, SchoolLogo::current()?->width]);
        $this->post($url.'document', ['placement' => 'unten'])->assertSessionHasErrors('placement');
        $this->post($url.'mail', ['placement' => 'right'])->assertSessionHasNoErrors();

        $this->get('/admin/einstellungen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('logos.document.width', 80)->where('logos.mail.width', 50));
        $this->get($url.'mail')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get($url.'anderes')->assertNotFound();
        $this->delete($url.'mail')->assertSessionHasNoErrors();
        $this->assertNull(SchoolLogo::current(LogoPurpose::Mail));
        $this->assertNotNull(SchoolLogo::current());

        // öffentlich ist nur das Logo für Briefe
        SchoolLogo::store($this->image(), LogoPurpose::Mail);
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get('/schullogo')->assertOk();
        $this->get($url.'mail')->assertRedirect('/anmelden');
    }

    public function test_svg_nimmt_der_server_nie_an(): void
    {
        $this->signIn('admin');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script></svg>';
        $this->post('/admin/einstellungen/logo/document', ['image' => $this->file($svg, 'logo.svg')])->assertSessionHasErrors('image');
        $this->assertNull(SchoolLogo::current());
    }

    public function test_dossier_der_schulgemeinde_mit_rechten_protokoll_und_historie(): void
    {
        $municipality = SendingMunicipality::factory()->create();
        $base = '/verwaltung/schulen/'.$municipality->id;
        $this->signIn('reader');
        $this->post($base.'/logo/document', ['image' => $this->file()])->assertForbidden();
        $this->get($base.'/logo/document')->assertForbidden();

        $this->signIn('admin');
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subMinutes(30)->getTimestamp()]);
        $this->post($base.'/logo/document', ['image' => $this->file()])->assertRedirect();
        $this->assertNull(SendingMunicipalityLogo::of($municipality->id, LogoPurpose::Document));

        $this->signIn('admin');
        $this->post($base.'/logo/document', ['image' => $this->file(), 'placement' => 'full'])->assertSessionHasNoErrors();
        $this->post($base.'/logo/mail', ['image' => $this->file()])->assertSessionHasNoErrors();
        $this->get($base)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('logos.document.placement', 'full')->where('logos.mail.width', 120)->where('has_signature', false));
        $this->get($base.'/logo/document')->assertOk();
        $this->delete($base.'/logo/document')->assertSessionHasNoErrors();
        $this->assertNull(SendingMunicipalityLogo::of($municipality->id, LogoPurpose::Document));

        $events = DB::table('security_events')->whereIn('action', ['municipality.logo_changed', 'municipality.logo_removed'])->get();
        $this->assertCount(3, $events);
        $history = DB::table(DataChanges::table())->where('subject_type', 'sending_municipality_logos')->get();
        $this->assertCount(3, $history);
        $this->assertStringNotContainsString('iVBORw0', $events->toJson().$history->toJson());

        // eine andere Schule sieht und ändert nichts
        Organization::run('01937a00-0000-7000-8000-0000000000bb', function () use ($municipality): void {
            $this->assertNull(SendingMunicipalityLogo::of($municipality->id, LogoPurpose::Mail));
        });
        $municipality->delete();
        $this->assertSame(0, DB::table('sending_municipality_logos')->count());
    }

    public function test_schulgemeinde_pflegt_nur_die_eigenen_logos(): void
    {
        $municipality = SendingMunicipality::factory()->create();
        $other = SendingMunicipality::factory()->create();
        $person = function (string $role) use ($municipality): User {
            $user = User::factory()->withTwoFactor()->make(['role' => $role]);
            $user->forceFill(['sending_municipality_id' => $municipality->id, 'last_login_on' => today()])->save();
            $profile = new PrimaryOfficeProfile(['given_name' => 'Erika', 'family_name' => 'Muster']);
            $profile->forceFill(['user_id' => $user->id, 'confirmed_at' => now()])->save();

            return $user;
        };
        $url = '/primar/gemeinde/logo/document';
        $fresh = [TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()];
        $this->actingAs($person('primary_office'))->withSession($fresh);
        $this->post($url, ['image' => $this->file()])->assertForbidden();
        $this->delete($url)->assertForbidden();

        $this->actingAs($person('primary_office_admin'))->withSession([TwoFactor::SESSION_CONFIRMED => now()->subMinutes(30)->getTimestamp()]);
        $this->post($url, ['image' => $this->file()])->assertRedirect();
        $this->assertSame(0, SendingMunicipalityLogo::query()->count());
        $this->withSession($fresh);
        // eine Gemeinde in der Anfrage zählt nicht
        $this->post($url, ['image' => $this->file(), 'sending_municipality_id' => $other->id])->assertSessionHasNoErrors();
        $this->assertSame([$municipality->id], SendingMunicipalityLogo::query()->pluck('sending_municipality_id')->all());
        $this->get($url)->assertOk();
        $this->get('/primar/gemeinde')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('municipality.logos.document.width', 120)->where('municipality.logos.mail', null));
        $this->post('/verwaltung/schulen/'.$other->id.'/logo/document', ['image' => $this->file()])->assertForbidden();
        $this->delete($url)->assertSessionHasNoErrors();
        $this->assertSame(0, SendingMunicipalityLogo::query()->count());
    }

    public function test_signatur_der_mail_traegt_das_logo_der_unterschreibenden_stelle(): void
    {
        $municipality = SendingMunicipality::factory()->create(['name' => 'Schule Musterhausen']);
        SchoolLogo::store($this->image(300, 90));
        // ohne Logo für die Signatur: wie bisher im Kopf
        $html = (string) $this->sent($municipality)->getHtmlBody();
        $this->assertSame(1, substr_count($html, '<img'));
        $this->assertLessThan(strpos($html, 'Petra Muster'), strpos($html, '<img'));

        $sek = SchoolLogo::store($this->image(100, 50, 10), LogoPurpose::Mail);
        $own = SendingMunicipalityLogo::store($municipality, $this->image(100, 50, 90), LogoPurpose::Mail);
        // ohne eigene Signatur unterschreibt die Sek, also auch ihr Logo
        $mail = $this->sent($municipality);
        $html = (string) $mail->getHtmlBody();
        $this->assertSame(1, substr_count($html, '<img'));
        $this->assertGreaterThan(strpos($html, 'Petra Muster'), strpos($html, '<img'));
        $this->assertSame($sek->bytes(), $mail->getAttachments()[0]->getBody());

        $municipality->forceFill(['mail_signature' => 'Schulverwaltung Musterhausen'])->save();
        $mail = $this->sent($municipality);
        $this->assertCount(1, $mail->getAttachments());
        $this->assertSame($own->bytes(), $mail->getAttachments()[0]->getBody());
        $this->assertStringContainsString('alt="Schule Musterhausen"', (string) $mail->getHtmlBody());

        // eigene Signatur ohne eigenes Logo: nie das Signatur-Logo der Sek
        $own->delete();
        $html = (string) $this->sent($municipality)->getHtmlBody();
        $this->assertLessThan(strpos($html, 'Petra Muster'), strpos($html, '<img'));
    }

    public function test_masse_und_platz(): void
    {
        $logo = ['bytes' => '', 'mime' => 'image/png', 'width' => 2000, 'height' => 300, 'placement' => 'full'];
        $this->assertSame(['x' => 0.0, 'y' => 0.0, 'width' => 210.0, 'height' => 31.5], LogoHead::box($logo, 25));
        $square = ['width' => 500, 'height' => 500] + $logo;
        $this->assertSame(['x' => 85.0, 'y' => 0.0, 'width' => 40.0, 'height' => 40.0], LogoHead::box($square, 25));
        $right = ['placement' => 'right'] + $square;
        $this->assertSame(['x' => 171.0, 'y' => 5.5, 'width' => 14.0, 'height' => 14.0], LogoHead::box($right, 25));

        $meta = ['title' => '', 'sender' => 'Schule', 'footer' => '', 'draft' => true, 'parties' => [], 'paper' => Letterhead::plain()];
        $this->assertSame(32.0, DocumentPdf::contentTop($meta + ['logo' => $right]));
        $this->assertSame(43.5, DocumentPdf::contentTop($meta + ['logo' => $logo]));
    }

    /** @return array<string, array{LogoPlacement}> */
    public static function placements(): array
    {
        return ['rechts' => [LogoPlacement::Right], 'Band' => [LogoPlacement::Full]];
    }

    #[DataProvider('placements')]
    public function test_briefe_mit_logo_bleiben_auf_einer_seite(LogoPlacement $placement): void
    {
        // höchstes Band: 40 mm
        $image = $this->image(1050, 200);
        $student = TransitionStudent::factory()->create();
        $guardian = TransitionGuardian::factory()->create(['transition_student_id' => $student->id]);
        SchoolLogo::store($image, LogoPurpose::Document, $placement);
        // langer Ort: die Zeile mit dem Termin bricht um
        ConversationAppointment::factory()->create([
            'transition_student_id' => $student->id,
            'scheduled_at' => now()->addWeek(),
            'place' => 'Schulhaus Musterhausen, Trakt B, 2. Obergeschoss, Gruppenraum neben dem Zimmer 214, Musterweg 1, 8888 Musterhausen',
        ]);
        $parent = fn (): string => (new ParentLetterPdf)->bytes($student, $guardian, null, 'ABCD-EFGH-JKLM');
        $pdfs = [
            'Elternbrief' => $parent(),
            'Einladung' => ParentLetter::pdf($student, 'Titel', 'Text', ['Datum' => '1. März 2027'], 'Schluss'),
            'Information' => (new SignatureInfo)->bytes(),
        ];
        foreach ($pdfs as $name => $pdf) {
            $this->assertSame(1, preg_match_all('~/Type\s*/Page\b(?!s)~', $pdf), $name);
            $this->assertGreaterThan(0, preg_match_all('~/Subtype\s*/Image~', $pdf), $name);
        }

        $blocks = [['type' => 'paragraph', 'runs' => [['text' => 'Text', 'bold' => false, 'open' => false]]]];
        $meta = ['title' => 'T', 'sender' => 'Schule', 'footer' => 'F', 'draft' => true, 'parties' => [], 'logo' => DocumentLogo::current(), 'paper' => Letterhead::plain()];
        $this->assertStringContainsString('/Image', (new DocumentPdf)->render($blocks, $meta));
        $word = (new DocumentDocx)->render($blocks, $meta);
        $this->assertStringStartsWith('PK', $word);
    }

    public function test_elternbrief_traegt_das_logo_der_schulgemeinde(): void
    {
        $student = TransitionStudent::factory()->create();
        $id = (string) $student->sending_municipality_id;
        SchoolLogo::store($this->image(120, 40));
        $this->assertNull(DocumentLogo::ofMunicipality($id));
        SendingMunicipalityLogo::store(SendingMunicipality::query()->findOrFail($id), $this->image(77, 33), LogoPurpose::Document, LogoPlacement::Full);
        $guardian = TransitionGuardian::factory()->create(['transition_student_id' => $student->id]);
        $pdf = (new ParentLetterPdf)->bytes($student, $guardian, null, null);
        $this->assertMatchesRegularExpression('~/Width 77\b~', $pdf);
        $this->assertDoesNotMatchRegularExpression('~/Width 120\b~', $pdf);

        // Auflage 2183: Der Text, auch der Name im Kopf, hängt nicht vom Logo ab
        SendingMunicipalityLogo::query()->delete();
        $sek = (new ParentLetterPdf)->bytes($student, $guardian, null, null);
        $this->assertMatchesRegularExpression('~/Width 120\b~', $sek);
        $this->assertGreaterThan(5, count($this->texts($sek)));
        $this->assertTrue($this->texts($sek) === $this->texts($pdf));
    }

    /** @return list<string> Textzeilen eines PDF (als Zeichennummern der Schrift) */
    private function texts(string $pdf): array
    {
        preg_match_all('/\/Length (\d+)[^>]*>>\s*stream\r?\n/', $pdf, $streams, PREG_OFFSET_CAPTURE);
        foreach ($streams[0] as $i => [$header, $offset]) {
            $content = (string) @gzuncompress(substr($pdf, $offset + strlen($header), (int) $streams[1][$i][0]));
            if (preg_match_all('/Td \((.*?)\) Tj/s', $content, $lines) > 0) {
                return $lines[1];
            }
        }

        return [];
    }

    /** Musterbrief (#907, Auflage 2275): eigenes Logo, sonst das der Sekundarschule; erfundene Angaben, nichts gespeichert */
    public function test_musterbrief_der_eigenen_schulgemeinde(): void
    {
        $url = '/primar/gemeinde/musterbrief.pdf';
        $this->get($url)->assertRedirect();
        $municipality = SendingMunicipality::factory()->create();
        $other = SendingMunicipality::factory()->create();
        $user = User::factory()->withTwoFactor()->make(['role' => 'primary_office']);
        $user->forceFill(['sending_municipality_id' => $municipality->id, 'last_login_on' => today()])->save();
        $profile = new PrimaryOfficeProfile(['given_name' => 'Erika', 'family_name' => 'Muster']);
        $profile->forceFill(['user_id' => $user->id, 'confirmed_at' => now()])->save();
        $student = TransitionStudent::factory()->create(['sending_municipality_id' => $municipality->id]);
        TransitionGuardian::factory()->create(['transition_student_id' => $student->id]);
        SchoolLogo::store($this->image(120, 40));
        SendingMunicipalityLogo::store($other, $this->image(99, 33), LogoPurpose::Document, LogoPlacement::Full);

        // lesen darf auch, wer nichts ändern darf
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $sek = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('no-store', (string) $sek->headers->get('Cache-Control'));
        $this->assertMatchesRegularExpression('~/Width 120\b~', (string) $sek->getContent());

        SendingMunicipalityLogo::store($municipality, $this->image(77, 33), LogoPurpose::Document, LogoPlacement::Right);
        // eine Gemeinde in der Anfrage zählt nicht
        DB::enableQueryLog();
        $own = (string) $this->get($url.'?sending_municipality_id='.$other->id)->assertOk()->getContent();
        $queries = implode("\n", array_column(DB::getQueryLog(), 'query'));
        DB::disableQueryLog();
        $this->assertMatchesRegularExpression('~/Width 77\b~', $own);
        $this->assertSame(1, preg_match_all('~/Type /Page\b(?!s)~', $own));
        // liest keine Angaben von Kindern oder Eltern, nur die drei Prüfungen auf den Kontaktschutz ohne Treffer
        $this->assertDoesNotMatchRegularExpression('/^select \* from "(transition_students|transition_guardians|parent_accesses)"/m', $queries);
        $this->assertSame(0, ParentAccess::query()->count());

        $this->actingAs(User::factory()->withTwoFactor()->create(['role' => 'admin']))->get($url)->assertForbidden();
    }

    public function test_sammelbrief_mit_band_hat_eine_seite_je_brief(): void
    {
        SchoolLogo::store($this->image(1050, 200), LogoPurpose::Document, LogoPlacement::Full);
        $student = TransitionStudent::factory()->create();
        $guardian = TransitionGuardian::factory()->create(['transition_student_id' => $student->id]);
        $letter = ['student' => $student, 'guardian' => $guardian, 'access' => null, 'code' => 'ABCD-EFGH-JKLM'];
        $this->assertSame(3, preg_match_all('~/Type\s*/Page\b(?!s)~', (new ParentLetterPdf)->classBytes([$letter, $letter, $letter])));
    }
}
