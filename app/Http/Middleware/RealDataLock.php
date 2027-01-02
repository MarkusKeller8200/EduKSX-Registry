<?php

namespace App\Http\Middleware;

use App\Approvals\RealDataGate;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sperre vor echten Daten, zweite Ebene (#1070, Auflage 2667): Solange Vorgaben fehlen, nimmt die Registry auch zu bestehenden Lernenden und
 * Eltern keine Angaben an und holt keine aus Escola. Neue Datensätze sperren die Modelle (`RealDataGate::register`).
 */
final class RealDataLock
{
    /** Ein Parameter mit diesem Namen heisst: Es geht um eine lernende Person oder ihre Eltern. */
    private const PARAMETERS = ['student', 'learner', 'guardian'];

    /** Namen der gesperrten Routen, soweit kein Parameter sie erkennen lässt */
    public const BLOCKED = [
        'primar.import.*', 'verwaltung.import.*', 'primar.escola.*', 'verwaltung.escola.*', 'primar.kinder.*',
        'verwaltung.klassen.students', 'verwaltung.klasseneinteilung.*', 'verwaltung.schullaufbahn.*', 'verwaltung.wuensche.*',
        'verwaltung.parent_reports.*', 'verwaltung.parent_accesses.*', 'verwaltung.zuteilung.*',
        'uebertritt.appointments.*', 'uebertritt.parents.*', 'uebertritt.class.submit',
        'eltern.details.*', 'eltern.booking.*', 'eltern.wishes.*', 'eltern.response.*', 'eltern.invitation.submit',
    ];

    /**
     * Bleibt möglich: Auskunft, Berichtigung, Widerruf, Schutz, Ablehnen, Zurückziehen und Abmelden; `not-entering` löscht. Löschen (DELETE) geht
     * immer. Die Antwort zur Bildverwendung gehört den Eltern und bleibt als Ganzes offen.
     */
    public const ALLOWED = [
        'verwaltung.kinder.auskunft.*', 'verwaltung.schullaufbahn.auskunft.*',
        'primar.kinder.update', 'verwaltung.kinder.ssn', 'eltern.details.report',
        'verwaltung.parent_reports.accept', 'verwaltung.parent_reports.accept_all', 'verwaltung.parent_reports.reject', 'verwaltung.parent_reports.reject_second',
        // ohne Brief gesendet (#1046): Verwerfen löscht die Eingabe
        'verwaltung.parent_reports.discard_submission', 'uebertritt.parents.discard-submission',
        'verwaltung.schullaufbahn.update', 'verwaltung.schullaufbahn.*.update',
        'verwaltung.kinder.not-entering', 'verwaltung.kinder.guardian-authority', 'verwaltung.kinder.image-withdrawal', 'verwaltung.kinder.no-delivery',
        'verwaltung.kinder.contact-protection', 'verwaltung.kinder.signature.withdraw',
        'verwaltung.parent_accesses.revoke', 'verwaltung.parent_accesses.deny', 'verwaltung.parent_accesses.require-letter',
        'uebertritt.parents.revoke', 'uebertritt.parents.no-access', 'eltern.details.images',
        'primar.import.discard', 'verwaltung.import.discard', 'primar.escola.logout', 'verwaltung.escola.logout',
        // eine Übertragung nach Escola zurücknehmen; dafür braucht es die Anmeldung dort
        'verwaltung.escola.undo', 'verwaltung.escola.batch.end', 'verwaltung.escola.login', 'verwaltung.escola.method', 'verwaltung.escola.code', 'verwaltung.escola.resend',
    ];

    /** Dieselbe Adresse erteilt und widerruft die Kontaktfreigabe: nur der Widerruf bleibt möglich. */
    private const SHARE = 'eltern.details.share';

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        if ($route instanceof Route && self::covers($request->method(), $route)
            && ! ($route->getName() === self::SHARE && ! $request->boolean('share', true))) {
            RealDataGate::assertChildren();
        }

        return $next($request);
    }

    public static function covers(string $method, Route $route): bool
    {
        if (! in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            return false;
        }
        $name = (string) $route->getName();

        return ! Str::is(self::ALLOWED, $name)
            && (array_intersect(self::PARAMETERS, $route->parameterNames()) !== [] || Str::is(self::BLOCKED, $name));
    }
}
