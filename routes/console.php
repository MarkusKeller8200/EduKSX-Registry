<?php

use App\Demo\DemoMode;
use App\Support\Organization;
use App\Transition\TransitionReporting;
use EduKSX\Core\Access\RestrictionWithdrawals;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\Schedule;

// Mehrere Schulen (KONZEPT-MANDANTEN, #123): jeder Befehl läuft für jede zugeordnete Schule, sonst wie bisher einmal
// $reportFailures: Fehlercodes der Schulen sammeln und am Schluss als Ausnahme (nur Anzahl) melden, für
// registry:loeschfristen (#22) und registry:primar-personen-aufraeumen (#417); mit einer Schule meldet Schedule::command den Fehlercode selbst
$perSchool = static fn (string $command, bool $reportFailures = false): Event => Organization::multiTenant()
    ? Schedule::call(static fn () => Organization::callForEachTenant($command, $reportFailures))
    : Schedule::command($command);

// Zwischenstand der Importe höchstens 24 Stunden (Datenschutz-Auflage 22); Zeitplan von eduksx/core siehe Core
$perSchool('registry:import-aufraeumen')->hourly()->name('registry-import-staging-prune')->withoutOverlapping();

// Entschiedene Rollenanträge 1 Jahr nach Entscheid löschen (#43, Datenschutz-Register Nr. 98)
$perSchool('registry:rollenantraege-aufraeumen')->dailyAt('03:17')->name('registry-role-requests-prune')->withoutOverlapping();

// Mitteilungen zu überfälligen Zuweisungen nachholen (#322, Auflage 1360)
$perSchool('registry:mitteilungen-nachholen', true)->dailyAt('08:05')->name('registry-review-notices-retry')->withoutOverlapping();

// Wechsel bei Zuordnung und Manifest täglich festhalten (#1048): Auf der Seite «Schulpräsidium» sperrt ein Wechsel das Bestätigen 30 Tage ab der
// ersten Beobachtung. Der Core tut es erst mit den Tabellen der eingeschränkten Bearbeitung (#783); dann entfällt diese Zeile.
Schedule::call(static fn () => RestrictionWithdrawals::observe())->dailyAt('05:42')->name('registry-authority-watch')->withoutOverlapping()->onOneServer();

// Bestätigte Löschungen aus dem Bestandsabgleich mit EduKSX-Ident sperren und melden (#431); der Abgleich läuft bis 05:00 Uhr
Schedule::command('registry:ident-geloeschte-melden')->dailyAt('05:40')->name('registry-ident-deletions')->withoutOverlapping();

// Schulleitung: neu gesperrte Konten und fällige Löschungen, nur Zahlen (#432 O2 und R12, Auflagen 1313, 1314)
$perSchool('registry:faellige-konten-melden', true)->weeklyOn(1, '08:15')->name('registry-due-accounts')->withoutOverlapping()->onOneServer();

// Unbestätigte Personen der Primar-Verwaltung nach 30 Tagen löschen (#159 Teil A, Auflage 436)
$perSchool('registry:primar-personen-aufraeumen', true)->dailyAt('03:23')->name('registry-primary-staff-prune')->withoutOverlapping();

// Lieferungen der Gemeinden nach Ablauf der Frist schliessen und Vermerke löschen (#322, Auflage 1421)
$perSchool('registry:lieferungen-abschliessen', true)->dailyAt('00:20')->name('registry-deliveries-close')->withoutOverlapping()->onOneServer();

// Wiedergeöffnete Einschulungen nach 30 Tagen schliessen (#510)
$perSchool('registry:wiedergeoeffnete-schliessen', true)->dailyAt('00:25')->name('registry-reopened-rounds-close')->withoutOverlapping()->onOneServer();

// Übertritte an EduKSX-Ident melden und täglich abgleichen (#510, UT3, UT8); ohne Einschalten geschieht nichts
$perSchool('registry:uebertritte-melden')->everyMinute()->name('registry-transitions-report')->when(TransitionReporting::allowed(...))->withoutOverlapping(10)->onOneServer();
$perSchool('registry:uebertritte-melden --abgleich')->dailyAt('04:21')->name('registry-transitions-reconcile')->when(TransitionReporting::allowed(...))->withoutOverlapping()->onOneServer();
// vor dem Aufräumen: Wer einen Zugang an seinem letzten Tag in EduKSX-Ident erneuert, verliert ihn nicht (#1045, UT17)
$perSchool('registry:uebertritte-melden --abgleich')->dailyAt('23:40')->name('registry-transitions-reconcile-late')->when(TransitionReporting::allowed(...))->withoutOverlapping()->onOneServer();

// Übertritte für EduKSX-Ident aufräumen (#510, Auflage 1512)
$perSchool('registry:uebertritt-zugaenge-erinnern', true)->dailyAt('07:20')->name('registry-transition-access-reminders')->withoutOverlapping()->onOneServer();
$perSchool('registry:uebertritte-aufraeumen')->dailyAt('03:27')->name('registry-transition-scopes-prune')->withoutOverlapping();

// Entschiedene Meldungen der Eltern 30 Tage nach dem Entscheid löschen (#225, Auflage 741)
$perSchool('registry:elternmeldungen-aufraeumen')->dailyAt('03:29')->name('registry-parent-reports-prune')->withoutOverlapping();

// Abgelaufene Links des Elternzugangs leeren (#224, Abschlussprüfung R3, Auflage 744)
$perSchool('registry:elternzugaenge-aufraeumen')->dailyAt('03:31')->name('registry-parent-access-tokens-prune')->withoutOverlapping();

// Löschfristen der Übertrittsdaten (#22, Auflagen 900–920): täglich je Schule, Vorschau mit --vorschau
$perSchool('registry:loeschfristen', true)->dailyAt('03:35')->name('registry-retention')->withoutOverlapping()->onOneServer();

// Fehlgeschlagene Aufträge der Warteschlange nach 30 Tagen bereinigen (#22, Auflagen 172, 263, 907); einmal je Instanz
Schedule::command('queue:prune-failed --hours='.(24 * max(1, (int) config('registry.retention.failed_jobs_days', 30))))
    ->dailyAt('04:13')->name('registry-failed-jobs-prune')->withoutOverlapping()->onOneServer();

// Sicherungen vor einem Update (nur SQLite, storage/app/backups) höchstens 30 Tage; einmal je Instanz
Schedule::command('registry:sicherungen-aufraeumen')->dailyAt('04:17')->name('registry-update-backups-prune')->withoutOverlapping();

// Digitale Unterschrift (#16, U23): Abgleich als Absicherung zum Webhook; signierte PDFs nach Frist löschen (Auflage 154)
$perSchool('registry:signaturen-abgleichen')->everyFifteenMinutes()->name('registry-signatures-sync')->withoutOverlapping();
$perSchool('registry:signierte-dokumente-aufraeumen')->dailyAt('03:41')->name('registry-signed-documents-prune')->withoutOverlapping();
// Scans unterschriebener Blätter nach Frist löschen (#231, Auflage 773)
$perSchool('registry:scans-aufraeumen')->dailyAt('03:44')->name('registry-paper-scans-prune')->withoutOverlapping();

// Escola (#17): abgelaufene Anmeldungen bei Escola abmelden (Auflage 156); Protokoll nach Frist löschen (vorläufig)
$perSchool('registry:escola-abmelden')->everyMinute()->name('registry-escola-logout')->withoutOverlapping();
$perSchool('registry:escola-protokoll-aufraeumen')->dailyAt('03:53')->name('registry-escola-transfers-prune')->withoutOverlapping();
// Erinnerungen vor der Frist an Klassenlehrpersonen (#20, Story G2) und verantwortliche Personen (#668); Zeitpunkt je Einschulung
$perSchool('registry:erinnerungen', true)->dailyAt('07:10')->name('registry-reminders')->withoutOverlapping();

// Ereignisse registry.* an connect (#82): Zustellung jede Minute, Outbox nach Frist löschen
$perSchool('registry:ereignisse-zustellen')->everyMinute()->name('registry-outbox-deliver')->withoutOverlapping()->onOneServer();
$perSchool('registry:ereignisse-aufraeumen')->dailyAt('04:07')->name('registry-outbox-prune')->withoutOverlapping();

// Demo-Modus (#162, #240, Auflage 826): um Mitternacht alle Spielwiesen löschen und die Vorlage mit neuen Zufallsdaten
// erzeugen; stündlich Spielwiesen nach 4 Stunden ohne Nutzung löschen. Nur auf der Demo-Instanz
if (DemoMode::enabled()) {
    Schedule::command('registry:demo-zuruecksetzen --force')->dailyAt('00:00')->timezone('Europe/Zurich')->name('registry-demo-reset')->withoutOverlapping();
    Schedule::command('registry:demo-spielwiesen-aufraeumen')->hourlyAt(17)->name('registry-demo-prune')->withoutOverlapping();
}
