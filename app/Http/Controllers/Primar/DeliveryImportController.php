<?php

namespace App\Http\Controllers\Primar;

use App\Escola\Lists\EscolaLists;
use App\Escola\Lists\EscolaListSession;
use App\Http\Controllers\Verwaltung\ImportController;
use App\Models\ImportRun;
use App\Models\MunicipalityDelivery;
use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\Delivery\DeliveryFields;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\Import\ImportApplier;
use App\Transition\Import\ImportFileException;
use App\Transition\Import\ImportPreparer;
use App\Transition\Import\ImportStarter;
use App\Transition\Manual\ManualEntry;
use App\Transition\RoundLock;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Upload der Liste durch die Schulverwaltung einer Primarschulgemeinde (#111, Schritt 3 des Assistenten #110). Gleicher
 * Ablauf wie der Import der Verwaltung Sek (Datei → Spalten → Vorschau → übernehmen/verwerfen, Auflagen 22, 23, 51),
 * aber die Gemeinde ist die des Kontos und jeder Schritt prüft den Lauf (Auflage 250): eigene, nicht archivierte
 * Gemeinde, Lieferauftrag für die Einschulung, Einschulung offen, Lauf von einem Primar-Konto derselben Gemeinde
 * gestartet – sonst 404. Die Vorschau zeigt nur Zeilen der eigenen Datei (Auflage 251).
 */
class DeliveryImportController extends ImportController
{
    public function createDelivery(Request $request, TransitionRound $round): Response
    {
        $delivery = $this->delivery($request, $round);

        return Inertia::render('verwaltung/import/create', [
            'round' => ['id' => $round->id, 'name' => $round->name, 'closed' => false],
            'municipalities' => [],
            'fixedMunicipality' => $this->municipalityName($request),
            'urls' => ['store' => route('primar.import.store', $round, false), 'back' => route('primar.index', [], false), 'template' => route('primar.list-template', [], false)],
            'layout' => 'primary',
            // Aus Escola laden (#896): nur mit Schalter und Kürzel der Gemeinde, sonst null
            'escola' => EscolaLists::available($delivery->municipality) ? app(EscolaListSession::class)->summary($request, $this->user($request), $delivery->municipality) + [
                'test' => EscolaLists::driver() === 'fake',
                'url' => route('primar.import.create', $round, false).'/escola',
            ] : null,
            'maxKilobytes' => (int) config('registry.import.max_kilobytes', 2048),
            'maxRows' => (int) config('registry.import.max_rows', 2000),
            // nur Importe von Konten der eigenen Gemeinde, nicht die der Sekundarschule (Auflage 250)
            'imports' => ImportRun::query()->where('transition_round_id', $round->id)
                ->where('sending_municipality_id', $delivery->sending_municipality_id)
                ->whereIn('started_by_id', User::query()->where('sending_municipality_id', $delivery->sending_municipality_id)->get()
                    ->filter(fn (User $person): bool => $person->isPrimaryOffice())->modelKeys())
                ->with('municipality')->latest()->limit(20)->get()->map($this->historyProps(...))->values()->all(),
        ]);
    }

    public function storeDelivery(Request $request, TransitionRound $round, ImportStarter $starter): RedirectResponse
    {
        $delivery = $this->delivery($request, $round);
        // die Gemeinde kommt nie aus der Anfrage
        $request->validate([
            'file' => ['required', 'file', 'max:'.(int) config('registry.import.max_kilobytes', 2048), 'extensions:csv,txt,xlsx'],
        ], [
            'file.required' => 'Bitte eine Datei wählen.',
            'file.max' => 'Die Datei ist grösser als 2 MB.',
            'file.extensions' => 'Die Datei konnte nicht gelesen werden. Erlaubt sind Excel-Dateien (.xlsx) und CSV-Dateien bis 2 MB.',
        ]);
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $user = $this->user($request);
        try {
            // nur aus dem PHP-Temp lesen, nie speichern (Auflage 22)
            $run = $starter->start($round, $delivery->municipality, (string) $file->getRealPath(), $user->id);
        } catch (ImportFileException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }
        SecurityLog::record('delivery.import_started', $round->organization_id, [
            'delivery_id' => $delivery->id, 'import_run_id' => $run->id,
        ], actor: new Actor('user', $user->id));

        return redirect()->route('primar.import.mapping', $run);
    }

    /** Leseprotokoll (Auflage 255): nur IDs und Anzahl. */
    protected function logPreview(Request $request, ImportRun $run): void
    {
        SecurityLog::record('delivery.preview_read', $run->organization_id, [
            'import_run_id' => $run->id, 'rows' => $run->row_count,
        ], actor: new Actor('user', $this->user($request)->id));
    }

    /** Die liefernde Stelle sieht ihre eigene Datei (Ausnahme RS9). */
    protected function unreadable(Request $request, ImportRun $run, array $fields): array
    {
        return [];
    }

    protected function authorizeRun(Request $request, ImportRun $run): void
    {
        $this->denyExpired($this->ownRun($request, $run));
    }

    protected function authorizeFinished(Request $request, ImportRun $run): void
    {
        $this->ownRun($request, $run);
    }

    protected function startUrl(ImportRun $run): string
    {
        return route('primar.import.create', $run->transition_round_id, false);
    }

    protected function nextUrl(Request $request, ImportRun $run): ?string
    {
        return route('primar.kinder', $run->transition_round_id, false);
    }

    /** Lauf der eigenen Gemeinde (Auflage 250), sonst 404. */
    private function ownRun(Request $request, ImportRun $run): MunicipalityDelivery
    {
        $user = $this->user($request);
        $delivery = MunicipalityDeliveries::openFor($user, $run->round);
        $starter = $run->started_by_id !== null ? User::query()->find($run->started_by_id) : null;
        if ($delivery === null || $run->sending_municipality_id !== $delivery->sending_municipality_id
            || ! $starter instanceof User || ! $starter->isPrimaryOffice()
            || $starter->sending_municipality_id !== $delivery->sending_municipality_id) {
            abort(404);
        }

        return $delivery;
    }

    /** Einschulung und Lieferung erneut unter Sperre: Endet der Zugang seit der Prüfung oben, wird nichts übernommen (Auflagen 1506, 1531). */
    protected function lockRound(ImportRun $run): void
    {
        $round = RoundLock::assertAccessible($run->transition_round_id, 'run');
        $user = $this->user(request());
        $delivery = MunicipalityDelivery::query()->where('transition_round_id', $round->id)
            ->where('sending_municipality_id', $run->sending_municipality_id)->lockForUpdate()->first();
        if ($delivery === null || ! $delivery->grants($user) || MunicipalityDeliveries::municipalityOf($user)?->id !== $delivery->sending_municipality_id) {
            abort(404);
        }
        $this->denyExpired($delivery);
        // abgeschlossen, auch erst seit dem Öffnen der Vorschau: nur mit ausdrücklicher Bestätigung (#903, Auflage 2261)
        if ($delivery->completed_at !== null && ! request()->boolean('confirm_reopen')) {
            throw ValidationException::withMessages(['confirm_reopen' => 'Noch nichts importiert. Die Lieferung ist abgeschlossen. Bitte bestätigen, dass der Import sie wieder öffnet.'])
                ->redirectTo(route('primar.import.preview', $run));
        }
    }

    /** Der Import öffnet eine abgeschlossene Lieferung wieder: Die Seite zeigt die Änderungen und verlangt eine Bestätigung (#903). */
    protected function reopens(Request $request, ImportRun $run): bool
    {
        return $this->ownRun($request, $run)->completed_at !== null;
    }

    protected function authorizeDiscard(Request $request, ImportRun $run): void
    {
        $this->ownRun($request, $run);
    }

    public function apply(Request $request, ImportRun $run, ImportApplier $applier, ImportPreparer $preparer): RedirectResponse
    {
        // übernommene Werte gelten als selbst erfasst (RS9, Auflage 1421)
        return DeliveryFields::record(fn (): RedirectResponse => parent::apply($request, $run, $applier, $preparer));
    }

    /** Nach Ablauf der Frist nimmt die Lieferung keine Liste mehr an; nach einem Abschluss öffnet eine neue Liste sie wieder. */
    private function denyExpired(MunicipalityDelivery $delivery): void
    {
        if ($delivery->isExpired()) {
            throw ValidationException::withMessages(['delivery' => ManualEntry::EXPIRED])
                ->redirectTo(route('primar.kinder', $delivery->transition_round_id));
        }
    }

    /** Die liefernde Stelle erfasst Sprache, Herkunft, AHV-Nummer und besondere Angaben nach der Ausnahme RS9, ohne Schreibrecht je Gruppe. */
    protected function authorizeWrite(Request $request, ImportRun $run): void {}

    protected function blind(Request $request): bool
    {
        return false;
    }

    /** Die Primarschule erfährt nicht, welche Angaben schon erfasst waren (Auflage 2266, #908). */
    protected function tellsCompleted(): bool
    {
        return false;
    }

    protected function afterApply(Request $request, ImportRun $run): void
    {
        $delivery = MunicipalityDeliveries::openFor($this->user($request), $run->round);
        if ($delivery !== null) {
            app(MunicipalityDeliveries::class)->delivered($delivery, $run, $this->user($request));
        }
    }

    protected function afterDiscard(Request $request, ImportRun $run): void
    {
        SecurityLog::record('delivery.import_discarded', $run->organization_id, ['import_run_id' => $run->id], actor: new Actor('user', $this->user($request)->id));
    }

    protected function route(string $name): string
    {
        return 'primar.import.'.$name;
    }

    protected function layout(): string
    {
        return 'primary';
    }

    protected function finished(ImportRun $run): RedirectResponse
    {
        return redirect()->route('primar.index');
    }

    private function delivery(Request $request, TransitionRound $round): MunicipalityDelivery
    {
        $delivery = MunicipalityDeliveries::openFor($this->user($request), $round);
        if ($delivery === null) {
            abort(404);
        }
        $this->denyExpired($delivery);

        return $delivery;
    }

    private function municipalityName(Request $request): string
    {
        return (string) MunicipalityDeliveries::municipalityOf($this->user($request))?->name;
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
