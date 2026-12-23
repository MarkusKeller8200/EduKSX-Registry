<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use Throwable;

/** Meldungen geplanter Befehle im Protokoll des Containers, Datenbankfehler ohne Werte (#441). */
final class ScheduledCommandLogTest extends TestCase
{
    use RefreshDatabase;

    /** Wie im Container: Kanal 9 vererbt, stdout und stderr des Befehls verworfen. */
    public function test_meldung_kommt_trotz_verworfener_ausgabe_an(): void
    {
        $command = escapeshellarg(PHP_BINARY).' artisan tinker --execute='.escapeshellarg('Illuminate\Support\Facades\Log::error("probe.geplant anna.muster@schule.example"); echo "ausgabe";');
        $process = Process::fromShellCommandline("exec 9>&2; LOG_STDERR_STREAM=php://fd/9 {$command} > /dev/null 2>&1", base_path(), ['LOG_CHANNEL' => 'stderr', 'HOME' => sys_get_temp_dir()], null, 60);
        $process->run();

        $this->assertStringContainsString('probe.geplant', $process->getErrorOutput());
        $this->assertStringNotContainsString('anna.muster', $process->getErrorOutput());
        $this->assertStringNotContainsString('ausgabe', $process->getErrorOutput().$process->getOutput());
    }

    public function test_startskript_oeffnet_den_kanal_nur_fuer_den_scheduler(): void
    {
        $script = (string) file_get_contents(base_path('docker/entrypoint.sh'));
        $channel = strpos($script, "if [ \"\$ROLE\" = \"scheduler\" ]; then\n        exec 9>&2\n        export LOG_STDERR_STREAM=php://fd/9\n");
        $this->assertGreaterThan(strpos($script, 'php artisan optimize'), $channel, 'erst nach dem Zwischenspeichern der Einstellungen');
    }

    public function test_nur_ein_kanal_gilt_als_ziel(): void
    {
        foreach (['php://fd/9' => 'php://fd/9', '/tmp/anderswo' => 'php://stderr', '' => 'php://stderr'] as $value => $expected) {
            config(['logging.channels.stderr.handler_with.stream' => 'php://stderr']);
            putenv("LOG_STDERR_STREAM={$value}");
            try {
                (new AppServiceProvider($this->app))->register();
            } finally {
                putenv('LOG_STDERR_STREAM');
            }
            $this->assertSame($expected, config('logging.channels.stderr.handler_with.stream'));
        }
    }

    public function test_datenbankfehler_ohne_werte(): void
    {
        try {
            DB::table('gibt_es_nicht')->where('name', 'Erika Beispiel')->get();
            $this->fail('Die Abfrage hätte scheitern müssen.');
        } catch (Throwable $e) {
            $error = $e;
        }
        Log::spy();
        foreach ([$error, new RuntimeException('Umhüllt: '.$error->getMessage(), 0, $error)] as $reported) {
            app(ExceptionHandler::class)->report($reported);
        }
        Log::shouldHaveReceived('error')->twice()->withArgs(fn (string $message, array $context): bool => $message === 'registry.database_error'
            && $context['sqlstate'] !== '' && ! str_contains((string) json_encode($context), 'Erika'));
        Log::shouldHaveReceived('error')->twice();   // sonst nichts
    }
}
