<?php

namespace App\Demo;

use App\Http\Controllers\DemoController;
use App\Models\PlacementDecision;
use App\Models\SecondTalkPlan;
use App\Models\SendingMunicipality;
use App\Models\TransitionClass;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Testing\TestMode;
use App\Transition\ClassStatus;
use App\Transition\ParentConsent;
use App\Transition\Parents\Access\ParentAccessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Geführter Rundgang (#271, KONZEPT-ADMIN AD27): führt in der Demo Schritt für Schritt durch den ganzen Übertritt, als
 * Schulung oder für Interessierte. Jeder Schritt nennt Rolle, Zweck und was sich ausprobieren lässt, öffnet Rolle und
 * Seite mit einem Klick und zeigt passende Beispiele aus der eigenen Spielwiese (DemoData), damit nichts selbst
 * eingegeben werden muss. Der Fortschritt steht nur in der Sitzung; es gibt keine eigenen Daten (Auflage 980).
 */
final class DemoTour
{
    /** Sitzung: Nummer des aktuellen Schritts (ab 0); fehlt der Schlüssel, ist der Rundgang aus. */
    public const SESSION_KEY = 'demo.tour';

    /** Sitzung: Karte eingeklappt. */
    public const SESSION_COLLAPSED = 'demo.tour_collapsed';

    /** Rolle, in der ein Schritt arbeitet: Testperson (Schlüssel aus TestMode::PERSONAS) oder Sicht der KLP. */
    public const PERSONA_ALL = 'alle';

    public const PERSONA_PRIMARY = 'primar';

    public const PERSONA_TEACHER = 'klp';

    /**
     * Schritte entlang /info/schritte (Titel nach der Gliederung von #309). «path» ist eine feste Menüadresse (leitet auf die laufende Einschulung), bei der
     * Sicht der KLP die Seite nach dem Öffnen der Klasse. «examples» wählt die Beispiele (DemoTour::examples).
     *
     * @var list<array{id: string, title: string, role: string, persona: string, path: string, text: string, try: list<string>, examples?: string, needs?: string}>
     */
    public const STEPS = [
        [
            'id' => 'ablauf',
            'title' => 'Überblick: Ablauf der Einschulung',
            'role' => 'Schulverwaltung Sekundarschule',
            'persona' => self::PERSONA_ALL,
            'path' => '/verwaltung/einschulung/ablauf',
            'text' => 'Die Schulverwaltung der Sekundarschule eröffnet jedes Jahr eine Einschulung. Die Seite «Ablauf» zeigt alle Schritte mit ihrem Stand; die Demo ist mitten im Übertritt.',
            'try' => [
                'Schauen Sie, welche Schritte erledigt sind und welche noch offen sind.',
                'Unter «Einschulung» sehen Sie Termine und Fristen.',
            ],
        ],
        [
            'id' => 'schulen',
            'title' => 'Vorbereitung und Planung: Primarschulen erfassen',
            'role' => 'Schulverwaltung Sekundarschule',
            'persona' => self::PERSONA_ALL,
            'path' => '/verwaltung/schulen',
            'text' => 'Die Sekundarschule erfasst die Primarschulgemeinden, aus denen Kinder übertreten, und lädt deren Schulverwaltungen ein.',
            'try' => [
                'Öffnen Sie eine Primarschule und sehen Sie Schulhäuser und Importprofil an.',
            ],
            'examples' => 'municipalities',
        ],
        [
            'id' => 'primar',
            'title' => 'Schülerdatenerfassung der Primarschule',
            'role' => 'Schulverwaltung Primarschule',
            'persona' => self::PERSONA_PRIMARY,
            'path' => '/primar',
            'text' => 'Die Schulverwaltung der Primarschule liefert die Kinder der 6. Klassen mit Klassenlehrperson und Erziehungsberechtigten, per Datei oder von Hand.',
            'try' => [
                'Laden Sie eine Beispieldatei herunter und lesen Sie sie unter «Import» ein, oder sehen Sie die vorhandenen Klassen an.',
                'Nur die Beispieldateien verwenden, nie echte Klassenlisten.',
            ],
            'examples' => 'samples',
        ],
        [
            'id' => 'pruefliste',
            'title' => 'Klassen prüfen und Klassenlehrpersonen einladen',
            'role' => 'Schulverwaltung Sekundarschule',
            'persona' => self::PERSONA_ALL,
            'path' => '/verwaltung/zuteilung/pruefliste',
            'text' => 'Die Sekundarschule prüft die gelieferten Klassen je Schulgemeinde und lädt die Klassenlehrpersonen ein. Die Einladung landet in der Demo im Postfach statt bei echten Personen.',
            'try' => [
                'Bestätigen Sie «geprüft» bei einer Schulgemeinde und senden Sie die Einladungen.',
                'Öffnen Sie danach das Demo-Postfach im Banner.',
            ],
        ],
        [
            'id' => 'klp',
            'title' => 'Beurteilung und erstes Übertrittsgespräch (ZE1)',
            'role' => 'Klassenlehrperson Primarschule',
            'persona' => self::PERSONA_TEACHER,
            'path' => '/uebertritt/uebersicht',
            'text' => 'Die Klassenlehrperson erfasst je Kind die Beurteilung, führt das Gespräch mit den Eltern und hält den Zuteilungsentscheid 1 (ZE1) mit der Zustimmung der Eltern fest.',
            'try' => [
                'Öffnen Sie ein Kind mit Entwurf, ergänzen Sie das Formular und schliessen Sie es ab.',
                'Mit «Gespräche planen» legen Sie die Termine der Klasse.',
            ],
            'examples' => 'teacher',
        ],
        [
            'id' => 'unterschrift',
            'title' => 'Unterschrift der Eltern',
            'role' => 'Erziehungsberechtigte',
            'persona' => self::PERSONA_ALL,
            'path' => '/demo/postfach',
            'text' => 'Nach dem Abschluss geht der Zuteilungsentscheid zur digitalen Unterschrift an die Eltern. In der Demo kommt die Anfrage ins Demo-Postfach und lässt sich dort simuliert unterschreiben.',
            'try' => [
                'Öffnen Sie eine Mail «Unterschrift» und unterschreiben Sie simuliert.',
                'Ohne Mail: zuerst im vorherigen Schritt ein Kind abschliessen.',
            ],
        ],
        [
            'id' => 'pruefstand',
            'title' => 'Formulare prüfen (ZE1)',
            'role' => 'Schulverwaltung Sekundarschule',
            'persona' => self::PERSONA_ALL,
            'path' => '/verwaltung/zuteilung/ze1',
            'text' => 'Die Sekundarschule sieht, welche Formulare eingegangen und unterschrieben sind, prüft sie und stellt bei Bedarf eine Rückfrage an die Klassenlehrperson.',
            'try' => [
                'Klicken Sie auf «Ungeprüft» und öffnen Sie ein Kind mit «Prüfen».',
                'Mit «Geprüft und nächstes Formular» folgt gleich das nächste Kind.',
            ],
            'examples' => 'submitted',
        ],
        [
            'id' => 'ze2',
            'title' => 'Zweites Übertrittsgespräch (ZE2)',
            'role' => 'Schulverwaltung, Sek-Lehrperson, Schulleitung',
            'persona' => self::PERSONA_ALL,
            'path' => '/verwaltung/zuteilung/ze2',
            'text' => 'Sind die Eltern mit ZE1 nicht einverstanden, folgt ein zweites Gespräch mit einer Lehrperson der Sekundarschule. Die Verwaltung plant es und teilt es den Beteiligten mit.',
            'try' => [
                'Sehen Sie die geplanten Gespräche an und teilen Sie einen Termin mit.',
                'Im Register «Anfragen» stehen die Anfragen der Klassenlehrpersonen.',
            ],
            'examples' => 'second_talk',
        ],
        [
            'id' => 'schulpflege',
            'title' => 'Behördliches Entscheidungsverfahren',
            'role' => 'Schulverwaltung und Schulpflege Sekundarschule',
            'persona' => self::PERSONA_ALL,
            'path' => '/verwaltung/zuteilung/schulpflege',
            'text' => 'Bleibt es auch nach ZE2 strittig, entscheidet die Schulpflege. Die Registry hält Überweisung, rechtliches Gehör, Entscheid und Zustellung fest.',
            'try' => [
                'Öffnen Sie ein Kind im Verfahren und tragen Sie den Entscheid ein.',
            ],
            'examples' => 'board',
        ],
        [
            'id' => 'eltern',
            'title' => 'Elternzugang',
            'role' => 'Schulverwaltung Sekundarschule',
            'persona' => self::PERSONA_ALL,
            'path' => '/verwaltung/einschulung/elternzugaenge',
            'text' => 'Eltern können über einen eigenen Zugang Angaben prüfen, Termine wählen und Meldungen senden. Die Verwaltung sieht Zugänge und Meldungen.',
            'try' => [
                'Sehen Sie die Elternzugänge an; Briefe und Mails landen im Demo-Postfach.',
            ],
            'needs' => 'parents',
        ],
        [
            'id' => 'escola',
            'title' => 'Datenübernahme (Import) in Escola',
            'role' => 'Schulverwaltung Sekundarschule',
            'persona' => self::PERSONA_ALL,
            'path' => '/verwaltung/escola',
            'text' => 'Unterschriebene Dokumente gehen ins Dossier der Schulverwaltungsanwendung. In der Demo ist Escola simuliert; den Bestätigungscode finden Sie im Banner.',
            'try' => [
                'Melden Sie sich mit dem Bestätigungscode an und starten Sie den Sammellauf als Probelauf.',
            ],
        ],
        [
            'id' => 'einteilung',
            'title' => 'Schulhaus- und Klasseneinteilung',
            'role' => 'Schulleitung und Schulverwaltung Sekundarschule',
            'persona' => self::PERSONA_ALL,
            'path' => '/verwaltung/einschulung/klassenplaner',
            'text' => 'Steht die Abteilung fest, teilt die Sekundarschule die Lernenden Schulhäusern und Klassen zu, unter Berücksichtigung von Regeln und Wünschen.',
            'try' => [
                'Ziehen Sie eine noch nicht eingeteilte Person in eine Klasse. Die Klassen zeigen sofort, ob sie passt.',
                'Unter «Sek-Klassen» sehen Sie die Klassen der Schulhäuser.',
            ],
            'examples' => 'unassigned',
        ],
        [
            'id' => 'ende',
            'title' => 'Geschafft',
            'role' => 'Alle Rollen',
            'persona' => self::PERSONA_ALL,
            'path' => '/verwaltung/zuteilung',
            'text' => 'Sie haben alle Schritte des Übertritts gesehen. Probieren Sie weiter frei aus: Über das Banner wechseln Sie die Rolle. Alle Eingaben werden spätestens um Mitternacht gelöscht.',
            'try' => [
                'Die Übersicht «Zuteilung» zeigt den Stand aller Kinder.',
            ],
        ],
    ];

    /** Rundgang nur in der Demo-Instanz und nach dem Einstieg in eine Spielwiese. */
    public static function available(Request $request): bool
    {
        return DemoMode::enabled() && DemoMode::entered($request);
    }

    public static function active(Request $request): bool
    {
        return self::available($request) && is_int($request->session()->get(self::SESSION_KEY));
    }

    /**
     * Schritte, die in dieser Spielwiese gehen (Elternzugang nur, wenn eingeschaltet).
     *
     * @return list<array{id: string, title: string, role: string, persona: string, path: string, text: string, try: list<string>, examples?: string, needs?: string}>
     */
    public static function steps(): array
    {
        return array_values(array_filter(self::STEPS, fn (array $step): bool => ($step['needs'] ?? null) !== 'parents' || ParentAccessService::enabled()));
    }

    /**
     * Schritt zu einer Nummer oder null.
     *
     * @return array{id: string, title: string, role: string, persona: string, path: string, text: string, try: list<string>, examples?: string, needs?: string}|null
     */
    public static function step(int $index): ?array
    {
        return self::steps()[$index] ?? null;
    }

    /**
     * Angaben für die Karte «Geführter Rundgang» (alle Seiten der Demo) oder null, wenn der Rundgang aus ist.
     *
     * @return array<string, mixed>|null
     */
    public static function props(Request $request): ?array
    {
        if (! self::active($request)) {
            return null;
        }
        $steps = self::steps();
        $index = max(0, min(count($steps) - 1, (int) $request->session()->get(self::SESSION_KEY)));
        $step = $steps[$index];

        return [
            'index' => $index,
            'total' => count($steps),
            'collapsed' => $request->session()->get(self::SESSION_COLLAPSED) === true,
            'step' => [
                'id' => $step['id'],
                'title' => $step['title'],
                'role' => $step['role'],
                'text' => $step['text'],
                'try' => $step['try'],
                // Beispiele nur in der Rolle des Schritts (Rechte der Rolle, Auflage 983)
                'examples' => self::inRole($request, $step['persona']) ? self::examples($step['examples'] ?? null) : [],
                'inRole' => self::inRole($request, $step['persona']),
            ],
            'titles' => array_map(fn (array $s): string => $s['title'], $steps),
        ];
    }

    /** Angemeldet in der Rolle des Schritts (Testperson bzw. Sicht der KLP offen)? */
    public static function inRole(Request $request, string $persona): bool
    {
        $transition = is_string($request->session()->get(TestMode::SESSION_TRANSITION));
        if ($persona === self::PERSONA_TEACHER) {
            return $transition;
        }
        $user = $request->user();

        return ! $transition && $user instanceof User && $user->email === 'test.'.$persona.'@'.TestMode::PERSONA_DOMAIN;
    }

    /** Klasse für die Sicht der KLP: eine Klasse «in Arbeit» der laufenden Einschulung, sonst irgendeine offene. */
    public static function teacherClass(): ?TransitionClass
    {
        $open = fn () => TransitionClass::query()->whereHas('round', fn ($q) => $q->accessible())->whereHas('teachers');

        return $open()->where('status', ClassStatus::InProgress->value)->orderBy('name')->first()
            ?? $open()->orderBy('status')->orderBy('name')->first();
    }

    /** Beispielkind der KLP-Klasse mit Entwurf (ZE1 nicht abgeschlossen); Ziel des Schritts «klp». */
    public static function teacherStudent(TransitionClass $class): ?TransitionStudent
    {
        return TransitionStudent::query()->where('transition_class_id', $class->id)
            ->whereNull('not_entering_at')
            ->whereHas('placementDecisions', fn ($q) => $q->where('stage', 1)->where('status', 'draft'))
            ->with('placementDecisions')->orderBy('family_name')->orderBy('given_name')->get()
            // zuerst ein Kind ohne Uneinigkeit: Sonst verlangt der Abschluss auch den ZE2 (Erklärung verschlüsselt, darum hier geprüft)
            ->sortBy(fn (TransitionStudent $s): bool => $s->placementDecisions->contains(fn (PlacementDecision $d): bool => $d->parent_consent === ParentConsent::Disagreed->value))
            ->first();
    }

    /** Testperson der Spielwiese für einen Schritt (nie das Konto einer echten Person). */
    public static function persona(string $key): ?User
    {
        $user = User::query()->where('email', 'test.'.$key.'@'.TestMode::PERSONA_DOMAIN)->first();

        return $user instanceof User && TestMode::isPersona($user) && $user->isActive() ? $user : null;
    }

    /**
     * Beispiele aus der eigenen Spielwiese (höchstens drei): nur erfundene Namen aus DemoData, Links nur auf Seiten
     * der Demo.
     *
     * @return list<array{label: string, href: string|null}>
     */
    public static function examples(?string $kind): array
    {
        return match ($kind) {
            'municipalities' => array_values(SendingMunicipality::query()->whereNull('archived_at')->orderBy('sort_order')->orderBy('name')->limit(3)->get()
                ->map(fn (SendingMunicipality $m): array => ['label' => $m->name, 'href' => '/verwaltung/schulen/'.$m->id])->all()),
            'samples' => array_map(fn (string $file): array => ['label' => 'Beispieldatei '.$file, 'href' => '/demo/beispieldateien/'.$file], array_keys(DemoController::SAMPLE_FILES)),
            'teacher' => self::teacherExamples(),
            'submitted' => self::students(fn ($q) => $q->whereHas('placementDecisions', fn ($d) => $d->where('stage', 1)->where('status', 'submitted')), 'ZE1 abgeschlossen'),
            'second_talk' => self::students(fn ($q) => $q->whereIn('id', SecondTalkPlan::query()->select('transition_student_id')), 'Zweitgespräch geplant'),
            'board' => self::students(fn ($q) => $q->whereIn('id', PlacementDecision::query()->select('transition_student_id')->where('stage', 3)), 'bei der Schulpflege'),
            'unassigned' => self::students(fn ($q) => $q->whereDoesntHave('classAssignment')
                ->whereHas('placementDecisions', fn ($d) => $d->where('status', 'submitted')->where('parent_consent', 'agreed')), 'noch nicht eingeteilt'),
            default => [],
        };
    }

    /** @return list<array{label: string, href: string|null}> */
    private static function teacherExamples(): array
    {
        $class = self::teacherClass();
        if ($class === null) {
            return [];
        }
        $examples = [['label' => 'Klasse '.$class->name.' – '.$class->school->name, 'href' => null]];
        $student = self::teacherStudent($class);
        if ($student !== null) {
            $examples[] = ['label' => $student->given_name.' '.$student->family_name.' (Entwurf)', 'href' => '/uebertritt/kinder/'.$student->id];
        }

        return $examples;
    }

    /**
     * @param  \Closure(Builder<TransitionStudent>): mixed  $filter
     * @return list<array{label: string, href: string|null}>
     */
    private static function students(\Closure $filter, string $note): array
    {
        $query = TransitionStudent::query()->whereNull('not_entering_at')
            ->whereHas('round', fn ($q) => $q->accessible());
        $filter($query);

        return array_values($query->orderBy('family_name')->orderBy('given_name')->limit(3)->get()
            ->map(fn (TransitionStudent $s): array => [
                'label' => $s->given_name.' '.$s->family_name.' ('.$note.')',
                'href' => '/verwaltung/kinder/'.$s->id,
            ])->all());
    }
}
