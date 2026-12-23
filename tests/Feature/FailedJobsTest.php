<?php

namespace Tests\Feature;

use App\Mail\AccountDeletionMail;
use App\Support\FailedJobs;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;
use Throwable;

/** Liste fehlgeschlagener Aufträge ohne Werte aus Abfragen und Personendaten in Meldungen (#443). Nur erfundene Angaben. */
final class FailedJobsTest extends TestCase
{
    use RefreshDatabase;

    private function runFailing(string $kind): string
    {
        config(['queue.default' => 'database']);
        FailingJob::$kind = $kind;
        FailingJob::dispatch();
        $this->artisan('queue:work', ['--once' => true, '--tries' => 1]);

        return (string) DB::table('failed_jobs')->value('exception');
    }

    public function test_datenbankfehler_nur_mit_klasse_sqlstate_und_stelle(): void
    {
        foreach (['database', 'wrapped'] as $kind) {
            $text = $this->runFailing($kind);
            $this->assertStringContainsString('SQLSTATE ', $text);
            $this->assertStringContainsString('QueryException', $text);
            $this->assertMatchesRegularExpression('/SQLSTATE \w{5} \(\d+\), /', $text);   // SQLite unterscheidet nur mit der Nummer
            $this->assertStringNotContainsString('Erika', $text);
            $this->assertStringNotContainsString('gibt_es_nicht', $text);
            $this->assertStringNotContainsString("\n", $text);
            DB::table('failed_jobs')->delete();
        }
    }

    public function test_andere_fehler_bleiben_nachvollziehbar_und_maskiert(): void
    {
        $text = $this->runFailing('other');

        $this->assertStringContainsString('RuntimeException: Dienst antwortet nicht', $text);
        $this->assertStringContainsString('FailedJobsTest.php:', $text);
        $this->assertStringContainsString('FailingJob->handle()', $text);
        $this->assertStringNotContainsString('erika@schule.example', $text);
    }

    /** Mails warten verschlüsselt in `jobs` und `failed_jobs`: Ihr Inhalt nennt Namen und Rollen. */
    public function test_mails_warten_verschluesselt(): void
    {
        foreach ((array) glob(app_path('Mail/*.php')) as $file) {
            $class = 'App\\Mail\\'.basename((string) $file, '.php');
            if (is_a($class, ShouldQueue::class, true)) {
                $this->assertTrue(is_a($class, ShouldBeEncrypted::class, true), $class);
            }
        }
        config(['queue.default' => 'database']);
        Mail::to('leitung@schule.example')->queue(new AccountDeletionMail('deleted', 'Erika Beispiel', 'Schulverwaltung', 'GV-1'));
        $payload = (string) DB::table('jobs')->value('payload');
        $this->assertStringNotContainsString('Erika', $payload);
        $this->assertStringNotContainsString('leitung@', $payload);
        $this->artisan('queue:work', ['--once' => true, '--tries' => 1])->assertSuccessful();
        $this->assertSame([0, 0], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);
    }

    public function test_wiederholen_und_aufraeumen_wie_bisher(): void
    {
        $this->runFailing('other');
        $this->assertInstanceOf(FailedJobs::class, app('queue.failer'));

        $this->artisan('queue:retry', ['id' => ['all']])->assertSuccessful();
        $this->assertSame([0, 1], [DB::table('failed_jobs')->count(), DB::table('jobs')->count()]);

        $this->artisan('queue:work', ['--once' => true, '--tries' => 1]);
        $this->assertSame(1, DB::table('failed_jobs')->count());
        $this->travel(31)->days();
        $this->artisan('queue:prune-failed', ['--hours' => 720])->assertSuccessful();
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }
}

final class FailingJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    public static string $kind = 'other';

    public function handle(): void
    {
        if (self::$kind === 'other') {
            throw new RuntimeException('Dienst antwortet nicht für erika@schule.example');
        }
        try {
            // eigener Sicherungspunkt: PostgreSQL bricht sonst die Transaktion des Tests ab
            DB::transaction(fn () => DB::table('gibt_es_nicht')->where('name', 'Erika Beispiel')->get());
        } catch (Throwable $e) {
            throw self::$kind === 'wrapped' ? new RuntimeException('Umhüllt: '.$e->getMessage(), 0, $e) : $e;
        }
    }
}
