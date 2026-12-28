<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Approvals\SchoolApprovals;
use App\Documents\DocumentTemplateCatalog;
use App\Documents\DocumentTemplates;
use App\Documents\LetterGaps;
use App\Documents\Letterhead;
use App\Documents\Letters;
use App\Http\Controllers\Controller;
use App\Models\LetterTemplate;
use App\Models\SchoolLogo;
use App\Models\TransitionRound;
use App\Support\Features;
use App\Support\RegistrySettings;
use App\Transition\CurrentRound;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Übertritt › Korrespondenzvorlagen (#579, #638, #639): die Briefe einer Einschulung mit ihrem Stand, ansehen und als Word
 * oder PDF herunterladen. Recht `transition_rounds.write` (Route). Nichts wird gespeichert oder versendet; keine Angaben
 * zu Kindern.
 */
class LetterController extends Controller
{
    public function index(Request $request): Response
    {
        $rounds = $this->rounds();
        $round = $this->selected($request, $rounds);
        $settings = AccountRights::granted($request->user(), 'settings.write');
        $values = $round === null ? [] : Letters::values($round);
        $letters = [];
        $missing = [];
        $entries = [];
        foreach (DocumentTemplateCatalog::LETTERS as $key => [$label, $recipients]) {
            $entries[$key] = [$label, $recipients, null];
        }
        foreach (LetterTemplate::query()->orderBy('label')->get() as $own) {
            $entries[$own->key()] = [$own->label, $own->recipients, $own->body];
        }
        foreach ($round === null ? [] : $entries as $key => [$label, $recipients, $text]) {
            $review = Letters::review($key, $values, $text);
            $gaps = LetterGaps::group($round, $review['missing'], $settings);
            $letters[] = ['key' => $key, 'label' => $label, 'recipients' => $recipients] + [
                'status' => $review['status'],
                'missing' => array_sum(array_map(fn (array $gap): int => count($gap['items']), $gaps)),
                'open' => count($review['open']),
                'sources' => array_column($gaps, 'source'),
            ];
            array_push($missing, ...$review['missing']);
        }

        return Inertia::render('verwaltung/briefe/index', [
            ...$this->frame($rounds, $round),
            'letters' => $letters,
            // jede fehlende Angabe nur einmal, auch wenn sie in mehreren Vorlagen vorkommt
            'gaps' => $round === null ? [] : LetterGaps::group($round, array_values(array_unique($missing)), $settings),
            // gehören zu einem Kind (#740, #739), hier nur der Stand der Vorlage
            'board_letter' => ['open' => self::openPoints(DocumentTemplateCatalog::BOARD_DECISION), 'approved' => SchoolApprovals::templateApproved(DocumentTemplateCatalog::BOARD_DECISION), 'council_missing' => RegistrySettings::districtCouncil() === ''],
            'class_letter' => Features::classAssignment() ? ['open' => self::openPoints(DocumentTemplateCatalog::CLASS_ASSIGNMENT), 'approved' => SchoolApprovals::templateApproved(DocumentTemplateCatalog::CLASS_ASSIGNMENT)] : null,
            'can_edit_template' => $settings,
        ]);
    }

    /** Vorschau mit den Angaben der Einschulung und die offenen Punkte daneben (#639). */
    public function show(Request $request, string $key): Response
    {
        $template = self::letter($key);
        $rounds = $this->rounds();
        $round = $this->selected($request, $rounds) ?? abort(404);
        $settings = AccountRights::granted($request->user(), 'settings.write');
        $values = Letters::values($round);
        $review = Letters::review($key, $values);
        $paper = Letterhead::current();

        return Inertia::render('verwaltung/briefe/show', [
            ...$this->frame($rounds, $round),
            'letter' => ['key' => $key, 'label' => $template['label'], 'recipients' => $template['recipients']] + ['status' => $review['status'], 'customized' => $review['customized'], 'open' => $review['open']],
            'gaps' => LetterGaps::group($round, $review['missing'], $settings),
            'blocks' => DocumentTemplates::blocks(DocumentTemplates::text($key), $values, false),
            'sender' => ['name' => $values['schule'], 'logo' => SchoolLogo::url(), 'logo_placement' => SchoolLogo::placement()->value, 'line' => $paper['sender'], 'footer' => $paper['footer']],
            'can_edit_template' => $settings,
        ]);
    }

    public function download(Letters $letters, TransitionRound $round, string $key, string $format): HttpResponse
    {
        self::letter($key);

        return response($letters->bytes($round, $key, $format), 200, [
            'Content-Type' => Letters::FORMATS[$format],
            'Content-Disposition' => 'attachment; filename="'.Letters::filename($round, $key, $format).'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private static function openPoints(string $key): int
    {
        return count(DocumentTemplates::openPoints(DocumentTemplates::text($key)));
    }

    /** @return Collection<int, TransitionRound> */
    private function rounds(): Collection
    {
        return TransitionRound::query()->orderByDesc('school_year_start')->get();
    }

    /** @param  Collection<int, TransitionRound>  $rounds */
    private function selected(Request $request, Collection $rounds): ?TransitionRound
    {
        $id = $request->query('einschulung');

        return (is_string($id) ? $rounds->firstWhere('id', $id) : null) ?? CurrentRound::find();
    }

    /**
     * @param  Collection<int, TransitionRound>  $rounds
     * @return array{rounds: list<array{id: string, name: string, school_year: string}>, round: array{id: string, name: string, school_year: string}|null}
     */
    private function frame(Collection $rounds, ?TransitionRound $round): array
    {
        return [
            'rounds' => array_values($rounds->map(fn (TransitionRound $r): array => self::round($r))->all()),
            'round' => $round === null ? null : self::round($round),
        ];
    }

    /** @return array{id: string, name: string, school_year: string} */
    private static function round(TransitionRound $round): array
    {
        return ['id' => $round->id, 'name' => $round->name, 'school_year' => $round->schoolYearLabel('lang')];
    }

    /** @return array{label: string, recipients: string} Brief, mitgeliefert oder eigen (#640); Vereinbarung und Entscheid der Schulpflege nicht */
    private static function letter(string $key): array
    {
        $template = DocumentTemplateCatalog::get($key);
        if ($template === null || ! DocumentTemplateCatalog::isLetter($key)) {
            abort(404);
        }

        return ['label' => $template['label'], 'recipients' => $template['recipients']];
    }
}
