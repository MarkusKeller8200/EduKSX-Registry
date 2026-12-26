<?php

namespace Tests\Feature;

use App\Documents\DocumentDocx;
use App\Documents\DocumentLogo;
use App\Documents\DocumentPdf;
use App\Mail\AccountConfirmationMail;
use App\Mail\AccountNoticeMail;
use App\Mail\InvitationMail;
use App\Mail\ParentConfirmMail;
use App\Mail\Templates\MailMarkup;
use App\Mail\Templates\MailTemplates;
use App\Mail\Templates\TemplatedMail;
use App\Models\SchoolLogo;
use EduKSX\Core\Settings\Settings;
use Illuminate\Contracts\Mail\Factory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;
use ReflectionClass;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/** Jede Mail als Text und HTML aus derselben Vorlage (#579, Auflagen 1586–1588). */
final class HtmlMailTest extends TestCase
{
    use RefreshDatabase;

    private function sent(Mailable $mail): Email
    {
        // direkt senden, auch Mails der Warteschlange; den Mailer wählt RoutedMail
        config(['mail.default' => 'array']);
        $message = $mail->to('erika@schule.example')->send(app(Factory::class))?->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $message);

        return $message;
    }

    public function test_jede_mail_klasse_verschickt_text_und_html(): void
    {
        $classes = collect(File::allFiles(app_path()))
            ->filter(fn ($file): bool => str_contains($file->getContents(), 'extends Mailable'))
            ->map(fn ($file): string => 'App\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname()));
        $this->assertGreaterThan(30, $classes->count());
        foreach ($classes as $class) {
            $reflection = new ReflectionClass($class);
            $this->assertContains(TemplatedMail::class, class_uses_recursive($class), $class);
            // eigener Inhalt würde die HTML-Fassung umgehen
            $this->assertSame((new ReflectionClass(TemplatedMail::class))->getFileName(), $reflection->getMethod('content')->getFileName(), $class);
            $this->assertFalse($reflection->hasMethod('build'), $class);
        }
    }

    public function test_bestaetigung_der_adresse_als_text_und_html(): void
    {
        $link = 'https://registry.example/bestaetigen/adresse#t=abc';
        foreach ([false, true] as $changed) {
            $mail = $this->sent(new AccountConfirmationMail('Petra Beispiel', $link, '02.01.2027', $changed));
            $this->assertStringContainsString($link, (string) $mail->getTextBody());
            $this->assertStringContainsString('href="'.$link.'"', (string) $mail->getHtmlBody());
        }
    }

    public function test_auszeichnung_gilt_nur_fuer_die_vorlage(): void
    {
        $blocks = MailMarkup::blocks(
            "Hallo **{name}**\nSiehe https://fremd.example\n\n- **Eins**\n- zwei {hinweis}\n\n{link}\n{signatur}",
            ['name' => '**Roh** <i>', 'hinweis' => '', 'link' => 'https://registry.example/a#t=x. Bitte', 'signatur' => "https://sig.example\nSchule"],
        );
        $this->assertSame(['paragraph', 'item', 'item', 'paragraph'], array_column($blocks, 'type'));
        $this->assertSame(['text' => '**Roh** <i>', 'bold' => true, 'link' => null], $blocks[0]['runs'][1]);
        $links = array_values(array_filter(array_merge(...array_column($blocks, 'runs')), fn (array $run): bool => $run['link'] !== null));
        $this->assertSame(['https://registry.example/a#t=x'], array_column($links, 'link'));
        $this->assertSame('Hallo Welt', MailTemplates::renderBody('Hallo **{name}**', ['name' => 'Welt'], []));
    }

    public function test_mail_hat_text_und_html_ohne_fremde_links(): void
    {
        app(Settings::class)->set([
            'school.name' => 'Schule <Muster>',
            MailTemplates::keys('zugang-klp', 'standard')[1] => "**Guten Tag** {name}\n\n- <script>alert(1)</script>\n\n{zugang}",
        ], null);
        $link = 'https://registry.example/anmelden/passwort/abc?x=1&y=2';
        $mail = $this->sent(new InvitationMail('<b>Petra</b> https://boese.example', '6a', 'Schulhaus', $link, '31.03.2027', '15.06.2027'));
        $html = (string) $mail->getHtmlBody();
        $text = (string) $mail->getTextBody();

        $this->assertStringContainsString('Guten Tag <b>Petra</b> https://boese.example', $text);
        $this->assertStringNotContainsString('**', $text);
        $this->assertStringContainsString($link, $text);
        $this->assertStringContainsString('lang="de-CH"', $html);
        $this->assertStringContainsString('<strong>Guten Tag</strong>', $html);
        $this->assertStringContainsString('&lt;b&gt;Petra&lt;/b&gt;', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringContainsString('<ul', $html);
        preg_match_all('/<a href="([^"]*)"/', $html, $links);
        $this->assertSame([$link], array_map(fn (string $href): string => html_entity_decode($href), $links[1]));
        // nichts wird nachgeladen: ohne Logo steht der Name der Schule
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('Schule &lt;Muster&gt;', $html);
    }

    public function test_logo_reist_als_anhang_mit(): void
    {
        $image = imagecreatetruecolor(300, 90);
        ob_start();
        imagepng($image);
        SchoolLogo::store((string) ob_get_clean());
        $mail = $this->sent(new ParentConfirmMail('Erika', 'https://registry.example/eltern/adresse#t=abc', 48));
        $html = (string) $mail->getHtmlBody();

        $this->assertMatchesRegularExpression('/<img src="cid:[^"]+"/', $html);
        $this->assertDoesNotMatchRegularExpression('/(src|url\()\s*=?\s*["\']?https?:/', $html);
        $this->assertCount(1, $mail->getAttachments());
        $this->assertSame('inline', $mail->getAttachments()[0]->getDisposition());
        $this->assertStringContainsString('href="https://registry.example/eltern/adresse#t=abc"', $html);
        $this->assertStringContainsString('https://registry.example/eltern/adresse#t=abc', (string) $mail->getTextBody());
    }

    public function test_fett_gilt_je_zeile_in_text_und_html_gleich(): void
    {
        $template = "**a\nb** und **c**";
        $runs = MailMarkup::blocks($template, [])[0]['runs'];
        $this->assertSame(MailMarkup::plain($template), implode('', array_column($runs, 'text')));
        $this->assertSame("**a\nb** und c", MailMarkup::plain($template));
        $this->assertSame(['c'], array_column(array_filter($runs, fn (array $run): bool => $run['bold']), 'text'));
    }

    public function test_grosses_logo_reist_verkleinert_mit(): void
    {
        // Rauschen lässt sich kaum komprimieren: die grösste Datei bei diesen Massen
        $image = imagecreatetruecolor(1000, 185);
        for ($x = 0; $x < 1000; $x++) {
            for ($y = 0; $y < 185; $y++) {
                imagesetpixel($image, $x, $y, random_int(0, 0xFFFFFF));
            }
        }
        ob_start();
        imagepng($image);
        $original = (string) ob_get_clean();
        SchoolLogo::store($original);

        foreach ([1, 2] as $run) {   // zweiter Lauf aus dem Zwischenspeicher
            $attached = $this->sent(new ParentConfirmMail('Erika', 'https://registry.example/a#t=abc', 48))->getAttachments()[0]->getBody();
            [$width, $height] = (array) getimagesizefromstring($attached);
            $this->assertLessThanOrEqual(454, $width, (string) $run);
            $this->assertLessThanOrEqual(84, $height);
            $this->assertLessThan(160_000, strlen($attached));
        }
        $this->assertGreaterThan(400_000, strlen($original));
    }

    public function test_defektes_logo_bricht_nichts_ab(): void
    {
        $image = imagecreatetruecolor(300, 90);
        ob_start();
        imagepng($image);
        SchoolLogo::store((string) ob_get_clean());
        $broken = substr((string) base64_decode(SchoolLogo::current()?->content ?? '', true), 0, 40);
        SchoolLogo::current()?->forceFill(['content' => base64_encode($broken), 'sha256' => hash('sha256', $broken)])->save();

        $this->assertNull(DocumentLogo::current());
        $mail = $this->sent(new ParentConfirmMail('Erika', 'https://registry.example/a#t=abc', 48));
        $this->assertStringNotContainsString('<img', (string) $mail->getHtmlBody());
        $this->assertCount(0, $mail->getAttachments());
        $blocks = [['type' => 'paragraph', 'runs' => [['text' => 'Text', 'bold' => false, 'open' => false]]]];
        $meta = ['title' => 'T', 'sender' => 'Schule', 'footer' => 'F', 'draft' => false, 'parties' => [], 'logo' => DocumentLogo::current()];
        $this->assertStringStartsWith('%PDF-', app(DocumentPdf::class)->render($blocks, $meta));
        $this->assertStringStartsWith('PK', app(DocumentDocx::class)->render($blocks, $meta));
    }

    public function test_angefuegter_satz_steht_in_beiden_fassungen(): void
    {
        app(Settings::class)->set([MailTemplates::keys('konto-mitteilung', 'enabled')[1] => 'Kurz.'], null);
        $mail = $this->sent(new AccountNoticeMail('enabled', 'Petra Beispiel', dueOn: '23.03.2027'));
        $this->assertStringContainsString('bis 23.03.2027', (string) $mail->getTextBody());
        $this->assertStringContainsString('bis 23.03.2027', (string) $mail->getHtmlBody());
    }

    public function test_vorschau_der_vorlage(): void
    {
        $url = '/admin/mail/vorlagen/einladung-primar/standard/vorschau';
        $this->signIn('secretariat');
        $this->postJson($url, ['body' => 'x'])->assertForbidden();
        $this->signIn('admin');
        $this->get('/admin/mail/vorlagen/einladung-primar')->assertInertia(fn (AssertableInertia $page) => $page->has('placeholders.0.group'));
        $response = $this->postJson($url, ['subject' => 'Für {gemeinde}', 'body' => '**{name}**'])->assertOk();
        $this->assertSame('Für Primarschule Musterdorf', $response->json('subject'));
        $this->assertTrue($response->json('blocks.0.runs.0.bold'));
        $links = collect($response->json('blocks'))->flatMap(fn (array $block): array => $block['runs'])->whereNotNull('link');
        $this->assertNotEmpty($links);
        $this->postJson('/admin/mail/vorlagen/einladung-primar/gibt-es-nicht/vorschau')->assertNotFound();
    }
}
