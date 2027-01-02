<?php

namespace App\Access;

use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\EnsureParentAccessEnabled;
use App\Http\Middleware\OwnSchoolHouse;
use App\Providers\AppServiceProvider;
use App\Support\Features;
use App\Support\RegistrySettings;
use App\Transition\Access\TransitionHandovers;
use App\Transition\Access\TransitionProposals;
use App\Transition\Parents\Access\ParentAccessService;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;

/**
 * Zugriff je Seite (#912): welche Rechte eine Seite zum Lesen, Erstellen, Ändern und Löschen verlangt. Die Rechte stehen nie hier, sondern
 * kommen aus `can:` der genannten Adressen (routes/web.php); nur was der Controller zusätzlich prüft, steht in {@see self::CHECKED}.
 * Neue Adresse: hier einer Seite zuordnen (RoleOverviewTest). Nur Anzeige, entscheidet nie über einen Zugriff.
 */
final class PageAccess
{
    public const ACTIONS = ['read', 'create', 'update', 'delete'];

    /** Zugänge ohne Konto: Klassenlehrperson (Link und Code) und Eltern; keine Rechte aus config/access */
    public const TEACHER = 'access.teacher';

    public const PARENT = 'access.parent';

    private const SENSITIVE = 'placement_decisions.read_sensitive';

    private const SPECIAL_NEEDS = 'transition_students.read_special_needs';

    /** Rechte, die der Controller zusätzlich zur Adresse prüft: Adresse → eine der Gruppen, darin alle Rechte */
    private const CHECKED = [
        'verwaltung.runden.second_talks' => [['second_talks.write', self::SENSITIVE], ['second_talk_teachers.write']],
        'verwaltung.kinder.confirm' => [[self::SPECIAL_NEEDS, 'signature_requests.write_special_needs'], [self::SPECIAL_NEEDS, 'signature_requests.write']],   // Rückseite auf Papier
        // OwnSchoolHouse: Auskünfte nur zu Kindern und Personen, deren Seite man öffnen darf (Auflage 2168, #955)
        'verwaltung.kinder.auskunft' => [['placement_decisions.read']],
        'verwaltung.kinder.auskunft.export' => [['placement_decisions.read']],
        'verwaltung.kinder.auskunft.preview' => [['placement_decisions.read']],
        'verwaltung.kinder.auskunft.handover' => [['placement_decisions.read']],
        'verwaltung.schullaufbahn.auskunft' => [['career_events.read']],
        'verwaltung.schullaufbahn.auskunft.export' => [['career_events.read']],
        'verwaltung.schullaufbahn.auskunft.preview' => [['career_events.read']],
        'verwaltung.schullaufbahn.auskunft.handover' => [['career_events.read']],
        'verwaltung.kinder.signature.resend' => self::SIGNATURE,
        'verwaltung.kinder.signature.withdraw' => self::SIGNATURE,
    ];

    /** wie SignatureController::mayControl() */
    private const SIGNATURE = [['signature_requests.write'], [self::SPECIAL_NEEDS, 'signature_requests.write_special_needs']];

    /**
     * Seiten in der Reihenfolge des Menüs. `house`: Die Schulleitung sieht dort nur Kinder ihres Schulhauses ({@see HouseScope}).
     * `whole`: Tätigkeiten, die mit der Einschränkung auf ein Schulhaus entfallen. `sub`: Unterseite ohne eigenen Menüpunkt.
     *
     * @var array<string, array<string, array<string, array{read: list<string>, create?: list<string>, update?: list<string>, delete?: list<string>, house?: bool, sub?: bool, whole?: list<string>}>>>
     */
    private const PAGES = [
        'sek' => [
            'Überblick' => [
                'Dashboard' => ['read' => ['verwaltung.dashboard'], 'house' => true],
                'Statistik' => ['read' => ['verwaltung.statistik'], 'house' => true],
                'Ablauf' => ['read' => ['verwaltung.runden.ablauf'], 'house' => true],
                'Terminplan' => ['read' => ['verwaltung.terminplan'], 'update' => ['verwaltung.runden.schedule', 'verwaltung.runden.schedule.*']],
            ],
            'Übertritt' => [
                'Vorbereitung und Planung' => [
                    'read' => ['verwaltung.runden.index', 'verwaltung.runden.show'],
                    'create' => ['verwaltung.runden.store'],
                    'update' => ['verwaltung.runden.update', 'verwaltung.runden.open', 'verwaltung.runden.close', 'verwaltung.runden.reopen', 'verwaltung.runden.confirm-restored', 'verwaltung.runden.planning.*'],
                    'delete' => ['verwaltung.runden.data-deletion'],
                    'house' => true,
                ],
                'Schulgemeinde' => [
                    'read' => ['verwaltung.schulen.index', 'verwaltung.schulen.show', 'verwaltung.schulen.listen.*', 'verwaltung.schulen.ident-organisation.index'],
                    'create' => ['verwaltung.schulen.store', 'verwaltung.schulen.directory.store', 'verwaltung.schulen.klassen.store', 'verwaltung.schulen.klassen.school.store', 'verwaltung.schulen.personen.*.store', 'verwaltung.schulen.konten.store', 'verwaltung.lieferungen.invite'],
                    'update' => ['verwaltung.schulen.update', 'verwaltung.schulen.*.update', 'verwaltung.schulen.profile', 'verwaltung.schulen.agreement.send', 'verwaltung.schulen.konten.reject', 'verwaltung.schulen.konten.admin', 'verwaltung.schulen.konten.confirm', 'verwaltung.schulen.konten.confirmation', 'verwaltung.lieferungen.remind', 'verwaltung.lieferungen.due'],
                    'delete' => ['verwaltung.schulen.destroy', 'verwaltung.schulen.*.destroy'],
                ],
                'Klassenlisten importieren' => [
                    'read' => ['verwaltung.import.create'],
                    'create' => ['verwaltung.import.store', 'verwaltung.import.apply'],
                    'update' => ['verwaltung.import.decide', 'verwaltung.import.correct', 'verwaltung.import.mapping.save'],
                    'delete' => ['verwaltung.import.discard'],
                ],
                'Klassenlisten prüfen' => ['read' => ['verwaltung.runden.pruefliste'], 'update' => ['verwaltung.runden.gemeinde-domain', 'verwaltung.runden.gemeinde-pruefung.*'], 'house' => true],
                'Klassen und Zugänge' => [
                    'read' => ['verwaltung.klassen.index', 'verwaltung.klassen.show'],
                    'create' => ['verwaltung.runden.einladungen', 'verwaltung.einladungen.store', 'verwaltung.klassen.students'],
                    'update' => ['verwaltung.klassen.remind', 'verwaltung.klassen.deadline', 'verwaltung.runden.remind', 'verwaltung.runden.remind-signatures', 'verwaltung.lehrpersonen.email', 'verwaltung.zugaenge.unlock', 'verwaltung.zugaenge.revoke'],
                    'house' => true,
                ],
                'Beilage «Fördermassnahmen» ohne Konto' => ['read' => ['verwaltung.klassen.beilage.show'], 'create' => ['verwaltung.klassen.beilage.store', 'verwaltung.klassen.beilage.code'], 'update' => ['verwaltung.klassen.beilage.confirm'], 'delete' => ['verwaltung.klassen.beilage.destroy'], 'sub' => true],
                'Kind (Detailseite)' => [
                    'read' => ['verwaltung.kinder.show'],
                    'create' => ['verwaltung.kinder.wishes.store'],
                    'update' => ['verwaltung.kinder.ssn', 'verwaltung.kinder.ssn.settle', 'verwaltung.kinder.guardian-authority', 'verwaltung.kinder.image-withdrawal', 'verwaltung.kinder.no-delivery', 'verwaltung.kinder.contact-protection', 'verwaltung.kinder.address-release', 'verwaltung.kinder.handover-consent', 'verwaltung.wuensche.update', 'verwaltung.wuensche.outcome', 'verwaltung.kinder.pruefung', 'verwaltung.kinder.exit-outcome', 'verwaltung.kinder.reopen', 'verwaltung.kinder.confirm', 'verwaltung.kinder.signature.*', 'verwaltung.kinder.board', 'verwaltung.kinder.hearing', 'verwaltung.kinder.appeal', 'verwaltung.kinder.second_talk'],
                    'delete' => ['verwaltung.kinder.not-entering', 'verwaltung.wuensche.destroy', 'verwaltung.kinder.signed-original.destroy'],   // «nicht eintretend» löscht Angaben endgültig
                    'house' => true, 'sub' => true,
                ],
                'Vorgeschlagene Zugänge' => [
                    'read' => ['verwaltung.vorschlaege.index'],
                    'create' => ['verwaltung.leitungen.store'],
                    'update' => ['verwaltung.vorschlaege.*', 'verwaltung.austritte.lift', 'verwaltung.leitungen.renew', 'verwaltung.leitungen.withdraw'],
                ],
                'Elternzugänge' => ['read' => ['verwaltung.runden.parent_accesses', 'verwaltung.parent_accesses.show'], 'update' => ['verwaltung.parent_accesses.*']],
                'Rückmeldungen der Eltern' => ['read' => ['verwaltung.runden.parent_reports'], 'update' => ['verwaltung.parent_reports.*']],
                'Ansicht der Eltern' => ['read' => ['verwaltung.parent_preview.uebersicht', 'verwaltung.parent_preview.angaben', 'verwaltung.parent_preview.termin', 'verwaltung.parent_preview.rueckmeldung', 'verwaltung.parent_preview.gesuch', 'verwaltung.parent_preview.datenschutz']],
                'Korrespondenzvorlagen' => ['read' => ['verwaltung.briefe', 'verwaltung.briefe.show']],
                'Übertrittsformulare' => [
                    'read' => ['verwaltung.formulare', 'verwaltung.formulare.show', 'verwaltung.formulare.background', 'verwaltung.formulare.preview', 'verwaltung.formulare.edition-preview'],
                    'create' => ['verwaltung.formulare.upload', 'verwaltung.formulare.take'],
                    'update' => ['verwaltung.formulare.draft-preview', 'verwaltung.formulare.save', 'verwaltung.formulare.release', 'verwaltung.formulare.restore', 'verwaltung.formulare.keep'],
                    'delete' => ['verwaltung.formulare.discard', 'verwaltung.formulare.withdraw'],
                ],
                'Rechtsgrundlagen' => [
                    'read' => ['verwaltung.rechtsgrundlagen', 'verwaltung.rechtsgrundlagen.preview'],
                    'create' => ['verwaltung.rechtsgrundlagen.store'],
                    'update' => ['verwaltung.rechtsgrundlagen.update', 'verwaltung.rechtsgrundlagen.release', 'verwaltung.rechtsgrundlagen.cancel'],
                    'delete' => ['verwaltung.rechtsgrundlagen.destroy'],
                ],
                'Abschluss und Datenübernahme' => ['read' => ['verwaltung.abschluss'], 'update' => ['verwaltung.abschluss.transfer.*']],
                'Importdateien für CMI und Escola' => ['read' => ['verwaltung.runden.escola-datei'], 'sub' => true],
                'Importdateien mit AHV-Nummer' => ['read' => ['verwaltung.runden.import-datei-ahv'], 'sub' => true],
                'Einteilung als CSV-Datei' => ['read' => ['verwaltung.runden.export'], 'sub' => true],
                'Unterschriebene Entscheide' => ['read' => ['verwaltung.signed_decisions', 'verwaltung.runden.signed_decisions'], 'house' => true],
                'Zugänge im Übertritt' => ['read' => ['verwaltung.uebertritt-zugaenge.index'], 'update' => ['verwaltung.uebertritt-zugaenge.hand-over', 'verwaltung.uebertritt-zugaenge.hand-over-lead', 'verwaltung.uebertritt-zugaenge.end', 'verwaltung.uebertritt-zugaenge.release']],
                'Auskunft zum Kind oder zu den Eltern' => ['read' => ['verwaltung.kinder.auskunft', 'verwaltung.kinder.auskunft.preview'], 'create' => ['verwaltung.kinder.auskunft.export', 'verwaltung.kinder.auskunft.handover'], 'house' => true, 'sub' => true],
            ],
            'Zuteilung' => [
                'Übersicht' => ['read' => ['verwaltung.zuteilung.index'], 'house' => true],
                'Zuteilungsentscheid 1' => ['read' => ['verwaltung.runden.pruefstand'], 'update' => ['verwaltung.kinder.pruefung'], 'house' => true],
                'Zweitgespräche & ZE2' => [
                    'read' => ['verwaltung.runden.second_talks'],
                    'create' => ['verwaltung.runden.second_talk_teachers.store'],
                    'update' => ['verwaltung.runden.second_talks.notify', 'verwaltung.kinder.second_talk', 'verwaltung.kinder.second_talk.*', 'verwaltung.second_talk_requests.done', 'verwaltung.second_talk_teachers.update'],
                    'delete' => ['verwaltung.second_talk_teachers.destroy'],
                    'house' => true,
                ],
                'Schulpflege und Rekurse' => [
                    'read' => ['verwaltung.runden.board_cases'],
                    'update' => ['verwaltung.kinder.board', 'verwaltung.kinder.appeal', 'verwaltung.kinder.hearing', 'verwaltung.kinder.hearing.held', 'verwaltung.kinder.hearing.invite'],
                    'delete' => ['verwaltung.kinder.hearing.destroy'],
                    'house' => true,
                ],
                'Zuteilungswünsche' => [
                    'read' => ['verwaltung.runden.wishes'],
                    'create' => ['verwaltung.kinder.wishes.store'],
                    'update' => ['verwaltung.wuensche.update', 'verwaltung.wuensche.outcome'],
                    'delete' => ['verwaltung.wuensche.destroy'],
                    'house' => true,
                ],
                'Dokumenteneingang' => [
                    'read' => ['verwaltung.zuteilung.eingang'],
                    'create' => ['verwaltung.zuteilung.scan.store'],
                    'update' => ['verwaltung.zuteilung.papier.*', 'verwaltung.zuteilung.scan.check'],
                    'delete' => ['verwaltung.zuteilung.scan.clear'],
                ],
            ],
            'Klasseneinteilung' => [
                'Klassen der Sekundarschule' => [
                    'read' => ['verwaltung.sek-klassen.index'],
                    'create' => ['verwaltung.sek-klassen.store', 'verwaltung.sek-klassen.copy', 'verwaltung.sek-klassen.houses.store'],
                    'update' => ['verwaltung.sek-klassen.update', 'verwaltung.sek-klassen.houses.update', 'verwaltung.sek-klassen.houses.image.*', 'verwaltung.sek-klassen.houses.restore', 'verwaltung.sek-klassen.houses.heads'],
                    'delete' => ['verwaltung.sek-klassen.destroy', 'verwaltung.sek-klassen.houses.destroy'],
                    'house' => true,
                ],
                'Schulhausregeln' => ['read' => ['verwaltung.schulhaus-regeln.index'], 'update' => ['verwaltung.schulhaus-regeln.update', 'verwaltung.schulhaus-regeln.color', 'verwaltung.schulhaus-regeln.class_sizes'], 'house' => true],
                'Lernende einteilen' => [
                    'read' => ['verwaltung.klasseneinteilung.index', 'verwaltung.klasseneinteilung.planner'],
                    'create' => ['verwaltung.klasseneinteilung.variants.store'],
                    'update' => ['verwaltung.klasseneinteilung.assign', 'verwaltung.klasseneinteilung.move', 'verwaltung.klasseneinteilung.remove', 'verwaltung.klasseneinteilung.complete', 'verwaltung.klasseneinteilung.variants.adopt', 'verwaltung.klasseneinteilung.variants.move'],
                    'delete' => ['verwaltung.klasseneinteilung.variants.destroy'],
                    'house' => true,
                ],
                'Mitteilung der Einteilung' => ['read' => ['verwaltung.klasseneinteilung.letters', 'verwaltung.klasseneinteilung.announcement'], 'create' => ['verwaltung.klasseneinteilung.letters.download'], 'update' => ['verwaltung.klasseneinteilung.announcement.*'], 'house' => true, 'sub' => true],
                'Stand der Einteilung' => ['read' => ['verwaltung.klasseneinteilung.overview'], 'house' => true],
            ],
            'Schullaufbahn' => [
                'Übersicht und Person' => [
                    'read' => ['verwaltung.schullaufbahn.index', 'verwaltung.schullaufbahn.show'],
                    'create' => ['verwaltung.schullaufbahn.store', 'verwaltung.schullaufbahn.events.store', 'verwaltung.schullaufbahn.measures.store'],
                    'update' => ['verwaltung.schullaufbahn.update', 'verwaltung.schullaufbahn.events.update', 'verwaltung.schullaufbahn.measures.update'],
                    'delete' => ['verwaltung.schullaufbahn.destroy', 'verwaltung.schullaufbahn.events.destroy', 'verwaltung.schullaufbahn.measures.destroy'],
                    'house' => true,
                ],
                'Schulhaus einer Person' => ['read' => ['verwaltung.schullaufbahn.show'], 'create' => ['verwaltung.schullaufbahn.house.store'], 'update' => ['verwaltung.schullaufbahn.house.update'], 'house' => true, 'sub' => true, 'whole' => ['create', 'update']],   // LearnerHouses::mayAssign()
                'Auskunft zu Lernenden (Schullaufbahn)' => ['read' => ['verwaltung.schullaufbahn.auskunft', 'verwaltung.schullaufbahn.auskunft.preview'], 'create' => ['verwaltung.schullaufbahn.auskunft.export', 'verwaltung.schullaufbahn.auskunft.handover'], 'house' => true, 'sub' => true],
                'Übernahme aus der Einschulung' => ['read' => ['verwaltung.schullaufbahn.uebernahme', 'verwaltung.schullaufbahn.uebernahme.preview'], 'create' => ['verwaltung.schullaufbahn.uebernahme.store'], 'delete' => ['verwaltung.schullaufbahn.uebernahme.destroy']],
                'Löschvorschlag' => ['read' => ['verwaltung.schullaufbahn.loeschvorschlag'], 'delete' => ['verwaltung.schullaufbahn.loeschvorschlag.destroy', 'verwaltung.schullaufbahn.destroy']],
            ],
            'Escola' => [
                'Übersicht und Sammellauf' => [
                    'read' => ['verwaltung.escola.index', 'verwaltung.escola.batch.show', 'verwaltung.escola.student'],
                    'create' => ['verwaltung.escola.transfer', 'verwaltung.escola.batch.*'],
                    'update' => ['verwaltung.escola.confirm', 'verwaltung.escola.dry-run', 'verwaltung.escola.search', 'verwaltung.escola.method', 'verwaltung.escola.login', 'verwaltung.escola.logout', 'verwaltung.escola.code', 'verwaltung.escola.resend'],
                    'delete' => ['verwaltung.escola.undo'],
                ],
                'Personenzuordnung' => ['read' => ['verwaltung.escola.links']],
                'Übertragungsprotokoll' => ['read' => ['verwaltung.escola.log']],
                'Schnittstellenstatus' => ['read' => ['verwaltung.escola.status']],
            ],
            'Administration' => [
                'Übersicht' => ['read' => ['admin.uebersicht'], 'house' => true],
                'Einstellungen' => ['read' => ['admin.einstellungen'], 'update' => ['admin.einstellungen.update', 'admin.einstellungen.logo.*']],
                'Standardwerte' => ['read' => ['admin.standardwerte', 'admin.standardwert', 'admin.standardwerte.ausgeben', 'admin.standardwerte.einlesen', 'admin.standardwerte.pruefen', 'admin.standardwerte.vorschau', 'admin.standardwerte.eildatei', 'admin.standardwerte.eildatei.pruefen'], 'update' => ['admin.standardwerte.eildatei.einspielen', 'admin.standardwerte.uebernehmen', 'admin.standardwerte.datei', 'admin.standardwerte.zuruecksetzen', 'admin.standardwerte.behalten', 'admin.standardwert.uebernehmen']],
                'Ferien' => ['read' => ['admin.ferien'], 'update' => ['admin.ferien.update']],
                'Betriebsvertrag' => ['read' => ['admin.vertrag', 'admin.vertrag.dokument'], 'update' => ['admin.vertrag.update']],
                'Vorgaben' => ['read' => ['admin.vorgaben']],
                'Vorabkontrolle' => ['read' => ['admin.vorabkontrolle', 'admin.vorabkontrolle.dokument'], 'update' => ['admin.vorabkontrolle.update']],
                'Übersetzungen' => ['read' => ['admin.uebersetzungen', 'admin.uebersetzungen.sprache'], 'update' => ['admin.uebersetzungen.store', 'admin.uebersetzungen.reset']],
                'Länder und Sprachen' => ['read' => ['admin.listen'], 'update' => ['admin.listen.store', 'admin.listen.reset']],
                'Bestätigungen' => ['read' => ['admin.bestaetigungen'], 'create' => ['admin.bestaetigungen.store'], 'delete' => ['admin.bestaetigungen.destroy']],
                'System' => ['read' => ['admin.system'], 'update' => ['admin.system.retry']],
                'Entwickler und Umgebungsvariablen' => ['read' => ['admin.entwickler', 'admin.entwickler.umgebung']],
                'Mail: Verbindungen' => ['read' => ['admin.mail.verbindungen'], 'create' => ['admin.mail.store'], 'update' => ['admin.mail.update', 'admin.mail.active', 'admin.mail.default', 'admin.mail.test', 'admin.mail.microsoft', 'admin.mail.microsoft.disconnect', 'admin.mail.microsoft.callback'], 'delete' => ['admin.mail.destroy']],
                'Mail: Versand und Vorlagen' => ['read' => ['admin.mail.versand', 'admin.mail.vorlagen', 'admin.mail.vorlage'], 'update' => ['admin.mail.versand.update', 'admin.mail.absender.update', 'admin.mail.signatur.update', 'admin.mail.vorlage.*']],
                'Mail: Dokumente' => ['read' => ['admin.mail.dokumente', 'admin.mail.dokument', 'admin.mail.briefpapier'], 'create' => ['admin.mail.dokument.store'], 'update' => ['admin.mail.dokument.update', 'admin.mail.dokument.angaben', 'admin.mail.dokument.entwurf', 'admin.mail.briefpapier.update'], 'delete' => ['admin.mail.dokument.destroy', 'admin.mail.dokument.fassung.destroy']],
                'Mail: Protokoll' => ['read' => ['admin.mail.protokoll']],
                'Benutzer' => [
                    'read' => ['admin.benutzer.index', 'admin.benutzer.show'],
                    'create' => ['admin.benutzer.store'],
                    'update' => ['admin.benutzer.update', 'admin.benutzer.role', 'admin.benutzer.role-request', 'admin.benutzer.subject-access.revoke', 'admin.benutzer.disclosure.request', 'admin.benutzer.keep', 'admin.benutzer.confirmation', 'admin.benutzer.invitation', 'admin.benutzer.enable', 'admin.benutzer.disable', 'admin.benutzer.reset-two-factor', 'admin.benutzer.reset-two-factor.*', 'admin.benutzer.reopening.*', 'admin.benutzer.ident.*', 'admin.benutzer.ident-handover.*'],
                    'delete' => ['admin.benutzer.destroy'],
                ],
                'Benutzer: Klassenlehrpersonen' => ['read' => ['admin.benutzer.teachers.index', 'admin.benutzer.teachers.search'], 'update' => ['admin.benutzer.teachers.revoke', 'admin.benutzer.teachers.unlock'], 'sub' => true],
                'Benutzer: Eltern' => ['read' => ['admin.benutzer.parents.index', 'admin.benutzer.parents.search'], 'sub' => true],
                'Personen und Auskunft' => ['read' => ['admin.personen.index', 'admin.personen.search']],
                'Auskunft zu Personen ohne Konto' => ['read' => ['admin.personen.auskunft'], 'create' => ['admin.personen.auskunft.request'], 'sub' => true],
                'Rollen und Berechtigungen' => ['read' => ['admin.rollen', 'admin.rollen.seiten']],
                'Freigaben für die Listen einer Schulgemeinde' => ['read' => ['verwaltung.schulen.freigaben.index'], 'create' => ['verwaltung.schulen.freigaben.store'], 'delete' => ['verwaltung.schulen.freigaben.destroy'], 'sub' => true],
                'Rollenanträge' => ['read' => ['admin.rollenantraege.index'], 'update' => ['admin.rollenantraege.*']],
                'Titelbilder' => ['read' => ['admin.titelbilder'], 'create' => ['admin.titelbilder.store'], 'update' => ['admin.titelbilder.update', 'admin.titelbilder.animate'], 'delete' => ['admin.titelbilder.destroy']],
            ],
        ],
        'primar' => [
            'Überblick' => [
                'Statistik' => ['read' => ['primar.statistik']],
                'Ablauf' => ['read' => ['primar.ablauf']],
                'Terminplan' => ['read' => ['primar.terminplan']],
            ],
            'Schulverwaltung' => [
                'Übersicht' => ['read' => ['primar.index'], 'update' => ['primar.abschliessen']],
                'Lernende' => ['read' => ['primar.kinder', 'primar.kinder.edit'], 'create' => ['primar.kinder.store'], 'update' => ['primar.kinder.update', 'primar.kinder.klasse', 'primar.kinder.bista'], 'delete' => ['primar.kinder.destroy']],
                'Schulhäuser und Klassen' => [
                    'read' => ['primar.klassen'],
                    'create' => ['primar.klassen.store', 'primar.klassen.lehrpersonen.store', 'primar.schulhaeuser.store', 'primar.schulleitungen.store'],
                    'update' => ['primar.klassen.update', 'primar.lehrpersonen.update', 'primar.lehrpersonen.austritt', 'primar.schulhaeuser.update', 'primar.schulleitungen.update'],
                    'delete' => ['primar.klassen.destroy', 'primar.klassen.lehrpersonen.destroy', 'primar.lehrpersonen.destroy', 'primar.schulhaeuser.destroy', 'primar.schulleitungen.destroy'],
                ],
                'Zugang für Lehrpersonen vorschlagen' => ['read' => ['primar.klassen.lehrpersonen.vorschlag'], 'create' => ['primar.klassen.lehrpersonen.vorschlag'], 'sub' => true],
                'Klassenlisten importieren' => ['read' => ['primar.import.create'], 'create' => ['primar.import.store', 'primar.import.apply'], 'update' => ['primar.import.decide', 'primar.import.correct', 'primar.import.mapping.save'], 'delete' => ['primar.import.discard']],
                'Klassenlisten aus Escola laden' => ['read' => ['primar.escola.load'], 'create' => ['primar.escola.*'], 'sub' => true],
                'Listen «Lernende» und «Personal»' => ['read' => ['primar.listen.*'], 'sub' => true],
                'Schulgemeinde' => ['read' => ['primar.gemeinde'], 'create' => ['primar.gemeinde.store'], 'update' => ['primar.gemeinde.update', 'primar.gemeinde.password', 'primar.gemeinde.signature', 'primar.gemeinde.talk_waiver', 'primar.gemeinde.logo.update'], 'delete' => ['primar.gemeinde.logo.destroy']],
            ],
        ],
        'zugang' => [
            'Klassenlehrperson' => [
                'Übersicht der Klasse' => ['read' => ['uebertritt.class'], 'update' => ['uebertritt.class.submit', 'uebertritt.class.choose']],
                'Kind (Gespräch, Zuteilungsentscheid 1, Abschluss)' => [
                    'read' => ['uebertritt.student'],
                    'create' => ['uebertritt.student.wishes.store', 'uebertritt.student.parent-mail.store'],
                    'update' => ['uebertritt.student.update', 'uebertritt.student.submit', 'uebertritt.student.ssn', 'uebertritt.student.ssn.show', 'uebertritt.student.ssn.report', 'uebertritt.student.handover-consent', 'uebertritt.student.parent-mail.send', 'uebertritt.student.second-talk', 'uebertritt.student.second-talk-request', 'uebertritt.student.talk-date-mail', 'uebertritt.student.signature', 'uebertritt.student.onsite'],
                    'delete' => ['uebertritt.student.wishes.destroy', 'uebertritt.student.parent-mail.destroy'],
                    'sub' => true,
                ],
                'Beilage «Fördermassnahmen»' => ['read' => ['uebertritt.special-needs', 'uebertritt.special-needs.code'], 'update' => ['uebertritt.special-needs.update', 'uebertritt.special-needs.code.confirm'], 'delete' => ['uebertritt.special-needs.destroy'], 'sub' => true],
                'Statistik' => ['read' => ['uebertritt.statistics']],
                'Ablauf und Leitfaden' => ['read' => ['uebertritt.workflow', 'uebertritt.leitfaden']],
                'Übertrittskalender' => ['read' => ['uebertritt.schedule'], 'create' => ['uebertritt.schedule.subscribe'], 'delete' => ['uebertritt.schedule.unsubscribe']],
                'Zuteilung' => ['read' => ['uebertritt.placements'], 'update' => ['uebertritt.placements.update']],
                'Unterschriften' => ['read' => ['uebertritt.signatures']],
                'Terminfenster' => ['read' => ['uebertritt.slots'], 'create' => ['uebertritt.slots.store'], 'update' => ['uebertritt.slots.release', 'uebertritt.slots.update', 'uebertritt.slots.series.update', 'uebertritt.calendar-feed.update'], 'delete' => ['uebertritt.slots.destroy', 'uebertritt.slots.series.destroy', 'uebertritt.calendar-feed.destroy']],
                'Elterninfo' => ['read' => ['uebertritt.parents'], 'create' => ['uebertritt.parents.invite', 'uebertritt.parents.invite-all', 'uebertritt.parents.send', 'uebertritt.parents.letter', 'uebertritt.parents.letters'], 'update' => ['uebertritt.parents.*']],
                'Gespräche planen' => ['read' => ['uebertritt.appointments'], 'update' => ['uebertritt.appointments.update', 'uebertritt.appointments.confirm'], 'delete' => ['uebertritt.appointments.destroy']],
                'Meine Angaben' => ['read' => ['uebertritt.account']],
            ],
            'Eltern' => [
                'Übersicht' => ['read' => ['eltern.overview']],
                'Angaben' => ['read' => ['eltern.details'], 'create' => ['eltern.details.report', 'eltern.details.second', 'eltern.details.invitation'], 'update' => ['eltern.details.*'], 'delete' => ['eltern.details.invitation.destroy']],
                'Gesprächstermin' => ['read' => ['eltern.booking'], 'create' => ['eltern.booking.store', 'eltern.booking.waive'], 'delete' => ['eltern.booking.destroy', 'eltern.booking.waive.withdraw']],
                'Rückmeldung' => ['read' => ['eltern.response'], 'update' => ['eltern.response.update']],
                'Einteilungsgesuch' => ['read' => ['eltern.wishes'], 'create' => ['eltern.wishes.store'], 'delete' => ['eltern.wishes.destroy']],
                'Neue Klasse' => ['read' => ['eltern.class']],
            ],
        ],
    ];

    /**
     * @return list<array{area: string, group: string, label: string, sub: bool, off: bool, house: bool, whole: list<string>, needs: array<string, list<list<string>>>}>
     *                                                                                                                                                                   `needs`: je Tätigkeit eine der Gruppen, darin alle Rechte; leere Liste: gibt es auf dieser Seite nicht
     */
    public static function pages(): array
    {
        $routes = self::routes();
        $pages = [];
        foreach (self::PAGES as $area => $groups) {
            foreach ($groups as $group => $entries) {
                foreach ($entries as $label => $page) {
                    $needs = [];
                    foreach (self::ACTIONS as $action) {
                        $needs[$action] = self::needs($area, $group, self::matching($routes, $page[$action] ?? []));
                    }
                    $pages[] = [
                        'area' => $area, 'group' => $group, 'label' => $label, 'sub' => $page['sub'] ?? false, 'house' => $page['house'] ?? false, 'whole' => $page['whole'] ?? [],
                        'off' => self::off(self::matching($routes, $page['read'])), 'needs' => $needs,
                    ];
                }
            }
        }

        return $pages;
    }

    /**
     * Genügen diese Rechte?
     *
     * @param  list<list<string>>  $needs
     * @param  list<string>  $rights
     */
    public static function allows(array $needs, array $rights): bool
    {
        return array_any($needs, fn (array $all): bool => array_diff($all, $rights) === []);
    }

    /** @return list<string> Adressen (oder Muster) aller Seiten, für den Test */
    public static function assigned(): array
    {
        $names = [];
        foreach (self::PAGES as $groups) {
            foreach ($groups as $entries) {
                foreach ($entries as $page) {
                    foreach (self::ACTIONS as $action) {
                        array_push($names, ...($page[$action] ?? []));
                    }
                }
            }
        }

        return array_values(array_unique($names));
    }

    /** @return array<string, Route> */
    private static function routes(): array
    {
        $routes = [];
        foreach (Routes::getRoutes()->getRoutes() as $route) {
            if ($route->getName() !== null) {
                $routes[$route->getName()] = $route;
            }
        }

        return $routes;
    }

    /**
     * @param  array<string, Route>  $routes
     * @param  list<string>  $patterns  «*» steht nur für Adressen, die etwas auslösen
     * @return array<string, Route>
     */
    private static function matching(array $routes, array $patterns): array
    {
        return array_filter($routes, fn (Route $route, string $name): bool => array_any($patterns, fn (string $pattern): bool => $pattern === $name
            || (str_contains($pattern, '*') && fnmatch($pattern, $name) && ! in_array('GET', $route->methods(), true))), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @param  array<string, Route>  $routes
     * @return list<list<string>>
     */
    private static function needs(string $area, string $group, array $routes): array
    {
        if ($routes === []) {
            return [];
        }
        if ($area === 'zugang') {
            // die Lehrperson mit Zugang über EduKSX-Ident sieht dasselbe, ohne Rückseite und Kalenderabo
            return $group === 'Eltern' ? [[self::PARENT]] : [[self::TEACHER], ...(array_any(array_keys($routes), fn (string $name): bool => str_contains($name, 'special-needs') || str_ends_with($name, 'subscribe')) ? [] : [['transition_classes.write_own']])];
        }
        $needs = [];
        foreach ($routes as $name => $route) {
            $rights = OwnSchoolHouse::abilities($route);
            foreach (self::CHECKED[$name] ?? [[]] as $more) {
                $needs[] = array_values(array_unique([...$rights, ...$more]));
            }
        }

        return array_values(array_filter(array_unique($needs, SORT_REGULAR), fn (array $rights): bool => array_all($rights, fn (string $right): bool => AppServiceProvider::abilityOffered($right))));
    }

    /**
     * Ist der Bereich der Seite ausgeschaltet?
     *
     * @param  array<string, Route>  $routes
     */
    private static function off(array $routes): bool
    {
        return $routes !== [] && array_all($routes, fn (Route $route, string $name): bool => match (true) {
            str_starts_with($name, 'verwaltung.vorschlaege.'), in_array($name, ['primar.klassen.lehrpersonen.vorschlag', 'primar.lehrpersonen.austritt', 'verwaltung.austritte.lift'], true) => ! TransitionProposals::visible(),
            str_starts_with($name, 'verwaltung.uebertritt-zugaenge.') => ! TransitionHandovers::visible(),
            // WishController::assertEnabled()
            str_starts_with($name, 'eltern.wishes') && ! RegistrySettings::parentWishes() => true,
            str_starts_with($name, 'primar.listen.') => ! Features::deliveryLists(),
            str_starts_with($name, 'primar.escola.') => ! Features::enabled(Features::ESCOLA_LISTS),
            default => array_any($route->gatherMiddleware(), fn (mixed $middleware): bool => is_string($middleware) && self::blocks($middleware)),
        });
    }

    private static function blocks(string $middleware): bool
    {
        [$class, $feature] = [...explode(':', $middleware, 2), ''];

        return match ($class) {
            EnsureParentAccessEnabled::class => ! ParentAccessService::enabled(),
            EnsureFeatureEnabled::class => ! Features::enabled($feature),
            default => false,
        };
    }
}
