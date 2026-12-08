<?php

namespace App\Jobs\Middleware;

use App\Support\Organization;
use Closure;

/**
 * Job mit eigener `organizationId` (Webhook, Abgleich) läuft im Mandanten seines Datensatzes, nicht in dem der
 * einreihenden Domain (KONZEPT-MANDANTEN, #123, Auflage 315).
 */
final class InOrganization
{
    public function __construct(private readonly string $organizationId) {}

    public function handle(object $job, Closure $next): mixed
    {
        return Organization::run($this->organizationId, fn (): mixed => $next($job));
    }
}
