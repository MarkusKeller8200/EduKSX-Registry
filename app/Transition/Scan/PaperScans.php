<?php

namespace App\Transition\Scan;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Models\DocumentCode;
use App\Models\PaperScan;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Retention\RetentionDates;
use App\Signature\SignedOriginals;
use App\Support\Organization;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\DocumentPath;
use App\Transition\Handover\HandoverConsent;
use App\Transition\StudentView;
use Closure;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Scans unterschriebener Blätter ablegen, auflisten und löschen (#231, Paket P, Entscheid Markus 11.12.2026
 * «verschlüsselt speichern mit Löschfrist», Auflagen 770–779). Je Kind und Dokument höchstens ein Scan: ein neuer ersetzt
 * den alten. Protokoll nur mit IDs, Dokument und Seitenzahl.
 */
final class PaperScans
{
    /** Recht für alte Formulare, auf denen die AHV-Nummer stehen kann (#446, Auflage 1350) */
    public const SOCIAL_SECURITY_NUMBER = 'transition_students.read_ahv_sensitive';

    /**
     * Scan ablegen. Ein Scan zum selben Dokumentcode bleibt (null, Auflage 1942), einer von einem früheren Stand gilt nicht mehr und
     * bleibt als «Ersetzt» (#833).
     *
     * @param  list<string>  $jpegs  Seiten als JPEG
     *
     * @throws \InvalidArgumentException ungültige Seiten
     */
    public function store(TransitionStudent $student, DocumentCode $code, array $jpegs, User $user): ?PaperScan
    {
        if ($code->document === DocumentCodes::PERSONAL_DATA) {
            throw new \InvalidArgumentException('Das Blatt «Personaldaten» wird nie gespeichert.');
        }
        $pdf = ScanPdf::fromJpegs($jpegs);

        return DB::transaction(function () use ($student, $code, $jpegs, $user, $pdf): ?PaperScan {
            // gleichzeitiges Ablegen für dasselbe Kind nacheinander (sonst verletzt das zweite UNIQUE)
            TransitionStudent::query()->whereKey($student->id)->lockForUpdate()->first();
            if (PaperScan::query()->where('transition_student_id', $student->id)->where('document_code_id', $code->id)->exists()) {
                return null;
            }
            self::keep($student, $code->document);
            $replaced = self::forget($student, $code->document, log: false) > 0;
            $scan = new PaperScan([
                'transition_student_id' => $student->id,
                'document' => $code->document,
                'document_code_id' => $code->id,
                'pages' => count($jpegs),
                'may_show_social_security_number' => $code->may_show_social_security_number,
                'keep_replaced' => true,
                'uploaded_by_id' => $user->id,
                'delete_after' => self::deleteAfter($student, $code->document),
            ]);
            $scan->setPdf($pdf);
            $scan->save();
            SecurityLog::record('paper_scans.stored', Organization::id(), [
                'student_id' => $student->id,
                'round_id' => $student->transition_round_id,
                'document' => $code->document,
                'pages' => count($jpegs),
                'replaced' => $replaced,
            ]);

            return $scan;
        });
    }

    /**
     * Löschfrist (Auflage 773, vorläufig wie Auflage 154): Monate nach dem Ende der Einschulung (1. August des
     * Sek-Schuljahrs); Rückseite spätestens am 31. Oktober des ersten Sek-Jahres.
     */
    public static function deleteAfter(TransitionStudent $student, string $document): Carbon
    {
        $round = TransitionRound::query()->withTrashed()->findOrFail($student->transition_round_id);
        // Stichtag wie der Lösch-Job (#22, Auflage 914): eingestellter Schuljahresbeginn statt fest 1. August
        $end = Carbon::instance(RetentionDates::cutoff($round))
            ->addMonths((int) config('registry.scans.retention.months_after_round', 3));
        if ($document === DocumentCodes::SPECIAL_NEEDS) {
            $october = Carbon::parse(sprintf('%04d-10-31', $round->school_year_start))->endOfDay();

            return $october->lessThan($end) ? $october : $end;
        }

        return $end;
    }

    /** Scans, die gleich wegfallen, als «Ersetzt» behalten (#833, Auflage 2434). */
    public static function keep(TransitionStudent $student, ?string $document = null): void
    {
        PaperScan::query()->withoutContent()->where('transition_student_id', $student->id)
            ->when($document !== null, fn ($q) => $q->where('document', $document))->get()
            ->each(fn (PaperScan $scan) => SignedOriginals::keepScan($scan));
    }

    /**
     * Scans eines Kindes löschen (Wiederöffnen, Rückseite verwerfen, «nicht eintretend»); mit $document nur dieses
     * Dokument. Einzeln, damit die Historie «deleted» ohne Werte festhält. Anzahl.
     */
    public static function forget(TransitionStudent $student, ?string $document = null, bool $log = true): int
    {
        $count = 0;
        $rows = PaperScan::query()->withoutContent()->where('transition_student_id', $student->id)
            ->when($document !== null, fn ($q) => $q->where('document', $document))->get();
        foreach ($rows as $row) {
            $row->delete();
            $count++;
        }
        if ($log && $count > 0) {
            SecurityLog::record('paper_scans.deleted', Organization::id(), [
                'student_id' => $student->id,
                'round_id' => $student->transition_round_id,
                'count' => $count,
            ] + ($document !== null ? ['document' => $document] : []));
        }

        return $count;
    }

    /**
     * Darf die Person den Scan dieses Dokuments ansehen? Wie die PDFs des Kindes: Rückseite mit
     * transition_students.read_special_needs (und nur, wenn sie für das Kind erforderlich ist, Auflage 632), sonst mit
     * placement_decisions.read_sensitive.
     */
    public static function mayView(User $user, TransitionStudent $student, string $document): bool
    {
        return self::visible($student, $document, fn (string $ability): bool => HouseScope::granted($user, $student, $ability));
    }

    /** @param  Closure(string): bool  $allows */
    private static function visible(TransitionStudent $student, string $document, Closure $allows): bool
    {
        if ($document === DocumentCodes::SPECIAL_NEEDS) {
            return $allows('transition_students.read_special_needs') && HandoverConsent::specialNeeds($student);
        }

        return $allows('placement_decisions.read_sensitive');
    }

    /**
     * Gespeicherte Scans eines Kindes, die die Person ansehen darf (Seite des Kindes). Ohne `url`: altes Formular, auf dem die
     * AHV-Nummer stehen kann, und kein Recht auf sie (Auflage 1350), oder geschützte Kontaktangaben (Auflage 2521).
     *
     * @return list<array{document: string, label: string, pages: int, stored_on: string|null, delete_after: string, url: string|null, contacts_hidden: bool}>
     */
    public static function forStudent(User $user, TransitionStudent $student): array
    {
        $scans = [];
        $rows = PaperScan::query()->withoutContent()->where('transition_student_id', $student->id)->orderBy('document')->get();
        foreach ($rows as $row) {
            // schon dass es ein Blatt gibt, ist eine Angabe: Gate, ohne Recht still
            if (! self::visible($student, $row->document, fn (string $ability): bool => HouseScope::granted($user, $student, $ability))) {
                continue;
            }
            $hidden = StudentView::sheetHidden($user, $student, $row->document);
            $scans[] = [
                'document' => $row->document,
                'label' => DocumentCodes::LABELS[$row->document] ?? $row->document,
                'pages' => $row->pages,
                'stored_on' => $row->created_at?->toDateString(),
                'delete_after' => $row->delete_after->toDateString(),
                // das Blatt zeigt die Kontaktangaben (#999, Auflage 2521)
                'contacts_hidden' => $hidden,
                'url' => $hidden || $row->mayShowSocialSecurityNumber() && ! AccountRights::has($user, self::SOCIAL_SECURITY_NUMBER)
                    ? null
                    : '/verwaltung/kinder/'.$student->id.'/scan/'.DocumentPath::of($row->document).'.pdf',
            ];
        }

        return $scans;
    }

    /** Fehlt der Person in der Auskunft die Kopie eines alten Formulars, weil darauf die AHV-Nummer stehen kann (Auflage 1529)? */
    public static function oldFormWithheld(User $user, TransitionStudent $student): bool
    {
        return HouseScope::has($user, $student, 'placement_decisions.read_sensitive') && ! AccountRights::has($user, self::SOCIAL_SECURITY_NUMBER)
            && PaperScan::query()->withoutContent()->where('transition_student_id', $student->id)->where('document', DocumentCodes::FORM)->first()?->mayShowSocialSecurityNumber() === true;
    }

    /** Liegt für Kind und Dokument ein Scan vor, der bleibt? Alte Formulare mit Vermerk löscht der tägliche Lauf (Auflagen 1530, 2159). */
    public static function exists(string $studentId, string $document): bool
    {
        $scan = PaperScan::query()->withoutContent()->where('transition_student_id', $studentId)->where('document', $document)->first();

        return $scan !== null && ! $scan->mayShowSocialSecurityNumber();
    }
}
