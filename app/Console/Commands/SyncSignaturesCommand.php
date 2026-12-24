<?php

namespace App\Console\Commands;

use App\Jobs\PollSignatureRequest;
use App\Models\SignatureRequest;
use App\Signature\SignatureWorkflow;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Abgleich der digitalen Unterschriften (#16, U23): alle Aufträge mit fälligem next_poll_at nachlesen (Stand, Abholen,
 * Löschen beim Dienst). Absicherung zum Webhook; läuft alle 15 Minuten (routes/console.php).
 */
class SyncSignaturesCommand extends Command
{
    protected $signature = 'registry:signaturen-abgleichen';

    protected $description = 'Stand der digitalen Unterschriften nachlesen, signierte PDFs abholen, Dokumente bei Deepsign löschen';

    /** Nach so vielen Minuten gilt ein Versand («sending») als abgebrochen (Job ohne failed(), z. B. Prozess beendet). */
    public const SENDING_TIMEOUT_MINUTES = 60;

    public function handle(SignatureWorkflow $workflow): int
    {
        // Ende des Übertritts ohne Abschluss (#513, Auflage 1519)
        $ended = $workflow->endFinishedRounds();
        if ($ended > 0) {
            $this->info("Nach dem Ende des Übertritts zurückgezogen: {$ended}.");
        }
        // verwaiste Versände freigeben (danach erneut sendbar); ohne Dokument-ID lässt sich beim Dienst nichts
        // zuordnen, eine vermerkte ID löscht der Abgleich (SignatureWorkflow::discardCreated)
        $orphaned = SignatureRequest::query()->where('status', 'sending')
            ->where('updated_at', '<', now()->subMinutes(self::SENDING_TIMEOUT_MINUTES))
            ->update(['status' => 'failed', 'failure_code' => 'internal_error', 'lock_version' => DB::raw('lock_version + 1'), 'updated_at' => now()]);
        if ($orphaned > 0) {
            $this->warn("Abgebrochene Versände freigegeben: {$orphaned}.");
        }
        $count = 0;
        SignatureRequest::query()->whereNotNull('next_poll_at')->where('next_poll_at', '<=', now())
            ->orderBy('next_poll_at')->select(['id', 'organization_id'])
            ->each(function (SignatureRequest $request) use (&$count): void {
                PollSignatureRequest::dispatch($request->id, $request->organization_id);
                $count++;
            });
        $this->info("Unterschriften abgeglichen: {$count}.");

        return self::SUCCESS;
    }
}
