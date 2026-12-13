<?php

namespace App\Retention\Categories;

use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Models\SignatureRequest;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Retention\RetentionDates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Zugangslinks der Klassenlehrpersonen (access_links, Story 22-9, Auflage 963): 30 Tage nach Ablauf bzw. Widerruf,
 * je nachdem, was früher ist. Einmalcodes (one_time_codes) gehen über den Fremdschlüssel mit. Zurückgestellt
 * («andere Frist», Auflage 962), solange das Versandprotokoll (email_dispatches, CASCADE) oder ein Auftrag der
 * digitalen Unterschrift (initiated_by_access_link_id, SET NULL) auf den Link verweist: deren Fristen sind länger.
 * Gezählt: Links.
 *
 * @extends RecordCategory<AccessLink>
 */
final class AccessLinkCategory extends RecordCategory
{
    public function key(): string
    {
        return 'access_links';
    }

    protected function due(TransitionRound $round): ?CarbonImmutable
    {
        return null;
    }

    protected function candidates(TransitionRound $round, CarbonImmutable $asOf): Builder
    {
        $before = $asOf->subDays(RetentionDates::int('access_link_days_after_end', 30));

        return AccessLink::query()
            ->whereIn('transition_class_id', TransitionClass::query()->where('transition_round_id', $round->id)->select('id'))
            ->where(fn (Builder $q) => $q->where('expires_at', '<=', $before)
                ->orWhere(fn (Builder $r) => $r->whereNotNull('revoked_at')->where('revoked_at', '<=', $before)));
    }

    protected function hold(Model $record, TransitionRound $round, CarbonImmutable $asOf): ?string
    {
        return self::referenced([$record->id]) ? 'dependency' : null;
    }

    /**
     * Verweist das Versandprotokoll oder ein Auftrag der digitalen Unterschrift auf einen der Links?
     *
     * @param  list<string>  $linkIds
     */
    public static function referenced(array $linkIds): bool
    {
        return $linkIds !== [] && (EmailDispatch::query()->whereIn('access_link_id', $linkIds)->exists()
            || SignatureRequest::query()->whereIn('initiated_by_access_link_id', $linkIds)->exists());
    }
}
