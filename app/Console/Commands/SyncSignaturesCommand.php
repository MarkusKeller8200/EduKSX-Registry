<?php

namespace App\Console\Commands;

use App\Jobs\PollSignatureRequest;
use App\Models\SignatureRequest;
use Illuminate\Console\Command;

/**
 * Abgleich der digitalen Unterschriften (#16, U23): alle Aufträge mit fälligem next_poll_at nachlesen (Stand, Abholen,
 * Löschen beim Dienst). Absicherung zum Webhook; läuft alle 15 Minuten (routes/console.php).
 */
class SyncSignaturesCommand extends Command
{
    protected $signature = 'registry:signaturen-abgleichen';

    protected $description = 'Stand der digitalen Unterschriften nachlesen, signierte PDFs abholen, Dokumente bei Deepsign löschen';

    public function handle(): int
    {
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
