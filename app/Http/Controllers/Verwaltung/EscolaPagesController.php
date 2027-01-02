<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Escola\EscolaClient;
use App\Escola\EscolaSession;
use App\Escola\EscolaSetup;
use App\Escola\EscolaTransfers;
use App\Http\Controllers\Controller;
use App\Models\EscolaTransfer;
use App\Models\SignatureRequest;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\Handover\HandoverConsent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Escola › Personenzuordnung, Übertragungsprotokoll und Schnittstellenstatus (#1002): nur lesen, mit denselben Rechten und
 * demselben frischen zweiten Faktor wie die Übertragung. Die Beilage «Fördermassnahmen» erscheint nur mit dem Recht dafür
 * (Auflagen 632, 2581).
 */
class EscolaPagesController extends Controller
{
    private const PER_PAGE = 50;

    /** Filter des Protokolls */
    private const RESULTS = ['uebertragen', 'fehlgeschlagen', 'rueckgaengig', 'probelauf'];

    public function __construct(private readonly EscolaClient $client) {}

    /** Lernende einer Einschulung mit ihrer Zuordnung zu Escola; bestätigt wird auf der Seite der Person (Auflage 158). */
    public function links(Request $request): Response
    {
        $rounds = TransitionRound::query()->orderByDesc('school_year_start')->orderByDesc('created_at')->limit(10)->get();
        $chosen = $request->query('einschulung');
        $round = (is_string($chosen) ? $rounds->firstWhere('id', $chosen) : null)
            ?? $rounds->firstWhere('id', AllocationController::menuRound($request)?->id)
            ?? $rounds->first();
        $students = $round === null ? [] : TransitionStudent::query()->entering()->where('transition_round_id', $round->id)
            ->with('transitionClass')->orderBy('family_name')->orderBy('given_name')->get()
            ->map(fn (TransitionStudent $student): array => [
                'id' => $student->id,
                'name' => $student->family_name.' '.$student->given_name,
                'class_name' => $student->className(),
                'escola_student_id' => $student->escola_link_confirmed_at !== null ? $student->escola_student_id : null,
                'confirmed_at' => $student->escola_link_confirmed_at?->toIso8601String(),
            ])->values()->all();

        return Inertia::render('verwaltung/escola/zuordnung', [
            'setup' => EscolaSetup::for($this->client),
            'round' => $round !== null ? ['id' => $round->id, 'name' => $round->name] : null,
            'rounds' => self::roundChoice($rounds->all()),
            'students' => $students,
        ]);
    }

    /** Jeder Versuch mit Ergebnis; ohne Namen, wenn die Person nicht eintritt oder gelöscht ist (Auflage 2582). */
    public function log(Request $request): Response
    {
        $filter = $request->validate([
            'ergebnis' => ['nullable', Rule::in(self::RESULTS)],
            'lauf' => ['nullable', 'uuid'],
        ]);
        $result = $filter['ergebnis'] ?? null;
        $batch = self::batchFilter($request) ? $filter['lauf'] ?? null : null;
        $page = $this->visible($request)
            ->when($batch !== null, fn (Builder $q) => $q->where('batch_id', $batch))
            ->when($result === 'probelauf', fn (Builder $q) => $q->where('dry_run', true))
            ->when($result !== null && $result !== 'probelauf', fn (Builder $q) => $q->where('dry_run', false)->where('status', match ($result) {
                'uebertragen' => 'succeeded',
                'fehlgeschlagen' => 'failed',
                default => 'undone',
            }))
            ->with(['student.transitionClass', 'student.form', 'student.guardians'])
            ->orderByDesc('performed_at')->orderByDesc('created_at')->orderBy('id')
            ->paginate(self::PER_PAGE);
        $people = User::query()->whereIn('id', collect($page->items())->flatMap(fn (EscolaTransfer $t): array => [$t->performed_by_id, $t->undone_by_id])->filter()->unique()->values()->all())->pluck('name', 'id');

        return Inertia::render('verwaltung/escola/protokoll', [
            'filter' => ['result' => $result, 'batch' => $batch],
            'retention_days' => (int) config('registry.escola.transfer_retention_days', 365),
            'entries' => array_map(function (EscolaTransfer $t) use ($people): array {
                $student = $t->student;
                // Name und Beilage zusammen verrieten, dass es weitere Angaben gab (#1081)
                $named = $student !== null && $student->not_entering_at === null
                    && ($t->document_kind !== SignatureRequest::KIND_SPECIAL_NEEDS || HandoverConsent::allows($student));

                return [
                    'id' => $t->id,
                    'performed_at' => $t->performed_at->toIso8601String(),
                    'performed_by' => $people[$t->performed_by_id] ?? null,
                    'student' => $named ? [
                        'id' => $student->id,
                        'name' => $student->family_name.' '.$student->given_name,
                        'class_name' => $student->className(),
                    ] : null,
                    'label' => EscolaTransfers::KIND_LABELS[$t->document_kind] ?? $t->document_kind,
                    'dry_run' => $t->dry_run,
                    'in_batch' => $t->batch_id !== null,
                    'status' => $t->status,
                    'undone_at' => $t->undone_at?->toIso8601String(),
                    'undone_by' => $people[$t->undone_by_id] ?? null,
                    'error' => $t->error_code !== null ? (EscolaTransfers::ERROR_LABELS[$t->error_code] ?? EscolaTransfers::ERROR_LABELS['provider_error']) : null,
                ];
            }, $page->items()),
            'page' => $page->currentPage(),
            'page_count' => $page->lastPage(),
            'total' => $page->total(),
        ]);
    }

    /**
     * Einträge eines einzelnen Laufs nur mit Recht für die Beilage «Fördermassnahmen»: Neben dem Ergebnis des Laufs, das alle
     * Dokumente zählt, verriete die Lücke im Protokoll sonst eine Beilage (Auflagen 632, 2581).
     */
    public static function batchFilter(Request $request): bool
    {
        return AccountRights::granted($request->user(), 'transition_students.read_special_needs');
    }

    /** Einrichtung und letzte Übertragungen. Fragt Escola nicht ab; nie Schlüssel oder Adressen (Auflage 2583). */
    public function status(Request $request, EscolaSession $session): Response
    {
        $setup = EscolaSetup::for($this->client);
        $real = fn (string $status): Builder => $this->visible($request)->where('dry_run', false)->where('status', $status);
        $failed = $real('failed')->orderByDesc('performed_at')->first(['id', 'performed_at', 'error_code']);
        $since = now()->subDays(30);

        return Inertia::render('verwaltung/escola/status', [
            'setup' => $setup,
            'escola' => $session->summary($request),
            'connected' => EscolaSetup::connected($setup['driver']),
            'folders' => [
                ['label' => 'Zielordner für den Übertritt', 'ready' => EscolaSetup::folder('folder_transition')],
                ['label' => 'Zielordner der Schulleitung und SHP', 'ready' => EscolaSetup::folder('folder_special_needs')],
            ],
            'last_success' => $real('succeeded')->orderByDesc('performed_at')->first(['id', 'performed_at'])?->performed_at->toIso8601String(),
            'last_failure' => $failed !== null ? [
                'performed_at' => $failed->performed_at->toIso8601String(),
                'error' => EscolaTransfers::ERROR_LABELS[$failed->error_code ?? ''] ?? EscolaTransfers::ERROR_LABELS['provider_error'],
            ] : null,
            'recent' => [
                'transferred' => $real('succeeded')->where('performed_at', '>=', $since)->count(),
                'failed' => $real('failed')->where('performed_at', '>=', $since)->count(),
            ],
        ]);
    }

    /** @return Builder<EscolaTransfer> Einträge der Dokumentarten, die die Person sehen darf */
    private function visible(Request $request): Builder
    {
        return EscolaTransfer::query()->whereIn('document_kind', EscolaController::visibleKinds($request));
    }

    /**
     * @param  array<int, TransitionRound>  $rounds
     * @return list<array{id: string, school_year: string}>
     */
    public static function roundChoice(array $rounds): array
    {
        return array_map(fn (TransitionRound $r): array => ['id' => $r->id, 'school_year' => $r->schoolYearLabel('lang')], array_values($rounds));
    }
}
