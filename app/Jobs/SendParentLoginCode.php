<?php

namespace App\Jobs;

use App\Jobs\Middleware\InOrganization;
use App\Models\ParentAccess;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\Access\ParentAccessService;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Validation\ValidationException;

/**
 * Einmalcode auf Anforderung (#745): Die Seite stellt für jeden Link denselben Auftrag ein. Erst hier zeigt sich, ob es den Zugang gibt,
 * ob er ohne Brief gilt und ob die Drossel (1 je Minute, 10 je Tag) noch einen Code zulässt; die Antwort an den Browser verrät nichts
 * davon. Trägt nur Hashes, nie Link, Code oder Adresse.
 */
final class SendParentLoginCode implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /** Nach einem Fehlversuch nicht wiederholen: Die Person fordert selbst neu an */
    public int $tries = 1;

    public function __construct(
        public readonly string $organizationId,
        #[\SensitiveParameter]
        public readonly string $linkHash,
        #[\SensitiveParameter]
        public readonly string $challengeHash,
    ) {}

    /** @return list<object> */
    public function middleware(): array
    {
        return [new InOrganization($this->organizationId)];
    }

    public function handle(ParentAccessService $accesses): void
    {
        /** @var ParentAccess|null $access */
        $access = ParentAccess::query()->inOrganization($this->organizationId)->where('link_token_hash', $this->linkHash)
            ->with(['guardian', 'student.round'])->first();
        if ($access === null || ! LoginWithoutLetter::applies($access) || ! ParentAccessService::usable($access)) {
            return;
        }
        try {
            $accesses->sendOneTimeCode($access, $this->challengeHash);
        } catch (ValidationException) {
            SecurityLog::record('parent_access.one_time_code_throttled', $this->organizationId, ['parent_access_id' => $access->id], null, ParentAccessService::actor($access));
        }
    }
}
