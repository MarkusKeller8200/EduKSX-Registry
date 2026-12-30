<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Http\Controllers\Controller;
use App\Models\LegalBasis;
use App\Models\RoundLegalBasis;
use App\Models\TransitionRound;
use App\Models\User;
use App\Support\Organization;
use App\Transition\CurrentRound;
use App\Transition\Form\FormsV8;
use App\Transition\Form\Templates\FormCatalog;
use App\Transition\Form\Templates\FormExample;
use App\Transition\Form\Templates\FormTemplates;
use App\Transition\Legal\LegalBases;
use App\Transition\Legal\LegalBlock;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Übertritt › Rechtsgrundlagen (#832, U156): welcher Rechtsstand auf den Zuteilungsentscheiden einer Einschulung steht. Ansehen mit
 * `transition_rounds.write`, eigene Fassungen mit `settings.write`, freigeben mit `transition_rounds.open_close` und frischem zweitem Faktor
 * (Routen). Keine Angaben zu Kindern: Vorschau nur mit erfundenen Werten.
 *
 * @phpstan-import-type Content from LegalBases
 */
class LegalBasisController extends Controller
{
    public function index(Request $request): Response
    {
        $request->validate(['einschulung' => ['nullable', 'uuid']]);
        $id = $request->query('einschulung');
        $round = is_string($id) ? TransitionRound::query()->findOrFail($id) : CurrentRound::find();
        $current = LegalBases::current($round);
        $today = LegalBases::today()->toDateString();
        $canRelease = AccountRights::granted($request->user(), 'transition_rounds.open_close');
        $releases = $round === null ? collect() : RoundLegalBasis::query()->with('releasedBy')->where('transition_round_id', $round->id)->orderByDesc('valid_from')->get();

        return Inertia::render('verwaltung/rechtsgrundlagen', [
            'round' => $round === null ? null : [
                'id' => $round->id, 'name' => $round->name, 'school_year' => $round->schoolYearLabel('lang'),
                'writable' => ! $round->isClosed() && ! $round->isHeld() && $round->form_version === TransitionRound::FORMS_V8,
                'legacy' => $round->form_version !== TransitionRound::FORMS_V8,
            ],
            'rounds' => TransitionRound::query()->orderByDesc('school_year_start')->get()
                ->map(fn (TransitionRound $r): array => ['id' => $r->id, 'name' => $r->name, 'school_year' => $r->schoolYearLabel('lang')])->values()->all(),
            // ohne Freigabe gilt der Aufdruck des mitgelieferten Formulars
            'bundled' => ['current' => $current === null] + self::editionProps(LegalBases::BUNDLED),
            'releases' => $releases->map(fn (RoundLegalBasis $r): array => [
                'id' => $r->id, 'source' => $r->source, 'label' => $r->label, 'checked_on' => $r->checked_on->toDateString(),
                'content' => $r->content, 'valid_from' => $r->valid_from->toDateString(),
                'released_at' => $r->released_at->toIso8601String(), 'released_by' => $canRelease ? $r->releasedBy?->name : null,
                'cancellable' => LegalBases::cancellable($r),
                'state' => $r->id === $current?->id ? 'current' : ($r->valid_from->toDateString() > $today ? 'planned' : 'past'),
            ])->values()->all(),
            'editions' => array_map(self::editionProps(...), LegalBases::numbers()),
            'own' => LegalBasis::query()->orderByDesc('checked_on')->orderBy('label')->get()->map(fn (LegalBasis $b): array => [
                'id' => $b->id, 'label' => $b->label, 'checked_on' => $b->checked_on->toDateString(), 'content' => $b->content, 'lock_version' => $b->lock_version,
            ])->values()->all(),
            'news' => $round === null ? null : LegalBases::news($round),
            // eigene Formulare tragen ihren Rechtstext selbst
            'own_forms' => array_values(array_map(
                fn (string $document): string => FormCatalog::TITLES[$document][0],
                array_filter(LegalBlock::DOCUMENTS, fn (string $document): bool => (bool) FormTemplates::current($document)?->ownBackground()),
            )),
            'today' => $today,
            'can_edit' => AccountRights::granted($request->user(), 'settings.write'),
            'can_release' => $canRelease,
        ]);
    }

    /** Zuteilungsentscheid mit dieser Fassung und erfundenen Angaben */
    public function preview(FormsV8 $forms, string $source, string $key, string $form): HttpResponse
    {
        $document = FormCatalog::DOCUMENTS[$form];
        abort_unless($source === LegalBases::EDUKSX || Str::isUuid($key), 404);
        $basis = match ($source) {
            LegalBases::EDUKSX => $this->unsaved((int) $key),
            LegalBases::OWN => $this->unsaved(LegalBasis::query()->findOrFail($key)),
            default => RoundLegalBasis::query()->findOrFail($key),
        };

        return new HttpResponse($forms->legalExample($document, FormExample::values($document), FormExample::CODE, $basis), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.FormCatalog::TITLES[$document][0].' (Vorschau).pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $basis = LegalBasis::query()->create($this->validated($request) + ['created_by_id' => $user->id, 'updated_by_id' => $user->id]);
        self::log('created', $basis);

        return back()->with('status', 'Fassung gespeichert. Sie gilt erst nach der Freigabe.');
    }

    public function update(Request $request, LegalBasis $basis): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $this->validated($request);
        try {
            $basis->assertLockVersion($request->input('lock_version'));
            $basis->fill($data + ['updated_by_id' => $user->id])->save();
        } catch (StaleModel) {
            throw ValidationException::withMessages(['label' => LegalBases::STALE]);
        }
        self::log('updated', $basis);

        return back()->with('status', 'Fassung gespeichert. Bereits freigegebene Kopien ändern sich nicht.');
    }

    public function destroy(LegalBasis $basis): RedirectResponse
    {
        $basis->delete();
        self::log('deleted', $basis);

        return back()->with('status', 'Fassung gelöscht. Freigaben mit diesem Wortlaut bleiben bestehen.');
    }

    public function release(Request $request, TransitionRound $round): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate([
            'source' => ['required', Rule::in([LegalBases::EDUKSX, LegalBases::OWN])],
            'key' => ['required', 'string', $request->input('source') === LegalBases::OWN ? 'uuid' : 'regex:/^[1-9][0-9]{0,4}$/'],
            'lock_version' => ['nullable', 'integer', 'min:0'],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'confirm' => ['accepted'],
        ], [
            'valid_from.*' => 'Bitte wählen Sie, ab welchem Tag die Fassung gilt.',
            'confirm.accepted' => 'Bitte bestätigen Sie, dass der Wortlaut fachlich geprüft ist.',
        ]);
        $release = LegalBases::release($round, $data['source'], $data['key'], Carbon::parse($data['valid_from']), $user, isset($data['lock_version']) ? (int) $data['lock_version'] : null);
        SecurityLog::record('round.legal_basis_released', Organization::id(), [
            'round_id' => $round->id, 'release_id' => $release->id, 'source' => $release->source, 'edition' => $release->edition, 'valid_from' => $release->valid_from->toDateString(),
        ]);

        return back()->with('status', $release->valid_from->toDateString() === LegalBases::today()->toDateString()
            ? 'Freigegeben. Die Fassung gilt ab sofort für neu gedruckte Zuteilungsentscheide.'
            : 'Freigegeben. Die Fassung gilt ab dem '.$release->valid_from->format('d.m.Y').'.');
    }

    public function cancel(RoundLegalBasis $release): RedirectResponse
    {
        LegalBases::cancel($release);
        SecurityLog::record('round.legal_basis_cancelled', Organization::id(), ['round_id' => $release->transition_round_id, 'release_id' => $release->id]);

        return back()->with('status', 'Freigabe zurückgenommen.');
    }

    private function unsaved(int|LegalBasis $basis): RoundLegalBasis
    {
        if (is_int($basis)) {
            abort_unless(in_array($basis, LegalBases::numbers(), true), 404);
            $edition = LegalBases::edition($basis);

            return new RoundLegalBasis(['source' => LegalBases::EDUKSX, 'edition' => $basis, 'label' => $edition['label'], 'content' => $edition['content'], 'checked_on' => $edition['checked_on']]);
        }

        return new RoundLegalBasis(['source' => LegalBases::OWN, 'label' => $basis->label, 'content' => $basis->content, 'checked_on' => $basis->checked_on]);
    }

    /** @return array{label: string, checked_on: string, content: Content} */
    private function validated(Request $request): array
    {
        // Die Schrift des Formulars kennt nur westeuropäische Zeichen
        $printable = function (string $attribute, mixed $value, \Closure $fail): void {
            if (is_string($value) && mb_convert_encoding(mb_convert_encoding($value, 'Windows-1252', 'UTF-8'), 'UTF-8', 'Windows-1252') !== $value) {
                $fail('Der Text enthält Zeichen, die sich auf dem Formular nicht drucken lassen.');
            }
        };
        $line = ['nullable', 'string', 'max:200', $printable];
        $data = $request->validate([
            'label' => ['required', 'string', 'max:120'],
            'checked_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.LegalBases::today()->toDateString()],
            'laws' => ['required', 'array', 'list', 'min:1', 'max:4'],
            'laws.*.heading' => ['required', 'string', 'max:200', $printable],
            'laws.*.paragraphs' => ['required', 'array', 'list', 'min:1', 'max:12'],
            'laws.*.paragraphs.*' => ['required', 'string', 'max:2000', $printable],
            'supplement' => $line,
            'collection' => ['required', ...array_slice($line, 1)],
            'vsa_templates' => $line,
            'form_version' => ['nullable', 'string', 'max:60', $printable],
        ], [
            'label.*' => 'Bitte geben Sie der Fassung einen Namen (höchstens 120 Zeichen).',
            'checked_on.before_or_equal' => 'Das Prüfdatum liegt in der Zukunft.',
            'checked_on.*' => 'Bitte tragen Sie den Tag der fachlichen Prüfung ein.',
            'laws.*.heading.required' => 'Bitte tragen Sie Erlass, LS-Nummer und Paragraf ein.',
            'laws.*.paragraphs.*' => 'Bitte tragen Sie den Wortlaut ein, je Absatz eine Zeile.',
            'collection.required' => 'Bitte tragen Sie die Nachträge der Gesetzessammlung ein.',
        ]);
        $content = LegalBases::content($data);
        if (! LegalBlock::fits($content)) {
            throw ValidationException::withMessages(['laws' => LegalBlock::TOO_LONG]);
        }

        return ['label' => trim($data['label']), 'checked_on' => $data['checked_on'], 'content' => $content];
    }

    /** @return array{number: int, label: string, checked_on: string, content: Content} */
    private static function editionProps(int $number): array
    {
        return LegalBases::edition($number);
    }

    private static function log(string $change, LegalBasis $basis): void
    {
        SecurityLog::record('settings.updated', Organization::id(), ['keys' => ['legal.basis'], 'change' => $change, 'legal_basis_id' => $basis->id]);
    }
}
