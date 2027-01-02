<?php

namespace App\Http\Controllers\Primar;

use App\Escola\EscolaException;
use App\Escola\EscolaTransfers;
use App\Escola\Lists\EscolaListClient;
use App\Escola\Lists\EscolaListColumns;
use App\Escola\Lists\EscolaListExcel;
use App\Escola\Lists\EscolaListFilter;
use App\Escola\Lists\EscolaLists;
use App\Escola\Lists\EscolaListSession;
use App\Escola\Lists\EscolaListTable;
use App\Http\Controllers\Controller;
use App\Models\MunicipalityDelivery;
use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\Import\ImportFileException;
use App\Transition\Import\ImportStarter;
use App\Transition\Manual\ManualEntry;
use App\Transition\SocialSecurityNumbers;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Klassenliste aus der Escola der eigenen Primarschule laden (#896): anmelden, Klassen wählen, laden. Danach läuft der
 * bestehende Import (DeliveryImportController) weiter. Wie dort kommt die Schulgemeinde nur aus dem Konto, und Einschulung,
 * Lieferauftrag und Frist werden bei jedem Schritt geprüft. Ohne Schalter oder Kürzel gibt es die Adressen nicht (404).
 */
final class EscolaListController extends Controller
{
    public function __construct(
        private readonly EscolaListClient $client,
        private readonly EscolaListSession $session,
    ) {}

    public function login(Request $request, TransitionRound $round): RedirectResponse
    {
        $delivery = $this->delivery($request, $round);
        $data = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:200'],
        ], [], ['username' => 'Benutzername', 'password' => 'Passwort']);
        try {
            $login = $this->client->login((string) $delivery->municipality->escola_key, (string) $data['username'], (string) $data['password']);
        } catch (EscolaException $e) {
            throw self::failed('username', $e);
        }
        $this->session->start($request, $this->user($request), $delivery->municipality, $login);
        if ($login->authenticated) {
            $this->loadClasses($request, $login->token);
        }

        return $this->back($round);
    }

    public function method(Request $request, TransitionRound $round): RedirectResponse
    {
        $token = $this->token($request, $round, false);
        $data = $request->validate(['method' => ['required', 'string', 'regex:/^[A-Za-z0-9_\-]{1,40}$/']], [], ['method' => 'Methode']);
        try {
            $this->client->chooseMethod($token, (string) $data['method']);
        } catch (EscolaException $e) {
            throw $this->abandon($request, 'code', $e);
        }

        return $this->back($round)->with('status', 'Methode gewählt. Bitte den Code eingeben.');
    }

    public function code(Request $request, TransitionRound $round): RedirectResponse
    {
        $token = $this->token($request, $round, false);
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^\s*[0-9 ]{4,12}\s*$/']], ['code.regex' => 'Bitte nur die Ziffern des Codes eingeben.'], ['code' => 'Code']);
        try {
            $confirmed = $this->client->verifyCode($token, (string) preg_replace('/\s+/', '', (string) $data['code']));
        } catch (EscolaException $e) {
            throw $this->abandon($request, 'code', $e);
        }
        if (! $confirmed) {
            throw self::failed('code', new EscolaException('code_invalid'));
        }
        $this->session->markAuthenticated($request);
        $this->loadClasses($request, $token);

        return $this->back($round);
    }

    public function resend(Request $request, TransitionRound $round): RedirectResponse
    {
        $token = $this->token($request, $round, false);
        try {
            $this->client->resendCode($token);
        } catch (EscolaException $e) {
            throw $this->abandon($request, 'code', $e);
        }

        return $this->back($round)->with('status', 'Escola hat einen neuen Code gesendet.');
    }

    public function logout(Request $request, TransitionRound $round): RedirectResponse
    {
        $this->session->end($request, 'user');

        return $this->back($round)->with('status', 'Bei Escola abgemeldet.');
    }

    /** Liste laden und als Zwischenstand in den Import geben; danach endet die Anmeldung bei Escola. */
    public function load(Request $request, TransitionRound $round, ImportStarter $starter): RedirectResponse
    {
        $delivery = $this->delivery($request, $round);
        [$classes, $without] = $this->selection($request, $round);
        $table = $this->table($request, $round, $classes, EscolaListColumns::requested($without), $without);
        $user = $this->user($request);
        try {
            $run = $starter->startFromEscola($round, $delivery->municipality, $table, $user->id);
        } catch (ImportFileException $e) {
            throw ValidationException::withMessages(['classes' => $e->getMessage()]);
        } finally {
            $this->session->end($request, 'loaded');
        }
        SecurityLog::record('delivery.import_started', $round->organization_id, [
            'delivery_id' => $delivery->id, 'import_run_id' => $run->id, 'source' => 'escola',
            'classes' => count($classes), 'rows' => $run->row_count, 'without' => $without,
        ], actor: new Actor('user', $user->id));

        $redirect = redirect()->route('primar.import.mapping', $run);
        $skipped = self::skipped($table);

        return $skipped === null ? $redirect : $redirect->with('status', $skipped);
    }

    /** Meldung zu weggelassenen Personen, Kindern und Texten: nur Anzahlen, nie Namen. */
    private static function skipped(EscolaListTable $table): ?string
    {
        $parts = array_filter([
            match ($table->guardiansWithoutCustody) {
                0 => null, 1 => '1 Person ohne bestätigtes Sorgerecht', default => $table->guardiansWithoutCustody.' Personen ohne bestätigtes Sorgerecht'
            },
            match ($table->studentsWithoutGrade) {
                0 => null, 1 => '1 Kind ohne Stufe', default => $table->studentsWithoutGrade.' Kinder ohne Stufe'
            },
            match ($table->textsWithAhv) {
                0 => null, 1 => '1 Text mit einer AHV-Nummer', default => $table->textsWithAhv.' Texte mit einer AHV-Nummer'
            },
        ]);

        return $parts === [] ? null : 'Nicht geladen: '.implode(', ', $parts).'. Fehlt etwas, die Angabe in Escola ergänzen oder berichtigen und neu laden.';
    }

    /** Dieselbe Liste als Excel im Format der Vorlage. */
    public function excel(Request $request, TransitionRound $round): Response
    {
        $delivery = $this->delivery($request, $round);
        [$classes, $without] = $this->selection($request, $round);
        $table = $this->table($request, $round, $classes, EscolaListExcel::columns(EscolaListColumns::requested($without)), $without);
        // vor dem Ausliefern festhalten: Die Datei enthält AHV-Nummern und verlässt die Registry
        SecurityLog::record('delivery.escola_list_downloaded', $round->organization_id, [
            'delivery_id' => $delivery->id, 'classes' => count($classes), 'rows' => count($table->rows), 'without' => $without,
        ], actor: new Actor('user', $this->user($request)->id));

        $response = EscolaListExcel::response($table);
        $skipped = self::skipped($table);
        if ($skipped !== null) {
            $response->headers->set('X-Message', rawurlencode($skipped));
        }

        return $response;
    }

    private function loadClasses(Request $request, string $token): void
    {
        try {
            $this->session->rememberClasses($request, $this->client->classes($token));
        } catch (EscolaException $e) {
            throw $this->abandon($request, 'username', $e, true);
        }
    }

    /**
     * Gewählte Klassen und Feldgruppen, die nicht gewählt sind (nur mit ausdrücklicher Wahl geladen, #1058); Klassen nur aus der Liste, die Escola dieser Anmeldung gezeigt hat.
     *
     * @return array{0: list<int>, 1: list<string>}
     */
    private function selection(Request $request, TransitionRound $round): array
    {
        $this->token($request, $round);
        $known = array_column($this->session->summary($request, $this->user($request), $this->delivery($request, $round)->municipality)['classes'] ?? [], 'id');
        $data = $request->validate([
            'classes' => ['required', 'array', 'min:1', 'max:100'],
            'classes.*' => ['integer', 'distinct', Rule::in($known)],
            'with' => ['nullable', 'array'],
            'with.*' => ['string', 'distinct', Rule::in(EscolaListColumns::OPTIONAL)],
        ], ['classes.required' => 'Bitte mindestens eine Klasse wählen.', 'classes.*.in' => 'Diese Klasse steht nicht zur Wahl. Bitte neu anmelden.']);

        return [array_map(intval(...), array_values($data['classes'])), array_values(array_diff(EscolaListColumns::OPTIONAL, SocialSecurityNumbers::enabled() ? $data['with'] ?? [] : array_diff($data['with'] ?? [], ['social_security_number'])))];
    }

    /**
     * @param  list<int>  $classes
     * @param  list<string>  $columns
     * @param  list<string>  $without
     */
    private function table(Request $request, TransitionRound $round, array $classes, array $columns, array $without): EscolaListTable
    {
        $token = $this->token($request, $round);
        $shown = $this->session->summary($request, $this->user($request), $this->delivery($request, $round)->municipality)['classes'] ?? [];
        $mixed = array_filter($shown, fn (array $class): bool => $class['mixed'] && in_array($class['id'], $classes, true)) !== [];
        try {
            $table = EscolaListFilter::apply($this->client->table($token, $classes, $columns), $columns, $mixed, in_array('social_security_number', $without, true));
        } catch (EscolaException $e) {
            throw $this->abandon($request, 'classes', $e, true);
        }
        if ($table->rows === []) {
            throw ValidationException::withMessages(['classes' => $table->studentsWithoutGrade > 0
                ? 'In den gewählten Klassen fehlt bei den Kindern die Stufe. Bitte in Escola ergänzen und neu laden.'
                : 'In den gewählten Klassen hat Escola keine Kinder der 6. Klasse geliefert.']);
        }

        return $table;
    }

    /** Fehler melden; ausser bei einem falschen Code endet die Anmeldung bei Escola. */
    private function abandon(Request $request, string $field, EscolaException $e, bool $always = false): ValidationException
    {
        if ($always || $e->code() !== 'code_invalid') {
            $this->session->end($request, 'error');
        }

        return self::failed($field, $e);
    }

    private static function failed(string $field, EscolaException $e): ValidationException
    {
        // Texte des Dossiers, wo sie passen; «forbidden» und «invalid_request» sprechen dort von Dokumenten
        $message = match ($e->code()) {
            'forbidden' => 'Dein Escola-Konto darf diese Klassenlisten nicht lesen.',
            'invalid_request' => 'Escola hat die Anfrage abgelehnt. Bitte lade die Liste als Datei hoch.',
            default => EscolaTransfers::ERROR_LABELS[$e->code()] ?? EscolaTransfers::ERROR_LABELS['provider_error'],
        };

        return ValidationException::withMessages([$field => $message]);
    }

    private function token(Request $request, TransitionRound $round, bool $authenticated = true): string
    {
        $token = $this->session->token($request, $this->user($request), $this->delivery($request, $round)->municipality, $authenticated);
        if ($token === null) {
            throw self::failed('username', new EscolaException('session_expired'));
        }

        return $token;
    }

    private function delivery(Request $request, TransitionRound $round): MunicipalityDelivery
    {
        $delivery = MunicipalityDeliveries::openFor($this->user($request), $round);
        if ($delivery === null || ! EscolaLists::available($delivery->municipality)) {
            abort(404);
        }
        if ($delivery->isExpired()) {
            $this->session->end($request, 'invalid');
            throw ValidationException::withMessages(['delivery' => ManualEntry::EXPIRED])->redirectTo(route('primar.kinder', $round->id));
        }

        return $delivery;
    }

    private function back(TransitionRound $round): RedirectResponse
    {
        return redirect()->route('primar.import.create', $round);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
